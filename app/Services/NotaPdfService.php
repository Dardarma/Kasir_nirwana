<?php

namespace App\Services;

use App\Models\Transaksi;

class NotaPdfService
{
    public function __construct(private readonly ThermalReceiptService $thermalReceipt) {}

    /**
     * Render a receipt PDF from the exact same structured document used by ThermalReceiptService.
     */
    public function generate(Transaksi $transaksi, ?int $paperWidth = null): string
    {
        $doc = $this->thermalReceipt->buildDocument($transaksi, $paperWidth);
        $columns = $doc['columns'];
        $divider = str_repeat('-', $columns);
        $doubleDivider = str_repeat('=', $columns);

        // Receipt PDF size matches thermal paper width (80mm ~ 226pt, 58mm ~ 164pt).
        $fontSize = $doc['paper_width'] >= 80 ? 7 : 6;
        $charWidth = $fontSize * 0.6;
        $marginX = 12.0;
        $pageWidth = round(($columns * $charWidth) + ($marginX * 2), 2);
        $lineHeight = $fontSize + 3.5;

        $logo = $doc['print_logo'] ? $this->thermalReceipt->decodeLogoRgb($doc['logo_path']) : null;
        $logoDrawW = $logo !== null ? ($doc['paper_width'] >= 80 ? 96.0 : 72.0) : 0.0;
        $logoDrawH = ($logo !== null && $logo['width'] > 0)
            ? round($logoDrawW * ($logo['height'] / $logo['width']), 2)
            : 0.0;

        $bodyLines = 0;
        $bodyLines += 1 + ($doc['store_subtitle'] !== '' ? 1 : 0) + count($doc['address_lines']);
        $bodyLines += 1; // doubleDivider
        $bodyLines += count($doc['metadata_lines']) + 1; // divider
        foreach ($doc['items'] as $item) {
            $bodyLines += count($item['name_lines']) + 1;
        }
        $bodyLines += 1 + count($doc['totals']) + 1; // divider + doubleDivider
        if ($doc['footer_lines'] !== []) {
            $bodyLines += 1 + count($doc['footer_lines']) + 1; // whitespace top + footer + whitespace bottom
        }

        $topMargin = 10.0;
        $bottomMargin = max(24.0, $doc['feed_lines'] * 5.0);
        $logoBlock = $logo !== null ? ($logoDrawH + 10.0) : 0.0;
        $headerGaps = 2.0 + ($doc['store_subtitle'] !== '' ? 2.0 : 0.0);
        $pageHeight = round($topMargin + $logoBlock + $headerGaps + ($bodyLines * $lineHeight) + $bottomMargin, 2);

        $content = '';
        $encode = fn (string $v): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $v);
        $write = function (float $x, float $y, string $value, string $font = 'F1', float $size = 0) use (&$content, $encode, $fontSize): void {
            $sz = $size > 0 ? $size : $fontSize;
            $content .= "BT /{$font} {$sz} Tf 1 0 0 1 {$x} {$y} Tm ({$encode($value)}) Tj ET\n";
        };
        $writeCentered = function (float $y, string $value, string $font = 'F1') use ($pageWidth, $charWidth, $write): void {
            $textW = strlen($value) * $charWidth;
            $x = max(4.0, ($pageWidth - $textW) / 2);
            $write($x, $y, $value, $font);
        };

        $y = $pageHeight - $topMargin;
        if ($logo !== null) {
            $logoX = round(($pageWidth - $logoDrawW) / 2, 2);
            $logoY = round($y - $logoDrawH, 2);
            $content .= "q {$logoDrawW} 0 0 {$logoDrawH} {$logoX} {$logoY} cm /Logo Do Q\n";
            $y = $logoY - 10.0 - $fontSize;
        } else {
            $y -= $fontSize;
        }

        // Header
        $writeCentered($y, $doc['store_name'], 'F2');
        $y -= ($lineHeight + 2.0);
        if ($doc['store_subtitle'] !== '') {
            $writeCentered($y, $doc['store_subtitle'], 'F2');
            $y -= ($lineHeight + 2.0);
        }
        foreach ($doc['address_lines'] as $addrLine) {
            $writeCentered($y, $addrLine);
            $y -= $lineHeight;
        }

        // Body
        $write($marginX, $y, $doubleDivider);
        $y -= $lineHeight;

        foreach ($doc['metadata_lines'] as $metaLine) {
            $write($marginX, $y, $metaLine);
            $y -= $lineHeight;
        }
        $write($marginX, $y, $divider);
        $y -= $lineHeight;

        foreach ($doc['items'] as $item) {
            foreach ($item['name_lines'] as $nameLine) {
                $write($marginX, $y, $nameLine);
                $y -= $lineHeight;
            }
            $write($marginX, $y, $item['line']);
            $y -= $lineHeight;
        }
        $write($marginX, $y, $divider);
        $y -= $lineHeight;

        foreach ($doc['totals'] as $totalRow) {
            $write($marginX, $y, $totalRow['line'], $totalRow['bold'] ? 'F2' : 'F1');
            $y -= $lineHeight;
        }
        $write($marginX, $y, $doubleDivider);
        $y -= $lineHeight;

        // Footer with top & bottom whitespace
        if ($doc['footer_lines'] !== []) {
            $y -= $lineHeight;
            foreach ($doc['footer_lines'] as $footerLine) {
                $writeCentered($y, $footerLine);
                $y -= $lineHeight;
            }
        }

        $resources = '/Font << /F1 4 0 R /F2 5 0 R >>';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length ' . strlen($content) . ">>\nstream\n{$content}\nendstream",
        ];
        if ($logo !== null) {
            $compressed = gzcompress($logo['rgb']);
            $objects[] = '<< /Type /XObject /Subtype /Image /Width ' . $logo['width'] . ' /Height ' . $logo['height']
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($compressed)
                . ">>\nstream\n" . $compressed . "\nendstream";
            $resources .= ' /XObject << /Logo 7 0 R >>';
        }
        $objects[2] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageWidth} {$pageHeight}] /Resources << {$resources} >> /Contents 6 0 R >>";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
        }

        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
    }
}
