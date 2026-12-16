<?php

namespace App\Services;

use App\Models\Transaksi;
use Carbon\Carbon;

class ThermalReceiptService
{
    private const ESC = "\x1B";
    private const GS = "\x1D";

    /**
     * Build both raw ESC/POS bytes (base64) and a plain-text preview for a transaction.
     *
     * @return array{paper_width: int, columns: int, payload_base64: string, preview_text: string}
     */
    public function build(Transaksi $transaksi, ?int $paperWidth = null): array
    {
        $paperWidth = $paperWidth ?? (int) config('thermal_print.paper_width', 58);
        $columns = $paperWidth >= 80 ? 48 : 32;

        $storeName = $this->sanitize((string) config('thermal_print.store_name', 'KASIR NIRWANA'));
        $storeSubtitle = $this->sanitize((string) config('thermal_print.store_subtitle', 'NOTA PENJUALAN'));
        $footerText = $this->sanitize((string) config('thermal_print.footer_text', 'Terima kasih telah berbelanja di Nirwana.'));
        $feedLines = max(1, min(10, (int) config('thermal_print.feed_lines', 4)));
        $autoCut = (bool) config('thermal_print.auto_cut', true);

        $escpos = self::ESC . '@'; // Initialize printer
        $previewLines = [];

        $divider = str_repeat('-', $columns);
        $doubleDivider = str_repeat('=', $columns);

        // Header (centered + bold)
        $escpos .= self::ESC . "a\x01"; // Center
        $escpos .= self::ESC . "E\x01"; // Bold ON
        $escpos .= self::GS . "!\x11";  // Double height + width if short enough, else normal bold
        if (strlen($storeName) > intdiv($columns, 2)) {
            $escpos = substr($escpos, 0, -3) . self::GS . "!\x01"; // Double height only
        }
        $escpos .= $storeName . "\n";
        $escpos .= self::GS . "!\x00";  // Normal size
        if ($storeSubtitle !== '') {
            $escpos .= $storeSubtitle . "\n";
        }
        $escpos .= self::ESC . "E\x00"; // Bold OFF
        $escpos .= self::ESC . "a\x00"; // Left align

        $previewLines[] = $this->centerText($storeName, $columns);
        if ($storeSubtitle !== '') {
            $previewLines[] = $this->centerText($storeSubtitle, $columns);
        }

        $appendLine = function (string $line) use (&$escpos, &$previewLines): void {
            $escpos .= $line . "\n";
            $previewLines[] = $line;
        };

        $appendBoldLine = function (string $line) use (&$escpos, &$previewLines): void {
            $escpos .= self::ESC . "E\x01" . $line . "\n" . self::ESC . "E\x00";
            $previewLines[] = $line;
        };

        $appendLine($doubleDivider);

        // Metadata
        $tanggal = $transaksi->tanggal
            ? Carbon::parse($transaksi->tanggal)->format('d-m-Y')
            : now()->format('d-m-Y');
        $customer = $this->sanitize((string) ($transaksi->customerData?->name ?? $transaksi->customer ?? '-'));
        $metode = $this->sanitize(strtoupper((string) ($transaksi->metode_pembayaran ?? '-')));

        $appendLine($this->keyValue('Nota', $this->sanitize((string) $transaksi->kode_transaksi), $columns));
        $appendLine($this->keyValue('Tgl', $tanggal, $columns));
        $appendLine($this->keyValue('Cust', $customer, $columns));
        $appendLine($this->keyValue('Bayar', $metode, $columns));
        $appendLine($divider);

        // Items
        foreach ($transaksi->transaksiDetail as $item) {
            $nama = $this->sanitize((string) $item->nama_barang);
            foreach ($this->wrapText($nama, $columns) as $nameLine) {
                $appendLine($nameLine);
            }

            $qtyText = format_jumlah($item->jumlah) . ' ' . $this->sanitize((string) $item->satuan);
            $hargaText = $this->formatRp($item->harga_satuan);
            $subtotalText = $this->formatRp($item->subtotal);

            $leftPart = ' ' . $qtyText . ' x ' . $hargaText;
            $appendLine($this->twoColumns($leftPart, $subtotalText, $columns));
        }

        $appendLine($divider);

        // Totals
        $total = (float) $transaksi->total_bayar;
        $dibayar = (float) $transaksi->customer_bayar;
        $sisa = max(0, $total - $dibayar);
        $kembalian = max(0, $dibayar - $total);
        $status = $this->sanitize(strtoupper(str_replace('_', ' ', (string) $transaksi->status_pembayaran)));

        $appendBoldLine($this->twoColumns('TOTAL', $this->formatRp($total), $columns));
        $appendLine($this->twoColumns('Dibayar', $this->formatRp($dibayar), $columns));
        if ($kembalian > 0) {
            $appendLine($this->twoColumns('Kembali', $this->formatRp($kembalian), $columns));
        } elseif ($sisa > 0) {
            $appendLine($this->twoColumns('Sisa', $this->formatRp($sisa), $columns));
        }
        $appendLine($this->twoColumns('Status', $status, $columns));

        $appendLine($doubleDivider);

        // Footer
        if ($footerText !== '') {
            $escpos .= self::ESC . "a\x01"; // Center
            foreach ($this->wrapText($footerText, $columns) as $footerLine) {
                $escpos .= $footerLine . "\n";
                $previewLines[] = $this->centerText($footerLine, $columns);
            }
            $escpos .= self::ESC . "a\x00";
        }

        // Feed & optional partial cut (harmless on printers without auto-cutter)
        $escpos .= str_repeat("\n", $feedLines);
        if ($autoCut) {
            $escpos .= self::GS . "V\x42\x00";
        }

        return [
            'paper_width' => $paperWidth >= 80 ? 80 : 58,
            'columns' => $columns,
            'payload_base64' => base64_encode($escpos),
            'preview_text' => implode("\n", $previewLines),
        ];
    }

    private function sanitize(string $value): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $clean = $converted !== false ? $converted : $value;
        $clean = preg_replace('/[^\x20-\x7E]/', '', $clean) ?? '';

        return trim($clean);
    }

    private function formatRp(mixed $amount): string
    {
        return 'Rp' . number_format((float) $amount, 0, ',', '.');
    }

    private function keyValue(string $label, string $value, int $columns): string
    {
        $prefix = $label . ': ';
        $maxVal = max(1, $columns - strlen($prefix));
        if (strlen($value) > $maxVal) {
            $value = substr($value, 0, $maxVal);
        }

        return $prefix . $value;
    }

    private function twoColumns(string $left, string $right, int $columns): string
    {
        $rightLen = strlen($right);
        $maxLeft = max(1, $columns - $rightLen - 1);
        if (strlen($left) > $maxLeft) {
            $left = substr($left, 0, $maxLeft);
        }
        $spaces = max(1, $columns - strlen($left) - $rightLen);

        return $left . str_repeat(' ', $spaces) . $right;
    }

    private function centerText(string $text, int $columns): string
    {
        $len = strlen($text);
        if ($len >= $columns) {
            return substr($text, 0, $columns);
        }
        $pad = intdiv($columns - $len, 2);

        return str_repeat(' ', $pad) . $text;
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, int $columns): array
    {
        if ($text === '') {
            return [''];
        }

        return explode("\n", wordwrap($text, $columns, "\n", true));
    }
}
