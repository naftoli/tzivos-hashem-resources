<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/** A small Excel workbook. Google Sheets opens it. */
class Xlsx
{
    /**
     * @param  list<array{name: string, rows: list<list<string>>, widths?: list<float>, hidden?: list<int>}>  $sheets
     */
    public static function build(array $sheets): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The server needs the PHP zip extension to build the Excel sheet.');
        }
        $strings = [];
        $index = [];
        $remember = function (string $value) use (&$strings, &$index): int {
            if (! array_key_exists($value, $index)) {
                $index[$value] = count($strings);
                $strings[] = $value;
            }

            return $index[$value];
        };
        $sheetXml = [];
        foreach ($sheets as $sheet) {
            $sheetXml[] = self::sheet($sheet, $remember);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new RuntimeException('Could not build the Excel sheet.');
        }
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Could not build the Excel sheet.');
        }
        $zip->addFromString('[Content_Types].xml', self::contentTypes(count($sheets)));
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels(count($sheets)));
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/sharedStrings.xml', self::sharedStrings($strings));
        foreach ($sheetXml as $i => $xml) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $xml);
        }
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);
        if ($bytes === false) {
            throw new RuntimeException('Could not build the Excel sheet.');
        }

        return $bytes;
    }

    /**
     * @return list<array{name: string, rows: list<list<string>>}>
     */
    public static function read(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The server needs the PHP zip extension to read the Excel sheet.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Upload the sheet as an Excel file (.xlsx).');
        }
        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($sharedXml)) {
            foreach (self::xml($sharedXml)->xpath('//si') ?: [] as $si) {
                $parts = $si->xpath('.//t');
                $text = '';
                foreach ($parts ?: [] as $t) {
                    $text .= (string) $t;
                }
                $shared[] = $text;
            }
        }
        $book = self::xml($zip->getFromName('xl/workbook.xml') ?: '<workbook/>');
        $rels = self::xml($zip->getFromName('xl/_rels/workbook.xml.rels') ?: '<Relationships/>');
        $targets = [];
        foreach ($rels->Relationship as $rel) {
            $targets[(string) $rel['Id']] = (string) $rel['Target'];
        }
        $out = [];
        foreach ($book->sheets->sheet as $sheet) {
            $rid = (string) ($sheet['id'] ?? $sheet['rId'] ?? '');
            $target = $targets[$rid] ?? '';
            $target = ltrim(str_replace('\\', '/', $target), '/');
            if (! str_starts_with($target, 'xl/')) {
                $target = 'xl/'.ltrim($target, '/');
            }
            $xml = $zip->getFromName($target);
            $rows = [];
            if (is_string($xml)) {
                foreach (self::xml($xml)->xpath('//sheetData/row') ?: [] as $row) {
                    $line = [];
                    foreach ($row->c as $cell) {
                        $ref = (string) $cell['r'];
                        $col = self::columnIndex($ref);
                        $type = (string) $cell['t'];
                        $value = '';
                        if ($type === 's') {
                            $value = $shared[(int) $cell->v] ?? '';
                        } elseif ($type === 'inlineStr') {
                            $value = (string) ($cell->is->t ?? '');
                        } elseif (isset($cell->v)) {
                            $value = (string) $cell->v;
                        }
                        $line[$col] = $value;
                    }
                    if ($line !== []) {
                        $max = max(array_keys($line));
                        $filled = [];
                        for ($i = 0; $i <= $max; $i++) {
                            $filled[] = $line[$i] ?? '';
                        }
                        $rows[] = $filled;
                    }
                }
            }
            $out[] = ['name' => (string) $sheet['name'], 'rows' => $rows];
        }
        $zip->close();

        return $out;
    }

    public static function isWorkbook(string $path): bool
    {
        $head = file_get_contents($path, false, null, 0, 2);

        return $head === 'PK';
    }

    /** @param  array{name: string, rows: list<list<string>>, widths?: list<float>, hidden?: list<int>}  $sheet */
    private static function sheet(array $sheet, callable $remember): string
    {
        $hidden = array_flip($sheet['hidden'] ?? []);
        $widths = $sheet['widths'] ?? [];
        $cols = '';
        if ($widths !== []) {
            $cols = '<cols>';
            foreach ($widths as $i => $width) {
                $n = $i + 1;
                $hide = isset($hidden[$n]) || $width <= 0 ? ' hidden="1" width="0"' : ' width="'.$width.'"';
                $cols .= '<col min="'.$n.'" max="'.$n.'" customWidth="1"'.$hide.'/>';
            }
            $cols .= '</cols>';
        }
        $rows = '';
        foreach ($sheet['rows'] as $r => $line) {
            $n = $r + 1;
            $cells = '';
            foreach ($line as $c => $value) {
                $ref = self::columnLetter($c).$n;
                $cells .= '<c r="'.$ref.'" t="s"><v>'.$remember((string) $value).'</v></c>';
            }
            $rows .= '<row r="'.$n.'">'.$cells.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .$cols
            .'<sheetData>'.$rows.'</sheetData>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0" paperSize="1"/>'
            .'</worksheet>';
    }

    /** @param  list<string>  $strings */
    private static function sharedStrings(array $strings): string
    {
        $items = '';
        foreach ($strings as $value) {
            $items .= '<si><t xml:space="preserve">'.self::esc($value).'</t></si>';
        }
        $count = count($strings);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.$count.'" uniqueCount="'.$count.'">'
            .$items
            .'</sst>';
    }

    /** @param  list<array{name: string}>  $sheets */
    private static function workbook(array $sheets): string
    {
        $list = '';
        foreach ($sheets as $i => $sheet) {
            $name = self::esc($sheet['name']);
            $n = $i + 1;
            $list .= '<sheet name="'.$name.'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$list.'</sheets></workbook>';
    }

    private static function workbookRels(int $count): string
    {
        $rels = '';
        for ($i = 1; $i <= $count; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($count + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $rels .= '<Relationship Id="rId'.($count + 2).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function contentTypes(int $count): string
    {
        $sheets = '';
        for ($i = 1; $i <= $count; $i++) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .$sheets
            .'</Types>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="1"><xf xfId="0"/></cellXfs>'
            .'</styleSheet>';
    }

    private static function xml(string $xml): \SimpleXMLElement
    {
        $xml = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $xml) ?? $xml;
        $xml = preg_replace('/<(\/?)[\w.-]+:/', '<$1', $xml) ?? $xml;
        $xml = preg_replace('/(\s)[\w.-]+:([\w.-]+)=/', '$1$2=', $xml) ?? $xml;
        $parsed = simplexml_load_string($xml);
        if ($parsed === false) {
            throw new RuntimeException('Upload the sheet as an Excel file (.xlsx).');
        }

        return $parsed;
    }

    private static function columnIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? 'A';
        $n = 0;
        foreach (str_split($letters) as $letter) {
            $n = $n * 26 + (ord($letter) - 64);
        }

        return max(0, $n - 1);
    }

    private static function columnLetter(int $index): string
    {
        $index++;
        $letters = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
