<?php
// STEP 6: Minimal PDF table writer - NO libraries. A4 landscape, repeating header row, page numbers.
// Uses the built-in Helvetica font (no font files needed). English / Latin text only.

class PdfReport {
    // Helvetica character widths (1/1000 em) for ASCII 32..126
    private const W = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
        1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
        333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];

    private static function enc(string $s): string {                          // UTF-8 -> Windows-1252 bytes
        $s = str_replace(["\r", "\n", "\t"], ' ', $s);
        if (function_exists('iconv')) { $o = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s); if ($o !== false) return $o; }
        return preg_replace('/[^\x20-\x7E]/', '?', $s);
    }
    private static function width(string $s, float $size, bool $bold = false): float {
        $w = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) { $c = ord($s[$i]); $w += ($c >= 32 && $c <= 126) ? self::W[$c - 32] : 556; }
        return $w * $size / 1000 * ($bold ? 1.06 : 1.0);
    }
    private static function esc(string $s): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s); }
    private static function fit(string $s, float $maxW, float $size, bool $bold = false): string {
        if (self::width($s, $size, $bold) <= $maxW) return $s;
        while ($s !== '' && self::width($s . '...', $size, $bold) > $maxW) $s = substr($s, 0, -1);
        return $s . '...';
    }

    /**
     * $headers: list of strings   $aligns: list of 'l'|'r'   $rows: list of list of strings (already formatted)
     * $totals: list of strings or null     $meta: list of subtitle lines
     */
    public static function build(string $title, array $meta, array $headers, array $aligns, array $rows, ?array $totals, string $footerLeft): string {
        $W = 841.89; $H = 595.28; $m = 28.0; $fs = 7.5; $hs = 8.0; $rh = 12.5; $hh = 17.0; $bottom = 34.0;
        $headers = array_map([self::class, 'enc'], $headers);
        $rows = array_map(fn($r) => array_map([self::class, 'enc'], $r), $rows);
        if ($totals !== null) $totals = array_map([self::class, 'enc'], $totals);
        $title = self::enc($title); $meta = array_map([self::class, 'enc'], $meta); $footerLeft = self::enc($footerLeft);
        $nc = count($headers);

        // ---- column widths from content (sample the first 400 rows)
        $cw = [];
        for ($c = 0; $c < $nc; $c++) {
            $w = self::width($headers[$c], $hs, true);
            foreach (array_slice($rows, 0, 400) as $r) $w = max($w, self::width($r[$c] ?? '', $fs));
            if ($totals !== null) $w = max($w, self::width($totals[$c] ?? '', $fs, true));
            $cw[$c] = min(230, $w + 8);
        }
        $avail = $W - 2 * $m; $sum = array_sum($cw);
        if ($sum > $avail) { $f = $avail / $sum; foreach ($cw as $c => $w) $cw[$c] = max(26, $w * $f); $sum = array_sum($cw); if ($sum > $avail) { $f = $avail / $sum; foreach ($cw as $c => $w) $cw[$c] = $w * $f; } }
        else { $f = min($avail / $sum, 1.25); foreach ($cw as $c => $w) $cw[$c] = $w * $f; }

        // ---- paginate
        $all = $rows; if ($totals !== null) $all[] = ['__total__' => true] + $totals;
        $titleBlock = 14 + 4 + count($meta) * 11 + 8;
        $pages = []; $i = 0; $n = count($all); $first = true;
        do {
            $top = $H - $m - ($first ? $titleBlock : 0);
            $cap = max(1, (int)floor(($top - $hh - $bottom) / $rh));
            $pages[] = array_slice($all, $i, $cap, false); $i += $cap; $first = false;
        } while ($i < $n);
        $np = count($pages);

        // ---- render each page's content stream
        $streams = [];
        foreach ($pages as $pi => $pageRows) {
            $s = ''; $y = $H - $m;
            if ($pi === 0) {
                $s .= sprintf("BT /F2 14 Tf %.2f %.2f Td (%s) Tj ET\n", $m, $y - 14, self::esc($title)); $y -= 18;
                foreach ($meta as $line) { $s .= sprintf("BT /F1 8 Tf 0.35 g %.2f %.2f Td (%s) Tj ET\n", $m, $y - 8, self::esc(self::fit($line, $avail, 8))); $y -= 11; }
                $s .= "0 g\n"; $y -= 8;
            }
            // header row
            $s .= sprintf("0.86 0.99 0.91 rg %.2f %.2f %.2f %.2f re f 0 g\n", $m, $y - $hh, array_sum($cw), $hh);
            $x = $m;
            for ($c = 0; $c < $nc; $c++) {
                $t = self::fit($headers[$c], $cw[$c] - 6, $hs, true);
                $tx = ($aligns[$c] ?? 'l') === 'r' ? $x + $cw[$c] - 3 - self::width($t, $hs, true) : $x + 3;
                $s .= sprintf("BT /F2 %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $hs, $tx, $y - $hh + 5.5, self::esc($t));
                $x += $cw[$c];
            }
            $y -= $hh;
            foreach ($pageRows as $ri => $row) {
                $isTotal = isset($row['__total__']); if ($isTotal) unset($row['__total__']);
                if ($isTotal) $s .= sprintf("0.93 0.93 0.93 rg %.2f %.2f %.2f %.2f re f 0 g\n", $m, $y - $rh, array_sum($cw), $rh);
                elseif ($ri % 2 === 1) $s .= sprintf("0.965 0.972 0.98 rg %.2f %.2f %.2f %.2f re f 0 g\n", $m, $y - $rh, array_sum($cw), $rh);
                $x = $m; $font = $isTotal ? 'F2' : 'F1';
                for ($c = 0; $c < $nc; $c++) {
                    $v = (string)($row[$c] ?? '');
                    if ($v !== '') {
                        $t = self::fit($v, $cw[$c] - 6, $fs, $isTotal);
                        $tx = ($aligns[$c] ?? 'l') === 'r' ? $x + $cw[$c] - 3 - self::width($t, $fs, $isTotal) : $x + 3;
                        $s .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $fs, $tx, $y - $rh + 3.6, self::esc($t));
                    }
                    $x += $cw[$c];
                }
                $y -= $rh;
            }
            $s .= sprintf("0.7 G 0.4 w %.2f %.2f m %.2f %.2f l S\n", $m, $y, $m + array_sum($cw), $y);
            $s .= sprintf("BT /F1 7 Tf 0.4 g %.2f 18 Td (%s) Tj ET\n", $m, self::esc($footerLeft));
            $pg = 'Page ' . ($pi + 1) . ' of ' . $np;
            $s .= sprintf("BT /F1 7 Tf 0.4 g %.2f 18 Td (%s) Tj ET\n", $W - $m - self::width($pg, 7), self::esc($pg));
            $streams[] = $s;
        }

        // ---- assemble PDF objects
        $objs = [];                                                           // objects numbered from 1
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = []; for ($p = 0; $p < $np; $p++) $kids[] = (5 + 2 * $p) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $np . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $zlib = function_exists('gzcompress');
        foreach ($streams as $p => $s) {
            $data = $zlib ? gzcompress($s, 6) : $s;
            $objs[5 + 2 * $p] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $W, $H, 6 + 2 * $p);
            $objs[6 + 2 * $p] = '<< /Length ' . strlen($data) . ($zlib ? ' /Filter /FlateDecode' : '') . " >>\nstream\n" . $data . "\nendstream";
        }
        $infoNo = count($objs) + 1;
        $objs[$infoNo] = '<< /Title (' . self::esc($title) . ') /Creator (Fertilizer Factory Inventory) >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offs = [];
        foreach ($objs as $no => $body) { $offs[$no] = strlen($out); $out .= $no . " 0 obj\n" . $body . "\nendobj\n"; }
        $xref = strlen($out); $cnt = count($objs) + 1;
        $out .= "xref\n0 $cnt\n0000000000 65535 f \n";
        foreach ($offs as $o) $out .= sprintf("%010d 00000 n \n", $o);
        return $out . "trailer\n<< /Size $cnt /Root 1 0 R /Info $infoNo 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
