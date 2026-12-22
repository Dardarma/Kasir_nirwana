<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\Customer;
use App\Models\sub_barang;
use App\Models\Transaksi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ReportPdfService
{
    /** @return array{content: string, filename: string} */
    public function generate(array $filters): array
    {
        $jenis = $filters['jenis'];
        $format = $filters['format'] ?? 'laporan';
        if ($jenis === 'kasir' && $format === 'invoice') {
            return $this->generateCustomerInvoice($filters);
        }
        $bulan = (int) ($filters['bulan'] ?? now()->month);
        $tahun = (int) ($filters['tahun'] ?? now()->year);
        $judul = $jenis === 'kasir' ? 'PENJUALAN' : strtoupper(str_replace('-', ' ', $jenis));
        $dariModal = ($filters['sumber'] ?? null) === 'transaksi' && in_array($jenis, ['kasir', 'pembelian', 'pemakaian', 'produksi'], true);
        $periode = $jenis === 'stok' ? 'Stok saat ini' : ($dariModal
            ? 'Tanggal: ' . $this->formatTanggal($filters['tanggal_dari'] ?? null, 'Awal') . ' s/d ' . $this->formatTanggal($filters['tanggal_sampai'] ?? null, 'Akhir')
            : sprintf('Periode %02d/%04d', $bulan, $tahun));
        $lines = [];

        if ($jenis === 'stok') {
            $kategori = $filters['kategori'] ?? 'semua';
            $periode .= ' | Kategori: ' . ucfirst($kategori);
            $barang = Barang::query()->where('status', 'aktif')
                ->whereNotIn('sub_kategori', ['penolong/alat', Barang::NON_STOK])
                ->when($kategori !== 'semua', fn ($q) => $q->where('kategori', $kategori))
                ->orderBy('nama_barang')->get();
            $lines[] = sprintf('%-4s %-42s %-12s %16s', 'No', 'Barang', 'Kategori', 'Stok');
            foreach ($barang as $index => $item) {
                $lines[] = sprintf('%-4d %-42s %-12s %16s', $index + 1, mb_strimwidth($item->nama_barang, 0, 42), $item->kategori, format_jumlah(get_stok_by_id($item->id)) . ' ' . $item->satuan);
            }
        } elseif ($jenis === 'laba-rugi') {
            $rows = DB::table('transaksi')->selectRaw('DATE(tanggal) as hari')
                ->selectRaw('SUM(CASE WHEN jenis_transaksi = "penjualan" THEN total_bayar ELSE 0 END) as pemasukan')
                ->selectRaw('SUM(CASE WHEN jenis_transaksi = "pembelian" THEN total_bayar ELSE 0 END) as pengeluaran')
                ->where('status', 'aktif')->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan)
                ->groupByRaw('DATE(tanggal)')->orderBy('hari')->get();
            $lines[] = sprintf('%-14s %20s %20s %20s', 'Tanggal', 'Pemasukan', 'Pengeluaran', 'Laba/Rugi');
            foreach ($rows as $row) {
                $lines[] = sprintf('%-14s %20s %20s %20s', $this->formatTanggal($row->hari), format_rupiah($row->pemasukan), format_rupiah($row->pengeluaran), format_rupiah($row->pemasukan - $row->pengeluaran));
            }
            $lines[] = str_repeat('-', 82);
            $lines[] = sprintf('%-14s %20s %20s %20s', 'TOTAL', format_rupiah($rows->sum('pemasukan')), format_rupiah($rows->sum('pengeluaran')), format_rupiah($rows->sum('pemasukan') - $rows->sum('pengeluaran')));
        } else {
            $tipe = ['kasir' => 'penjualan', 'pembelian' => 'pembelian', 'pemakaian' => 'pemakaian', 'produksi' => 'produksi'][$jenis];
            $barangId = $dariModal && $jenis !== 'kasir' ? ($filters['barang_id'] ?? null) : null;
            $subBarangId = $dariModal && $jenis === 'kasir' ? ($filters['sub_barang_id'] ?? null) : null;
            $customerId = $dariModal && $jenis === 'kasir' ? ($filters['customer_id'] ?? null) : null;
            if ($barangId) {
                $periode .= ' | Barang: ' . Barang::findOrFail($barangId)->nama_barang;
            }
            if ($subBarangId) {
                $periode .= ' | Barang: ' . sub_barang::findOrFail($subBarangId)->sub_nama;
            }
            if ($customerId) {
                $periode .= ' | Pelanggan: ' . Customer::findOrFail($customerId)->name;
            }
            $rows = Transaksi::query()->with(['transaksiDetail', 'customerData'])->where('jenis_transaksi', $tipe)->where('status', 'aktif')
                ->when($dariModal, function ($query) use ($filters, $barangId, $subBarangId, $customerId) {
                    $query->when($filters['tanggal_dari'] ?? null, fn ($q, $date) => $q->whereDate('tanggal', '>=', $date))
                        ->when($filters['tanggal_sampai'] ?? null, fn ($q, $date) => $q->whereDate('tanggal', '<=', $date))
                        ->when($barangId, fn ($q) => $q->whereHas('transaksiDetail', fn ($detail) => $detail->where('barang_id', $barangId)))
                        ->when($subBarangId, fn ($q) => $q->whereHas('transaksiDetail', fn ($detail) => $detail->where('sub_barang_id', $subBarangId)))
                        ->when($customerId, fn ($q) => $q->where('customer_id', $customerId));
                }, fn ($query) => $query->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan))
                ->orderBy('tanggal')->orderBy('id')->get();
            $monetary = in_array($jenis, ['kasir', 'pembelian'], true);
            $lines[] = match ($jenis) {
                'kasir' => sprintf('%-4s %-28s %-20s %-12s %15s %-12s', 'No', 'Kode Transaksi', 'Pelanggan', 'Tanggal', 'Total', 'Status'),
                'pembelian' => sprintf('%-4s %-30s %-14s %18s %-12s', 'No', 'Kode Transaksi', 'Tanggal', 'Total', 'Status'),
                default => sprintf('%-4s %-35s %-14s', 'No', 'Kode Transaksi', 'Tanggal'),
            };
            if ($rows->isEmpty()) {
                $lines[] = 'Tidak ada transaksi sesuai filter.';
            }
            foreach ($rows as $index => $row) {
                $lines[] = match ($jenis) {
                    'kasir' => sprintf('%-4d %-28s %-20s %-12s %15s %-12s', $index + 1, mb_strimwidth($row->kode_transaksi, 0, 28), mb_strimwidth($row->customerData?->name ?? $row->customer ?? '-', 0, 20), Carbon::parse($row->tanggal)->format('d/m/Y'), format_rupiah($row->total_bayar), $row->status_pembayaran),
                    'pembelian' => sprintf('%-4d %-30s %-14s %18s %-12s', $index + 1, mb_strimwidth($row->kode_transaksi, 0, 30), $this->formatTanggal($row->tanggal), format_rupiah($row->total_bayar), $row->status_pembayaran),
                    default => sprintf('%-4d %-35s %-14s', $index + 1, mb_strimwidth($row->kode_transaksi, 0, 35), $this->formatTanggal($row->tanggal)),
                };
                foreach ($row->transaksiDetail as $detail) {
                    $lines[] = '     - ' . mb_strimwidth($detail->nama_barang ?? '-', 0, 42) . ' (' . format_jumlah($detail->jumlah) . ' ' . $detail->satuan . ') | ' . format_rupiah($detail->subtotal);
                }
                $lines[] = '     = TOTAL|' . format_rupiah($row->total_bayar) . '|' . $row->status_pembayaran;
            }
            $lines[] = str_repeat('-', 90);
            $lines[] = $monetary
                ? sprintf('%-67s %17s', 'TOTAL TRANSAKSI', format_rupiah($rows->sum('total_bayar')))
                : 'TOTAL TRANSAKSI: ' . $rows->count();
        }

        if (count($lines) === 1) {
            $lines[] = 'Tidak ada data pada filter ini.';
        }

        $pdf = $this->makePdf($judul, $periode, $lines);
        $namaFile = $dariModal ? "laporan-{$jenis}-transaksi.pdf" : "laporan-{$jenis}-{$tahun}-{$bulan}.pdf";
        return ['content' => $pdf, 'filename' => $namaFile];
    }

    private function makePdf(string $title, string $period, array $lines): string
    {
        $pageWidth = 595;
        $pageHeight = 842;
        // Keep each sale record with all of its item rows and transaction total.
        $chunks = $title === 'PENJUALAN'
            ? $this->chunkSalesLines($lines)
            : array_chunk($lines, 62);
        $pages = [];
        foreach ($chunks as $pageIndex => $chunk) {
            if ($pageIndex > 0) {
                array_unshift($chunk, $lines[0]);
            }
            $content = '';
            $write = function (int $x, int $y, string $value, int $size = 9, string $font = 'F1') use (&$content): void {
                $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
                $value = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
                $content .= "BT /{$font} {$size} Tf 1 0 0 1 {$x} {$y} Tm ({$value}) Tj ET\n";
            };
            // Header mengikuti nota contoh: logo dan identitas di kiri, judul/periode di kanan.
            $content .= "q 64 0 0 54 22 770 cm /Logo Do Q\n";
            $write(94, 809, 'UKM Nirwana', 13, 'F2');
            $write(94, 795, 'Jl. A. Yani Gg. Serayu 2 No.02 RT02,', 7);
            $write(94, 785, 'RW.04, Winong, Kecamatan Pati Kota,', 7);
            $write(94, 775, 'Pati Regency, Central Java 59112', 7);
            $write(330, 811, 'LAPORAN ' . $title, 12, 'F2');
            $write(330, 796, explode(' | ', $period, 2)[0], 7);
            $write(330, 784, 'Dicetak: ' . now()->locale('id')->translatedFormat('d F Y H:i'), 7);
            $content .= "0.6 w 12 755 m 583 755 l S\n";
            $rowY = 729;
            $saleRow = null;
            $saleStripe = 0;
            foreach ($chunk as $index => $line) {
                if ($title === 'PENJUALAN') {
                    if ($index === 0) {
                        $content .= "0.90 g 20 " . ($rowY - 5) . " 555 19 re f 0 g\n";
                        foreach ([[26, 'No'], [49, 'Kode Transaksi'], [145, 'Pelanggan'], [220, 'Item'], [365, 'Harga'], [445, 'Tanggal'], [520, 'Status']] as [$x, $label]) {
                            $write($x, $rowY, $label, 6, 'F2');
                        }
                        $rowY -= 22;
                        continue;
                    }
                    if (str_starts_with($line, '     - ')) {
                        [$itemName, $itemPrice] = array_pad(explode(' | ', trim($line), 2), 2, '');
                        if ($saleStripe++ % 2 === 1) $content .= "0.96 g 20 " . ($rowY - 5) . " 555 19 re f 0 g\n";
                        $write(26, $rowY, $saleRow['no'], 6);
                        $write(49, $rowY, $saleRow['code'], 6);
                        $write(145, $rowY, mb_strimwidth($saleRow['customer'], 0, 18), 6);
                        $write(220, $rowY, mb_strimwidth($itemName, 0, 37), 6);
                        $write(365, $rowY, $itemPrice, 6);
                        $write(445, $rowY, $saleRow['date'], 6);
                        $rowY -= 19;
                        continue;
                    }
                    if (str_starts_with($line, '     = TOTAL|')) {
                        [, $transactionTotal, $transactionStatus] = array_pad(explode('|', trim($line), 3), 3, '');
                        $content .= "0.96 g 20 " . ($rowY - 5) . " 555 19 re f 0 g\n";
                        $write(49, $rowY, 'TOTAL', 6, 'F2');
                        $write(365, $rowY, $transactionTotal, 6, 'F2');
                        $write(520, $rowY, ucfirst(str_replace('_', ' ', $transactionStatus)), 6, 'F2');
                        $rowY -= 21;
                        $saleRow = null;
                        continue;
                    }
                    if (str_starts_with($line, 'TOTAL TRANSAKSI')) {
                        $content .= "0.96 g 20 " . ($rowY - 5) . " 555 19 re f 0 g\n";
                        $write(26, $rowY, 'TOTAL TRANSAKSI', 6, 'F2');
                        $write(365, $rowY, trim(substr($line, 67)), 6, 'F2');
                        $rowY -= 22;
                        continue;
                    }
                    if (trim($line) === '' || strspn(trim($line), '-') === strlen(trim($line))) continue;
                    $saleRow = [
                        'no' => trim(substr($line, 0, 4)),
                        'code' => trim(substr($line, 5, 28)),
                        'customer' => trim(substr($line, 34, 20)),
                        'date' => trim(substr($line, 55, 12)),
                        'status' => trim(substr($line, 84, 12)),
                    ];
                    continue;
                }
                $y = 729 - $index * 11;
                if ($index === 0) {
                    $content .= "0.90 g 20 " . ($y - 4) . " 555 17 re f 0 g\n";
                    $write(26, $y, mb_strimwidth($line, 0, 96), 6, 'F2');
                } else {
                    if ($index % 2 === 0) $content .= "0.96 g 20 " . ($y - 4) . " 555 17 re f 0 g\n";
                    $write(26, $y, mb_strimwidth($line, 0, 96), 6);
                }
            }
            $write(530, 18, 'Hal. ' . ($pageIndex + 1), 7);
            $pages[] = $content;
        }

        // Decode the PNG with PHP zlib so PDF generation does not require GD.
        [$width, $height, $compressedLogo] = $this->loadLogoPixels();
        $logoObject = '<< /Type /XObject /Subtype /Image /Width ' . $width . ' /Height ' . $height
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($compressedLogo)
            . ">>\nstream\n" . $compressedLogo . "\nendstream";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        if ($logoObject !== '') $objects[] = $logoObject;
        $logoRef = ' /XObject << /Logo 5 0 R >>';
        $kids = [];
        foreach ($pages as $content) {
            $pageId = count($objects) + 1;
            $kids[] = "{$pageId} 0 R";
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageWidth} {$pageHeight}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>{$logoRef} >> /Contents " . ($pageId + 1) . ' 0 R >>';
            $objects[] = '<< /Length ' . strlen($content) . ">>\nstream\n{$content}\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
        }
        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function formatTanggal(?string $tanggal, string $fallback = '-'): string
    {
        return $tanggal ? Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y') : $fallback;
    }

    private function chunkSalesLines(array $lines): array
    {
        if ($lines === []) return [[]];
        $header = array_shift($lines);
        $pages = [[$header]];
        $pageIndex = 0;
        $usedHeight = 22; // Header row height.

        for ($index = 0, $count = count($lines); $index < $count;) {
            $line = $lines[$index];
            if (preg_match('/^\s*\d+\s+\S/', $line)) {
                $group = [$line];
                $groupHeight = 0;
                $index++;
                while ($index < $count && (str_starts_with($lines[$index], '     - ') || str_starts_with($lines[$index], '     = TOTAL|'))) {
                    $group[] = $lines[$index];
                    $groupHeight += str_starts_with($lines[$index], '     - ') ? 19 : 21;
                    $index++;
                }

                if ($usedHeight + $groupHeight > 650 && count($pages[$pageIndex]) > 1) {
                    $pages[] = [];
                    $pageIndex++;
                    $usedHeight = 22;
                }
                $pages[$pageIndex] = array_merge($pages[$pageIndex], $group);
                $usedHeight += $groupHeight;
                continue;
            }

            if (str_starts_with($line, 'TOTAL TRANSAKSI')) {
                if ($usedHeight + 22 > 650 && count($pages[$pageIndex]) > 1) {
                    $pages[] = [];
                    $pageIndex++;
                    $usedHeight = 22;
                }
                $pages[$pageIndex][] = $line;
                $usedHeight += 22;
            } elseif (trim($line) !== '' && strspn(trim($line), '-') !== strlen(trim($line))) {
                $pages[$pageIndex][] = $line;
            }
            $index++;
        }

        return $pages;
    }

    private function generateCustomerInvoice(array $filters): array
    {
        $customer = Customer::findOrFail($filters['customer_id']);
        $transactions = Transaksi::with('transaksiDetail')
            ->where('jenis_transaksi', 'penjualan')->where('status', 'aktif')
            ->where('customer_id', $customer->id)
            ->when($filters['transaction_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['tanggal_dari'] ?? null, fn ($q, $date) => $q->whereDate('tanggal', '>=', $date))
            ->when($filters['tanggal_sampai'] ?? null, fn ($q, $date) => $q->whereDate('tanggal', '<=', $date))
            ->orderBy('tanggal')->orderBy('id')->get();
        $pages = [];
        foreach ($transactions as $transaction) {
            $chunks = $transaction->transaksiDetail->chunk(18)->values();
            if ($chunks->isEmpty()) $chunks = collect([collect()]);
            foreach ($chunks as $index => $items) {
                $pages[] = $this->renderInvoicePage($transaction, $customer, [], $items, $index + 1, $chunks->count());
            }
        }
        if ($pages === []) {
            $pages[] = $this->renderInvoicePage(null, $customer, $filters);
        }
        $pdf = $this->assemblePdf($pages, 595, 842);
        return ['content' => $pdf, 'filename' => 'invoice-penjualan-' . $customer->id . '.pdf'];
    }

    private function renderInvoicePage(?Transaksi $transaction, Customer $customer, array $filters = [], ?Collection $items = null, int $pageNumber = 1, int $pageCount = 1): string
    {
        $content = '';
        $text = function (int $x, int $y, string $value, int $size = 9, string $font = 'F1') use (&$content): void {
            $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
            $value = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
            $content .= "BT /{$font} {$size} Tf 1 0 0 1 {$x} {$y} Tm ({$value}) Tj ET\n";
        };
        $content .= "q 72 0 0 54 24 768 cm /Logo Do Q\n";
        $text(106, 809, 'UKM Nirwana', 13, 'F2');
        $text(106, 795, 'Jl. A. Yani Gg. Serayu 2 No.02 RT02,', 7);
        $text(106, 785, 'RW.04, Winong, Kecamatan Pati Kota,', 7);
        $text(106, 775, 'Pati Regency, Central Java 59112', 7);
        $text(370, 811, 'NOTA PENJUALAN', 13, 'F2');
        $text(370, 795, $transaction?->kode_transaksi ?? 'Tidak ada transaksi', 8);
        $period = $transaction
            ? Carbon::parse($transaction->tanggal)->format('d/m/Y')
            : (($filters['tanggal_dari'] ?? 'Awal') . ' s/d ' . ($filters['tanggal_sampai'] ?? 'Akhir'));
        $text(370, 783, 'Periode: ' . $period, 7);
        $text(370, 769, mb_strimwidth($customer->name, 0, 35), 10);
        $content .= "0.6 w 20 755 m 575 755 l S\n";
        $content .= "0.90 g 20 712 555 26 re f 0 g\n";
        $content .= "0.75 w 0 G 20 712 555 26 re S\n";
        $content .= "225 712 m 225 738 l 330 712 m 330 738 l 458 712 m 458 738 l S\n";
        $text(28, 722, 'Barang/Jasa', 8, 'F2');
        $text(235, 722, 'Jumlah', 8, 'F2');
        $text(340, 722, 'Harga Satuan', 8, 'F2');
        $text(468, 722, 'Sub Total', 8, 'F2');
        $rowTop = 712;
        foreach (($items ?? $transaction?->transaksiDetail ?? collect())->values() as $index => $item) {
            $rowBottom = $rowTop - 24;
            if ($index % 2 === 1) {
                $content .= "0.97 g 20 {$rowBottom} 555 24 re f 0 g\n";
            }
            $content .= "0.75 w 0 G 20 {$rowBottom} 555 24 re S\n";
            $content .= "225 {$rowBottom} m 225 {$rowTop} l 330 {$rowBottom} m 330 {$rowTop} l 458 {$rowBottom} m 458 {$rowTop} l S\n";
            $y = $rowBottom + 8;
            $text(28, $y, mb_strimwidth($item->nama_barang, 0, 34));
            $text(235, $y, format_jumlah($item->jumlah) . ' ' . $item->satuan);
            $text(340, $y, format_rupiah($item->harga_satuan));
            $text(468, $y, format_rupiah($item->subtotal));
            $rowTop = $rowBottom;
        }
        $text(28, 28, 'Halaman ' . $pageNumber . '/' . $pageCount, 7);
        if ($pageNumber < $pageCount) {
            $text(28, $rowTop - 18, 'Bersambung ke halaman berikutnya', 8);
            return $content;
        }
        $totalBottom = $rowTop - 26;
        $content .= "0.94 g 20 {$totalBottom} 555 26 re f 0 g\n";
        $content .= "0.75 w 0 G 20 {$totalBottom} 555 26 re S\n";
        $content .= "458 {$totalBottom} m 458 {$rowTop} l S\n";
        $total = (float) ($transaction?->total_bayar ?? 0);
        $paid = (float) ($transaction?->customer_bayar ?? 0);
        $text(28, $totalBottom + 9, 'Total', 10, 'F2');
        $text(468, $totalBottom + 9, format_rupiah($total), 10, 'F2');
        $metodePembayaran = ucfirst($transaction?->metode_pembayaran ?? '-');
        $statusPembayaran = $paid >= $total && $transaction ? 'Lunas' : 'Tertunda';
        $text(28, $totalBottom - 22, 'Pembayaran: ' . $metodePembayaran . ' (' . $statusPembayaran . ')', 9);
        $text(60, 140, 'Tanda Terima,', 8);
        $content .= "0.6 w 60 100 m 195 100 l S\n";
        $text(60, 88, mb_strimwidth($customer->name, 0, 28), 8);
        $text(420, 140, 'Tertanda,', 8);
        $text(420, 95, Auth::user()?->name ?? 'Kasir', 9);
        $text(420, 82, 'dicetak pada ' . now()->locale('id')->translatedFormat('d/m/Y'), 7);
        return $content;
    }

    private function assemblePdf(array $contents, int $pageWidth = 595, int $pageHeight = 842): string
    {
        [$w, $h, $image] = $this->loadLogoPixels();
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Type /XObject /Subtype /Image /Width ' . $w . ' /Height ' . $h . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($image) . ">>\nstream\n" . $image . "\nendstream",
        ];
        $kids = [];
        foreach ($contents as $content) {
            $pageId = count($objects) + 1;
            $kids[] = "{$pageId} 0 R";
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageWidth} {$pageHeight}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << /Logo 5 0 R >> >> /Contents " . ($pageId + 1) . ' 0 R >>';
            $objects[] = '<< /Length ' . strlen($content) . ">>\nstream\n{$content}\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [0];
        foreach ($objects as $index => $object) { $offsets[] = strlen($pdf); $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n"; }
        $xref = strlen($pdf); $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    /** @return array{int, int, string} */
    private function loadLogoPixels(): array
    {
        $png = @file_get_contents(public_path('dist/img/nirwana.png'));
        if ($png === false || substr($png, 0, 8) !== "\x89PNG\r\n\x1A\n") {
            $rgb = "\xFF\xFF\xFF";
            return [1, 1, gzcompress($rgb)];
        }

        $offset = 8; $width = 0; $height = 0; $bitDepth = 0; $colorType = 0; $idat = '';
        while ($offset + 8 <= strlen($png)) {
            $length = unpack('N', substr($png, $offset, 4))[1];
            $type = substr($png, $offset + 4, 4);
            $data = substr($png, $offset + 8, $length);
            $offset += 12 + $length;
            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cbit/Ccolor/Ccompression/Cfilter/Cinterlace', $data);
                $width = $header['width']; $height = $header['height'];
                $bitDepth = $header['bit']; $colorType = $header['color'];
                if ($header['interlace'] !== 0) break;
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        // The supplied Nirwana logo is an 8-bit, non-interlaced RGBA PNG.
        if ($width < 1 || $height < 1 || $bitDepth !== 8 || $colorType !== 6 || !function_exists('gzuncompress')) {
            return [1, 1, gzcompress("\xFF\xFF\xFF")];
        }
        $raw = @gzuncompress($idat);
        if ($raw === false) return [1, 1, gzcompress("\xFF\xFF\xFF")];

        $bytesPerPixel = 4; $rowBytes = $width * $bytesPerPixel; $position = 0; $previous = array_fill(0, $rowBytes, 0); $rgb = '';
        for ($row = 0; $row < $height; $row++) {
            $filter = ord($raw[$position++]); $current = [];
            for ($i = 0; $i < $rowBytes; $i++) {
                $filtered = ord($raw[$position++]);
                $left = $i >= $bytesPerPixel ? $current[$i - $bytesPerPixel] : 0;
                $above = $previous[$i];
                $upperLeft = $i >= $bytesPerPixel ? $previous[$i - $bytesPerPixel] : 0;
                $predictor = match ($filter) {
                    1 => $left,
                    2 => $above,
                    3 => intdiv($left + $above, 2),
                    4 => $this->paethPredictor($left, $above, $upperLeft),
                    default => 0,
                };
                $current[$i] = ($filtered + $predictor) & 0xFF;
            }
            for ($i = 0; $i < $rowBytes; $i += 4) {
                $alpha = $current[$i + 3] / 255;
                $rgb .= chr((int) round($current[$i] * $alpha + 255 * (1 - $alpha)))
                    . chr((int) round($current[$i + 1] * $alpha + 255 * (1 - $alpha)))
                    . chr((int) round($current[$i + 2] * $alpha + 255 * (1 - $alpha)));
            }
            $previous = $current;
        }
        return [$width, $height, gzcompress($rgb)];
    }

    private function paethPredictor(int $left, int $above, int $upperLeft): int
    {
        $estimate = $left + $above - $upperLeft;
        $leftDistance = abs($estimate - $left);
        $aboveDistance = abs($estimate - $above);
        $upperLeftDistance = abs($estimate - $upperLeft);
        if ($leftDistance <= $aboveDistance && $leftDistance <= $upperLeftDistance) return $left;
        return $aboveDistance <= $upperLeftDistance ? $above : $upperLeft;
    }
}
