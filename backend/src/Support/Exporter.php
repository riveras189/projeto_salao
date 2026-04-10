<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use ZipArchive;

final class Exporter
{
    public static function export(string $format, string $reportName, array $rows): array
    {
        $safeName = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($reportName)) ?: 'report';
        $directory = dirname(__DIR__, 2) . '/public/exports';

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Nao foi possivel criar o diretorio de exportacao.');
        }

        return match ($format) {
            'pdf' => self::makePdf($directory, $safeName, $reportName, $rows),
            'xlsx' => self::makeXlsx($directory, $safeName, $reportName, $rows),
            default => throw new RuntimeException('Formato de exportacao nao suportado.'),
        };
    }

    private static function makePdf(string $directory, string $safeName, string $reportName, array $rows): array
    {
        $fileName = $safeName . '-' . date('Ymd-His') . '.pdf';
        $filePath = $directory . '/' . $fileName;
        $lines = ['SalaoFlow - ' . $reportName, 'Gerado em ' . date('d/m/Y H:i:s'), ' '];

        foreach ($rows as $row) {
            $parts = [];
            foreach ($row as $key => $value) {
                $parts[] = $key . ': ' . (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE));
            }
            $lines[] = implode(' | ', $parts);
        }

        file_put_contents($filePath, self::simplePdf($lines));
        return ['file' => $fileName, 'url' => '/exports/' . $fileName, 'format' => 'pdf'];
    }

    private static function makeXlsx(string $directory, string $safeName, string $reportName, array $rows): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZipArchive nao esta disponivel para gerar XLSX.');
        }

        $fileName = $safeName . '-' . date('Ymd-His') . '.xlsx';
        $filePath = $directory . '/' . $fileName;
        $headers = $rows !== [] ? array_keys($rows[0]) : ['Sem dados'];
        $sheetRows = [$headers];

        foreach ($rows as $row) {
            $sheetRows[] = array_map(static fn ($header) => (string) ($row[$header] ?? ''), $headers);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Nao foi possivel criar o arquivo XLSX.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addEmptyDir('_rels');
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addEmptyDir('docProps');
        $zip->addFromString('docProps/app.xml', self::appXml());
        $zip->addFromString('docProps/core.xml', self::coreXml($reportName));
        $zip->addEmptyDir('xl');
        $zip->addFromString('xl/workbook.xml', self::workbookXml());
        $zip->addEmptyDir('xl/_rels');
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addEmptyDir('xl/worksheets');
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($sheetRows));
        $zip->close();

        return ['file' => $fileName, 'url' => '/exports/' . $fileName, 'format' => 'xlsx'];
    }

    private static function simplePdf(array $lines): string
    {
        $content = "BT\n/F1 12 Tf\n14 TL\n50 780 Td\n";
        foreach ($lines as $index => $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::truncate($line, 110));
            $content .= '(' . $escaped . ') Tj\n';
            if ($index < count($lines) - 1) {
                $content .= 'T*\n';
            }
        }
        $content .= 'ET';

        $objects = [];
        $objects[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $objects[] = '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj';
        $objects[] = '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj';
        $objects[] = '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';
        $objects[] = '5 0 obj << /Length ' . strlen($content) . " >> stream\n" . $content . "\nendstream endobj";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object . "\n";
        }

        $xrefPosition = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
        }
        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n";
        $pdf .= 'startxref' . "\n" . $xrefPosition . "\n%%EOF";

        return $pdf;
    }

    private static function truncate(string $value, int $limit): string
    {
        return strlen($value) > $limit ? substr($value, 0, $limit - 3) . '...' : $value;
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
    }

    private static function appXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>SalaoFlow</Application></Properties>';
    }

    private static function coreXml(string $title): string
    {
        $date = gmdate('Y-m-d\TH:i:s\Z');
        return '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . htmlspecialchars($title, ENT_XML1) . '</dc:title><dc:creator>SalaoFlow</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . $date . '</dcterms:created></cp:coreProperties>';
    }

    private static function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Relatorio" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
    }

    private static function sheetXml(array $rows): string
    {
        $xmlRows = [];
        foreach ($rows as $rowIndex => $row) {
            $cells = [];
            foreach (array_values($row) as $cellIndex => $value) {
                $cellRef = self::columnName($cellIndex + 1) . ($rowIndex + 1);
                $cells[] = '<c r="' . $cellRef . '" t="inlineStr"><is><t>' . htmlspecialchars((string) $value, ENT_XML1) . '</t></is></c>';
            }
            $xmlRows[] = '<row r="' . ($rowIndex + 1) . '">' . implode('', $cells) . '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . implode('', $xmlRows) . '</sheetData></worksheet>';
    }

    private static function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }
}
