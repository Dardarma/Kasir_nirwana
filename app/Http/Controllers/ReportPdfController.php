<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\sub_barang;
use App\Services\ReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportPdfController extends Controller
{
    public function kasirFilterOptions(Request $request)
    {
        $filters = $request->validate([
            'filter' => ['required', Rule::in(['customer', 'sub_barang'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);

        if ($filters['filter'] === 'customer') {
            $query = Customer::query()->whereHas('transaksi', function ($query) {
                $query->where('jenis_transaksi', 'penjualan')->where('status', 'aktif');
            });
            $label = 'name';
        } else {
            if (empty($filters['customer_id'])) {
                return response()->json(['results' => [], 'pagination' => ['more' => false]]);
            }

            $query = sub_barang::query()->whereExists(function ($query) use ($filters) {
                $query->selectRaw('1')->from('transaksi_detail')
                    ->join('transaksi', 'transaksi.id', '=', 'transaksi_detail.transaksi_id')
                    ->whereColumn('transaksi_detail.sub_barang_id', 'sub_barang.id')
                    ->where('transaksi.customer_id', $filters['customer_id'])
                    ->where('transaksi.jenis_transaksi', 'penjualan')
                    ->where('transaksi.status', 'aktif');
            });
            $label = 'sub_nama';
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->where($label, 'like', '%'.$search.'%');
        }

        $options = $query->orderBy($label)->orderBy('id')
            ->simplePaginate(10, ['id', $label]);

        return response()->json([
            'results' => $options->map(fn ($option) => ['id' => $option->id, 'text' => $option->{$label}]),
            'pagination' => ['more' => $options->hasMorePages()],
        ]);
    }

    public function download(Request $request, ReportPdfService $reportPdf)
    {
        $filters = $request->validate([
            'jenis' => ['required', Rule::in(['kasir', 'pembelian', 'pemakaian', 'produksi', 'laba-rugi', 'stok'])],
            'format' => ['nullable', Rule::in(['laporan', 'invoice'])],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'kategori' => ['nullable', Rule::in(['semua', 'jadi', 'produksi'])],
            'sumber' => ['nullable', Rule::in(['transaksi'])],
            'tanggal_dari' => ['nullable', 'date'],
            'tanggal_sampai' => ['nullable', 'date', 'after_or_equal:tanggal_dari'],
            'barang_id' => ['nullable', 'integer', 'exists:barang,id'],
            'sub_barang_id' => ['nullable', 'integer', 'exists:sub_barang,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        if ($filters['jenis'] === 'kasir' && ($filters['format'] ?? 'laporan') === 'invoice') {
            $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id']]);
        }

        $jenis = $filters['jenis'];
        $permission = match ($jenis) {
            'kasir' => 'kasir.view',
            'pembelian' => 'pembelian.view',
            'pemakaian' => 'pemakaian.view',
            'produksi' => 'produksi.view',
            'laba-rugi' => 'laba-rugi.view',
            'stok' => 'stock.view',
        };
        abort_unless($request->user()->hasPermission($permission), 403);

        $document = $reportPdf->generate($filters);

        return response()->streamDownload(
            fn () => print($document['content']),
            $document['filename'],
            ['Content-Type' => 'application/pdf'],
        );
    }
}
