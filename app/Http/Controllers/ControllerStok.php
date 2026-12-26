<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Satuan;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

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

    public function getDetail(Request $request, $id)
    {
        $barang = Barang::whereNotIn('sub_kategori', [Barang::PENOLONG_ALAT, Barang::NON_STOK])
            ->findOrFail($id);

        $showCustomer = $barang->kategori === 'jadi'
            || ($barang->kategori === 'produksi' && $barang->sub_kategori === 'produk_jadi');

        $user = $request->user();
        $editRoutes = [
            'penjualan' => ['route' => 'kasir.edit', 'permission' => 'kasir.update'],
            'pembelian' => ['route' => 'pembelian.edit', 'permission' => 'pembelian.update'],
            'produksi' => ['route' => 'produksi.edit', 'permission' => 'produksi.update'],
            'pemakaian' => ['route' => 'pemakaian.edit', 'permission' => 'pemakaian.update'],
        ];

        $details = DB::table('transaksi_detail as td')
            ->join('transaksi as t', 't.id', '=', 'td.transaksi_id')
            ->leftJoin('customers as c', 'c.id', '=', 't.customer_id')
            ->where('td.barang_id', $barang->id)
            ->where('t.status', 'aktif')
            ->where('td.status', 'aktif')
            ->select([
                't.id as transaksi_id',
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
            ->get()
            ->map(function ($row) use ($user, $editRoutes) {
                $config = $editRoutes[$row->jenis_transaksi] ?? null;
                $row->edit_url = ($config && ($user?->hasPermission($config['permission']) ?? false))
                    ? route($config['route'], $row->transaksi_id, false)
                    : null;

                return $row;
            });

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
        try {
            $monthInput = (string) $request->input('month', Carbon::now()->format('Y-m'));
            try {
                $period = Carbon::createFromFormat('Y-m', $monthInput)->startOfMonth();
            } catch (Throwable) {
                $period = Carbon::now()->startOfMonth();
            }

            $month = $period->format('Y-m');
            $startDate = $period->toDateString();
            $endDate = $period->copy()->endOfMonth()->toDateString();

            $paginate = (int) $request->input('paginate', 10);
            if (! in_array($paginate, [10, 25, 50, 100], true)) {
                $paginate = 10;
            }

            $pemasukanSql = "COALESCE(SUM(CASE WHEN jenis_transaksi = 'penjualan' THEN COALESCE(total_bayar, 0) ELSE 0 END), 0)";
            $pengeluaranSql = "COALESCE(SUM(CASE WHEN jenis_transaksi = 'pembelian' THEN COALESCE(total_bayar, 0) ELSE 0 END), 0)";
            $piutangSql = "COALESCE(SUM(CASE
                WHEN jenis_transaksi = 'penjualan' AND COALESCE(total_bayar, 0) > COALESCE(customer_bayar, 0)
                    THEN COALESCE(total_bayar, 0) - COALESCE(customer_bayar, 0)
                WHEN jenis_transaksi = 'pembelian' AND COALESCE(customer_bayar, 0) > COALESCE(total_bayar, 0)
                    THEN COALESCE(customer_bayar, 0) - COALESCE(total_bayar, 0)
                ELSE 0
            END), 0)";
            $hutangSql = "COALESCE(SUM(CASE
                WHEN jenis_transaksi = 'pembelian' AND COALESCE(total_bayar, 0) > COALESCE(customer_bayar, 0)
                    THEN COALESCE(total_bayar, 0) - COALESCE(customer_bayar, 0)
                WHEN jenis_transaksi = 'penjualan' AND COALESCE(customer_bayar, 0) > COALESCE(total_bayar, 0)
                    THEN COALESCE(customer_bayar, 0) - COALESCE(total_bayar, 0)
                ELSE 0
            END), 0)";

            $baseQuery = DB::table('transaksi')
                ->where('status', 'aktif')
                ->whereIn('jenis_transaksi', ['penjualan', 'pembelian'])
                ->whereBetween('tanggal', [$startDate, $endDate]);

            $data = (clone $baseQuery)
                ->selectRaw('DATE(tanggal) as tanggal')
                ->selectRaw("{$pemasukanSql} as pemasukan")
                ->selectRaw("{$pengeluaranSql} as pengeluaran")
                ->selectRaw("{$piutangSql} as piutang")
                ->selectRaw("{$hutangSql} as hutang")
                ->selectRaw("({$pemasukanSql} - {$pengeluaranSql}) as laba_rugi")
                ->groupBy(DB::raw('DATE(tanggal)'))
                ->orderBy(DB::raw('DATE(tanggal)'), 'desc')
                ->paginate($paginate)
                ->withQueryString();

            $summary = (clone $baseQuery)
                ->selectRaw("{$pemasukanSql} as pemasukan")
                ->selectRaw("{$pengeluaranSql} as pengeluaran")
                ->selectRaw("{$piutangSql} as piutang")
                ->selectRaw("{$hutangSql} as hutang")
                ->selectRaw("({$pemasukanSql} - {$pengeluaranSql}) as laba_rugi")
                ->first();

            return view('reports.laba-rugi', compact('data', 'summary', 'month'));
        } catch (Exception $e) {
            report($e);
            return redirect()->back()->withErrors(['Gagal mengambil data laba rugi']);
        }
    }

    public function getLabaRugiDetail(Request $request, string $tanggal)
    {
        try {
            $parsedDate = Carbon::createFromFormat('Y-m-d', $tanggal);
            if (! $parsedDate || $parsedDate->format('Y-m-d') !== $tanggal) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Format tanggal tidak valid.',
                ], 422);
            }
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Format tanggal tidak valid.',
            ], 422);
        }

        $user = $request->user();
        $canViewKasir = $user?->hasPermission('kasir.view') ?? false;
        $canViewPembelian = $user?->hasPermission('pembelian.view') ?? false;

        $transactions = DB::table('transaksi')
            ->where('status', 'aktif')
            ->whereIn('jenis_transaksi', ['penjualan', 'pembelian'])
            ->whereDate('tanggal', $tanggal)
            ->orderByDesc('id')
            ->select([
                'id',
                'kode_transaksi',
                'tanggal',
                'jenis_transaksi',
                'total_bayar',
                'customer_bayar',
            ])
            ->get();

        $summary = [
            'hutang' => 0,
            'piutang' => 0,
            'pemasukan' => 0,
            'pengeluaran' => 0,
            'laba_rugi' => 0,
        ];

        $items = $transactions->map(function ($row) use (&$summary, $canViewKasir, $canViewPembelian): array {
            $total = (int) ($row->total_bayar ?? 0);
            $bayar = (int) ($row->customer_bayar ?? 0);
            $isPenjualan = $row->jenis_transaksi === 'penjualan';

            $arus = $isPenjualan ? 'pemasukan' : 'pengeluaran';
            if ($isPenjualan) {
                $summary['pemasukan'] += $total;
            } else {
                $summary['pengeluaran'] += $total;
            }

            if ($isPenjualan && $total > $bayar) {
                $status = 'piutang';
                $selisih = $total - $bayar;
                $summary['piutang'] += $selisih;
            } elseif ($isPenjualan && $bayar > $total) {
                $status = 'utang';
                $selisih = $bayar - $total;
                $summary['hutang'] += $selisih;
            } elseif (! $isPenjualan && $total > $bayar) {
                $status = 'utang';
                $selisih = $total - $bayar;
                $summary['hutang'] += $selisih;
            } elseif (! $isPenjualan && $bayar > $total) {
                $status = 'piutang';
                $selisih = $bayar - $total;
                $summary['piutang'] += $selisih;
            } else {
                $status = 'lunas';
                $selisih = 0;
            }

            $detailUrl = null;
            if ($isPenjualan && $canViewKasir) {
                $detailUrl = route('kasir.list', ['table_search' => $row->kode_transaksi], false);
            } elseif (! $isPenjualan && $canViewPembelian) {
                $detailUrl = route('pembelian.list', ['table_search' => $row->kode_transaksi], false);
            }

            return [
                'kode_transaksi' => $row->kode_transaksi,
                'tanggal' => Carbon::parse($row->tanggal)->format('d-m-Y'),
                'jenis_transaksi' => $row->jenis_transaksi,
                'status' => $status,
                'nominal_selisih' => $selisih,
                'arus' => $arus,
                'total' => $total,
                'customer_bayar' => $bayar,
                'detail_url' => $detailUrl,
            ];
        })->values();

        $summary['laba_rugi'] = $summary['pemasukan'] - $summary['pengeluaran'];

        return response()->json([
            'status' => 'success',
            'tanggal' => $parsedDate->format('d-m-Y'),
            'summary' => $summary,
            'data' => $items,
        ]);
    }
}
