<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Requests\ConfirmTransactionDeletion;
use Illuminate\Http\Request;
use App\Models\Barang;
use App\Models\Satuan;
use App\Models\Stok_masuk;
use App\Models\Transaksi;
use App\Models\Transaksi_detail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProduksiController extends Controller
{
    public function index(){

        $barang =  Barang::where('status', 'aktif')
            ->where('kategori', 'jadi')->where('sub_kategori', '!=', Barang::NON_STOK)
            ->get();
    
        $satuanProduksi = Satuan::konversiStok();

        return view('produksi.index', compact('barang', 'satuanProduksi'));

    }

    public function store(Request $request)
    {
        try{
            $request->validate([
                'tanggal' => 'required|date',
                'items' => 'required|array|min:1',
                'items.*.barang_id' => 'required|exists:barang,id',
                'items.*.jumlah' => 'required|numeric|min:0.01|decimal:0,2',
                'items.*.satuan' => 'required|string|max:50',
                'items.*.nama_barang' => 'required|string|max:255',
            ], ['items.*.jumlah.decimal' => 'Jumlah maksimal dua angka desimal. Pilih satuan yang lebih kecil bila diperlukan.', 'items.*.jumlah.min' => 'Jumlah minimal 0,01. Pilih satuan yang lebih kecil bila diperlukan.']);

            $conversions = Satuan::konversiStok();
            $items = $request->items;
            foreach ($items as &$item) {
                $original = $request->attributes->get('revision_details', collect())->get($item['detail_id'] ?? null);
                if ($original && ($original->barang_id != $item['barang_id'] || $original->satuan !== $item['satuan'])) {
                    $original = null;
                }
                $barang = Barang::where('kategori', 'jadi')->where('sub_kategori', '!=', Barang::NON_STOK)
                    ->when(! $original, fn ($query) => $query->where('status', 'aktif'))->findOrFail($item['barang_id']);
                $conversion = $conversions[$item['satuan']] ?? null;
                $base = $conversions[$barang->satuan]['dasar'] ?? null;
                if ($original) {
                    $base = $original->satuan_stok ?? $base;
                    $factor = $original->faktor_satuan ?? ($original->jumlah > 0 ? $original->jumlah_satuan_terkecil / $original->jumlah : 0);
                    $conversion = ['dasar' => $base, 'faktor' => $factor];
                }
                if (! $conversion || $conversion['dasar'] !== $base) {
                    throw ValidationException::withMessages(['items' => 'Satuan produksi harus memiliki satuan dasar yang sama dengan barang.']);
                }
                $factor = $conversion['faktor'];
                $item['satuan_stok'] = $base;
                $jumlahSatuanTerkecil = round($item['jumlah'] * ($factor ?? 0), 2);
                if ($jumlahSatuanTerkecil <= 0 || $jumlahSatuanTerkecil >= 1e14) {
                    throw ValidationException::withMessages(['items' => 'Satuan atau hasil konversi ke satuan dasar tidak valid.']);
                }
                $item['faktor'] = $factor;
                $item['jumlah_satuan_terkecil'] = $jumlahSatuanTerkecil;
                $item['nama_barang'] = $barang->nama_barang;
            }
            unset($item);

            $transaksi = DB::transaction(function () use ($request, $items) {
                Barang::whereIn('id', collect($items)->pluck('barang_id'))->orderBy('id')->lockForUpdate()->get();
                $transaksi=Transaksi::create([
                    'tanggal' => $request->tanggal,
                    'status' => 'aktif',
                    'jenis_transaksi' => 'produksi',
                    'kode_transaksi' => Transaksi::generateCode('PROD')
                ]);

                foreach ($items as $item){

                    $jumlah_satuan_terkecil = $item['jumlah_satuan_terkecil'];

                    $transaksi_detail =Transaksi_detail::create([
                        'transaksi_id' => $transaksi->id,
                        'barang_id' => $item['barang_id'],
                        'jumlah' => $item['jumlah'],
                        'jumlah_satuan_terkecil' => $jumlah_satuan_terkecil,
                        'faktor_satuan' => $item['faktor'],
                        'satuan_stok' => $item['satuan_stok'],
                        'satuan' => $item['satuan'],
                        'kategori_barang' => 'jadi',
                        'nama_barang' => $item['nama_barang'],
                    ]);

                    Stok_masuk::create([
                        'barang_id' => $item['barang_id'],
                        'transaksi_detail_id' => $transaksi_detail->id,
                        'qty_masuk' => $jumlah_satuan_terkecil,
                    ]);
                }

                return $transaksi;
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Data produksi berhasil disimpan',
                'kode_transaksi' => $transaksi->kode_transaksi,
                'transaksi_id' => $transaksi->id,
                'total_items' => count($request->items)
            ]);

        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan data produksi'
            ], 400);
        }
    }

     public function list(Request $request)
    {
        $search = $request->input('table_search', '');
        $paginate = $request->input('paginate', 10);
        $tanggalDari = $request->input('tanggal_dari');
        $tanggalSampai = $request->input('tanggal_sampai');

        $transaksi = Transaksi::with('transaksiDetail')
            ->where('jenis_transaksi', 'produksi')
            ->where('status', 'aktif')
            ->orderBy('created_at', 'desc')
            ->when($search, function ($query, $search) {
                return $query->where('kode_transaksi', 'like', '%' . $search . '%');
            })
            ->when($tanggalDari && $tanggalSampai, function ($query) use ($tanggalDari, $tanggalSampai) {
                return $query->whereBetween('tanggal', [$tanggalDari, $tanggalSampai]);
            })
            ->paginate($paginate)
            ->withQueryString();

        return view('produksi.history', compact('transaksi'));
    }

    public function getDetail($id)
    {
        $transaksi = Transaksi::with('transaksi_detail')
            ->where('jenis_transaksi', 'produksi')->findOrFail($id);

        try {

            return response()->json([
                'status' => 'success',
                'data' => $transaksi->transaksi_detail,
                'transaksi' => $transaksi
            ]);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mendapatkan detail transaksi'
            ], 500);
        }
    }

    public function destroy(ConfirmTransactionDeletion $request, $id)
    {
        $transaksi = Transaksi::where('jenis_transaksi', 'produksi')->findOrFail($id);

        try {
            DB::transaction(function () use ($transaksi) {
                $transaksi = Transaksi::lockForUpdate()->findOrFail($transaksi->id);
                $barangIds = $transaksi->transaksiDetail()->pluck('barang_id')->unique();
                Barang::whereIn('id', $barangIds)->orderBy('id')->lockForUpdate()->get();

                $masuk = Stok_masuk::whereIn('transaksi_detail_id', $transaksi->transaksiDetail()->select('id'));
                foreach ((clone $masuk)->selectRaw('barang_id, SUM(qty_masuk) as jumlah')->groupBy('barang_id')->get() as $row) {
                    if (round(get_stok_by_id($row->barang_id) - $row->jumlah, 2) < 0) {
                        throw ValidationException::withMessages(['konfirmasi_hapus' => 'Produksi tidak dapat dibatalkan karena stok hasil produksi sudah digunakan.']);
                    }
                }
                $transaksi->status = 'dibatalkan';
                $transaksi->save();

                Stok_masuk::whereIn('transaksi_detail_id', $transaksi->transaksiDetail()->select('id'))->delete();
            });

            return redirect()->back()->with('success', 'Transaksi ' . $transaksi->kode_transaksi . ' berhasil dihapus');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);
            return redirect()->back()->with('error', 'Gagal menghapus transaksi');
        }
    }
}
