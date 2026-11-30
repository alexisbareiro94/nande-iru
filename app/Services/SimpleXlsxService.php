<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Str;
use SimpleXMLElement;
use ZipArchive;

class SimpleXlsxService
{
    private const int MAX_XML_BYTES = 20_971_520;

    /**
     * Genera el contenido binario de un archivo Excel (.xlsx) válido con una o más hojas.
     *
     * @param  list<array{
     *     name: string,
     *     headers: list<string>,
     *     rows: list<list<string|int|float|null>>
     * }>  $sheets
     */
    public function generate(array $sheets): string
    {
        if ($sheets === []) {
            throw new DomainException('Debe especificar al menos una hoja para generar el archivo Excel.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'nande_xlsx_');
        if ($tmpFile === false) {
            throw new DomainException('No se pudo crear el archivo temporal para generar el Excel.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new DomainException('No se pudo inicializar el archivo Excel (.xlsx).');
        }

        try {
            $sanitizedSheets = [];
            foreach ($sheets as $index => $sheet) {
                $sanitizedSheets[] = [
                    'index' => $index + 1,
                    'name' => $this->sanitizeSheetName($sheet['name'], $index + 1),
                    'headers' => $sheet['headers'],
                    'rows' => $sheet['rows'],
                ];
            }

            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml($sanitizedSheets));
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sanitizedSheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml($sanitizedSheets));
            $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

            foreach ($sanitizedSheets as $sheet) {
                $zip->addFromString(
                    "xl/worksheets/sheet{$sheet['index']}.xml",
                    $this->buildWorksheetXml($sheet['headers'], $sheet['rows'])
                );
            }

            $zip->close();

            $contents = file_get_contents($tmpFile);
            if ($contents === false) {
                throw new DomainException('No se pudo leer el archivo Excel generado.');
            }

            return $contents;
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Lee la primera hoja de un archivo .xlsx y devuelve los encabezados normalizados y las filas no vacías.
     *
     * @return array{
     *     headers: list<string>,
     *     raw_headers: list<string>,
     *     rows: list<array{row_number: int, values: array<string, string>}>
     * }
     */
    public function readFirstSheet(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new DomainException('El archivo no es un Excel (.xlsx) válido o está dañado.');
        }

        try {
            $sharedStrings = $this->parseSharedStrings($zip);
            $sheetPath = $this->resolveFirstSheetPath($zip);
            $sheetXmlString = $this->readZipEntrySafely($zip, $sheetPath);

            if ($sheetXmlString === null) {
                throw new DomainException('No se encontró ninguna hoja de datos válida dentro del archivo Excel.');
            }

            $sheetXml = $this->loadXmlSafely($sheetXmlString);
            $sheetXml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $rowNodes = $sheetXml->xpath('//s:sheetData/s:row');
            if ($rowNodes === false || $rowNodes === []) {
                throw new DomainException('El archivo Excel está vacío.');
            }

            $rawHeaderRow = [];
            $headersByColIndex = [];
            $normalizedHeaders = [];
            $rawHeadersList = [];
            $dataRows = [];

            foreach ($rowNodes as $rowIndex => $rowNode) {
                $excelRowNumber = (int) ($rowNode['r'] ?? ($rowIndex + 1));
                $cells = $this->extractRowCells($rowNode, $sharedStrings);

                if ($headersByColIndex === []) {
                    if ($cells === [] || $this->isRowEmpty($cells)) {
                        continue;
                    }

                    $maxCol = max(array_keys($cells));
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $rawHeader = trim($cells[$c] ?? '');
                        if ($rawHeader === '') {
                            continue;
                        }

                        $normalized = $this->normalizeHeader($rawHeader);
                        if ($normalized !== '') {
                            $headersByColIndex[$c] = $normalized;
                            $rawHeaderRow[$c] = $rawHeader;
                            $normalizedHeaders[] = $normalized;
                            $rawHeadersList[] = $rawHeader;
                        }
                    }

                    if ($headersByColIndex === []) {
                        throw new DomainException('La fila de encabezados del Excel no contiene columnas válidas.');
                    }

                    continue;
                }

                if ($this->isRowEmpty($cells)) {
                    continue;
                }

                $mapped = [];
                foreach ($headersByColIndex as $colIndex => $headerKey) {
                    $mapped[$headerKey] = trim($cells[$colIndex] ?? '');
                }

                if ($this->isRowEmpty($mapped)) {
                    continue;
                }

                $dataRows[] = [
                    'row_number' => $excelRowNumber,
                    'values' => $mapped,
                ];
            }

            if ($normalizedHeaders === []) {
                throw new DomainException('El archivo Excel no contiene encabezados.');
            }

            return [
                'headers' => $normalizedHeaders,
                'raw_headers' => $rawHeadersList,
                'rows' => $dataRows,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Normaliza un texto de encabezado a snake_case sin tildes ni caracteres especiales.
     */
    public function normalizeHeader(string $header): string
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $ascii = Str::ascii(mb_strtolower(trim($clean), 'UTF-8'));
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $ascii) ?? '';

        return trim($normalized, '_');
    }

    /**
     * Convierte una cadena numérica de Excel o formato paraguayo (ej. "1.500.000" o "150000,50") en float.
     */
    public function parseNumber(string $raw): ?float
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        // Quitar prefijo de moneda y espacios
        $value = preg_replace('/^(gs\.?|pyg|\$)\s*/i', '', $value) ?? $value;
        $value = str_replace([' ', "\u{00A0}"], '', $value);

        // Si tiene punto y coma, el último separador es el decimal
        $hasComma = str_contains($value, ',');
        $hasDot = str_contains($value, '.');

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($value, ',');
            $lastDot = strrpos($value, '.');
            if ($lastComma > $lastDot) {
                // Formato 1.250.000,50
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                // Formato 1,250,000.50
                $value = str_replace(',', '', $value);
            }
        } elseif ($hasComma) {
            // Si hay múltiples comas o exactamente 3 dígitos luego de una coma (ej. 150,000), es separador de miles
            if (substr_count($value, ',') > 1 || preg_match('/^-?\d{1,3},\d{3}$/', $value) === 1) {
                $value = str_replace(',', '', $value);
            } else {
                $value = str_replace(',', '.', $value);
            }
        } elseif ($hasDot) {
            // Múltiples puntos (1.500.000) o exactamente 3 dígitos después del punto en montos enteros (150.000)
            if (substr_count($value, '.') > 1 || preg_match('/^-?\d{1,3}\.\d{3}$/', $value) === 1) {
                $value = str_replace('.', '', $value);
            }
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * Interpreta valores booleanos comunes en hojas de cálculo (SI/NO, 1/0, TRUE/FALSE).
     */
    public function parseBoolean(string $raw, bool $default = true): ?bool
    {
        $clean = Str::ascii(mb_strtolower(trim($raw), 'UTF-8'));

        if ($clean === '') {
            return $default;
        }

        if (in_array($clean, ['si', 's', 'yes', 'y', 'true', '1', 'activo', 'activa'], true)) {
            return true;
        }

        if (in_array($clean, ['no', 'n', 'false', '0', 'inactivo', 'inactiva'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(ZipArchive $zip): array
    {
        $xmlString = $this->readZipEntrySafely($zip, 'xl/sharedStrings.xml');
        if ($xmlString === null) {
            return [];
        }

        $xml = $this->loadXmlSafely($xmlString);
        $xml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $xml->xpath('//s:si');

        if ($items === false) {
            return [];
        }

        $strings = [];
        foreach ($items as $si) {
            $si->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $textNodes = $si->xpath('.//s:t');
            if ($textNodes === false) {
                $strings[] = '';

                continue;
            }

            $combined = '';
            foreach ($textNodes as $t) {
                $combined .= (string) $t;
            }
            $strings[] = $combined;
        }

        return $strings;
    }

    private function resolveFirstSheetPath(ZipArchive $zip): string
    {
        $workbookXmlString = $this->readZipEntrySafely($zip, 'xl/workbook.xml');
        $relsXmlString = $this->readZipEntrySafely($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookXmlString !== null && $relsXmlString !== null) {
            $workbook = $this->loadXmlSafely($workbookXmlString);
            $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

            $sheets = $workbook->xpath('//s:sheets/s:sheet');
            if ($sheets !== false && isset($sheets[0])) {
                $rAttrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $relId = $rAttrs !== null ? (string) ($rAttrs['id'] ?? '') : '';

                if ($relId !== '') {
                    $rels = $this->loadXmlSafely($relsXmlString);
                    foreach ($rels->Relationship as $rel) {
                        if ((string) $rel['Id'] === $relId) {
                            $target = ltrim((string) $rel['Target'], '/');
                            if (! str_starts_with($target, 'xl/')) {
                                $target = 'xl/'.ltrim($target, './');
                            }

                            return $target;
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return array<int, string>
     */
    private function extractRowCells(SimpleXMLElement $rowNode, array $sharedStrings): array
    {
        $rowNode->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $cellNodes = $rowNode->xpath('./s:c');

        if ($cellNodes === false) {
            return [];
        }

        $cells = [];
        $fallbackColIndex = 0;

        foreach ($cellNodes as $cell) {
            $ref = (string) ($cell['r'] ?? '');
            $colIndex = $ref !== '' ? $this->columnRefToIndex($ref) : $fallbackColIndex;
            $fallbackColIndex = $colIndex + 1;

            $type = (string) ($cell['t'] ?? '');
            $value = '';

            if ($type === 's') {
                $idx = (int) ($cell->v ?? -1);
                $value = $sharedStrings[$idx] ?? '';
            } elseif ($type === 'inlineStr') {
                $cell->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $tNodes = $cell->xpath('.//s:t');
                if ($tNodes !== false) {
                    foreach ($tNodes as $t) {
                        $value .= (string) $t;
                    }
                }
            } elseif ($type === 'b') {
                $value = ((string) ($cell->v ?? '0')) === '1' ? 'SI' : 'NO';
            } else {
                $value = (string) ($cell->v ?? '');
            }

            $cells[$colIndex] = $value;
        }

        return $cells;
    }

    private function columnRefToIndex(string $cellRef): int
    {
        if (preg_match('/^([A-Z]+)/i', $cellRef, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $length = strlen($letters);

        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;

        while ($num > 0) {
            $remainder = ($num - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    /**
     * @param  array<int|string, string>  $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function readZipEntrySafely(ZipArchive $zip, string $entryName): ?string
    {
        $stat = $zip->statName($entryName);
        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new DomainException('El archivo Excel excede el tamaño interno permitido.');
        }

        $stream = $zip->getStream($entryName);
        if ($stream === false) {
            return null;
        }

        try {
            $contents = stream_get_contents($stream, self::MAX_XML_BYTES + 1);
            if ($contents === false) {
                return null;
            }

            if (strlen($contents) > self::MAX_XML_BYTES) {
                throw new DomainException('El archivo Excel excede el tamaño interno permitido.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }

    private function loadXmlSafely(string $xmlString): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($xmlString, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($xml === false) {
                throw new DomainException('El contenido XML del archivo Excel está corrupto o no es compatible.');
            }

            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function sanitizeSheetName(string $name, int $fallbackIndex): string
    {
        $clean = preg_replace('/[:\\\\\/?*\[\]]/', '', trim($name)) ?? '';
        $clean = mb_substr($clean, 0, 31, 'UTF-8');

        return $clean !== '' ? $clean : "Hoja{$fallbackIndex}";
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  list<array{index: int, name: string, headers: list<string>, rows: list<list<string|int|float|null>>}>  $sheets
     */
    private function buildContentTypesXml(array $sheets): string
    {
        $overrides = '';
        foreach ($sheets as $sheet) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$sheet['index'].'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  list<array{index: int, name: string, headers: list<string>, rows: list<list<string|int|float|null>>}>  $sheets
     */
    private function buildWorkbookXml(array $sheets): string
    {
        $sheetNodes = '';
        foreach ($sheets as $sheet) {
            $sheetNodes .= '<sheet name="'.$this->escapeXml($sheet['name']).'" sheetId="'.$sheet['index'].'" r:id="rId'.$sheet['index'].'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetNodes.'</sheets>'
            .'</workbook>';
    }

    /**
     * @param  list<array{index: int, name: string, headers: list<string>, rows: list<list<string|int|float|null>>}>  $sheets
     */
    private function buildWorkbookRelsXml(array $sheets): string
    {
        $rels = '';
        $nextId = 1;
        foreach ($sheets as $sheet) {
            $rels .= '<Relationship Id="rId'.$nextId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheet['index'].'.xml"/>';
            $nextId++;
        }

        $rels .= '<Relationship Id="rId'.$nextId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF221BE7"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    private function buildWorksheetXml(array $headers, array $rows): string
    {
        $colWidths = [];
        foreach ($headers as $colIdx => $header) {
            $colWidths[$colIdx] = max(14, min(48, mb_strlen($header, 'UTF-8') + 6));
        }

        foreach ($rows as $row) {
            foreach ($row as $colIdx => $cellVal) {
                $len = mb_strlen((string) ($cellVal ?? ''), 'UTF-8') + 4;
                $colWidths[$colIdx] = max($colWidths[$colIdx] ?? 14, min(52, $len));
            }
        }

        $colsXml = '<cols>';
        foreach ($colWidths as $colIdx => $width) {
            $colNum = $colIdx + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        $sheetDataXml .= $this->buildRowXml(1, $headers, true);

        foreach ($rows as $rowIdx => $rowValues) {
            $sheetDataXml .= $this->buildRowXml($rowIdx + 2, $rowValues, false);
        }

        $sheetDataXml .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetDataXml
            .'</worksheet>';
    }

    /**
     * @param  list<string|int|float|null>  $values
     */
    private function buildRowXml(int $rowNumber, array $values, bool $isHeader): string
    {
        $xml = '<row r="'.$rowNumber.'">';

        foreach ($values as $colIdx => $value) {
            $cellRef = $this->indexToColumnLetters($colIdx).$rowNumber;
            $styleAttr = $isHeader ? ' s="1"' : '';

            if ($value === null || $value === '') {
                $xml .= '<c r="'.$cellRef.'"'.$styleAttr.'/>';

                continue;
            }

            if (! $isHeader && (is_int($value) || is_float($value))) {
                $xml .= '<c r="'.$cellRef.'"'.$styleAttr.'><v>'.$value.'</v></c>';

                continue;
            }

            $text = (string) $value;
            $xml .= '<c r="'.$cellRef.'" t="inlineStr"'.$styleAttr.'><is><t xml:space="preserve">'.$this->escapeXml($text).'</t></is></c>';
        }

        $xml .= '</row>';

        return $xml;
    }
}
