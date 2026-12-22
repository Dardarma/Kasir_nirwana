<?php

namespace App\Services;

use App\Models\Transaksi;
use Carbon\Carbon;

class ThermalReceiptService
{
    private const ESC = "\x1B";
    private const GS = "\x1D";

    /** @var array<string, string> */
    private static array $logoRasterCache = [];

    /**
     * Build both raw ESC/POS bytes (base64) and a plain-text preview for a transaction.
     *
     * @return array{paper_width: int, columns: int, payload_base64: string, preview_text: string}
     */
    public function build(Transaksi $transaksi, ?int $paperWidth = null): array
    {
        $paperWidth = $paperWidth ?? (int) config('thermal_print.paper_width', 58);
        $isWide = $paperWidth >= 80;
        $columns = $isWide ? 48 : 32;

        $storeName = $this->sanitize((string) config('thermal_print.store_name', 'KASIR NIRWANA'));
        $storeSubtitle = $this->sanitize((string) config('thermal_print.store_subtitle', 'NOTA PENJUALAN'));
        $storeAddress = $this->sanitize((string) config(
            'thermal_print.store_address',
            'Jl. A. Yani Gg. Serayu 2 No.02 RT02, RW.04, Winong, Kecamatan Pati Kota, Pati Regency, Central Java 59112'
        ));
        $footerText = $this->sanitize((string) config('thermal_print.footer_text', 'Terima kasih telah berbelanja di Nirwana.'));
        $feedLines = max(1, min(15, (int) config('thermal_print.feed_lines', 8)));
        $autoCut = (bool) config('thermal_print.auto_cut', true);
        $printLogo = (bool) config('thermal_print.print_logo', true);

        $escpos = self::ESC . '@'; // Initialize printer
        $previewLines = [];

        $divider = str_repeat('-', $columns);
        $doubleDivider = str_repeat('=', $columns);

        // Header (centered: optional logo + bold store name + subtitle + address)
        $escpos .= self::ESC . "a\x01"; // Center

        if ($printLogo) {
            $logoPath = (string) config('thermal_print.logo_path', 'dist/img/nirwana.png');
            $targetDots = $isWide ? 240 : 192;
            $logoRaster = $this->loadLogoRaster($logoPath, $targetDots);
            if ($logoRaster !== '') {
                $escpos .= $logoRaster . "\n";
            }
        }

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

        $previewLines[] = $this->centerText($storeName, $columns);
        if ($storeSubtitle !== '') {
            $previewLines[] = $this->centerText($storeSubtitle, $columns);
        }

        if ($storeAddress !== '') {
            foreach ($this->wrapText($storeAddress, $columns) as $addressLine) {
                $escpos .= $addressLine . "\n";
                $previewLines[] = $this->centerText($addressLine, $columns);
            }
        }

        $escpos .= self::ESC . "a\x00"; // Left align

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

    /**
     * Convert the store logo PNG into an ESC/POS raster bit image (GS v 0) without requiring GD.
     */
    private function loadLogoRaster(string $relativeOrAbsolutePath, int $targetWidth): string
    {
        $path = str_starts_with($relativeOrAbsolutePath, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $relativeOrAbsolutePath)
            ? $relativeOrAbsolutePath
            : public_path($relativeOrAbsolutePath);

        $cacheKey = $path . '|' . $targetWidth;
        if (array_key_exists($cacheKey, self::$logoRasterCache)) {
            return self::$logoRasterCache[$cacheKey];
        }

        $raster = $this->buildLogoRaster($path, $targetWidth);
        self::$logoRasterCache[$cacheKey] = $raster;

        return $raster;
    }

    private function buildLogoRaster(string $path, int $targetWidth): string
    {
        $png = @file_get_contents($path);
        if ($png === false || substr($png, 0, 8) !== "\x89PNG\r\n\x1A\n" || ! function_exists('gzuncompress')) {
            return '';
        }

        $offset = 8;
        $width = 0;
        $height = 0;
        $bitDepth = 0;
        $colorType = 0;
        $idat = '';

        while ($offset + 8 <= strlen($png)) {
            $length = unpack('N', substr($png, $offset, 4))[1];
            $type = substr($png, $offset + 4, 4);
            $data = substr($png, $offset + 8, $length);
            $offset += 12 + $length;

            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cbit/Ccolor/Ccompression/Cfilter/Cinterlace', $data);
                $width = $header['width'];
                $height = $header['height'];
                $bitDepth = $header['bit'];
                $colorType = $header['color'];
                if ($header['interlace'] !== 0) {
                    return '';
                }
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        // Supports 8-bit non-interlaced RGB (2) or RGBA (6) PNGs.
        if ($width < 1 || $height < 1 || $bitDepth !== 8 || ! in_array($colorType, [2, 6], true)) {
            return '';
        }

        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return '';
        }

        $bytesPerPixel = $colorType === 6 ? 4 : 3;
        $rowBytes = $width * $bytesPerPixel;
        $expectedLength = $height * ($rowBytes + 1);
        if (strlen($raw) < $expectedLength) {
            return '';
        }

        $targetWidth = max(8, ($targetWidth - ($targetWidth % 8)));
        $targetHeight = max(1, (int) round($height * ($targetWidth / $width)));

        // Reconstruct scanlines (PNG filter decode) only keeping rows we sample.
        $previous = array_fill(0, $rowBytes, 0);
        $position = 0;
        $rows = [];
        $neededRows = [];
        for ($ty = 0; $ty < $targetHeight; $ty++) {
            $sy = min($height - 1, (int) floor(($ty * $height) / $targetHeight));
            $neededRows[$sy] = true;
        }

        for ($y = 0; $y < $height; $y++) {
            $filter = ord($raw[$position++]);
            $current = [];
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
            if (isset($neededRows[$y])) {
                $rows[$y] = $current;
            }
            $previous = $current;
        }

        $bytesPerRow = intdiv($targetWidth, 8);
        $rasterRows = [];
        $firstInkRow = null;
        $lastInkRow = null;

        for ($ty = 0; $ty < $targetHeight; $ty++) {
            $sy = min($height - 1, (int) floor(($ty * $height) / $targetHeight));
            $srcRow = $rows[$sy] ?? null;
            if ($srcRow === null) {
                continue;
            }

            $line = '';
            $hasInk = false;
            for ($bx = 0; $bx < $bytesPerRow; $bx++) {
                $byte = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $tx = ($bx * 8) + $bit;
                    $sx = min($width - 1, (int) floor(($tx * $width) / $targetWidth));
                    $idx = $sx * $bytesPerPixel;

                    $r = $srcRow[$idx];
                    $g = $srcRow[$idx + 1];
                    $b = $srcRow[$idx + 2];
                    if ($bytesPerPixel === 4) {
                        $alpha = $srcRow[$idx + 3] / 255;
                        $r = (int) round($r * $alpha + 255 * (1 - $alpha));
                        $g = (int) round($g * $alpha + 255 * (1 - $alpha));
                        $b = (int) round($b * $alpha + 255 * (1 - $alpha));
                    }

                    // Weighted luminance; red fish logo (~76) and black text (0) both print crisp black.
                    $luminance = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
                    if ($luminance < 180) {
                        $byte |= (1 << (7 - $bit));
                        $hasInk = true;
                    }
                }
                $line .= chr($byte);
            }

            $rasterRows[] = $line;
            if ($hasInk) {
                $rowIndex = count($rasterRows) - 1;
                if ($firstInkRow === null) {
                    $firstInkRow = $rowIndex;
                }
                $lastInkRow = $rowIndex;
            }
        }

        if ($firstInkRow === null || $lastInkRow === null) {
            return '';
        }

        $trimmed = array_slice($rasterRows, $firstInkRow, ($lastInkRow - $firstInkRow) + 1);
        $finalHeight = count($trimmed);
        $data = implode('', $trimmed);

        // ESC/POS GS v 0 m xL xH yL yH d1...dk (normal density, m = 0)
        return self::GS . "v0\x00"
            . chr($bytesPerRow & 0xFF) . chr(($bytesPerRow >> 8) & 0xFF)
            . chr($finalHeight & 0xFF) . chr(($finalHeight >> 8) & 0xFF)
            . $data;
    }

    private function paethPredictor(int $left, int $above, int $upperLeft): int
    {
        $estimate = $left + $above - $upperLeft;
        $leftDistance = abs($estimate - $left);
        $aboveDistance = abs($estimate - $above);
        $upperLeftDistance = abs($estimate - $upperLeft);

        if ($leftDistance <= $aboveDistance && $leftDistance <= $upperLeftDistance) {
            return $left;
        }

        return $aboveDistance <= $upperLeftDistance ? $above : $upperLeft;
    }
}
