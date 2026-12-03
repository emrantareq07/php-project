<?php
// STEP 6: Minimal Excel (.xlsx) writer - NO libraries, NO PHP extensions needed.
// An .xlsx file is a ZIP of XML files; MiniZip builds the ZIP (stored, uncompressed) in pure PHP.

class MiniZip {
    private array $files = [];
    public function add(string $name, string $data): void { $this->files[] = [$name, $data]; }

    public function build(): string {
        $now = getdate();
        $dosTime = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
        $dosDate = (max(1980, $now['year']) - 1980) << 9 | ($now['mon'] << 5) | $now['mday'];
        $out = ''; $central = ''; $count = 0;
        foreach ($this->files as [$name, $data]) {
            $crc = crc32($data) & 0xFFFFFFFF;
            $size = strlen($data);
            $offset = strlen($out);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0) . $name . $data;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size,
                             strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $count++;
        }
        return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($out), 0);
    }
}

class XlsxWriter {
    /** column letter(s) for a zero-based index: 0 -> A, 26 -> AA */
    private static function col(int $i): string {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }
    private static function xml(string $s): string {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);          // illegal in XML
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
    private static function serial(string $ymd): ?float {                      // Excel date serial
        $t = strtotime($ymd . ' 00:00:00 UTC');
        return $t === false ? null : $t / 86400 + 25569;
    }

    // cell style ids (see styles.xml below)
    private const ST = ['text' => 0, 'qty' => 2, 'money' => 3, 'date' => 4, 'int' => 5, 'pct' => 10];
    private const ST_TOTAL = ['text' => 6, 'qty' => 7, 'money' => 8, 'date' => 6, 'int' => 11, 'pct' => 6];

    /**
     * $columns: [['key'=>..,'label'=>..,'type'=>text|qty|money|int|date|pct], ...]
     * $rows: list of assoc arrays (raw values)   $totals: assoc array or null
     */
    public static function build(string $title, array $meta, array $columns, array $rows, ?array $totals): string {
        $x = ''; $r = 1;
        $x .= '<row r="' . $r . '"><c r="A' . $r . '" s="9" t="inlineStr"><is><t>' . self::xml($title) . '</t></is></c></row>'; $r++;
        foreach ($meta as $m) { $x .= '<row r="' . $r . '"><c r="A' . $r . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml($m) . '</t></is></c></row>'; $r++; }
        $r++;                                                                   // blank line
        $headerRow = $r;
        $x .= '<row r="' . $r . '" ht="20" customHeight="1">';
        foreach ($columns as $i => $c) $x .= '<c r="' . self::col($i) . $r . '" s="1" t="inlineStr"><is><t>' . self::xml($c['label']) . '</t></is></c>';
        $x .= '</row>'; $r++;

        $widths = array_map(fn($c) => strlen($c['label']) + 2, $columns);
        $emit = function (array $row, bool $isTotal) use (&$x, &$r, $columns, &$widths) {
            $x .= '<row r="' . $r . '">';
            foreach ($columns as $i => $c) {
                $v = $row[$c['key']] ?? null;
                if ($v === null || $v === '') continue;
                $type = $c['type'];
                $style = ($isTotal ? self::ST_TOTAL : self::ST)[$type] ?? 0;
                $ref = self::col($i) . $r;
                if (in_array($type, ['qty', 'money', 'int', 'pct'], true) && is_numeric($v)) {
                    $x .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (0 + $v) . '</v></c>';
                    $widths[$i] = max($widths[$i], 14);
                } elseif ($type === 'date' && ($ser = self::serial(substr((string)$v, 0, 10))) !== null) {
                    $x .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $ser . '</v></c>';
                    $widths[$i] = max($widths[$i], 12);
                } else {
                    $x .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml((string)$v) . '</t></is></c>';
                    $widths[$i] = max($widths[$i], min(48, strlen((string)$v) + 2));
                }
            }
            $x .= '</row>'; $r++;
        };
        foreach ($rows as $row) $emit($row, false);
        if ($totals !== null) $emit($totals, true);

        $cols = '<cols>';
        foreach ($widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . max(8, min(50, $w)) . '" customWidth="1"/>';
        $cols .= '</cols>';
        $freeze = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $lastCol = self::col(max(0, count($columns) - 1));
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $freeze
            . '<sheetFormatPr defaultRowHeight="15"/>' . $cols . '<sheetData>' . $x . '</sheetData>'
            . '<autoFilter ref="A' . $headerRow . ':' . $lastCol . max($headerRow, $r - 1 - ($totals !== null ? 1 : 0)) . '"/>'
            . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4"><numFmt numFmtId="164" formatCode="#,##0.000"/><numFmt numFmtId="165" formatCode="#,##0.00"/>'
            . '<numFmt numFmtId="166" formatCode="dd\-mmm\-yyyy"/><numFmt numFmtId="167" formatCode="0.00&quot;%&quot;"/></numFmts>'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FF999999"/></left><right style="thin"><color rgb="FF999999"/></right>'
            . '<top style="thin"><color rgb="FF999999"/></top><bottom style="thin"><color rgb="FF999999"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="12">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                    // 0 text
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 1 header
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                           // 2 qty
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                           // 3 money
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="left"/></xf>' // 4 date
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                             // 5 int
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                     // 6 bold text
            . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'            // 7 bold qty
            . '<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'            // 8 bold money
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                     // 9 title
            . '<xf numFmtId="167" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                           // 10 pct
            . '<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'              // 11 bold int
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $zip = new MiniZip();
        $zip->add('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->add('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->add('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->add('xl/styles.xml', $styles);
        $zip->add('xl/worksheets/sheet1.xml', $sheet);
        return $zip->build();
    }
}
