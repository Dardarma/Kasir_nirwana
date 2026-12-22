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
     * Single source of truth for receipt content & layout used by both Thermal (ESC/POS) and PDF renderers.
     *
     * @return array{
     *     paper_width: int,
     *     columns: int,
     *     print_logo: bool,
     *     logo_path: string,
     *     store_name: string,
     *     store_subtitle: string,
     *     address_lines: list<string>,
     *     metadata_lines: list<string>,
     *     items: list<array{name_lines: list<string>, left: string, right: string, line: string}>,
     *     totals: list<array{left: string, right: string, line: string, bold: bool}>,
     *     footer_lines: list<string>,
     *     feed_lines: int,
     *     auto_cut: bool
     * }
     */
    public function buildDocument(Transaksi $transaksi, ?int $paperWidth = null): array
    {
        $paperWidth = $paperWidth ?? (int) config('thermal_print.paper_width');
        $isWide = $paperWidth >= 80;
        $columns = $isWide ? 48 : 32;

        $storeName = $this->sanitize((string) config('thermal_print.store_name'));
        $storeSubtitle = $this->sanitize((string) config('thermal_print.store_subtitle'));
        $storeAddress = $this->sanitize((string) config('thermal_print.store_address'));
        $footerText = $this->sanitize((string) config('thermal_print.footer_text'));

        $tanggal = $transaksi->tanggal
            ? Carbon::parse($transaksi->tanggal)->format('d-m-Y')
            : now()->format('d-m-Y');
        $customer = $this->sanitize((string) ($transaksi->customerData?->name ?? $transaksi->customer ?? '-'));
        $metode = $this->sanitize(strtoupper((string) ($transaksi->metode_pembayaran ?? '-')));

        $metadataLines = [
            $this->keyValue('Nota', $this->sanitize((string) $transaksi->kode_transaksi), $columns),
            $this->keyValue('Tgl', $tanggal, $columns),
            $this->keyValue('Cust', $customer, $columns),
            $this->keyValue('Bayar', $metode, $columns),
        ];

        $items = [];
        foreach ($transaksi->transaksiDetail as $item) {
            $nama = $this->sanitize((string) $item->nama_barang);
            $qtyText = format_jumlah($item->jumlah) . ' ' . $this->sanitize((string) $item->satuan);
            $hargaText = $this->formatRp($item->harga_satuan);
            $subtotalText = $this->formatRp($item->subtotal);
            $leftPart = ' ' . $qtyText . ' x ' . $hargaText;

            $items[] = [
                'name_lines' => $this->wrapText($nama, $columns),
                'left' => $leftPart,
                'right' => $subtotalText,
                'line' => $this->twoColumns($leftPart, $subtotalText, $columns),
            ];
        }

        $total = (float) $transaksi->total_bayar;
        $dibayar = (float) $transaksi->customer_bayar;
        $sisa = max(0, $total - $dibayar);
        $kembalian = max(0, $dibayar - $total);
        $status = $this->sanitize(strtoupper(str_replace('_', ' ', (string) $transaksi->status_pembayaran)));

        $totals = [
            [
                'left' => 'TOTAL',
                'right' => $this->formatRp($total),
                'line' => $this->twoColumns('TOTAL', $this->formatRp($total), $columns),
                'bold' => true,
            ],
            [
                'left' => 'Dibayar',
                'right' => $this->formatRp($dibayar),
                'line' => $this->twoColumns('Dibayar', $this->formatRp($dibayar), $columns),
                'bold' => false,
            ],
        ];
        if ($kembalian > 0) {
            $totals[] = [
                'left' => 'Kembali',
                'right' => $this->formatRp($kembalian),
                'line' => $this->twoColumns('Kembali', $this->formatRp($kembalian), $columns),
                'bold' => false,
            ];
        } elseif ($sisa > 0) {
            $totals[] = [
                'left' => 'Sisa',
                'right' => $this->formatRp($sisa),
                'line' => $this->twoColumns('Sisa', $this->formatRp($sisa), $columns),
                'bold' => false,
            ];
        }
        $totals[] = [
            'left' => 'Status',
            'right' => $status,
            'line' => $this->twoColumns('Status', $status, $columns),
            'bold' => false,
        ];

        return [
            'paper_width' => $isWide ? 80 : 58,
            'columns' => $columns,
            'print_logo' => (bool) config('thermal_print.print_logo'),
            'logo_path' => (string) config('thermal_print.logo_path'),
            'store_name' => $storeName,
            'store_subtitle' => $storeSubtitle,
            'address_lines' => $storeAddress !== '' ? $this->wrapText($storeAddress, $columns) : [],
            'metadata_lines' => $metadataLines,
            'items' => $items,
            'totals' => $totals,
            'footer_lines' => $footerText !== '' ? $this->wrapText($footerText, $columns) : [],
            'feed_lines' => max(1, min(15, (int) config('thermal_print.feed_lines'))),
            'auto_cut' => (bool) config('thermal_print.auto_cut'),
        ];
    }

    /**
     * Build both raw ESC/POS bytes (base64) and a plain-text preview for a transaction.
     *
     * @return array{paper_width: int, columns: int, payload_base64: string, preview_text: string}
     */
    public function build(Transaksi $transaksi, ?int $paperWidth = null): array
    {
        $doc = $this->buildDocument($transaksi, $paperWidth);
        $columns = $doc['columns'];
        $isWide = $doc['paper_width'] >= 80;

        $escpos = self::ESC . '@'; // Initialize printer
        $previewLines = [];

        $divider = str_repeat('-', $columns);
        $doubleDivider = str_repeat('=', $columns);

        // Header (centered: optional logo + bold store name + subtitle + address)
        $escpos .= self::ESC . "a\x01"; // Center

        if ($doc['print_logo']) {
            $targetDots = $isWide ? 200 : 152;
            $logoRaster = $this->loadLogoRaster($doc['logo_path'], $targetDots);
            if ($logoRaster !== '') {
                $escpos .= $logoRaster . "\n";
            }
        }

        $escpos .= self::ESC . "E\x01"; // Bold ON
        $escpos .= self::GS . "!\x01";  // Slightly taller title (not oversized double-width)
        $escpos .= $doc['store_name'] . "\n";
        $escpos .= self::GS . "!\x00";  // Normal size
        if ($doc['store_subtitle'] !== '') {
            $escpos .= $doc['store_subtitle'] . "\n";
        }
        $escpos .= self::ESC . "E\x00"; // Bold OFF

        $previewLines[] = $this->centerText($doc['store_name'], $columns);
        if ($doc['store_subtitle'] !== '') {
            $previewLines[] = $this->centerText($doc['store_subtitle'], $columns);
        }

        foreach ($doc['address_lines'] as $addressLine) {
            $escpos .= $addressLine . "\n";
            $previewLines[] = $this->centerText($addressLine, $columns);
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

        foreach ($doc['metadata_lines'] as $metaLine) {
            $appendLine($metaLine);
        }
        $appendLine($divider);

        foreach ($doc['items'] as $item) {
            foreach ($item['name_lines'] as $nameLine) {
                $appendLine($nameLine);
            }
            $appendLine($item['line']);
        }
        $appendLine($divider);

        foreach ($doc['totals'] as $totalRow) {
            if ($totalRow['bold']) {
                $appendBoldLine($totalRow['line']);
            } else {
                $appendLine($totalRow['line']);
            }
        }
        $appendLine($doubleDivider);

        // Footer
        if ($doc['footer_lines'] !== []) {
            $escpos .= "\n" . self::ESC . "a\x01"; // Whitespace above footer + Center
            $previewLines[] = '';
            foreach ($doc['footer_lines'] as $footerLine) {
                $escpos .= $footerLine . "\n";
                $previewLines[] = $this->centerText($footerLine, $columns);
            }
            $escpos .= "\n" . self::ESC . "a\x00";
            $previewLines[] = '';
        }

        // Feed & optional partial cut (harmless on printers without auto-cutter)
        $escpos .= str_repeat("\n", $doc['feed_lines']);
        if ($doc['auto_cut']) {
            $escpos .= self::GS . "V\x42\x00";
        }

        return [
            'paper_width' => $doc['paper_width'],
            'columns' => $columns,
            'payload_base64' => base64_encode($escpos),
            'preview_text' => implode("\n", $previewLines),
        ];
    }

    /**
     * Decode an 8-bit non-interlaced RGB/RGBA PNG into white-composited RGB pixels (no GD required).
     * Shared by both Thermal (ESC/POS raster) and PDF (FlateDecode DeviceRGB) renderers.
     *
     * @return array{width: int, height: int, rgb: string}|null
     */
    public function decodeLogoRgb(string $relativeOrAbsolutePath): ?array
    {
        $path = str_starts_with($relativeOrAbsolutePath, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $relativeOrAbsolutePath)
            ? $relativeOrAbsolutePath
            : public_path($relativeOrAbsolutePath);

        $png = @file_get_contents($path);
        if ($png === false || substr($png, 0, 8) !== "\x89PNG\r\n\x1A\n" || ! function_exists('gzuncompress')) {
            return null;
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
                    return null;
                }
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($width < 1 || $height < 1 || $bitDepth !== 8 || ! in_array($colorType, [2, 6], true)) {
            return null;
        }

        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return null;
        }

        $bytesPerPixel = $colorType === 6 ? 4 : 3;
        $rowBytes = $width * $bytesPerPixel;
        if (strlen($raw) < $height * ($rowBytes + 1)) {
            return null;
        }

        $previous = array_fill(0, $rowBytes, 0);
        $position = 0;
        $rgb = '';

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

            for ($i = 0; $i < $rowBytes; $i += $bytesPerPixel) {
                if ($bytesPerPixel === 4) {
                    $alpha = $current[$i + 3] / 255;
                    $rgb .= chr((int) round($current[$i] * $alpha + 255 * (1 - $alpha)))
                        . chr((int) round($current[$i + 1] * $alpha + 255 * (1 - $alpha)))
                        . chr((int) round($current[$i + 2] * $alpha + 255 * (1 - $alpha)));
                } else {
                    $rgb .= chr($current[$i]) . chr($current[$i + 1]) . chr($current[$i + 2]);
                }
            }

            $previous = $current;
        }

        // Trim blank white top/bottom padding baked into the PNG so both PDF and Thermal start tight at the logo.
        $rowByteLen = $width * 3;
        $firstInkY = null;
        $lastInkY = null;
        for ($y = 0; $y < $height; $y++) {
            $offsetY = $y * $rowByteLen;
            $hasInk = false;
            for ($x = 0; $x < $rowByteLen; $x += 3) {
                if (ord($rgb[$offsetY + $x]) < 245 || ord($rgb[$offsetY + $x + 1]) < 245 || ord($rgb[$offsetY + $x + 2]) < 245) {
                    $hasInk = true;
                    break;
                }
            }
            if ($hasInk) {
                if ($firstInkY === null) {
                    $firstInkY = $y;
                }
                $lastInkY = $y;
            }
        }
        if ($firstInkY !== null && $lastInkY !== null) {
            $trimmedHeight = ($lastInkY - $firstInkY) + 1;
            $rgb = substr($rgb, $firstInkY * $rowByteLen, $trimmedHeight * $rowByteLen);
            $height = $trimmedHeight;
        }

        return ['width' => $width, 'height' => $height, 'rgb' => $rgb];
    }

    private function loadLogoRaster(string $relativeOrAbsolutePath, int $targetWidth): string
    {
        $cacheKey = $relativeOrAbsolutePath . '|' . $targetWidth;
        if (array_key_exists($cacheKey, self::$logoRasterCache)) {
            return self::$logoRasterCache[$cacheKey];
        }

        $decoded = $this->decodeLogoRgb($relativeOrAbsolutePath);
        if ($decoded === null) {
            return self::$logoRasterCache[$cacheKey] = '';
        }

        $width = $decoded['width'];
        $height = $decoded['height'];
        $rgb = $decoded['rgb'];

        $targetWidth = max(8, $targetWidth - ($targetWidth % 8));
        $targetHeight = max(1, (int) round($height * ($targetWidth / $width)));
        $bytesPerRow = intdiv($targetWidth, 8);

        $rasterRows = [];
        $firstInkRow = null;
        $lastInkRow = null;

        for ($ty = 0; $ty < $targetHeight; $ty++) {
            $sy = min($height - 1, (int) floor(($ty * $height) / $targetHeight));
            $rowOffset = $sy * $width * 3;
            $line = '';
            $hasInk = false;

            for ($bx = 0; $bx < $bytesPerRow; $bx++) {
                $byte = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $tx = ($bx * 8) + $bit;
                    $sx = min($width - 1, (int) floor(($tx * $width) / $targetWidth));
                    $idx = $rowOffset + ($sx * 3);

                    $r = ord($rgb[$idx]);
                    $g = ord($rgb[$idx + 1]);
                    $b = ord($rgb[$idx + 2]);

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
            return self::$logoRasterCache[$cacheKey] = '';
        }

        $trimmed = array_slice($rasterRows, $firstInkRow, ($lastInkRow - $firstInkRow) + 1);
        $finalHeight = count($trimmed);
        $data = implode('', $trimmed);

        // ESC/POS GS v 0 m xL xH yL yH d1...dk (normal density, m = 0)
        return self::$logoRasterCache[$cacheKey] = self::GS . "v0\x00"
            . chr($bytesPerRow & 0xFF) . chr(($bytesPerRow >> 8) & 0xFF)
            . chr($finalHeight & 0xFF) . chr(($finalHeight >> 8) & 0xFF)
            . $data;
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
