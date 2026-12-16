<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Barang;
use App\Models\Satuan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ControllerStok extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('stok.produksi', $request->query());
    }

    public function produksi(Request $request)
    {
        return $this->renderStok($request, 'produksi');
    }

    public function jadi(Request $request)
    {
        return $this->renderStok($request, 'jadi');
    }

    private function renderStok(Request $request, string $tipe)
    {
        $search = $request->input('table_search', '');
        $paginate = $request->input('paginate', 10);

        $query = Barang::select([
                'id',
                'nama_barang',
                'kategori',
                'sub_kategori',
                'satuan',
                'harga',
                // Subquery untuk stok masuk
                DB::raw('(SELECT COALESCE(SUM(qty_masuk), 0) FROM stok_masuk WHERE deleted_at IS NULL AND barang_id = barang.id) as stok_masuk'),
                // Subquery untuk stok keluar
                DB::raw('(SELECT COALESCE(SUM(qty_keluar), 0) FROM stok_keluar WHERE deleted_at IS NULL AND barang_id = barang.id) as stok_keluar'),
                // Subquery untuk stok akhir
                DB::raw('(SELECT COALESCE(SUM(qty_masuk), 0) FROM stok_masuk WHERE deleted_at IS NULL AND barang_id = barang.id) - (SELECT COALESCE(SUM(qty_keluar), 0) FROM stok_keluar WHERE deleted_at IS NULL AND barang_id = barang.id) as stok'),
            ])
            ->when($search, function ($query, $search) {
                return $query->where('nama_barang', 'like', '%' . $search . '%');
            })
            ->whereNotIn('sub_kategori', [Barang::PENOLONG_ALAT, Barang::NON_STOK])
            ->where('status', 'aktif');

        if ($tipe === 'jadi') {
            $query->where(function ($q) {
                $q->where('kategori', 'jadi')
                    ->orWhere(function ($sub) {
                        $sub->where('kategori', 'produksi')
                            ->where('sub_kategori', 'produk_jadi');
                    });
            });
        } else {
            $query->where('kategori', 'produksi')
                ->where('sub_kategori', '!=', 'produk_jadi');
        }

        $stok = $query->paginate($paginate)->withQueryString();
        $konversiStok = Satuan::konversiStok();
        $judul = $tipe === 'jadi' ? 'STOK JADI' : 'STOK PRODUKSI';
        $formAction = route($tipe === 'jadi' ? 'stok.jadi' : 'stok.produksi', [], false);

        return view('stok.index', compact('stok', 'konversiStok', 'judul', 'formAction'));
    }

    public function getDetail($id)
    {
        $barang = Barang::whereNotIn('sub_kategori', [Barang::PENOLONG_ALAT, Barang::NON_STOK])
            ->findOrFail($id);

        $showCustomer = $barang->kategori === 'jadi'
            || ($barang->kategori === 'produksi' && $barang->sub_kategori === 'produk_jadi');

        $details = DB::table('transaksi_detail as td')
            ->join('transaksi as t', 't.id', '=', 'td.transaksi_id')
            ->leftJoin('customers as c', 'c.id', '=', 't.customer_id')
            ->where('td.barang_id', $barang->id)
            ->where('t.status', 'aktif')
            ->where('td.status', 'aktif')
            ->select([
                't.kode_transaksi',
                't.tanggal',
                't.jenis_transaksi',
                DB::raw('COALESCE(c.name, t.customer) as customer'),
                'td.jumlah',
                'td.satuan',
                'td.harga_satuan',
                'td.subtotal',
            ])
            ->orderByDesc('t.tanggal')
            ->orderByDesc('td.id')
            ->get();

        return response()->json([
            'status' => 'success',
            'barang' => [
                'id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'kategori' => $barang->kategori,
                'sub_kategori' => $barang->sub_kategori,
                'satuan' => $barang->satuan,
            ],
            'show_customer' => $showCustomer,
            'data' => $details,
        ]);
    }

    public function getLabaRugi(Request $request)
    {
        try{

            $month = request()->input('month', Carbon::now()->format('Y-m'));
            $paginate = request()->input('paginate', 10);
            
            // Ambil data laba rugi berdasarkan bulan yang dipilih
            $data = DB::table('transaksi')
            ->selectRaw('DATE(tanggal) as tanggal')
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = "penjualan" THEN total_bayar ELSE 0 END) as pemasukan')
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = "pembelian" THEN total_bayar ELSE 0 END) as pengeluaran')
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = "penjualan" THEN total_bayar ELSE 0 END) - SUM(CASE WHEN jenis_transaksi = "penjualan" THEN customer_bayar ELSE 0 END) as piutang')
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = "pembelian" THEN total_bayar ELSE 0 END) - SUM(CASE WHEN jenis_transaksi = "pembelian" THEN customer_bayar ELSE 0 END) as hutang')
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = "penjualan" THEN total_bayar ELSE 0 END) - SUM(CASE WHEN jenis_transaksi = "pembelian" THEN total_bayar ELSE 0 END) as laba_rugi')
            ->where('status', 'aktif')
            ->where('tanggal', 'like', $month . '%')
            ->groupBy(DB::raw('DATE(tanggal)'))
            ->orderBy(DB::raw('DATE(tanggal)'), 'desc')
            ->paginate($paginate)
            ->withQueryString();
            // dd($data);

            return view('reports.laba-rugi', compact('data'));
        }catch (Exception $e)
        {
            report($e);
            return redirect()->back()->withErrors(['Gagal mengambil data laba rugi']);
        }

    }
}
