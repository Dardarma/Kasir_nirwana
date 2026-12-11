<?php

namespace App\Http\Controllers;

use App\Models\{Barang, Customer, Satuan, Stok_masuk, Stok_keluar, sub_barang, Transaksi};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionRevisionController extends Controller
{
    public function edit(Request $request, $id)
    {
        $jenis = $request->route('jenis');
        $transaksi = Transaksi::with(['transaksiDetail', 'transaksiSebelumnya.transaksiDetail', 'pengubah'])
            ->where('jenis_transaksi', $jenis)->findOrFail($id);
        abort_if($transaksi->status !== 'aktif', 409, 'Transaksi sudah dibatalkan atau diganti.');

        $module = $jenis === 'penjualan' ? 'kasir' : $jenis;
        $barangQuery = Barang::where('kategori', in_array($jenis, ['pembelian', 'pemakaian']) ? 'produksi' : 'jadi');
        if ($jenis === 'pemakaian') $barangQuery->whereNotIn('sub_kategori', ['penolong/alat', 'produk_jadi']);
        if ($jenis === 'produksi') $barangQuery = Barang::hasilProduksi();

        return view('transactions.edit', [
            'transaksi' => $transaksi,
            'module' => $module,
            'returnUrl' => route($module.'.list', $request->query(), false),
            'customers' => Customer::where('status', 'aktif')->orWhere('id', $transaksi->customer_id)->get(),
            'barang' => $barangQuery->where(fn ($q) => $q->where('status', 'aktif')->orWhereIn('id', $transaksi->transaksiDetail->pluck('barang_id')))->get(),
            'subBarang' => sub_barang::with('barang')->where('customer_id', $transaksi->customer_id)
                ->where(fn ($q) => $q->where('status', 'aktif')
                    ->orWhereIn('id', $transaksi->transaksiDetail->pluck('sub_barang_id')->filter()))->get(),
            'units' => Satuan::konversiStok(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $jenis = $request->route('jenis');
        $request->validate([
            'version' => 'required|string',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer',
            'items.*.detail_id' => 'nullable|integer|distinct',
        ]);

        return DB::transaction(function () use ($request, $id, $jenis) {
            $old = Transaksi::where('jenis_transaksi', $jenis)->lockForUpdate()->findOrFail($id);
            if ($old->status !== 'aktif' || ! hash_equals($old->revisionToken(), $request->version)) {
                throw ValidationException::withMessages(['version' => 'Transaksi sudah berubah. Muat ulang halaman sebelum mengedit kembali.']);
            }
            $details = $old->transaksiDetail()->lockForUpdate()->get()->keyBy('id');
            $ids = $details->pluck('barang_id')->merge(collect($request->items)->pluck('barang_id'))->unique()->sort()->values();
            Barang::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            foreach ($request->items as $item) {
                if (! empty($item['detail_id']) && ! $details->has($item['detail_id'])) {
                    throw ValidationException::withMessages(['items' => 'Item tidak berasal dari transaksi yang sedang diedit.']);
                }
            }

            // Only the outer transaction commits: failure restores the original stock and transaction.
            Stok_masuk::whereIn('transaksi_detail_id', $details->keys())->delete();
            Stok_keluar::whereIn('transaksi_detail_id', $details->keys())->delete();
            $request->attributes->set('revision_details', $details);
            $request->attributes->set('revision_customer_id', $old->customer_id);
            $request->merge(['bayar' => $request->input('customer_bayar', 0)]);
            $controller = app(match ($jenis) {
                'penjualan' => KasirController::class,
                'produksi' => ProduksiController::class,
                'pembelian' => PembelianController::class,
                'pemakaian' => ControllerPemakaian::class,
            });
            $response = $controller->store($request);
            $result = $response->getData(true);
            if ($response->getStatusCode() !== 200 || ($result['status'] ?? '') !== 'success') {
                throw ValidationException::withMessages(['items' => $result['message'] ?? 'Perubahan tidak dapat disimpan.']);
            }

            foreach ($ids as $barangId) {
                if (round(get_stok_by_id($barangId), 2) < 0) {
                    throw ValidationException::withMessages(['items' => 'Perubahan tidak dapat disimpan karena stok barang tidak mencukupi atau sudah digunakan.']);
                }
            }
            $new = Transaksi::findOrFail($result['transaksi_id']);
            $new->update(['menggantikan_id' => $old->id, 'diedit_oleh' => $request->user()->id]);
            // Editing items does not reset the date of an existing payment.
            if (in_array($jenis, ['penjualan', 'pembelian']) && $new->status_pembayaran === 'lunas' && $old->status_pembayaran === 'lunas') {
                $new->update(['tanggal_pembayaran' => $old->tanggal_pembayaran]);
            }
            $old->update(['status' => 'dibatalkan']);
            $old->transaksiDetail()->update(['status' => 'nonaktif']);

            return response()->json([
                'status' => 'success',
                'kode_transaksi' => $new->kode_transaksi,
                'transaksi_id' => $new->id,
                'message' => 'Perubahan tersimpan. Nomor transaksi: '.$new->kode_transaksi,
            ]);
        }, 3);
    }
}
