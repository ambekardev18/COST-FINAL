<?php
declare(strict_types=1);

/**
 * Minimal native .xlsx reader (no Composer / PhpSpreadsheet dependency).
 * Reads the first worksheet of a .xlsx file into a plain array of rows,
 * where each row is a zero-indexed array of string cell values.
 * Supports shared strings, inline strings, numbers and booleans —
 * enough for simple data-import templates (no formulas/styles needed).
 */
final class SimpleXlsxReader
{
    public static function rows(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the Excel file. It may be corrupted.');
        }

        $sharedStrings = self::loadSharedStrings($zip);
        $sheetPath     = self::firstSheetPath($zip);
        $sheetXml      = $zip->getFromName($sheetPath);
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Could not read worksheet data from the Excel file.');
        }

        $prevSetting = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($sheetXml);
        libxml_use_internal_errors($prevSetting);

        if ($xml === false || !isset($xml->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $cellData = [];
            $maxCol   = -1;

            foreach ($row->c as $c) {
                $ref      = (string)$c['r'];
                $colIndex = self::colLetterToIndex(preg_replace('/\d+/', '', $ref));
                $type     = (string)$c['t'];

                if ($type === 's') {
                    $idx   = (int)(string)$c->v;
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = isset($c->is->t) ? (string)$c->is->t : '';
                } else {
                    $value = isset($c->v) ? (string)$c->v : '';
                }

                $cellData[$colIndex] = $value;
                if ($colIndex > $maxCol) {
                    $maxCol = $colIndex;
                }
            }

            $line = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $line[] = trim($cellData[$i] ?? '');
            }
            $rows[] = $line;
        }

        return $rows;
    }

    private static function loadSharedStrings(ZipArchive $zip): array
    {
        $xmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlStr === false) return [];

        $prevSetting = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr);
        libxml_use_internal_errors($prevSetting);
        if ($xml === false) return [];

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string)$si->t;
            } else {
                $text = '';
                foreach ($si->r as $r) {
                    $text .= (string)$r->t;
                }
                $strings[] = $text;
            }
        }
        return $strings;
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $wbXml   = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wbXml !== false && $relsXml !== false) {
            $prevSetting = libxml_use_internal_errors(true);
            $wb   = simplexml_load_string($wbXml);
            $rels = simplexml_load_string($relsXml);
            libxml_use_internal_errors($prevSetting);

            if ($wb !== false && $rels !== false && isset($wb->sheets->sheet[0])) {
                $rNs   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
                $attrs = $wb->sheets->sheet[0]->attributes($rNs);
                $rId   = (string)($attrs['id'] ?? '');

                foreach ($rels->Relationship as $rel) {
                    if ((string)$rel['Id'] === $rId) {
                        $target = (string)$rel['Target'];
                        return 'xl/' . ltrim($target, '/');
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function colLetterToIndex(string $col): int
    {
        $col   = strtoupper($col);
        $index = 0;
        for ($i = 0; $i < strlen($col); $i++) {
            $index = $index * 26 + (ord($col[$i]) - 64);
        }
        return $index - 1;
    }
}
