<?php

namespace App\Http\Controllers;

use App\Services\ReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportPdfController extends Controller
{
    public function download(Request $request, ReportPdfService $reportPdf)
    {
        $filters = $request->validate([
            'jenis' => ['required', Rule::in(['kasir', 'pembelian', 'pemakaian', 'produksi', 'laba-rugi', 'stok'])],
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
