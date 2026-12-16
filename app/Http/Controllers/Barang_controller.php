<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use App\Models\Barang;
use App\Models\Satuan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Barang_controller extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        
        $paginate = $request->input('paginate',10);
        $kategori = $request->input('Kategori', 'semua');

        $barang =  Barang::when($search, function ($query, $search) {
            return $query->where('nama_barang', 'like', '%' . $search . '%');
        })->when($kategori != 'semua', function ($query) use ($kategori) {
            return $query->where('kategori', $kategori);
        })
        ->where('status','aktif')
        ->withExists(['transaksi_detail', 'sub_barang'])
        ->paginate($paginate)
        ->withQueryString();

        return view('barang.index', [
            'barang' => $barang,
            'satuanList' => Satuan::orderBy('nama')->pluck('nama'),
            'konversiSatuan' => Satuan::konversiStok(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateBarang($request);

        try {
            $barang = DB::transaction(function () use ($validated) {
                $barang = Barang::create($validated + ['status' => 'aktif']);

                return $barang;
            });
            return redirect('/barang')->with('success', 'Barang berhasil ditambahkan.');
        } catch (Exception $e) {
            report($e);
            return redirect('/barang')->with('error', 'Gagal menambahkan barang');
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $this->validateBarang($request);

        $barang = Barang::findOrFail($id);
        try {
            DB::transaction(function () use ($barang, $validated) {
                $barang = Barang::lockForUpdate()->findOrFail($barang->id);
                $hasTransactions = $barang->transaksi_detail()->exists();
                if ($hasTransactions && $barang->kategori !== $validated['kategori']) {
                    throw ValidationException::withMessages([
                        'kategori' => 'Kategori barang yang sudah memiliki transaksi tidak dapat diubah.',
                    ]);
                }
                if ($barang->satuan !== $validated['satuan']
                    && ($hasTransactions || $barang->sub_barang()->exists())) {
                    [$dasarLama] = Satuan::dasarStok($barang->satuan);
                    [$dasarBaru] = Satuan::dasarStok($validated['satuan']);
                    if ($dasarLama !== $dasarBaru) {
                        throw ValidationException::withMessages([
                            'satuan' => 'Pilih satuan terkait dengan satuan dasar yang sama. Barang sudah memiliki transaksi atau sub barang.',
                        ]);
                    }
                }
                if (Barang::tanpaStok($barang->sub_kategori) !== Barang::tanpaStok($validated['sub_kategori'])
                    && ($hasTransactions || $barang->sub_barang()->exists())) {
                    throw ValidationException::withMessages([
                        'sub_kategori' => 'Barang yang sudah memiliki sub barang atau transaksi tidak dapat diubah antara kategori berstok dan tanpa stok (nonstok / penolong/alat).',
                    ]);
                }
                $barang->update($validated);
            });
            return redirect('/barang')->with('success', 'Barang berhasil diperbarui.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);
            return redirect('/barang')->with('error', 'Gagal memperbarui barang');
        }
    }

    private function validateBarang(Request $request): array
    {
        $jadi = $request->input('kategori') === 'jadi';
        $validated = $request->validate([
            'nama_barang' => 'required|string|max:255',
            'satuan' => ['required', Rule::exists('satuan', 'nama')->whereNull('deleted_at')],
            'kategori' => 'required|in:jadi,produksi',
            'harga' => ['exclude_unless:kategori,produksi', 'nullable', 'integer', 'min:0'],
            'sub_kategori' => [
                $jadi ? 'sometimes' : 'required',
                Rule::in($jadi ? ['barang_jadi', Barang::NON_STOK] : ['bahan_baku', 'penolong/alat', 'produk_jadi', Barang::SETENGAH_JADI]),
            ],
        ]);

        if ($validated['kategori'] === 'jadi') {
            $validated['sub_kategori'] ??= 'barang_jadi';
        }
        return $validated;
    }

    public function destroy($id)
    {
        try{
            DB::transaction(function () use ($id) {
                $barang = Barang::lockForUpdate()->findOrFail($id);
                $barang->update(['status' => 'nonaktif']);
            });
            return redirect('/barang')->with('success', 'Barang berhasil dihapus.');
        } catch (Exception $e) {
            report($e);
            return redirect('/barang')->with('error', 'Gagal menghapus barang');
        }
    }
}
