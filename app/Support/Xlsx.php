<?php

namespace App\Support;

class Xlsx
{
    /** ponytail: satu sheet berisi nilai saja; tambah pustaka spreadsheet bila formula/style kompleks dibutuhkan. */
    public static function response(string $name, iterable $rows)
    {
        $path = tempnam(sys_get_temp_dir(), 'lmi-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Berkas sementara tidak tersedia.');
        }
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('XLSX tidak dapat dibuat.');
            }
            try {
                $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
                $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
                $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Data" sheetId="1" r:id="rId1"/></sheets></workbook>');
                $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
                $xml = new \XMLWriter;
                $xml->openMemory();
                $xml->startDocument('1.0', 'UTF-8');
                $xml->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $xml->startElement('sheetData');
                foreach ($rows as $row) {
                    $xml->startElement('row');
                    foreach ($row as $value) {
                        $xml->startElement('c');
                        $xml->writeAttribute('t', 'inlineStr');
                        $xml->startElement('is');
                        $xml->startElement('t');
                        $xml->writeAttribute('xml:space', 'preserve');
                        $xml->text(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) ($value ?? '')));
                        $xml->endElement();
                        $xml->endElement();
                        $xml->endElement();
                    }
                    $xml->endElement();
                }
                $xml->endElement();
                $xml->endElement();
                $xml->endDocument();
                if (! $zip->addFromString('xl/worksheets/sheet1.xml', $xml->outputMemory())) {
                    throw new \RuntimeException('Isi XLSX gagal disimpan.');
                }
            } finally {
                $zip->close();
            }
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new \RuntimeException('XLSX gagal dibaca.');
            }

            return response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $name).'.xlsx"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        } finally {
            unlink($path);
        }
    }

    /**
     * Berkas XLSX multi-sheet (Monitoring Budget, MB-FR-07): sel int/float ditulis sebagai ANGKA, string tetap teks, baris pertama tiap sheet
     * dicetak tebal, dan kolom di `money` / `percent` diberi format ribuan / persen. Tanpa pustaka tambahan.
     *
     * @param  array<string, array{rows: list<list<mixed>>, money?: list<int>, percent?: list<int>, bold?: list<int>, widths?: list<int|float>}>  $sheets  nama sheet (maks. 31 karakter) => isi; bold = indeks baris yang dicetak tebal, widths = lebar kolom
     */
    public static function workbook(string $name, array $sheets)
    {
        $bytes = self::build($sheets);

        return response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $name).'.xlsx"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param  array<string, array{rows: list<list<mixed>>, money?: list<int>, percent?: list<int>}>  $sheets */
    public static function build(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lmi-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Berkas sementara tidak tersedia.');
        }
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('XLSX tidak dapat dibuat.');
            }
            try {
                $overrides = '';
                $workbook = '';
                $rels = '';
                $n = 0;
                foreach ($sheets as $title => $sheet) {
                    $n++;
                    $overrides .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                    $workbook .= '<sheet name="'.htmlspecialchars(mb_substr(preg_replace('/[\[\]:*?\/\\\\]/u', ' ', (string) $title), 0, 31), ENT_XML1).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
                    $rels .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
                    $zip->addFromString('xl/worksheets/sheet'.$n.'.xml', self::sheetXml($sheet));
                }
                $rels .= '<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
                $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$overrides.'</Types>');
                $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
                $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$workbook.'</sheets></workbook>');
                $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
                // Gaya 0-6 dasar (0 biasa, 1 ribuan, 2 tebal, 3 persen); 7-18 tema laporan (lihat themeStyle).
                $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="164" formatCode="0.0%"/><numFmt numFmtId="165" formatCode="#,##0;-#,##0;0"/></numFmts><fonts count="8"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF14304F"/><name val="Calibri"/></font><font><sz val="10"/><color rgb="FF3C4161"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF14304F"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE4EAF3"/></patternFill></fill></fills><borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFD3DCE8"/></bottom><diagonal/></border><border><left/><right/><top style="medium"><color rgb="FF14304F"/></top><bottom style="thin"><color rgb="FFD3DCE8"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="19"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="5" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="165" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="1" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="164" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="7" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="165" fontId="7" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="1" fontId="7" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="164" fontId="7" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf></cellXfs></styleSheet>');
            } finally {
                $zip->close();
            }
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new \RuntimeException('XLSX gagal dibaca.');
            }

            return $bytes;
        } finally {
            unlink($path);
        }
    }

    /** @param  array{rows: list<list<mixed>>, money?: list<int>, percent?: list<int>}  $sheet */
    private static function sheetXml(array $sheet): string
    {
        $money = $sheet['money'] ?? [];
        $percent = $sheet['percent'] ?? [];
        $bold = $sheet['bold'] ?? [];
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $header = $sheet['header'] ?? null;
        if ($header !== null) {
            $xml->startElement('sheetViews');
            $xml->startElement('sheetView');
            $xml->writeAttribute('workbookViewId', '0');
            $xml->startElement('pane');
            $xml->writeAttribute('ySplit', (string) ($header + 1));
            $xml->writeAttribute('topLeftCell', 'A'.($header + 2));
            $xml->writeAttribute('state', 'frozen');
            $xml->endElement();
            $xml->endElement();
            $xml->endElement();
        }
        if (! empty($sheet['widths'])) {
            $xml->startElement('cols');
            foreach (array_values($sheet['widths']) as $i => $width) {
                $xml->startElement('col');
                $xml->writeAttribute('min', (string) ($i + 1));
                $xml->writeAttribute('max', (string) ($i + 1));
                $xml->writeAttribute('width', (string) $width);
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->startElement('sheetData');
        $tema = ! empty($sheet['theme']);
        foreach ($sheet['rows'] as $r => $row) {
            $xml->startElement('row');
            $tinggi = $tema ? ($r === 0 ? 22 : ($r === $header ? 32 : null)) : null;
            if ($tinggi) {
                $xml->writeAttribute('ht', (string) $tinggi);
                $xml->writeAttribute('customHeight', '1');
            }
            foreach (array_values($row) as $c => $value) {
                $xml->startElement('c');
                if ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                    $style = in_array($c, $percent, true) ? 3 : (in_array($c, $money, true) ? 1 : 0);
                    if (in_array($c, $sheet['percent1'] ?? [], true) || in_array($r, $sheet['percentRows'] ?? [], true)) {
                        $style = 5;
                    } elseif ($header !== null && in_array($r, $bold, true)) {
                        $style = 6;
                    }
                    $xml->writeAttribute('s', (string) ($tema ? self::themeStyle($sheet, $r, $c, $value) : $style));
                    $xml->writeElement('v', (string) $value);
                } else {
                    if ($tema) {
                        $xml->writeAttribute('s', (string) self::themeStyle($sheet, $r, $c, $value));
                    } elseif ($r === $header) {
                        $xml->writeAttribute('s', '4');
                    } elseif ($r === 0 || in_array($r, $bold, true)) {
                        $xml->writeAttribute('s', '2');
                    }
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->startElement('t');
                    $xml->writeAttribute('xml:space', 'preserve');
                    $xml->text(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) ($value ?? '')));
                    $xml->endElement();
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
        if (! empty($sheet['filter']) && $header !== null) {
            $kolom = count($sheet['rows'][$header]);
            $akhir = ($kolom > 26 ? chr(64 + intdiv($kolom - 1, 26)) : '').chr(65 + ($kolom - 1) % 26);
            $xml->startElement('autoFilter');
            // Baris total tidak ikut difilter.
            $xml->writeAttribute('ref', 'A'.($header + 1).':'.$akhir.(count($sheet['rows']) - count($bold)));
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * Tema laporan (mockup mod-report.js): judul, keterangan, header berwarna, garis bawah, dan baris tebal berlatar.
     * Kunci tambahan sheet: `headers` (baris header lain), `int` / `intRows` (angka tanpa pemisah ribuan).
     */
    private static function themeStyle(array $sheet, int $r, int $c, mixed $value): int
    {
        $header = $sheet['header'] ?? 0;
        if ($r < $header) {
            return $r === 0 ? 7 : ($sheet['rows'][$r] === [''] ? 18 : 8);
        }
        if ($r === $header || in_array($r, $sheet['headers'] ?? [], true)) {
            return 9;
        }
        if ($sheet['rows'][$r] === ['']) {
            return 18;
        }
        $jenis = 0; // teks
        if (is_int($value) || is_float($value)) {
            if (in_array($c, $sheet['percent1'] ?? [], true) || in_array($r, $sheet['percentRows'] ?? [], true)) {
                $jenis = 3;
            } elseif (in_array($c, $sheet['int'] ?? [], true) || in_array($r, $sheet['intRows'] ?? [], true)) {
                $jenis = 2;
            } else {
                $jenis = 1;
            }
        }

        return (in_array($r, $sheet['bold'] ?? [], true) ? 14 : 10) + $jenis;
    }
}
