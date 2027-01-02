<?php

namespace App\Services;

use App\Models\Commodity;
use App\Models\FoodBalanceCommodity;
use App\Models\ProducerPrice;
use App\Models\Fsva;
use App\Models\Skpg;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use ZipArchive;

class SimpleExcelService
{
    /**
     * Convert 1-based column index to Excel column letter (e.g. 1 -> A, 27 -> AA).
     */
    public function getColumnLetter(int $colNumber): string
    {
        $letter = '';
        while ($colNumber > 0) {
            $remainder = ($colNumber - 1) % 26;
            $letter = chr(65 + $remainder).$letter;
            $colNumber = intdiv($colNumber - 1, 26);
        }

        return $letter;
    }

    /**
     * Resolve an array of dates from start date and days count (up to 31 days).
     *
     * @param  int|array<int, string>  $days
     * @return array<int, string>
     */
    public function resolveDateRange(?string $selectedDate = null, int|array $days = 1): array
    {
        if (is_array($days)) {
            $dates = array_values(array_unique(array_filter($days)));

            return array_slice($dates, 0, 31);
        }

        $base = $selectedDate ? Carbon::parse($selectedDate) : now();
        $daysCount = max(1, min(31, $days));
        $dates = [];
        for ($i = 0; $i < $daysCount; $i++) {
            $dates[] = $base->copy()->addDays($i)->format('Y-m-d');
        }

        return $dates;
    }

    /**
     * Generate an Excel .xlsx binary string for consumer prices template.
     * Supports 1 day, 1 week (7 days), or up to 31 days (1 month).
     *
     * @param  Collection<int, Commodity>  $commodities
     * @param  array<int|string, mixed>  $prices
     * @param  int|array<int, string>  $days
     */
    public function generateXlsxTemplate(Collection $commodities, ?string $selectedDate = null, array $prices = [], int|array $days = 1): string
    {
        $dates = $this->resolveDateRange($selectedDate, $days);
        $isMultiDay = count($dates) > 1;

        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_tmpl_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk template Excel.');
        }

        // Ensure temp file can be created as a zip
        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Format Harga Konsumen" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF059669"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="38" customWidth="1"/>'
            .'<col min="3" max="3" width="10" customWidth="1"/>'
            .'<col min="4" max="4" width="18" customWidth="1"/>';

        for ($c = 5; $c < 5 + count($dates); $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="16" customWidth="1"/>';
        }
        $notesColIdx = 5 + count($dates);
        $sheetXml .= '<col min="'.$notesColIdx.'" max="'.$notesColIdx.'" width="25" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>';

        // Header Row
        $sheetXml .= '<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Nama Komoditas</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>HET Acuan (Rp)</t></is></c>';

        if (! $isMultiDay) {
            $sheetXml .= '<c r="E1" s="1" t="inlineStr"><is><t>Harga Konsumen (Rp)</t></is></c>';
        } else {
            foreach ($dates as $idx => $dateStr) {
                $colLetter = $this->getColumnLetter(5 + $idx);
                $sheetXml .= '<c r="'.$colLetter.'1" s="1" t="inlineStr"><is><t>Tgl '.$dateStr.'</t></is></c>';
            }
        }
        $notesLetter = $this->getColumnLetter($notesColIdx);
        $sheetXml .= '<c r="'.$notesLetter.'1" s="1" t="inlineStr"><is><t>Catatan</t></is></c></row>';

        $rowIdx = 2;
        foreach ($commodities as $idx => $commodity) {
            $orderNo = $commodity->order ?? ($idx + 1);
            $nameEsc = htmlspecialchars($commodity->name, ENT_XML1, 'UTF-8');
            $unitEsc = htmlspecialchars($commodity->unit, ENT_XML1, 'UTF-8');

            $hetPrice = null;
            $refDate = $dates[0] ?? $selectedDate;
            if ($refDate) {
                $het = $commodity->hetAt($refDate);
                $hetPrice = $het ? (float) $het->price : null;
            }

            $hetCellXml = $hetPrice !== null
                ? '<c r="D'.$rowIdx.'" s="2"><v>'.$hetPrice.'</v></c>'
                : '<c r="D'.$rowIdx.'" s="2" t="inlineStr"><is><t>-</t></is></c>';

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$orderNo.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$nameEsc.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$unitEsc.'</t></is></c>'
                .$hetCellXml;

            if (! $isMultiDay) {
                $customPrice = $prices[$commodity->id] ?? null;
                $priceCellXml = ($customPrice !== null && $customPrice !== '')
                    ? '<c r="E'.$rowIdx.'" s="2"><v>'.((float) $customPrice).'</v></c>'
                    : '<c r="E'.$rowIdx.'" s="2"/>';
                $sheetXml .= $priceCellXml;
            } else {
                foreach ($dates as $dIdx => $dateStr) {
                    $colLetter = $this->getColumnLetter(5 + $dIdx);
                    $customPrice = null;
                    if (isset($prices[$dateStr][$commodity->id])) {
                        $customPrice = $prices[$dateStr][$commodity->id];
                    } elseif (isset($prices[$commodity->id]) && ! is_array($prices[$commodity->id])) {
                        $customPrice = $prices[$commodity->id];
                    }
                    $priceCellXml = ($customPrice !== null && $customPrice !== '')
                        ? '<c r="'.$colLetter.$rowIdx.'" s="2"><v>'.((float) $customPrice).'</v></c>'
                        : '<c r="'.$colLetter.$rowIdx.'" s="2"/>';
                    $sheetXml .= $priceCellXml;
                }
            }

            $notesLetter = $this->getColumnLetter($notesColIdx);
            $sheetXml .= '<c r="'.$notesLetter.$rowIdx.'" s="2"/>'
                .'</row>';

            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file template XLSX yang dibuat.');
        }

        return $content;
    }

    /**
     * Generate a CSV string with UTF-8 BOM for consumer prices template.
     * Supports 1 day, 1 week (7 days), or up to 31 days (1 month).
     *
     * @param  Collection<int, Commodity>  $commodities
     * @param  array<int|string, mixed>  $prices
     * @param  int|array<int, string>  $days
     */
    public function generateCsvTemplate(Collection $commodities, ?string $selectedDate = null, array $prices = [], int|array $days = 1): string
    {
        $dates = $this->resolveDateRange($selectedDate, $days);
        $isMultiDay = count($dates) > 1;

        // UTF-8 BOM so Excel opens it with proper encoding
        $output = "\xEF\xBB\xBF";

        // Header
        if (! $isMultiDay) {
            $output .= "No;Nama Komoditas;Satuan;HET Acuan (Rp);Harga Konsumen (Rp);Catatan\r\n";
        } else {
            $dateHeaders = array_map(fn ($d) => "Tgl {$d}", $dates);
            $output .= 'No;Nama Komoditas;Satuan;HET Acuan (Rp);'.implode(';', $dateHeaders).";Catatan\r\n";
        }

        foreach ($commodities as $idx => $commodity) {
            $orderNo = $commodity->order ?? ($idx + 1);
            $refDate = $dates[0] ?? $selectedDate;
            $hetPrice = '';
            if ($refDate) {
                $het = $commodity->hetAt($refDate);
                if ($het) {
                    $hetPrice = (string) (float) $het->price;
                }
            }

            $line = [
                $orderNo,
                '"'.str_replace('"', '""', $commodity->name).'"',
                $commodity->unit,
                $hetPrice,
            ];

            if (! $isMultiDay) {
                $userPrice = $prices[$commodity->id] ?? '';
                $line[] = $userPrice;
            } else {
                foreach ($dates as $dateStr) {
                    $customPrice = '';
                    if (isset($prices[$dateStr][$commodity->id])) {
                        $customPrice = (string) $prices[$dateStr][$commodity->id];
                    } elseif (isset($prices[$commodity->id]) && ! is_array($prices[$commodity->id])) {
                        $customPrice = (string) $prices[$commodity->id];
                    }
                    $line[] = $customPrice;
                }
            }

            $line[] = ''; // Catatan
            $output .= implode(';', $line)."\r\n";
        }

        return $output;
    }

    /**
     * Parse an uploaded file (.xlsx, .csv, .txt, .tsv) into raw tabular rows.
     *
     * @return array<int, array<int, string>>
     */
    public function parseFile(string $filePath, string $extension): array
    {
        $ext = strtolower($extension);

        if ($ext === 'xlsx') {
            return $this->parseXlsxFile($filePath);
        }

        // CSV, TSV, TXT
        return $this->parseDelimitedFile($filePath);
    }

    /**
     * Parse an OpenXML .xlsx file.
     *
     * @return array<int, array<int, string>>
     */
    protected function parseXlsxFile(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Format berkas Excel .xlsx tidak valid atau rusak.');
        }

        // Read shared strings if present
        $sharedStrings = [];
        $sharedXmlContent = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlContent) {
            $sharedXml = @simplexml_load_string($sharedXmlContent);
            if ($sharedXml && isset($sharedXml->si)) {
                foreach ($sharedXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // Locate first worksheet
        $sheetXmlContent = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (! $sheetXmlContent) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name !== false && str_starts_with($name, 'xl/worksheets/sheet') && str_ends_with($name, '.xml')) {
                    $sheetXmlContent = $zip->getFromName($name);
                    break;
                }
            }
        }

        if (! $sheetXmlContent) {
            $zip->close();
            throw new \RuntimeException('Lembar kerja (worksheet) tidak ditemukan dalam berkas Excel.');
        }

        $sheetXml = @simplexml_load_string($sheetXmlContent);
        $zip->close();

        if (! $sheetXml || ! isset($sheetXml->sheetData)) {
            throw new \RuntimeException('Struktur lembar kerja Excel tidak dapat dibaca.');
        }

        $rows = [];
        foreach ($sheetXml->sheetData->row as $row) {
            $rowData = [];
            foreach ($row->c as $cell) {
                $cellType = (string) ($cell['t'] ?? '');
                $val = '';
                if ($cellType === 's') {
                    $idx = (int) $cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($cellType === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                } else {
                    $val = (string) ($cell->v ?? '');
                }

                $cellRef = (string) ($cell['r'] ?? '');
                if (preg_match('/^([A-Z]+)(\d+)$/', $cellRef, $matches)) {
                    $colLetter = $matches[1];
                    $colIndex = 0;
                    for ($k = 0; $k < strlen($colLetter); $k++) {
                        $colIndex = $colIndex * 26 + (ord($colLetter[$k]) - ord('A') + 1);
                    }
                    $rowData[$colIndex - 1] = trim($val);
                } else {
                    $rowData[] = trim($val);
                }
            }

            if (! empty($rowData)) {
                $maxKey = max(array_keys($rowData));
                $denseRow = [];
                for ($c = 0; $c <= $maxKey; $c++) {
                    $denseRow[] = $rowData[$c] ?? '';
                }
                $rows[] = $denseRow;
            }
        }

        return $rows;
    }

    /**
     * Parse CSV, TSV, or TXT file with auto delimiter detection.
     *
     * @return array<int, array<int, string>>
     */
    protected function parseDelimitedFile(string $filePath): array
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new \RuntimeException('Gagal membaca berkas CSV.');
        }

        // Remove UTF-8 BOM if present
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if (empty($lines)) {
            return [];
        }

        // Detect delimiter: semicolon, comma, or tab
        $sample = $lines[0];
        $semicolonCount = substr_count($sample, ';');
        $commaCount = substr_count($sample, ',');
        $tabCount = substr_count($sample, "\t");

        $delimiter = ';';
        if ($tabCount > $semicolonCount && $tabCount > $commaCount) {
            $delimiter = "\t";
        } elseif ($commaCount > $semicolonCount) {
            $delimiter = ',';
        }

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parsed = str_getcsv($line, $delimiter);
            $rows[] = array_map('trim', $parsed);
        }

        return $rows;
    }

    /**
     * Match parsed tabular rows against the 25 master commodities.
     * Supports single-day and multi-day (1 week / 7 days up to 31 days / 1 month).
     *
     * @param  array<int, array<int, string>>  $rawRows
     * @param  Collection<int, Commodity>  $commodities
     * @return array{
     *     matched: array<int, array{commodity_id: int, commodity_name: string, recorded_date: string, price: float, notes: ?string}>,
     *     dates: array<int, string>,
     *     skipped_count: int,
     *     total_detected: int
     * }
     */
    public function matchCommodityPrices(
        array $rawRows,
        Collection $commodities,
        ?string $defaultDate = null,
        int $maxDays = 31
    ): array {
        $defaultDate = $defaultDate ?: now()->format('Y-m-d');

        if (empty($rawRows)) {
            return [
                'matched' => [],
                'dates' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Check if first row is a header
        $firstRowText = strtolower(implode(' ', $rawRows[0] ?? []));
        $hasHeader = str_contains($firstRowText, 'komoditas')
            || str_contains($firstRowText, 'harga')
            || str_contains($firstRowText, 'nama')
            || str_contains($firstRowText, 'satuan')
            || str_contains($firstRowText, 'tgl')
            || str_contains($firstRowText, 'tanggal')
            || str_contains($firstRowText, 'price');

        // Extract any date headers from row 0
        $headerDates = [];
        if ($hasHeader && isset($rawRows[0])) {
            foreach ($rawRows[0] as $colIdx => $colVal) {
                $parsedDate = $this->extractDateFromText($colVal, $defaultDate);
                if ($parsedDate !== null) {
                    $headerDates[$colIdx] = $parsedDate;
                }
            }
        }

        $dataRows = $hasHeader ? array_slice($rawRows, 1) : $rawRows;
        // Filter empty rows
        $dataRows = array_values(array_filter($dataRows, function ($r) {
            foreach ($r as $val) {
                if (trim((string) $val) !== '') {
                    return true;
                }
            }

            return false;
        }));

        if (empty($dataRows)) {
            return [
                'matched' => [],
                'dates' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Check if the data rows are a pure number grid (e.g. copied directly without commodity text)
        $hasAlphaText = false;
        foreach ($dataRows as $r) {
            foreach ($r as $cVal) {
                $stripped = preg_replace('/^(rp|idr)\.?\s*/i', '', trim((string) $cVal));
                if (preg_match('/[a-zA-Z]/', (string) $stripped)) {
                    $hasAlphaText = true;
                    break 2;
                }
            }
        }

        $matched = [];
        $skippedCount = 0;

        if (! $hasAlphaText) {
            // Pure numbers matrix: row 0..24 mapped to commodity 1..25
            $maxCols = 0;
            foreach ($dataRows as $r) {
                $maxCols = max($maxCols, count($r));
            }
            $colsToRead = max(1, min($maxCols, $maxDays));

            $colDates = [];
            for ($c = 0; $c < $colsToRead; $c++) {
                $colDates[$c] = $headerDates[$c] ?? Carbon::parse($defaultDate)->addDays($c)->format('Y-m-d');
            }

            foreach ($dataRows as $idx => $row) {
                $commodity = $commodities->values()->get($idx);
                if (! $commodity) {
                    $skippedCount++;

                    continue;
                }

                for ($c = 0; $c < $colsToRead; $c++) {
                    $rawPrice = $row[$c] ?? '';
                    $parsedPrice = $this->parsePriceValue($rawPrice);
                    if ($parsedPrice !== null && $parsedPrice > 0) {
                        $matched[] = [
                            'commodity_id' => $commodity->id,
                            'commodity_name' => $commodity->name,
                            'recorded_date' => $colDates[$c],
                            'price' => $parsedPrice,
                            'notes' => null,
                        ];
                    } else {
                        $skippedCount++;
                    }
                }
            }

            $uniqueDates = array_values(array_unique(array_column($matched, 'recorded_date')));
            sort($uniqueDates);

            return [
                'matched' => $matched,
                'dates' => $uniqueDates,
                'skipped_count' => $skippedCount,
                'total_detected' => count($matched),
            ];
        }

        // Multi-column matching with commodity names & text
        $byOrder = $commodities->keyBy('order');
        $byNormalizedName = [];
        foreach ($commodities as $commodity) {
            $cleanName = $this->normalizeName($commodity->name);
            $byNormalizedName[$cleanName] = $commodity;
        }

        foreach ($dataRows as $idx => $row) {
            $rowCommodity = null;

            // Try matching commodity name across columns (usually col 1 or col 0)
            foreach ($row as $colVal) {
                $normVal = $this->normalizeName($colVal);
                if (isset($byNormalizedName[$normVal])) {
                    $rowCommodity = $byNormalizedName[$normVal];
                    break;
                }
            }

            // If not found by name, check if column 0 is a number 1..25 matching commodity order
            if (! $rowCommodity && isset($row[0]) && is_numeric($row[0])) {
                $orderNum = (int) $row[0];
                if (isset($byOrder[$orderNum])) {
                    $rowCommodity = $byOrder[$orderNum];
                }
            }

            // Fallback to row position index
            if (! $rowCommodity) {
                $rowCommodity = $commodities->values()->get($idx);
            }

            if (! $rowCommodity) {
                $skippedCount++;

                continue;
            }

            // If header had dates for specific columns, extract prices for those dates
            if (! empty($headerDates)) {
                $recordedInThisRow = 0;
                foreach ($headerDates as $colIdx => $dateStr) {
                    $rawPrice = $row[$colIdx] ?? '';
                    $parsedPrice = $this->parsePriceValue($rawPrice);
                    if ($parsedPrice !== null && $parsedPrice > 0) {
                        $matched[] = [
                            'commodity_id' => $rowCommodity->id,
                            'commodity_name' => $rowCommodity->name,
                            'recorded_date' => $dateStr,
                            'price' => $parsedPrice,
                            'notes' => null,
                        ];
                        $recordedInThisRow++;
                    }
                }
                if ($recordedInThisRow === 0) {
                    $skippedCount++;
                }

                continue;
            }

            // If no explicit header dates, check if there are multiple price columns
            // Standard template: Col 0: No | Col 1: Nama | Col 2: Satuan | Col 3: HET | Col 4..: Prices
            // Check if columns starting at index 4 are numeric prices
            $multiDayPriceCols = [];
            for ($c = 4; $c < count($row); $c++) {
                if ($this->parsePriceValue($row[$c]) !== null) {
                    $multiDayPriceCols[] = $c;
                }
            }

            if (count($multiDayPriceCols) > 1) {
                // Multi-day without header dates: map col 4 -> defaultDate, col 5 -> defaultDate + 1, etc.
                $pIdx = 0;
                foreach ($multiDayPriceCols as $colIndex) {
                    if ($pIdx >= $maxDays) {
                        break;
                    }
                    $dateStr = Carbon::parse($defaultDate)->addDays($pIdx)->format('Y-m-d');
                    $parsedPrice = $this->parsePriceValue($row[$colIndex]);
                    if ($parsedPrice !== null && $parsedPrice > 0) {
                        $matched[] = [
                            'commodity_id' => $rowCommodity->id,
                            'commodity_name' => $rowCommodity->name,
                            'recorded_date' => $dateStr,
                            'price' => $parsedPrice,
                            'notes' => null,
                        ];
                    }
                    $pIdx++;
                }

                continue;
            }

            // Single price column extraction
            $rawPrice = '';
            $notes = null;

            if (isset($row[4]) && $this->parsePriceValue($row[4]) !== null) {
                $rawPrice = $row[4];
                $notes = $row[5] ?? null;
            } elseif (isset($row[3]) && $this->parsePriceValue($row[3]) !== null && ! isset($row[4])) {
                $rawPrice = $row[3];
                $notes = $row[4] ?? null;
            } elseif (isset($row[2]) && $this->parsePriceValue($row[2]) !== null && ! isset($row[3])) {
                $rawPrice = $row[2];
                $notes = $row[3] ?? null;
            } elseif (isset($row[1]) && $this->parsePriceValue($row[1]) !== null && ! isset($row[2])) {
                $rawPrice = $row[1];
                $notes = $row[2] ?? null;
            } else {
                for ($c = count($row) - 1; $c >= 0; $c--) {
                    if ($this->parsePriceValue($row[$c]) !== null) {
                        $rawPrice = $row[$c];
                        break;
                    }
                }
            }

            $parsedPrice = $this->parsePriceValue($rawPrice);
            if ($parsedPrice !== null && $parsedPrice > 0) {
                $matched[] = [
                    'commodity_id' => $rowCommodity->id,
                    'commodity_name' => $rowCommodity->name,
                    'recorded_date' => $defaultDate,
                    'price' => $parsedPrice,
                    'notes' => $notes !== '' ? $notes : null,
                ];
            } else {
                $skippedCount++;
            }
        }

        $uniqueDates = array_values(array_unique(array_column($matched, 'recorded_date')));
        sort($uniqueDates);

        return [
            'matched' => $matched,
            'dates' => $uniqueDates,
            'skipped_count' => $skippedCount,
            'total_detected' => count($matched),
        ];
    }

    /**
     * Attempt to extract a Y-m-d date string from text/header.
     */
    public function extractDateFromText(string $text, ?string $baseDate = null): ?string
    {
        $clean = trim($text);

        // Matches 2026-10-01, 2026/10/01, 2026_10_01
        if (preg_match('/\b(20\d{2})[-_\/](\d{1,2})[-_\/](\d{1,2})\b/', $clean, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        // Matches 01/10/2026, 1-10-2026, 01_10_2026
        if (preg_match('/\b(\d{1,2})[-_\/](\d{1,2})[-_\/](20\d{2})\b/', $clean, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        // Matches "Tgl 1", "Tgl 01", "Hari 1", "Tanggal 1" or standalone day number "1".."31"
        if (preg_match('/^(?:tgl|hari|tanggal)?\s*(\d{1,2})$/i', $clean, $m)) {
            $dayNum = (int) $m[1];
            if ($dayNum >= 1 && $dayNum <= 31 && $baseDate) {
                try {
                    $base = Carbon::parse($baseDate);
                    if (checkdate($base->month, $dayNum, $base->year)) {
                        return sprintf('%04d-%02d-%02d', $base->year, $base->month, $dayNum);
                    }
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Clean and parse Indonesian currency/number strings to float.
     * E.g. "Rp 14.500", "14500", "14.500,00", "14,500".
     */
    public function parsePriceValue(?string $val): ?float
    {
        if ($val === null || trim($val) === '') {
            return null;
        }

        $cleaned = trim($val);
        // Remove currency prefixes
        $cleaned = preg_replace('/^(rp|idr)\.?\s*/i', '', $cleaned);
        $cleaned = trim((string) $cleaned);

        // If formatted as Indonesian dot thousand separator: 14.500 or 14.500,00
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
            $cleaned = str_replace(',', '.', $cleaned);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $cleaned)) {
            // US format: 14,500.00
            $cleaned = str_replace(',', '', $cleaned);
        } else {
            // Simple comma decimal: 14500,50
            $cleaned = str_replace(',', '.', $cleaned);
        }

        // Remove any other unwanted characters except digits and decimal dot
        $cleaned = preg_replace('/[^\d.]/', '', (string) $cleaned);

        if (! is_numeric($cleaned)) {
            return null;
        }

        $result = (float) $cleaned;

        return $result > 0 ? round($result, 2) : null;
    }

    /**
     * Normalize a commodity name for fuzzy comparison.
     */
    protected function normalizeName(string $name): string
    {
        $name = strtolower($name);
        $name = preg_replace('/[^a-z0-9]/', '', $name);

        return (string) $name;
    }

    /**
     * Generate an Excel .xlsx binary string for historical commodity prices table.
     * Columns: No, Tanggal, Commodity 1..25
     * Rows: Date 1..N
     *
     * @param  Collection<int, Commodity>  $commodities
     * @param  array<int, array{date: string, formatted_date?: string, prices: array<int|string, float|int|null>}>  $rows
     */
    public function generateHistoricalXlsx(string $marketName, string $startDate, string $endDate, Collection $commodities, array $rows): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_hist_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Historis Harga Konsumen" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $totalCommodities = $commodities->count();
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="16" customWidth="1"/>';

        for ($c = 3; $c <= 2 + $totalCommodities; $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="20" customWidth="1"/>';
        }
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS PERKEMBANGAN HARGA PANGAN TINGKAT KONSUMEN - '.htmlspecialchars($marketName, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Periode: '.$startDate.' s/d '.$endDate.' | Total Komoditas: '.$totalCommodities.' Komoditas';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Empty spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Column Headers
        $sheetXml .= '<row r="4" ht="28" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Tanggal</t></is></c>';

        foreach ($commodities as $idx => $comm) {
            $colLetter = $this->getColumnLetter(3 + $idx);
            $hdrText = $comm->name.' ('.$comm->unit.')';
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.htmlspecialchars($hdrText, ENT_XML1).'</t></is></c>';
        }
        $sheetXml .= '</row>';

        // Data Rows starting at row 5
        $rowNum = 5;
        foreach ($rows as $rIdx => $rowItem) {
            $dateStr = $rowItem['formatted_date'] ?? $rowItem['date'];
            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($rIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($dateStr, ENT_XML1).'</t></is></c>';

            foreach ($commodities as $cIdx => $comm) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $price = $rowItem['prices'][$comm->id] ?? null;
                $isAbove = $rowItem['is_above_het'][$comm->id] ?? false;
                $cellStyle = $isAbove ? 4 : 2;

                if ($price !== null && is_numeric($price) && $price > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.$price.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for historical monthly average consumer commodity prices table (Jan - Dec).
     * Columns: No, Komoditas, Satuan, HET/HAP, Jan, Feb, Mar, Apr, Mei, Jun, Jul, Agu, Sep, Okt, Nov, Des, Rata-rata
     * Rows: 25 Commodities
     *
     * @param  Collection<int, Commodity>  $commodities
     * @param  array<int, array{id: int, name: string, unit: string, current_het: float|null, monthly_prices: array<int, float|null>, is_above_het: array<int, bool>, yearly_average: float|null}>  $commodityRows
     * @param  array<int, array{average: float|null, above_het_count: int, recorded_count: int}>  $monthSummary
     */
    public function generateMonthlyHistoricalXlsx(string $marketName, int $year, Collection $commodities, array $commodityRows, array $monthSummary = []): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_mhist_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis bulanan.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Rata-rata Bulanan" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="28" customWidth="1"/>'
            .'<col min="3" max="3" width="10" customWidth="1"/>'
            .'<col min="4" max="4" width="14" customWidth="1"/>';

        for ($c = 5; $c <= 16; $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="14" customWidth="1"/>';
        }
        $sheetXml .= '<col min="17" max="17" width="16" customWidth="1"/>';
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS HARGA RATA-RATA BULANAN TINGKAT KONSUMEN - '.htmlspecialchars($marketName, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Tahun: '.$year.' (Januari s/d Desember) | Total Komoditas: '.count($commodityRows).' Komoditas';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Empty spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Column Headers
        $monthHeaders = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $sheetXml .= '<row r="4" ht="28" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Komoditas</t></is></c>'
            .'<c r="C4" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D4" s="1" t="inlineStr"><is><t>HET / HAP</t></is></c>';

        foreach ($monthHeaders as $idx => $mName) {
            $colLetter = $this->getColumnLetter(5 + $idx);
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.$mName.'</t></is></c>';
        }
        $sheetXml .= '<c r="Q4" s="1" t="inlineStr"><is><t>Rata-rata</t></is></c>';
        $sheetXml .= '</row>';

        // Commodity Rows starting at row 5
        $rowNum = 5;
        foreach ($commodityRows as $rIdx => $cRow) {
            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($rIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['name'], ENT_XML1).'</t></is></c>'
                .'<c r="C'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['unit'], ENT_XML1).'</t></is></c>';

            // HET column
            $het = $cRow['current_het'] ?? null;
            if ($het !== null && is_numeric($het) && $het > 0) {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2"><v>'.$het.'</v></c>';
            } else {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            // Month columns 1..12 (Cols E to P)
            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $price = $cRow['monthly_prices'][$m] ?? null;
                $isAbove = $cRow['is_above_het'][$m] ?? false;
                $cellStyle = $isAbove ? 4 : 2;

                if ($price !== null && is_numeric($price) && $price > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.$price.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            // Yearly Average (Col Q)
            $yearlyAvg = $cRow['yearly_average'] ?? null;
            if ($yearlyAvg !== null && is_numeric($yearlyAvg) && $yearlyAvg > 0) {
                $sheetXml .= '<c r="Q'.$rowNum.'" s="5"><v>'.$yearlyAvg.'</v></c>';
            } else {
                $sheetXml .= '<c r="Q'.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        // Summary Rows
        if (! empty($monthSummary)) {
            // Row: Rata-rata Semua Komoditas
            $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Rata-rata Semua Komoditas</t></is></c>'
                .'<c r="C'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="D'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';

            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $mAvg = $monthSummary[$m]['average'] ?? null;
                if ($mAvg !== null && is_numeric($mAvg) && $mAvg > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.$mAvg.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            $sheetXml .= '<c r="Q'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
            $sheetXml .= '</row>';
            $rowNum++;

            // Row: Jumlah Komoditas di Atas HET
            $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Jml Komoditas di Atas HET</t></is></c>'
                .'<c r="C'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="D'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';

            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $aboveCnt = $monthSummary[$m]['above_het_count'] ?? 0;
                $cellStyle = $aboveCnt > 0 ? 4 : 5;
                $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'" t="inlineStr"><is><t>'.$aboveCnt.' Komoditas</t></is></c>';
            }

            $sheetXml .= '<c r="Q'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for monthly historical price data in Calendar view (Bulan x Komoditas),
     * matching the Kalender table and PDF layout (without trailing Rata-rata column, with all 7 footer summary rows).
     *
     * @param  array<int, array{num: int, name: string}>  $months
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function generateMonthlyCalendarHistoricalXlsx(string $marketName, int $year, array $months, array $rows): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_mcal_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis bulanan kalender.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Kalender Bulanan" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="6">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="6">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE6F4F2"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $commCount = count($rows);
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="22" customWidth="1"/>';

        for ($i = 0; $i < $commCount; $i++) {
            $colIdx = 3 + $i;
            $sheetXml .= '<col min="'.$colIdx.'" max="'.$colIdx.'" width="16" customWidth="1"/>';
        }
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS HARGA RATA-RATA BULANAN SEMUA KOMODITI (KALENDER) - '.htmlspecialchars($marketName, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Tahun: '.$year.' (Januari s/d Desember) | Total Komoditas: '.$commCount.' Komoditas';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Empty spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Column Headers (No | Bulan (Year) | Commodity 1 (unit) ... Commodity N (unit))
        $sheetXml .= '<row r="4" ht="32" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Bulan ('.$year.')</t></is></c>';

        foreach ($rows as $idx => $cRow) {
            $colLetter = $this->getColumnLetter(3 + $idx);
            $headerText = ($cRow['name'] ?? '').' ('.($cRow['unit'] ?? '').')';
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.htmlspecialchars($headerText, ENT_XML1).'</t></is></c>';
        }
        $sheetXml .= '</row>';

        // Rows 5..16: Months (Januari .. Desember)
        $rowNum = 5;
        foreach ($months as $mIdx => $m) {
            $mNum = (int) $m['num'];
            $mName = (string) $m['name'];

            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($mIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($mName, ENT_XML1).'</t></is></c>';

            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $price = $cRow['monthly_prices'][$mNum] ?? null;
                $isAbove = ! empty($cRow['is_above_het'][$mNum]);
                $cellStyle = $isAbove ? 4 : 2;

                if ($price !== null && is_numeric($price) && (float) $price > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.(float) $price.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        // Footer Summary Rows (exact match with Kalender table & PDF)
        if ($commCount > 0) {
            // 1. Rata-rata Tahunan
            $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="6" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="6" t="inlineStr"><is><t>Rata-rata Tahunan</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['yearly_average'] ?? null;
                if ($val !== null && is_numeric($val) && (float) $val > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="6"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 1b. Rata-rata Tahun Lalu
            $prevYearLabel = $year - 1;
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Rata-rata Tahun '.$prevYearLabel.'</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['prev_year_average'] ?? null;
                if ($val !== null && is_numeric($val) && (float) $val > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 1c. % Naik/Turun vs Tahun Lalu
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>% Naik/Turun vs '.$prevYearLabel.'</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['yoy_change_pct'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $yoyNum = (float) $val;
                    $yoyText = ($yoyNum > 0 ? '+' : '').number_format($yoyNum, 2, ',', '.').'%';
                    $yoyStyle = $yoyNum > 0 ? 4 : ($yoyNum < 0 ? 7 : 5);
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$yoyStyle.'" t="inlineStr"><is><t>'.$yoyText.'</t></is></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 2. Harga HET/HAP
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Harga HET/HAP</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['current_het'] ?? null;
                if ($val !== null && is_numeric($val) && (float) $val > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 2b. % Naik/Turun vs HET/HAP
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>% Naik/Turun vs HET/HAP</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['het_diff_pct'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $pctNum = (float) $val;
                    $pctText = ($pctNum > 0 ? '+' : '').number_format($pctNum, 2, ',', '.').'%';
                    $pctStyle = $pctNum > 0 ? 4 : 7;
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$pctStyle.'" t="inlineStr"><is><t>'.$pctText.'</t></is></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 3. Nilai Min
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Nilai Min</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['min_price'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 4. Nilai Max
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Nilai Max</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['max_price'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 5. STDEV
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>STDEV</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['stdev'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.(float) $val.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 6. CV (%)
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="7" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="7" t="inlineStr"><is><t>CV (%)</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['cv'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $cvText = number_format((float) $val, 2, ',', '.').'%';
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="7" t="inlineStr"><is><t>'.$cvText.'</t></is></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="7" t="inlineStr"><is><t>-</t></is></c>';
                }
            }
            $sheetXml .= '</row>';
            $rowNum++;

            // 7. Target CV (Bapanas)
            $sheetXml .= '<row r="'.$rowNum.'" ht="21" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t></t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Target CV (Bapanas)</t></is></c>';
            foreach ($rows as $cIdx => $cRow) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $val = $cRow['target_cv'] ?? null;
                $text = $val !== null ? $val.'%' : '';
                $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>'.$text.'</t></is></c>';
            }
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for weekly historical price data of a month.
     * Columns: No, Komoditas, Satuan, HET/HAP, Minggu 1, Minggu 2, Minggu 3, Minggu 4, Minggu 5 (kalau ada), Rata-rata
     */
    public function generateWeeklyHistoricalXlsx(string $marketName, int $year, int $month, array $weeklyData): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_whist_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis mingguan.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Historis Mingguan" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="6">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF854D0E"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="6">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF08A"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="7">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="3" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="3" fontId="5" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $weeks = $weeklyData['weeks'] ?? [];
        $commodityRows = $weeklyData['commodity_rows'] ?? [];
        $monthName = $weeklyData['month_name'] ?? ('Bulan '.$month);

        $totalCols = 4 + count($weeks) + 1;
        $lastColLetter = $this->getColumnLetter($totalCols);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="28" customWidth="1"/>'
            .'<col min="3" max="3" width="10" customWidth="1"/>'
            .'<col min="4" max="4" width="14" customWidth="1"/>';

        for ($c = 5; $c <= $totalCols; $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="16" customWidth="1"/>';
        }
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS HARGA PANGAN MINGGUAN TINGKAT KONSUMEN - '.htmlspecialchars($marketName, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Periode: '.$monthName.' '.$year.' | Keterangan: Kuning = Melebihi HET 1-10%, Merah = Melebihi HET >10%';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Header
        $sheetXml .= '<row r="4" ht="28" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Komoditas</t></is></c>'
            .'<c r="C4" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D4" s="1" t="inlineStr"><is><t>HET / HAP</t></is></c>';

        foreach ($weeks as $idx => $wDef) {
            $colLetter = $this->getColumnLetter(5 + $idx);
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.htmlspecialchars($wDef['label'].' ('.$wDef['range_label'].')', ENT_XML1).'</t></is></c>';
        }
        $sheetXml .= '<c r="'.$lastColLetter.'4" s="1" t="inlineStr"><is><t>Rata-rata</t></is></c>';
        $sheetXml .= '</row>';

        // Data Rows
        $rowNum = 5;
        $weekSums = [];
        $weekCounts = [];
        $weekAboveCounts = [];
        $allMonthPrices = [];

        foreach ($commodityRows as $rIdx => $cRow) {
            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($rIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['name'], ENT_XML1).'</t></is></c>'
                .'<c r="C'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['unit'], ENT_XML1).'</t></is></c>';

            $het = $cRow['het'] ?? null;
            if ($het !== null && is_numeric($het) && $het > 0) {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2"><v>'.$het.'</v></c>';
            } else {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            foreach ($weeks as $wIdx => $wDef) {
                $wNum = $wDef['num'];
                $colLetter = $this->getColumnLetter(5 + $wIdx);
                $wInfo = $cRow['weeks'][$wNum] ?? null;
                $avg = $wInfo['average'] ?? null;
                $status = $wInfo['status'] ?? 'normal';

                $cellStyle = 2;
                if ($status === 'danger') {
                    $cellStyle = 5;
                    $weekAboveCounts[$wNum] = ($weekAboveCounts[$wNum] ?? 0) + 1;
                } elseif ($status === 'warning') {
                    $cellStyle = 4;
                    $weekAboveCounts[$wNum] = ($weekAboveCounts[$wNum] ?? 0) + 1;
                }

                if ($avg !== null && is_numeric($avg) && $avg > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.$avg.'</v></c>';
                    $weekSums[$wNum] = ($weekSums[$wNum] ?? 0) + $avg;
                    $weekCounts[$wNum] = ($weekCounts[$wNum] ?? 0) + 1;
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            // Month average
            $mAvg = $cRow['month_average'] ?? null;
            $mStatus = $cRow['month_status'] ?? 'normal';
            $mStyle = 6;
            if ($mStatus === 'danger') {
                $mStyle = 5;
            } elseif ($mStatus === 'warning') {
                $mStyle = 4;
            }

            if ($mAvg !== null && is_numeric($mAvg) && $mAvg > 0) {
                $sheetXml .= '<c r="'.$lastColLetter.$rowNum.'" s="'.$mStyle.'"><v>'.$mAvg.'</v></c>';
                $allMonthPrices[] = $mAvg;
            } else {
                $sheetXml .= '<c r="'.$lastColLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        // Summary Row 1: Rata-rata Keseluruhan
        $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
            .'<c r="A'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>'
            .'<c r="B'.$rowNum.'" s="6" t="inlineStr"><is><t>Rata-rata Keseluruhan</t></is></c>'
            .'<c r="C'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>'
            .'<c r="D'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';

        foreach ($weeks as $wIdx => $wDef) {
            $wNum = $wDef['num'];
            $colLetter = $this->getColumnLetter(5 + $wIdx);
            $wAvg = (!empty($weekCounts[$wNum])) ? round($weekSums[$wNum] / $weekCounts[$wNum], 0) : null;
            if ($wAvg !== null) {
                $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="6"><v>'.$wAvg.'</v></c>';
            } else {
                $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';
            }
        }

        $overallMonthAvg = !empty($allMonthPrices) ? round(array_sum($allMonthPrices) / count($allMonthPrices), 0) : null;
        if ($overallMonthAvg !== null) {
            $sheetXml .= '<c r="'.$lastColLetter.$rowNum.'" s="6"><v>'.$overallMonthAvg.'</v></c>';
        } else {
            $sheetXml .= '<c r="'.$lastColLetter.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';
        }
        $sheetXml .= '</row>';
        $rowNum++;

        // Summary Row 2: Jumlah Komoditas di Atas HET
        $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
            .'<c r="A'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>'
            .'<c r="B'.$rowNum.'" s="6" t="inlineStr"><is><t>Komoditas di Atas HET</t></is></c>'
            .'<c r="C'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>'
            .'<c r="D'.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';

        foreach ($weeks as $wIdx => $wDef) {
            $wNum = $wDef['num'];
            $colLetter = $this->getColumnLetter(5 + $wIdx);
            $aboveCnt = $weekAboveCounts[$wNum] ?? 0;
            $cellStyle = $aboveCnt > 0 ? 5 : 6;
            $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'" t="inlineStr"><is><t>'.$aboveCnt.' Komoditas</t></is></c>';
        }

        $sheetXml .= '<c r="'.$lastColLetter.$rowNum.'" s="6" t="inlineStr"><is><t>-</t></is></c>';
        $sheetXml .= '</row>';

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for historical monthly average producer commodity prices table (Jan - Dec).
     * Columns: No, Komoditas, Satuan, HAP Acuan, Jan, Feb, Mar, Apr, Mei, Jun, Jul, Agu, Sep, Okt, Nov, Des, Rata-rata
     * Rows: Producer Commodities
     *
     * @param  Collection<int, mixed>  $commodities
     * @param  array<int, array{id: int, name: string, unit: string, current_hap?: float|null, current_het?: float|null, monthly_prices: array<int, float|null>, is_below_hap?: array<int, bool>, yearly_average: float|null}>  $commodityRows
     * @param  array<int, array{average: float|null, below_hap_count?: int, above_het_count?: int, recorded_count: int}>  $monthSummary
     */
    public function generateProducerMonthlyHistoricalXlsx(string $marketName, int $year, Collection $commodities, array $commodityRows, array $monthSummary = []): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_pmhist_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis bulanan produsen.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Rata-rata Bulanan Produsen" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FFB45309"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFB45309"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="30" customWidth="1"/>'
            .'<col min="3" max="3" width="10" customWidth="1"/>'
            .'<col min="4" max="4" width="14" customWidth="1"/>';

        for ($c = 5; $c <= 16; $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="14" customWidth="1"/>';
        }
        $sheetXml .= '<col min="17" max="17" width="16" customWidth="1"/>';
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS HARGA RATA-RATA BULANAN TINGKAT PRODUSEN - '.htmlspecialchars($marketName, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Tahun: '.$year.' (Januari s/d Desember) | Sentra Produsen & Penggilingan Padi Indramayu';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Empty spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Column Headers
        $monthHeaders = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $sheetXml .= '<row r="4" ht="28" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Komoditas</t></is></c>'
            .'<c r="C4" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D4" s="1" t="inlineStr"><is><t>HAP Acuan</t></is></c>';

        foreach ($monthHeaders as $idx => $mName) {
            $colLetter = $this->getColumnLetter(5 + $idx);
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.$mName.'</t></is></c>';
        }
        $sheetXml .= '<c r="Q4" s="1" t="inlineStr"><is><t>Rata-rata</t></is></c>';
        $sheetXml .= '</row>';

        // Commodity Rows starting at row 5
        $rowNum = 5;
        foreach ($commodityRows as $rIdx => $cRow) {
            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($rIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['name'], ENT_XML1).'</t></is></c>'
                .'<c r="C'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($cRow['unit'], ENT_XML1).'</t></is></c>';

            // HAP column
            $hap = $cRow['current_hap'] ?? $cRow['current_het'] ?? null;
            if ($hap !== null && is_numeric($hap) && $hap > 0) {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2"><v>'.$hap.'</v></c>';
            } else {
                $sheetXml .= '<c r="D'.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            // Month columns 1..12 (Cols E to P)
            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $price = $cRow['monthly_prices'][$m] ?? null;
                $isBelow = $cRow['is_below_hap'][$m] ?? false;
                $cellStyle = $isBelow ? 4 : 2;

                if ($price !== null && is_numeric($price) && $price > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.$price.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            // Yearly Average (Col Q)
            $yearlyAvg = $cRow['yearly_average'] ?? null;
            if ($yearlyAvg !== null && is_numeric($yearlyAvg) && $yearlyAvg > 0) {
                $sheetXml .= '<c r="Q'.$rowNum.'" s="5"><v>'.$yearlyAvg.'</v></c>';
            } else {
                $sheetXml .= '<c r="Q'.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        // Summary Rows
        if (! empty($monthSummary)) {
            // Row: Rata-rata Semua Komoditas
            $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Rata-rata Semua Komoditas</t></is></c>'
                .'<c r="C'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="D'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';

            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $mAvg = $monthSummary[$m]['average'] ?? null;
                if ($mAvg !== null && is_numeric($mAvg) && $mAvg > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5"><v>'.$mAvg.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            $sheetXml .= '<c r="Q'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
            $sheetXml .= '</row>';
            $rowNum++;

            // Row: Jumlah Komoditas di Bawah HAP
            $sheetXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="B'.$rowNum.'" s="5" t="inlineStr"><is><t>Jml Komoditas di Bawah HAP</t></is></c>'
                .'<c r="C'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>'
                .'<c r="D'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';

            for ($m = 1; $m <= 12; $m++) {
                $colLetter = $this->getColumnLetter(4 + $m);
                $belowCnt = $monthSummary[$m]['below_hap_count'] ?? 0;
                $cellStyle = $belowCnt > 0 ? 4 : 5;
                $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'" t="inlineStr"><is><t>'.$belowCnt.' Komoditas</t></is></c>';
            }

            $sheetXml .= '<c r="Q'.$rowNum.'" s="5" t="inlineStr"><is><t>-</t></is></c>';
            $sheetXml .= '</row>';
            $rowNum++;
        }

        // Note row
        $sheetXml .= '<row r="'.$rowNum.'" ht="18" customHeight="1">'
            .'<c r="B'.$rowNum.'" s="0" t="inlineStr"><is><t>* Catatan: Sel berlatar merah menandakan harga rata-rata komoditas di bawah HAP acuan (Harga Acuan Pembelian Bapanas RI).</t></is></c>'
            .'</row>';

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for historical producer commodity prices table.
     * Columns: No, Tanggal, 6 Producer Commodities
     * Rows: Date 1..N
     *
     * @param  Collection<int, mixed>  $commodities
     * @param  array<int, array{date: string, formatted_date?: string, prices: array<int|string, float|int|null>, is_above_hap?: array<int|string, bool>}>  $rows
     */
    public function generateProducerHistoricalXlsx(string $startDate, string $endDate, Collection $commodities, array $rows): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_prod_hist_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk Excel historis produsen.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Historis Harga Produsen" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        // 5. xl/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FFB45309"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFB45309"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        // 6. xl/worksheets/sheet1.xml
        $totalCommodities = $commodities->count();
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="16" customWidth="1"/>';

        for ($c = 3; $c <= 2 + $totalCommodities; $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="22" customWidth="1"/>';
        }
        $sheetXml .= '</cols><sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>TABEL HISTORIS PERKEMBANGAN HARGA PANGAN TINGKAT PRODUSEN - KABUPATEN INDRAMAYU</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $periodLabel = 'Periode: '.$startDate.' s/d '.$endDate.' | Total Komoditas: '.$totalCommodities.' Komoditas (Gabah, Beras Giling, & Sapi Hidup)';
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>'.htmlspecialchars($periodLabel, ENT_XML1).'</t></is></c>'
            .'</row>';

        // Row 3: Empty spacer
        $sheetXml .= '<row r="3" ht="10" customHeight="1"/>';

        // Row 4: Column Headers
        $sheetXml .= '<row r="4" ht="28" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Tanggal</t></is></c>';

        foreach ($commodities as $idx => $comm) {
            $colLetter = $this->getColumnLetter(3 + $idx);
            $hdrText = $comm->name.' ('.$comm->unit.')';
            $sheetXml .= '<c r="'.$colLetter.'4" s="1" t="inlineStr"><is><t>'.htmlspecialchars($hdrText, ENT_XML1).'</t></is></c>';
        }
        $sheetXml .= '</row>';

        // Data Rows starting at row 5
        $rowNum = 5;
        foreach ($rows as $rIdx => $rowItem) {
            $dateStr = $rowItem['formatted_date'] ?? $rowItem['date'];
            $sheetXml .= '<row r="'.$rowNum.'" ht="20" customHeight="1">'
                .'<c r="A'.$rowNum.'" s="2"><v>'.($rIdx + 1).'</v></c>'
                .'<c r="B'.$rowNum.'" s="2" t="inlineStr"><is><t>'.htmlspecialchars($dateStr, ENT_XML1).'</t></is></c>';

            foreach ($commodities as $cIdx => $comm) {
                $colLetter = $this->getColumnLetter(3 + $cIdx);
                $price = $rowItem['prices'][$comm->id] ?? null;
                $isAbove = $rowItem['is_above_hap'][$comm->id] ?? ($rowItem['is_above_het'][$comm->id] ?? false);
                $cellStyle = $isAbove ? 4 : 2;

                if ($price !== null && is_numeric($price) && $price > 0) {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="'.$cellStyle.'"><v>'.$price.'</v></c>';
                } else {
                    $sheetXml .= '<c r="'.$colLetter.$rowNum.'" s="2" t="inlineStr"><is><t>-</t></is></c>';
                }
            }

            $sheetXml .= '</row>';
            $rowNum++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $content;
    }

    /**
     * Generate an Excel .xlsx binary string for producer prices template (6 commodities).
     *
     * @param  array<int|string, mixed>  $prices
     * @param  int|array<int, string>  $days
     */
    public function generateProducerXlsxTemplate(?string $selectedDate = null, array $prices = [], int|array $days = 1): string
    {
        $dates = $this->resolveDateRange($selectedDate, $days);
        $isMultiDay = count($dates) > 1;

        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_prod_tmpl_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk template Excel.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Template Harga Produsen" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFB45309"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $commodities = ProducerPrice::COMMODITIES;

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="36" customWidth="1"/>'
            .'<col min="3" max="3" width="10" customWidth="1"/>'
            .'<col min="4" max="4" width="18" customWidth="1"/>';

        for ($c = 5; $c < 5 + count($dates); $c++) {
            $sheetXml .= '<col min="'.$c.'" max="'.$c.'" width="18" customWidth="1"/>';
        }
        $notesColIdx = 5 + count($dates);
        $sheetXml .= '<col min="'.$notesColIdx.'" max="'.$notesColIdx.'" width="25" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>';

        // Header Row
        $sheetXml .= '<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Nama Komoditas Produsen</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>HAP Acuan (Rp)</t></is></c>';

        if (! $isMultiDay) {
            $sheetXml .= '<c r="E1" s="1" t="inlineStr"><is><t>Harga Produsen (Rp)</t></is></c>';
        } else {
            foreach ($dates as $idx => $dateStr) {
                $colLetter = $this->getColumnLetter(5 + $idx);
                $sheetXml .= '<c r="'.$colLetter.'1" s="1" t="inlineStr"><is><t>Tgl '.$dateStr.'</t></is></c>';
            }
        }
        $notesLetter = $this->getColumnLetter($notesColIdx);
        $sheetXml .= '<c r="'.$notesLetter.'1" s="1" t="inlineStr"><is><t>Catatan</t></is></c></row>';

        $rowIdx = 2;
        foreach ($commodities as $comm) {
            $orderNo = $comm['order'];
            $nameEsc = htmlspecialchars($comm['name'], ENT_XML1, 'UTF-8');
            $unitEsc = htmlspecialchars($comm['unit'], ENT_XML1, 'UTF-8');
            $hapVal = (float) $comm['hap'];

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$orderNo.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$nameEsc.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$unitEsc.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2"><v>'.$hapVal.'</v></c>';

            if (! $isMultiDay) {
                $val = $prices[$comm['key']] ?? null;
                $cellXml = ($val !== null && $val !== '')
                    ? '<c r="E'.$rowIdx.'" s="2"><v>'.((float) $val).'</v></c>'
                    : '<c r="E'.$rowIdx.'" s="2"/>';
                $sheetXml .= $cellXml;
            } else {
                foreach ($dates as $dIdx => $dateStr) {
                    $colLetter = $this->getColumnLetter(5 + $dIdx);
                    $val = $prices[$dateStr][$comm['key']] ?? null;
                    $cellXml = ($val !== null && $val !== '')
                        ? '<c r="'.$colLetter.$rowIdx.'" s="2"><v>'.((float) $val).'</v></c>'
                        : '<c r="'.$colLetter.$rowIdx.'" s="2"/>';
                    $sheetXml .= $cellXml;
                }
            }

            $sheetXml .= '<c r="'.$notesLetter.$rowIdx.'" s="2"/>'
                .'</row>';
            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file template XLSX produsen yang dibuat.');
        }

        return $content;
    }

    /**
     * Generate a CSV string for producer prices template.
     */
    public function generateProducerCsvTemplate(?string $selectedDate = null, array $prices = [], int|array $days = 1): string
    {
        $dates = $this->resolveDateRange($selectedDate, $days);
        $isMultiDay = count($dates) > 1;

        $output = "\xEF\xBB\xBF";

        if (! $isMultiDay) {
            $output .= "No;Nama Komoditas Produsen;Satuan;HAP Acuan (Rp);Harga Produsen (Rp);Catatan\r\n";
        } else {
            $dateHeaders = array_map(fn ($d) => "Tgl {$d}", $dates);
            $output .= 'No;Nama Komoditas Produsen;Satuan;HAP Acuan (Rp);'.implode(';', $dateHeaders).";Catatan\r\n";
        }

        $commodities = ProducerPrice::COMMODITIES;

        foreach ($commodities as $comm) {
            $line = [
                $comm['order'],
                '"'.str_replace('"', '""', $comm['name']).'"',
                $comm['unit'],
                $comm['hap'],
            ];

            if (! $isMultiDay) {
                $line[] = $prices[$comm['key']] ?? '';
            } else {
                foreach ($dates as $dateStr) {
                    $line[] = $prices[$dateStr][$comm['key']] ?? '';
                }
            }

            $line[] = '';
            $output .= implode(';', $line)."\r\n";
        }

        return $output;
    }

    /**
     * Match raw imported Excel/CSV rows to producer price fields.
     *
     * @param  array<int, array<int, string>>  $rawRows
     * @return array{matched: array<string, array<string, mixed>>, dates: array<int, string>, total_detected: int}
     */
    public function matchProducerPrices(array $rawRows, string $defaultDate, int $maxDays = 31): array
    {
        $commodities = ProducerPrice::COMMODITIES;
        $fieldKeyByOrder = [];
        foreach ($commodities as $c) {
            $fieldKeyByOrder[$c['order']] = $c['key'];
        }

        $resolveKey = function (string $text): ?string {
            $t = strtolower(preg_replace('/[^a-z0-9]/', '', $text));
            if (str_contains($t, 'gkp') && (str_contains($t, 'petani') || str_contains($t, 'tani'))) {
                return 'gkp_petani';
            }
            if (str_contains($t, 'gkp') && (str_contains($t, 'giling') || str_contains($t, 'penggilingan'))) {
                return 'gkp_penggilingan';
            }
            if (str_contains($t, 'gkg')) {
                return 'gkg_penggilingan';
            }
            if (str_contains($t, 'medium')) {
                return 'beras_medium_penggilingan';
            }
            if (str_contains($t, 'premium')) {
                return 'beras_premium_penggilingan';
            }
            if (str_contains($t, 'sapi')) {
                return 'sapi_hidup';
            }

            return null;
        };

        if (empty($rawRows)) {
            return ['matched' => [], 'dates' => [], 'total_detected' => 0];
        }

        // Check header row for dates
        $firstRow = $rawRows[0] ?? [];
        $headerDates = [];
        $isFirstRowHeader = false;

        foreach ($firstRow as $idx => $cell) {
            $extracted = $this->extractDateFromText($cell, $defaultDate);
            if ($extracted) {
                $headerDates[$idx] = $extracted;
                $isFirstRowHeader = true;
            } elseif (preg_match('/(nama|komoditas|harga|satuan|hap|gkp|gkg|beras|sapi)/i', $cell)) {
                $isFirstRowHeader = true;
            }
        }

        $dataRows = $isFirstRowHeader ? array_slice($rawRows, 1) : $rawRows;
        $matchedByDate = [];
        $totalDetected = 0;

        foreach ($dataRows as $rIdx => $row) {
            if (empty(array_filter($row, fn ($v) => trim($v) !== ''))) {
                continue;
            }

            // Determine which commodity this row corresponds to
            $matchedKey = null;
            foreach ($row as $cell) {
                $found = $resolveKey($cell);
                if ($found) {
                    $matchedKey = $found;
                    break;
                }
            }

            // Fallback by order number in column 0 or row index
            if (! $matchedKey && isset($row[0]) && is_numeric(trim($row[0]))) {
                $orderNum = (int) trim($row[0]);
                $matchedKey = $fieldKeyByOrder[$orderNum] ?? null;
            }

            if (! $matchedKey && isset($fieldKeyByOrder[$rIdx + 1])) {
                $matchedKey = $fieldKeyByOrder[$rIdx + 1];
            }

            if (! $matchedKey) {
                continue;
            }

            // Extract price for each date
            if (! empty($headerDates)) {
                foreach ($headerDates as $colIdx => $dateStr) {
                    $rawPrice = $row[$colIdx] ?? '';
                    $parsed = $this->parsePriceValue($rawPrice);
                    if ($parsed !== null && $parsed > 0) {
                        if (! isset($matchedByDate[$dateStr])) {
                            $matchedByDate[$dateStr] = ['recorded_date' => $dateStr];
                        }
                        $matchedByDate[$dateStr][$matchedKey] = $parsed;
                        $totalDetected++;
                    }
                }

                continue;
            }

            // Single price column fallback: col 4 or last numeric col
            $rawPrice = null;
            $notes = null;

            if (isset($row[4]) && $this->parsePriceValue($row[4]) !== null) {
                $rawPrice = $row[4];
                $notes = $row[5] ?? null;
            } elseif (isset($row[3]) && $this->parsePriceValue($row[3]) !== null) {
                $rawPrice = $row[3];
                $notes = $row[4] ?? null;
            } else {
                for ($c = count($row) - 1; $c >= 0; $c--) {
                    if ($this->parsePriceValue($row[$c]) !== null) {
                        $rawPrice = $row[$c];
                        break;
                    }
                }
            }

            $parsed = $this->parsePriceValue($rawPrice);
            if ($parsed !== null && $parsed > 0) {
                if (! isset($matchedByDate[$defaultDate])) {
                    $matchedByDate[$defaultDate] = ['recorded_date' => $defaultDate];
                }
                $matchedByDate[$defaultDate][$matchedKey] = $parsed;
                if ($notes && ! isset($matchedByDate[$defaultDate]['notes'])) {
                    $matchedByDate[$defaultDate]['notes'] = $notes;
                }
                $totalDetected++;
            }
        }

        $dates = array_keys($matchedByDate);
        sort($dates);

        return [
            'matched' => $matchedByDate,
            'dates' => $dates,
            'total_detected' => $totalDetected,
        ];
    }

    /**
     * Get Indonesian month name.
     */
    public function getIndonesianMonth(int $month): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return $months[$month] ?? "Bulan {$month}";
    }

    /**
     * Generate an Excel .xlsx binary string for Neraca Pangan Bulanan template.
     *
     * @param  Collection<int, FoodBalanceCommodity>  $commodities
     */
    public function generateFoodBalanceXlsxTemplate(Collection $commodities, int $year, int $month): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_neraca_tmpl_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk template Excel.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Neraca Pangan" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF047857"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $monthName = $this->getIndonesianMonth($month);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="28" customWidth="1"/>'
            .'<col min="3" max="3" width="12" customWidth="1"/>'
            .'<col min="4" max="4" width="18" customWidth="1"/>'
            .'<col min="5" max="5" width="18" customWidth="1"/>'
            .'<col min="6" max="6" width="18" customWidth="1"/>'
            .'<col min="7" max="7" width="18" customWidth="1"/>'
            .'<col min="8" max="8" width="16" customWidth="1"/>'
            .'<col min="9" max="9" width="25" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'
            .'<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Nama Komoditas</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>Produksi</t></is></c>'
            .'<c r="E1" s="1" t="inlineStr"><is><t>Ketersediaan</t></is></c>'
            .'<c r="F1" s="1" t="inlineStr"><is><t>Kebutuhan</t></is></c>'
            .'<c r="G1" s="1" t="inlineStr"><is><t>Selisih</t></is></c>'
            .'<c r="H1" s="1" t="inlineStr"><is><t>Keterangan</t></is></c>'
            .'<c r="I1" s="1" t="inlineStr"><is><t>Catatan</t></is></c>'
            .'</row>';

        $rowIdx = 2;
        foreach ($commodities as $idx => $comm) {
            $orderNo = $comm->order ?: ($idx + 1);
            $nameEsc = htmlspecialchars($comm->name, ENT_XML1, 'UTF-8');
            $unitEsc = htmlspecialchars($comm->unit, ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$orderNo.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$nameEsc.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$unitEsc.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2"><v>0</v></c>'
                .'<c r="E'.$rowIdx.'" s="2"><v>0</v></c>'
                .'<c r="F'.$rowIdx.'" s="2"><v>0</v></c>'
                .'<c r="G'.$rowIdx.'" s="2"><f>E'.$rowIdx.'-F'.$rowIdx.'</f><v>0</v></c>'
                .'<c r="H'.$rowIdx.'" s="2"><f>IF(G'.$rowIdx.'&lt;0,"Defisit","Surplus")</f><v>Surplus</v></c>'
                .'<c r="I'.$rowIdx.'" s="2"/>'
                .'</row>';
            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file template XLSX neraca yang dibuat.');
        }

        return $content;
    }

    /**
     * Generate a CSV string for Neraca Pangan template.
     *
     * @param  Collection<int, FoodBalanceCommodity>  $commodities
     */
    public function generateFoodBalanceCsvTemplate(Collection $commodities, int $year, int $month): string
    {
        $output = "\xEF\xBB\xBF";
        $output .= "No;Nama Komoditas;Satuan;Produksi;Ketersediaan;Kebutuhan;Catatan\r\n";

        foreach ($commodities as $idx => $comm) {
            $orderNo = $comm->order ?: ($idx + 1);
            $line = [
                $orderNo,
                '"'.str_replace('"', '""', $comm->name).'"',
                $comm->unit,
                '0',
                '0',
                '0',
                '',
            ];
            $output .= implode(';', $line)."\r\n";
        }

        return $output;
    }

    /**
     * Export completed monthly food balance to Excel.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function exportFoodBalanceXlsx(array $rows, int $year, int $month): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_neraca_exp_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file export.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Neraca Pangan '.$month.'-'.$year.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FF047857"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFDC2626"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF059669"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $monthName = $this->getIndonesianMonth($month);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="28" customWidth="1"/>'
            .'<col min="3" max="3" width="12" customWidth="1"/>'
            .'<col min="4" max="4" width="18" customWidth="1"/>'
            .'<col min="5" max="5" width="18" customWidth="1"/>'
            .'<col min="6" max="6" width="18" customWidth="1"/>'
            .'<col min="7" max="7" width="18" customWidth="1"/>'
            .'<col min="8" max="8" width="16" customWidth="1"/>'
            .'<col min="9" max="9" width="25" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'
            .'<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Nama Komoditas</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Satuan</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>Produksi</t></is></c>'
            .'<c r="E1" s="1" t="inlineStr"><is><t>Ketersediaan</t></is></c>'
            .'<c r="F1" s="1" t="inlineStr"><is><t>Kebutuhan</t></is></c>'
            .'<c r="G1" s="1" t="inlineStr"><is><t>Selisih</t></is></c>'
            .'<c r="H1" s="1" t="inlineStr"><is><t>Keterangan</t></is></c>'
            .'<c r="I1" s="1" t="inlineStr"><is><t>Catatan</t></is></c>'
            .'</row>';

        $rowIdx = 2;
        foreach ($rows as $idx => $r) {
            $no = $idx + 1;
            $name = htmlspecialchars((string) ($r['commodity_name'] ?? ''), ENT_XML1, 'UTF-8');
            $unit = htmlspecialchars((string) ($r['unit'] ?? 'Ton'), ENT_XML1, 'UTF-8');
            $prod = (float) ($r['produksi'] ?? 0);
            $ket = (float) ($r['ketersediaan'] ?? 0);
            $keb = (float) ($r['kebutuhan'] ?? 0);
            $sel = round($ket - $keb, 2);
            $status = $sel < 0 ? 'Defisit' : 'Surplus';
            $statusStyle = $status === 'Defisit' ? 4 : 5;
            $notes = htmlspecialchars((string) ($r['notes'] ?? ''), ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$no.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$name.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$unit.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2"><v>'.$prod.'</v></c>'
                .'<c r="E'.$rowIdx.'" s="2"><v>'.$ket.'</v></c>'
                .'<c r="F'.$rowIdx.'" s="2"><v>'.$keb.'</v></c>'
                .'<c r="G'.$rowIdx.'" s="2"><v>'.$sel.'</v></c>'
                .'<c r="H'.$rowIdx.'" s="'.$statusStyle.'" t="inlineStr"><is><t>'.$status.'</t></is></c>'
                .'<c r="I'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$notes.'</t></is></c>'
                .'</row>';
            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file export XLSX neraca.');
        }

        return $content;
    }

    /**
     * Match raw imported tabular rows to Food Balance Commodities.
     * Supports:
     * - Full table with headers (No, Nama, Satuan, Produksi, Ketersediaan, Kebutuhan, ...)
     * - Pure matrix with 3 columns (Produksi, Ketersediaan, Kebutuhan)
     * - Row matching by commodity name or order index
     *
     * @param  array<int, array<int, string>>  $rawRows
     * @param  Collection<int, FoodBalanceCommodity>  $commodities
     * @return array{
     *     matched: array<int, array{food_balance_commodity_id: int, commodity_name: string, produksi: float, ketersediaan: float, kebutuhan: float, selisih: float, keterangan: string, notes: ?string}>,
     *     skipped_count: int,
     *     total_detected: int
     * }
     */
    public function matchFoodBalanceRows(array $rawRows, Collection $commodities): array
    {
        if (empty($rawRows)) {
            return [
                'matched' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Clean commodities map for quick matching
        $normalizedCommodities = [];
        foreach ($commodities as $c) {
            $cleanName = strtolower(trim(preg_replace('/[^a-z0-9]/', '', $c->name)));
            $normalizedCommodities[$cleanName] = $c;
        }

        // Check if row 0 is header
        $firstRowText = strtolower(implode(' ', $rawRows[0] ?? []));
        $hasHeader = str_contains($firstRowText, 'komoditas')
            || str_contains($firstRowText, 'produksi')
            || str_contains($firstRowText, 'ketersediaan')
            || str_contains($firstRowText, 'kebutuhan')
            || str_contains($firstRowText, 'selisih')
            || str_contains($firstRowText, 'nama');

        $dataRows = $hasHeader ? array_slice($rawRows, 1) : $rawRows;
        // Filter empty rows
        $dataRows = array_values(array_filter($dataRows, function ($r) {
            foreach ($r as $val) {
                if (trim((string) $val) !== '') {
                    return true;
                }
            }

            return false;
        }));

        if (empty($dataRows)) {
            return [
                'matched' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Check if rows are pure numeric matrix (e.g. copied directly from 3 numbers columns: Produksi, Ketersediaan, Kebutuhan)
        $hasText = false;
        foreach ($dataRows as $r) {
            foreach ($r as $cVal) {
                $stripped = trim((string) $cVal);
                // If contains alphabets, it's not a pure number
                if (preg_match('/[a-zA-Z]/', $stripped)) {
                    $hasText = true;
                    break 2;
                }
            }
        }

        $matched = [];
        $skippedCount = 0;

        if (! $hasText) {
            // Pure numbers matrix: row 0..N mapped to commodity 0..N
            foreach ($dataRows as $idx => $row) {
                $commodity = $commodities->values()->get($idx);
                if (! $commodity) {
                    $skippedCount++;

                    continue;
                }

                $cVals = array_values(array_filter($row, fn ($v) => trim((string) $v) !== ''));
                $prod = isset($cVals[0]) ? (float) $this->parsePriceValue($cVals[0]) : 0;
                $ket = isset($cVals[1]) ? (float) $this->parsePriceValue($cVals[1]) : 0;
                $keb = isset($cVals[2]) ? (float) $this->parsePriceValue($cVals[2]) : 0;
                $sel = round($ket - $keb, 2);
                $status = $sel < 0 ? 'Defisit' : 'Surplus';

                $matched[] = [
                    'food_balance_commodity_id' => $commodity->id,
                    'commodity_name' => $commodity->name,
                    'produksi' => $prod,
                    'ketersediaan' => $ket,
                    'kebutuhan' => $keb,
                    'selisih' => $sel,
                    'keterangan' => $status,
                    'notes' => null,
                ];
            }

            return [
                'matched' => $matched,
                'skipped_count' => $skippedCount,
                'total_detected' => count($matched),
            ];
        }

        // Rows with commodity names
        foreach ($dataRows as $idx => $row) {
            $matchedCommodity = null;

            // Search for commodity name in cells
            foreach ($row as $cell) {
                $cleanCell = strtolower(trim(preg_replace('/[^a-z0-9]/', '', (string) $cell)));
                if (empty($cleanCell)) {
                    continue;
                }

                if (isset($normalizedCommodities[$cleanCell])) {
                    $matchedCommodity = $normalizedCommodities[$cleanCell];
                    break;
                }

                // Partial match
                foreach ($normalizedCommodities as $nName => $cObj) {
                    if (str_contains($cleanCell, $nName) || str_contains($nName, $cleanCell)) {
                        $matchedCommodity = $cObj;
                        break 2;
                    }
                }
            }

            // Fallback by order number in column 0 or row index
            if (! $matchedCommodity && isset($row[0]) && is_numeric(trim($row[0]))) {
                $orderNum = (int) trim($row[0]);
                $matchedCommodity = $commodities->firstWhere('order', $orderNum);
            }

            if (! $matchedCommodity) {
                $matchedCommodity = $commodities->values()->get($idx);
            }

            if (! $matchedCommodity) {
                $skippedCount++;

                continue;
            }

            // Extract numeric values from the row
            $numbers = [];
            $notes = null;

            foreach ($row as $cIdx => $cell) {
                $pVal = $this->parsePriceValue((string) $cell);
                if ($pVal !== null) {
                    $numbers[] = $pVal;
                } elseif (strlen(trim((string) $cell)) > 1 && ! is_numeric(trim((string) $cell))) {
                    // Possible note if far to the right
                    if ($cIdx >= 6) {
                        $notes = trim((string) $cell);
                    }
                }
            }

            // If header was present, typically Produksi = col 3, Ketersediaan = col 4, Kebutuhan = col 5
            // Or from collected numbers:
            $prod = 0;
            $ket = 0;
            $keb = 0;

            if (isset($row[3], $row[4], $row[5]) && is_numeric($this->parsePriceValue($row[3])) && is_numeric($this->parsePriceValue($row[4]))) {
                $prod = (float) $this->parsePriceValue($row[3]);
                $ket = (float) $this->parsePriceValue($row[4]);
                $keb = (float) $this->parsePriceValue($row[5]);
            } elseif (count($numbers) >= 3) {
                // If there's an order number at index 0
                if (isset($row[0]) && is_numeric(trim($row[0])) && count($numbers) >= 4) {
                    $prod = (float) $numbers[1];
                    $ket = (float) $numbers[2];
                    $keb = (float) $numbers[3];
                } else {
                    $prod = (float) $numbers[0];
                    $ket = (float) $numbers[1];
                    $keb = (float) $numbers[2];
                }
            } elseif (count($numbers) == 2) {
                $ket = (float) $numbers[0];
                $keb = (float) $numbers[1];
            } elseif (count($numbers) == 1) {
                $ket = (float) $numbers[0];
            }

            $sel = round($ket - $keb, 2);
            $status = $sel < 0 ? 'Defisit' : 'Surplus';

            $matched[] = [
                'food_balance_commodity_id' => $matchedCommodity->id,
                'commodity_name' => $matchedCommodity->name,
                'produksi' => $prod,
                'ketersediaan' => $ket,
                'kebutuhan' => $keb,
                'selisih' => $sel,
                'keterangan' => $status,
                'notes' => $notes,
            ];
        }

        return [
            'matched' => $matched,
            'skipped_count' => $skippedCount,
            'total_detected' => count($matched),
        ];
    }

    /**
     * Generate an Excel .xlsx binary string for SKPG 31 Kecamatan template.
     *
     * @param  array<string, mixed>  $existingData
     */
    public function generateSkpgXlsxTemplate(int $year, int $month, array $existingData = []): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_skpg_tmpl_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk template Excel SKPG.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="SKPG '.$month.'-'.$year.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><i/><sz val="9"/><color rgb="FF6B7280"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE6F4EA"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="22" customWidth="1"/>'
            .'<col min="3" max="3" width="14" customWidth="1"/>'
            .'<col min="4" max="4" width="18" customWidth="1"/>'
            .'<col min="5" max="5" width="18" customWidth="1"/>'
            .'<col min="6" max="6" width="18" customWidth="1"/>'
            .'<col min="7" max="7" width="18" customWidth="1"/>'
            .'<col min="8" max="8" width="18" customWidth="1"/>'
            .'<col min="9" max="9" width="18" customWidth="1"/>'
            .'<col min="10" max="10" width="18" customWidth="1"/>'
            .'<col min="11" max="11" width="30" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'
            .'<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Kecamatan</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Kode BPS</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>IK (Ketersediaan)</t></is></c>'
            .'<c r="E1" s="1" t="inlineStr"><is><t>IA (Akses)</t></is></c>'
            .'<c r="F1" s="1" t="inlineStr"><is><t>IP (Pemanfaatan)</t></is></c>'
            .'<c r="G1" s="1" t="inlineStr"><is><t>IKB (Komposit)</t></is></c>'
            .'<c r="H1" s="1" t="inlineStr"><is><t>Potensi Kering</t></is></c>'
            .'<c r="I1" s="1" t="inlineStr"><is><t>Potensi Basah</t></is></c>'
            .'<c r="J1" s="1" t="inlineStr"><is><t>Kondisi Iklim</t></is></c>'
            .'<c r="K1" s="1" t="inlineStr"><is><t>Keterangan</t></is></c>'
            .'</row>';

        $rowIdx = 2;
        foreach (Skpg::KECAMATAN_LIST as $idx => $kecName) {
            $orderNo = $idx + 1;
            $code = Skpg::KECAMATAN_CODES[$kecName] ?? '';
            $norm = Skpg::normalizeName($kecName);
            $rec = $existingData[$norm] ?? null;

            $ik = $rec['ik'] ?? Skpg::STATUS_AMAN;
            $ia = $rec['ia'] ?? Skpg::STATUS_AMAN;
            $ip = $rec['ip'] ?? Skpg::STATUS_AMAN;
            $ikb = $rec['ikb'] ?? Skpg::STATUS_AMAN;
            $potKering = $rec['potensi_kering'] ?? Skpg::STATUS_AMAN;
            $potBasah = $rec['potensi_basah'] ?? Skpg::STATUS_AMAN;
            $kondIklim = $rec['kondisi_iklim'] ?? Skpg::STATUS_AMAN;
            $ket = htmlspecialchars($rec['keterangan'] ?? '', ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$orderNo.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$kecName.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$code.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ik.'</t></is></c>'
                .'<c r="E'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ia.'</t></is></c>'
                .'<c r="F'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ip.'</t></is></c>'
                .'<c r="G'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ikb.'</t></is></c>'
                .'<c r="H'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$potKering.'</t></is></c>'
                .'<c r="I'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$potBasah.'</t></is></c>'
                .'<c r="J'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$kondIklim.'</t></is></c>'
                .'<c r="K'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ket.'</t></is></c>'
                .'</row>';
            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file template XLSX SKPG.');
        }

        return $content;
    }

    /**
     * Generate a CSV string for SKPG template.
     *
     * @param  array<string, mixed>  $existingData
     */
    public function generateSkpgCsvTemplate(int $year, int $month, array $existingData = []): string
    {
        $output = "\xEF\xBB\xBF";
        $output .= "No;Kecamatan;Kode BPS;IK;IA;IP;IKB;Potensi Kering;Potensi Basah;Kondisi Iklim;Keterangan\r\n";

        foreach (Skpg::KECAMATAN_LIST as $idx => $kecName) {
            $orderNo = $idx + 1;
            $code = Skpg::KECAMATAN_CODES[$kecName] ?? '';
            $norm = Skpg::normalizeName($kecName);
            $rec = $existingData[$norm] ?? null;

            $ik = $rec['ik'] ?? Skpg::STATUS_AMAN;
            $ia = $rec['ia'] ?? Skpg::STATUS_AMAN;
            $ip = $rec['ip'] ?? Skpg::STATUS_AMAN;
            $ikb = $rec['ikb'] ?? Skpg::STATUS_AMAN;
            $potKering = $rec['potensi_kering'] ?? Skpg::STATUS_AMAN;
            $potBasah = $rec['potensi_basah'] ?? Skpg::STATUS_AMAN;
            $kondIklim = $rec['kondisi_iklim'] ?? Skpg::STATUS_AMAN;
            $ket = str_replace('"', '""', $rec['keterangan'] ?? '');

            $line = [
                $orderNo,
                $kecName,
                $code,
                $ik,
                $ia,
                $ip,
                $ikb,
                $potKering,
                $potBasah,
                $kondIklim,
                "\"{$ket}\"",
            ];
            $output .= implode(';', $line)."\r\n";
        }

        return $output;
    }

    /**
     * Export completed monthly SKPG data to Excel.
     *
     * @param  array<int, array<string, mixed>>  $records
     */
    public function exportSkpgXlsx(int $year, int $month, array $records): string
    {
        $byKec = [];
        foreach ($records as $r) {
            $norm = Skpg::normalizeName($r['kecamatan'] ?? '');
            $byKec[$norm] = $r;
        }

        return $this->generateSkpgXlsxTemplate($year, $month, $byKec);
    }

    /**
     * Match and parse SKPG rows from Excel/CSV.
     * Supports full 11-column template, 8-column format (Kecamatan + 7 Status),
     * or sequential 7 status columns.
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{matched: array<int, array<string, mixed>>, skipped_count: int, total_detected: int}
     */
    public function matchSkpgRows(array $rawRows): array
    {
        if (empty($rawRows)) {
            return [
                'matched' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Clean kecamatan map for fast lookup
        $kecLookup = [];
        foreach (Skpg::KECAMATAN_LIST as $idx => $name) {
            $clean = strtoupper(trim(preg_replace('/[^A-Za-z0-9]/', '', $name)));
            $kecLookup[$clean] = $name;
        }
        $kecLookup['TERISI'] = 'TRISI';
        $kecLookup['KECTERISI'] = 'TRISI';
        $kecLookup['KECTRISI'] = 'TRISI';

        // Check if row 0 or 1 is header
        $headerKeywords = ['kecamatan', 'ketersediaan', 'komposit', 'ikb', 'akses', 'pemanfaatan', 'potensi'];
        $dataRows = [];

        foreach ($rawRows as $rIdx => $row) {
            $rowStr = strtolower(implode(' ', array_map('strval', $row)));
            $isHeader = false;
            foreach ($headerKeywords as $kw) {
                if (str_contains($rowStr, $kw)) {
                    $isHeader = true;
                    break;
                }
            }
            if ($isHeader && $rIdx <= 2) {
                continue;
            }

            // Check if non-empty
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if ($hasContent) {
                $dataRows[] = $row;
            }
        }

        if (empty($dataRows)) {
            return [
                'matched' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        $matched = [];
        $skippedCount = 0;
        $matchedKecamatans = [];

        foreach ($dataRows as $rowIdx => $row) {
            $cells = array_values(array_map(fn ($c) => trim((string) $c), $row));

            // 1. Identify Kecamatan
            $foundKec = null;

            // Search by kecamatan name or code in cells
            foreach ($cells as $cell) {
                $cleanCell = strtoupper(trim(preg_replace('/[^A-Za-z0-9]/', '', $cell)));
                if (isset($kecLookup[$cleanCell])) {
                    $foundKec = $kecLookup[$cleanCell];
                    break;
                }

                // Check BPS code match
                if (preg_match('/^3212\d{3}$/', $cell)) {
                    foreach (Skpg::KECAMATAN_CODES as $kName => $kCode) {
                        if ($kCode === $cell) {
                            $foundKec = $kName;
                            break 2;
                        }
                    }
                }
            }

            // If not found by name/code, check if first cell is row number (1-31)
            if (! $foundKec && isset($cells[0]) && is_numeric($cells[0])) {
                $num = (int) $cells[0];
                if ($num >= 1 && $num <= count(Skpg::KECAMATAN_LIST)) {
                    $foundKec = Skpg::KECAMATAN_LIST[$num - 1] ?? null;
                }
            }

            // Fallback by sequential line order if still within 31
            if (! $foundKec && $rowIdx < count(Skpg::KECAMATAN_LIST)) {
                $candidate = Skpg::KECAMATAN_LIST[$rowIdx];
                if (! in_array($candidate, $matchedKecamatans, true)) {
                    $foundKec = $candidate;
                }
            }

            if (! $foundKec) {
                $skippedCount++;

                continue;
            }

            // 2. Extract Statuses
            // Remove row number, subdistrict name, and code cells from status candidates
            $statusCandidates = [];
            $keterangan = null;

            foreach ($cells as $cIdx => $cell) {
                $cleanCell = strtoupper(trim(preg_replace('/[^A-Za-z0-9]/', '', $cell)));

                // Skip if this cell is the subdistrict name or code or row index
                if ($cell === $foundKec || isset($kecLookup[$cleanCell]) && $kecLookup[$cleanCell] === $foundKec) {
                    continue;
                }
                if (preg_match('/^3212\d{3}$/', $cell)) {
                    continue;
                }
                if ($cIdx === 0 && is_numeric($cell) && (int) $cell <= 31) {
                    continue;
                }

                // Check if this looks like a status value
                $isStatus = in_array(strtoupper($cell), Skpg::ALL_STATUSES, true)
                    || in_array(strtoupper($cell), ['HIJAU', 'KUNING', 'MERAH', 'ORANGE', 'JINGGA', 'NORMAL', '1', '2', '3', '4'], true);

                if ($isStatus) {
                    $statusCandidates[] = $cell;
                } elseif (strlen($cell) > 2) {
                    // Possible keterangan if cell is at the end
                    $keterangan = $cell;
                }
            }

            // Map the 7 statuses: IK, IA, IP, IKB, Potensi Kering, Potensi Basah, Kondisi Iklim
            $ik = $this->normalizeFoodSecurityStatus($statusCandidates[0] ?? null);
            $ia = $this->normalizeFoodSecurityStatus($statusCandidates[1] ?? null);
            $ip = $this->normalizeFoodSecurityStatus($statusCandidates[2] ?? null);
            $ikb = $this->normalizeFoodSecurityStatus($statusCandidates[3] ?? null);
            $potKering = $this->normalizeClimateStatus($statusCandidates[4] ?? null);
            $potBasah = $this->normalizeClimateStatus($statusCandidates[5] ?? null);
            $kondIklim = $this->normalizeClimateStatus($statusCandidates[6] ?? null);

            $matched[] = [
                'kecamatan' => $foundKec,
                'kode_kecamatan' => Skpg::KECAMATAN_CODES[$foundKec] ?? '',
                'ik' => $ik,
                'ia' => $ia,
                'ip' => $ip,
                'ikb' => $ikb,
                'potensi_kering' => $potKering,
                'potensi_basah' => $potBasah,
                'kondisi_iklim' => $kondIklim,
                'keterangan' => $keterangan,
            ];

            $matchedKecamatans[] = $foundKec;
        }

        return [
            'matched' => $matched,
            'skipped_count' => $skippedCount,
            'total_detected' => count($matched),
        ];
    }

    /**
     * Normalize food security status (IK, IA, IP, IKB): AMAN, WASPADA, RENTAN.
     */
    public function normalizeFoodSecurityStatus(mixed $val): string
    {
        if ($val === null) {
            return Skpg::STATUS_AMAN;
        }

        $upper = strtoupper(trim((string) $val));

        if (in_array($upper, Skpg::STATUS_LIST, true)) {
            return $upper;
        }

        if ($upper === '1' || str_contains($upper, 'AMAN') || str_contains($upper, 'HIJAU')) {
            return Skpg::STATUS_AMAN;
        }
        if ($upper === '2' || str_contains($upper, 'WASPADA') || str_contains($upper, 'KUNING')) {
            return Skpg::STATUS_WASPADA;
        }
        if ($upper === '3' || str_contains($upper, 'RENTAN') || str_contains($upper, 'MERAH')) {
            return Skpg::STATUS_RENTAN;
        }

        return Skpg::STATUS_AMAN;
    }

    /**
     * Normalize climate status (Potensi Kering, Potensi Basah, Kondisi Iklim): AMAN, WASPADA, SIAGA, AWAS.
     */
    public function normalizeClimateStatus(mixed $val): string
    {
        if ($val === null) {
            return Skpg::STATUS_AMAN;
        }

        $upper = strtoupper(trim((string) $val));

        if (in_array($upper, Skpg::CLIMATE_STATUS_LIST, true)) {
            return $upper;
        }

        if ($upper === '1' || str_contains($upper, 'AMAN') || str_contains($upper, 'HIJAU') || str_contains($upper, 'NORMAL')) {
            return Skpg::STATUS_AMAN;
        }
        if ($upper === '2' || str_contains($upper, 'WASPADA') || str_contains($upper, 'KUNING')) {
            return Skpg::STATUS_WASPADA;
        }
        if ($upper === '3' || str_contains($upper, 'SIAGA') || str_contains($upper, 'ORANGE') || str_contains($upper, 'JINGGA')) {
            return Skpg::STATUS_SIAGA;
        }
        if ($upper === '4' || str_contains($upper, 'AWAS') || str_contains($upper, 'MERAH') || str_contains($upper, 'BAHAYA')) {
            return Skpg::STATUS_AWAS;
        }

        return Skpg::STATUS_AMAN;
    }

    /**
     * Export CPPD transactions history to Excel (.xlsx).
     *
     * @param  array<int, array{tanggal: string, status: string, status_label: string, kecamatan: string, desa: string, jumlah: float, keterangan: ?string}>  $transactions
     * @param  array{stok_awal: float, total_pengadaan: float, total_penyaluran: float, total_addendum: float, stok_akhir: float}  $summary
     */
    public function exportCppdXlsx(array $transactions, int $year, array $summary): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_cppd_exp_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file export CPPD.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="CPPD '.$year.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="6">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFE11D48"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF059669"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFD97706"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="7">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="7">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="5" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="14" customWidth="1"/>'
            .'<col min="3" max="3" width="16" customWidth="1"/>'
            .'<col min="4" max="4" width="22" customWidth="1"/>'
            .'<col min="5" max="5" width="22" customWidth="1"/>'
            .'<col min="6" max="6" width="18" customWidth="1"/>'
            .'<col min="7" max="7" width="35" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>';

        // Row 1: Title
        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>LAPORAN RIWAYAT TRANSAKSI CADANGAN PANGAN PEMERINTAH DAERAH (CPPD)</t></is></c>'
            .'</row>';

        // Row 2: Subtitle
        $sheetXml .= '<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>Pemerintah Kabupaten Indramayu - Dinas Ketahanan Pangan dan Pertanian | Tahun Anggaran '.$year.'</t></is></c>'
            .'</row>';

        // Row 4-9: Ringkasan Neraca
        $sheetXml .= '<row r="4" ht="18" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>Metrik Ringkasan Neraca</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Jumlah (Kg)</t></is></c>'
            .'</row>'
            .'<row r="5"><c r="A5" s="2" t="inlineStr"><is><t>Stok Awal Tahun</t></is></c><c r="B5" s="2"><v>'.(float) ($summary['stok_awal'] ?? 0).'</v></c></row>'
            .'<row r="6"><c r="A6" s="2" t="inlineStr"><is><t>Total Pengadaan</t></is></c><c r="B6" s="2"><v>'.(float) ($summary['total_pengadaan'] ?? 0).'</v></c></row>'
            .'<row r="7"><c r="A7" s="2" t="inlineStr"><is><t>Total Penyaluran</t></is></c><c r="B7" s="2"><v>'.(float) ($summary['total_penyaluran'] ?? 0).'</v></c></row>'
            .'<row r="8"><c r="A8" s="2" t="inlineStr"><is><t>Total Addendum</t></is></c><c r="B8" s="2"><v>'.(float) ($summary['total_addendum'] ?? 0).'</v></c></row>'
            .'<row r="9"><c r="A9" s="1" t="inlineStr"><is><t>Stok Akhir CPPD</t></is></c><c r="B9" s="1"><v>'.(float) ($summary['stok_akhir'] ?? 0).'</v></c></row>';

        // Row 11: Table Header
        $sheetXml .= '<row r="11" ht="24" customHeight="1">'
            .'<c r="A11" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B11" s="1" t="inlineStr"><is><t>Tanggal</t></is></c>'
            .'<c r="C11" s="1" t="inlineStr"><is><t>Jenis Mutasi</t></is></c>'
            .'<c r="D11" s="1" t="inlineStr"><is><t>Kecamatan</t></is></c>'
            .'<c r="E11" s="1" t="inlineStr"><is><t>Desa</t></is></c>'
            .'<c r="F11" s="1" t="inlineStr"><is><t>Volume (Kg)</t></is></c>'
            .'<c r="G11" s="1" t="inlineStr"><is><t>Keterangan</t></is></c>'
            .'</row>';

        $rowIdx = 12;
        $totalVolume = 0;
        foreach ($transactions as $idx => $t) {
            $no = $idx + 1;
            $tgl = htmlspecialchars((string) ($t['tanggal'] ?? ''), ENT_XML1, 'UTF-8');
            $status = (string) ($t['status'] ?? '');
            $statusLabel = htmlspecialchars((string) ($t['status_label'] ?? ucfirst($status)), ENT_XML1, 'UTF-8');
            $statusStyle = match ($status) {
                'penyaluran' => 4,
                'pengadaan' => 5,
                'addendum' => 6,
                default => 2,
            };
            $kec = htmlspecialchars((string) ($t['kecamatan'] ?? ''), ENT_XML1, 'UTF-8');
            $desa = htmlspecialchars((string) ($t['desa'] ?? ''), ENT_XML1, 'UTF-8');
            $volume = (float) ($t['jumlah'] ?? 0);
            $totalVolume += $volume;
            $ket = htmlspecialchars((string) ($t['keterangan'] ?? ''), ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$no.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$tgl.'</t></is></c>'
                .'<c r="C'.$rowIdx.'" s="'.$statusStyle.'" t="inlineStr"><is><t>'.$statusLabel.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$kec.'</t></is></c>'
                .'<c r="E'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$desa.'</t></is></c>'
                .'<c r="F'.$rowIdx.'" s="2"><v>'.$volume.'</v></c>'
                .'<c r="G'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ket.'</t></is></c>'
                .'</row>';
            $rowIdx++;
        }

        // Summary row
        $sheetXml .= '<row r="'.$rowIdx.'" ht="20" customHeight="1">'
            .'<c r="A'.$rowIdx.'" s="1" t="inlineStr"><is><t>Total</t></is></c>'
            .'<c r="B'.$rowIdx.'" s="1"/>'
            .'<c r="C'.$rowIdx.'" s="1"/>'
            .'<c r="D'.$rowIdx.'" s="1"/>'
            .'<c r="E'.$rowIdx.'" s="1"/>'
            .'<c r="F'.$rowIdx.'" s="1"><v>'.$totalVolume.'</v></c>'
            .'<c r="G'.$rowIdx.'" s="1" t="inlineStr"><is><t>Akumulasi Volume Transaksi</t></is></c>'
            .'</row>';

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file export CPPD XLSX.');
        }

        return $content;
    }

    /**
     * Export CPPD monthly distribution matrix per village to Excel (.xlsx), supporting Triwulan & Semester columns.
     *
     * @param  array<int, array{kecamatan: string, desa: string, total_penyaluran: float, monthly_penyaluran: array<int, float>}>  $villages
     * @param  array{stok_awal: float, total_pengadaan: float, total_penyaluran: float, total_addendum: float, stok_akhir: float}  $summary
     */
    public function exportCppdMonthlyXlsx(array $villages, int $year, array $summary, string $periodMode = 'default'): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_cppd_m_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file export CPPD bulanan.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Penyaluran Bulanan '.$year.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $columns = [];
        for ($m = 1; $m <= 12; $m++) {
            $columns[] = ['type' => 'month', 'label' => $monthNames[$m], 'months' => [$m]];
            if ($periodMode === 'triwulan' && $m % 3 === 0) {
                $q = intdiv($m, 3);
                $columns[] = ['type' => 'subtotal', 'label' => "Total Triwulan {$q}", 'months' => [$m - 2, $m - 1, $m]];
            } elseif ($periodMode === 'semester' && $m % 6 === 0) {
                $s = intdiv($m, 6);
                $columns[] = ['type' => 'subtotal', 'label' => "Total Semester {$s}", 'months' => range($m - 5, $m)];
            }
        }
        $columns[] = ['type' => 'total', 'label' => 'Total', 'months' => range(1, 12)];

        $totalCols = 2 + count($columns);
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="26" customWidth="1"/>'
            .'<col min="2" max="2" width="20" customWidth="1"/>'
            .'<col min="3" max="'.$totalCols.'" width="16" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>';

        $modeLabel = $periodMode === 'triwulan'
            ? ' (Filter Triwulan)'
            : ($periodMode === 'semester' ? ' (Filter Semester)' : '');

        $sheetXml .= '<row r="1" ht="24" customHeight="1">'
            .'<c r="A1" s="3" t="inlineStr"><is><t>LAPORAN PENYALURAN CPPD BULANAN PER DESA TAHUN '.$year.$modeLabel.'</t></is></c>'
            .'</row>'
            .'<row r="2" ht="18" customHeight="1">'
            .'<c r="A2" s="0" t="inlineStr"><is><t>Pemerintah Kabupaten Indramayu - Dinas Ketahanan Pangan dan Pertanian (Satuan: Kg)</t></is></c>'
            .'</row>';

        // Header row at row 4
        $sheetXml .= '<row r="4" ht="24" customHeight="1">'
            .'<c r="A4" s="1" t="inlineStr"><is><t>Nama Desa</t></is></c>'
            .'<c r="B4" s="1" t="inlineStr"><is><t>Kecamatan</t></is></c>';

        foreach ($columns as $cIdx => $col) {
            $letter = $this->getColumnLetter(3 + $cIdx);
            $lbl = htmlspecialchars($col['label'], ENT_XML1, 'UTF-8');
            $sheetXml .= '<c r="'.$letter.'4" s="1" t="inlineStr"><is><t>'.$lbl.'</t></is></c>';
        }
        $sheetXml .= '</row>';

        $rowIdx = 5;
        $colTotals = array_fill(0, count($columns), 0.0);

        foreach ($villages as $v) {
            $desa = htmlspecialchars('Desa '.($v['desa'] ?? ''), ENT_XML1, 'UTF-8');
            $kec = htmlspecialchars((string) ($v['kecamatan'] ?? ''), ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$desa.'</t></is></c>'
                .'<c r="B'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$kec.'</t></is></c>';

            foreach ($columns as $cIdx => $col) {
                $letter = $this->getColumnLetter(3 + $cIdx);
                $val = 0.0;
                foreach ($col['months'] as $mNum) {
                    $val += (float) ($v['monthly_penyaluran'][$mNum] ?? 0);
                }
                $val = round($val, 2);
                $colTotals[$cIdx] = round($colTotals[$cIdx] + $val, 2);
                $style = $col['type'] !== 'month' ? 4 : 2;
                $sheetXml .= '<c r="'.$letter.$rowIdx.'" s="'.$style.'"><v>'.$val.'</v></c>';
            }

            $sheetXml .= '</row>';
            $rowIdx++;
        }

        // Footer Total row
        $sheetXml .= '<row r="'.$rowIdx.'" ht="22" customHeight="1">'
            .'<c r="A'.$rowIdx.'" s="1" t="inlineStr"><is><t>TOTAL KESELURUHAN</t></is></c>'
            .'<c r="B'.$rowIdx.'" s="1" t="inlineStr"><is><t>'.count($villages).' Desa</t></is></c>';

        foreach ($colTotals as $cIdx => $totVal) {
            $letter = $this->getColumnLetter(3 + $cIdx);
            $sheetXml .= '<c r="'.$letter.$rowIdx.'" s="1"><v>'.$totVal.'</v></c>';
        }
        $sheetXml .= '</row>';

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file export CPPD bulanan XLSX.');
        }

        return $content;
    }

    /**
     * Generate Excel .xlsx template for FSVA (317 Desa/Kelurahan se-Kabupaten Indramayu).
     *
     * @param  array<string, mixed>  $existingData
     */
    public function generateFsvaXlsxTemplate(int $year, array $existingData = []): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dkpp_fsva_tmpl_');
        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat temporary file untuk template Excel FSVA.');
        }

        @unlink($tempFile);
        $zipPath = $tempFile.'.xlsx';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal menginisialisasi file XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
        $zip->addFromString('_rels/.rels', $rootRels);

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="FSVA '.$year.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
        $zip->addFromString('xl/workbook.xml', $workbook);

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FF006565"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF006565"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            .'</cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
        $zip->addFromString('xl/styles.xml', $styles);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="6" customWidth="1"/>'
            .'<col min="2" max="2" width="10" customWidth="1"/>'
            .'<col min="3" max="3" width="18" customWidth="1"/>'
            .'<col min="4" max="4" width="22" customWidth="1"/>'
            .'<col min="5" max="5" width="12" customWidth="1"/>'
            .'<col min="6" max="6" width="12" customWidth="1"/>'
            .'<col min="7" max="7" width="12" customWidth="1"/>'
            .'<col min="8" max="8" width="14" customWidth="1"/>'
            .'<col min="9" max="9" width="12" customWidth="1"/>'
            .'<col min="10" max="10" width="12" customWidth="1"/>'
            .'<col min="11" max="11" width="12" customWidth="1"/>'
            .'<col min="12" max="12" width="16" customWidth="1"/>'
            .'<col min="13" max="13" width="12" customWidth="1"/>'
            .'<col min="14" max="14" width="12" customWidth="1"/>'
            .'<col min="15" max="15" width="12" customWidth="1"/>'
            .'<col min="16" max="16" width="12" customWidth="1"/>'
            .'<col min="17" max="17" width="10" customWidth="1"/>'
            .'<col min="18" max="18" width="16" customWidth="1"/>'
            .'<col min="19" max="19" width="30" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'
            .'<row r="1" ht="26" customHeight="1">'
            .'<c r="A1" s="1" t="inlineStr"><is><t>No</t></is></c>'
            .'<c r="B1" s="1" t="inlineStr"><is><t>Tahun</t></is></c>'
            .'<c r="C1" s="1" t="inlineStr"><is><t>Kecamatan</t></is></c>'
            .'<c r="D1" s="1" t="inlineStr"><is><t>Desa</t></is></c>'
            .'<c r="E1" s="1" t="inlineStr"><is><t>NCPR</t></is></c>'
            .'<c r="F1" s="1" t="inlineStr"><is><t>Energi</t></is></c>'
            .'<c r="G1" s="1" t="inlineStr"><is><t>Protein</t></is></c>'
            .'<c r="H1" s="1" t="inlineStr"><is><t>Cadangan Pangan</t></is></c>'
            .'<c r="I1" s="1" t="inlineStr"><is><t>Kemiskinan</t></is></c>'
            .'<c r="J1" s="1" t="inlineStr"><is><t>Price CV</t></is></c>'
            .'<c r="K1" s="1" t="inlineStr"><is><t>PoU</t></is></c>'
            .'<c r="L1" s="1" t="inlineStr"><is><t>Sekolah Perempuan</t></is></c>'
            .'<c r="M1" s="1" t="inlineStr"><is><t>Tanpa Air</t></is></c>'
            .'<c r="N1" s="1" t="inlineStr"><is><t>PPH</t></is></c>'
            .'<c r="O1" s="1" t="inlineStr"><is><t>Stunting</t></is></c>'
            .'<c r="P1" s="1" t="inlineStr"><is><t>IKP</t></is></c>'
            .'<c r="Q1" s="1" t="inlineStr"><is><t>Rank</t></is></c>'
            .'<c r="R1" s="1" t="inlineStr"><is><t>Komposit (1-6)</t></is></c>'
            .'<c r="S1" s="1" t="inlineStr"><is><t>Keterangan</t></is></c>'
            .'</row>';

        $allVillages = Fsva::getAllVillages();
        $rowIdx = 2;

        foreach ($allVillages as $idx => $item) {
            $orderNo = $idx + 1;
            $kec = $item['kecamatan'];
            $desa = $item['desa'];
            $key = Fsva::normalizeName($kec).'_'.Fsva::normalizeName($desa);
            $rec = $existingData[$key] ?? null;

            $ncpr = $rec['ncpr'] ?? '';
            $energy = $rec['energy'] ?? '';
            $protein = $rec['protein'] ?? '';
            $foodRes = $rec['food_reserves'] ?? '';
            $poverty = $rec['poverty'] ?? '';
            $priceCv = $rec['price_cv'] ?? '';
            $pou = $rec['pou'] ?? '';
            $femaleSchool = $rec['female_school'] ?? '';
            $noWater = $rec['no_water'] ?? '';
            $pph = $rec['pph'] ?? '';
            $stunting = $rec['stunting'] ?? '';
            $ikp = $rec['ikp'] ?? '';
            $rank = $rec['rank'] ?? '';
            $komposit = $rec['komposit'] ?? 1;
            $ket = htmlspecialchars($rec['keterangan'] ?? '', ENT_XML1, 'UTF-8');

            $sheetXml .= '<row r="'.$rowIdx.'">'
                .'<c r="A'.$rowIdx.'" s="2"><v>'.$orderNo.'</v></c>'
                .'<c r="B'.$rowIdx.'" s="2"><v>'.$year.'</v></c>'
                .'<c r="C'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$kec.'</t></is></c>'
                .'<c r="D'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$desa.'</t></is></c>'
                .'<c r="E'.$rowIdx.'" s="2"><v>'.($ncpr !== '' ? $ncpr : '0').'</v></c>'
                .'<c r="F'.$rowIdx.'" s="2"><v>'.($energy !== '' ? $energy : '0').'</v></c>'
                .'<c r="G'.$rowIdx.'" s="2"><v>'.($protein !== '' ? $protein : '0').'</v></c>'
                .'<c r="H'.$rowIdx.'" s="2"><v>'.($foodRes !== '' ? $foodRes : '0').'</v></c>'
                .'<c r="I'.$rowIdx.'" s="2"><v>'.($poverty !== '' ? $poverty : '0').'</v></c>'
                .'<c r="J'.$rowIdx.'" s="2"><v>'.($priceCv !== '' ? $priceCv : '0').'</v></c>'
                .'<c r="K'.$rowIdx.'" s="2"><v>'.($pou !== '' ? $pou : '0').'</v></c>'
                .'<c r="L'.$rowIdx.'" s="2"><v>'.($femaleSchool !== '' ? $femaleSchool : '0').'</v></c>'
                .'<c r="M'.$rowIdx.'" s="2"><v>'.($noWater !== '' ? $noWater : '0').'</v></c>'
                .'<c r="N'.$rowIdx.'" s="2"><v>'.($pph !== '' ? $pph : '0').'</v></c>'
                .'<c r="O'.$rowIdx.'" s="2"><v>'.($stunting !== '' ? $stunting : '0').'</v></c>'
                .'<c r="P'.$rowIdx.'" s="2"><v>'.($ikp !== '' ? $ikp : '0').'</v></c>'
                .'<c r="Q'.$rowIdx.'" s="2"><v>'.($rank !== '' ? $rank : '0').'</v></c>'
                .'<c r="R'.$rowIdx.'" s="2"><v>'.$komposit.'</v></c>'
                .'<c r="S'.$rowIdx.'" s="2" t="inlineStr"><is><t>'.$ket.'</t></is></c>'
                .'</row>';
            $rowIdx++;
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($zipPath);
        @unlink($zipPath);

        if ($content === false) {
            throw new \RuntimeException('Gagal membaca file template XLSX FSVA.');
        }

        return $content;
    }

    /**
     * Generate CSV template for FSVA.
     *
     * @param  array<string, mixed>  $existingData
     */
    public function generateFsvaCsvTemplate(int $year, array $existingData = []): string
    {
        $output = "\xEF\xBB\xBF";
        $output .= "No;Tahun;Kecamatan;Desa;NCPR;Energi;Protein;Cadangan Pangan;Kemiskinan;Price CV;PoU;Sekolah Perempuan;Tanpa Air;PPH;Stunting;IKP;Rank;Komposit;Keterangan\r\n";

        $allVillages = Fsva::getAllVillages();
        foreach ($allVillages as $idx => $item) {
            $orderNo = $idx + 1;
            $kec = $item['kecamatan'];
            $desa = $item['desa'];
            $key = Fsva::normalizeName($kec).'_'.Fsva::normalizeName($desa);
            $rec = $existingData[$key] ?? null;

            $line = [
                $orderNo,
                $year,
                $kec,
                $desa,
                $rec['ncpr'] ?? 0,
                $rec['energy'] ?? 0,
                $rec['protein'] ?? 0,
                $rec['food_reserves'] ?? 0,
                $rec['poverty'] ?? 0,
                $rec['price_cv'] ?? 0,
                $rec['pou'] ?? 0,
                $rec['female_school'] ?? 0,
                $rec['no_water'] ?? 0,
                $rec['pph'] ?? 0,
                $rec['stunting'] ?? 0,
                $rec['ikp'] ?? 0,
                $rec['rank'] ?? ($idx + 1),
                $rec['komposit'] ?? 1,
                '"'.str_replace('"', '""', $rec['keterangan'] ?? '').'"',
            ];
            $output .= implode(';', $line)."\r\n";
        }

        return $output;
    }

    /**
     * Export FSVA data to Excel.
     *
     * @param  array<int, array<string, mixed>>  $records
     */
    public function exportFsvaXlsx(int $year, array $records): string
    {
        $byKey = [];
        foreach ($records as $r) {
            $normKec = Fsva::normalizeName($r['kecamatan'] ?? '');
            $normDesa = Fsva::normalizeName($r['desa'] ?? '');
            $byKey[$normKec.'_'.$normDesa] = $r;
        }

        return $this->generateFsvaXlsxTemplate($year, $byKey);
    }

    /**
     * Parse and match rows of FSVA from Excel or copied table.
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{matched: array<int, array<string, mixed>>, skipped_count: int, total_detected: int}
     */
    public function matchFsvaRows(array $rawRows, int $defaultYear = 2026): array
    {
        if (empty($rawRows)) {
            return [
                'matched' => [],
                'skipped_count' => 0,
                'total_detected' => 0,
            ];
        }

        // Build lookup map for Kecamatans and Desas
        $kecLookup = [];
        $desaLookup = []; // normKec_normDesa => ['kec' => ..., 'desa' => ...]
        $desasOnly = [];  // normDesa => ['kec' => ..., 'desa' => ...]

        foreach (Fsva::VILLAGE_DATA as $k => $desas) {
            $normK = Fsva::normalizeName($k);
            $kecLookup[$normK] = $k;
            foreach ($desas as $d) {
                $normD = Fsva::normalizeName($d);
                $desaLookup[$normK.'_'.$normD] = ['kecamatan' => $k, 'desa' => $d];
                $desasOnly[$normD][] = ['kecamatan' => $k, 'desa' => $d];
            }
        }

        // Detect if row 0 or 1 is header
        $headerKeywords = ['kecamatan', 'desa', 'ncpr', 'energy', 'energi', 'protein', 'poverty', 'kemiskinan', 'komposit', 'ikp'];
        $dataRows = [];

        foreach ($rawRows as $rIdx => $row) {
            $rowStr = strtolower(implode(' ', array_map('strval', $row)));
            $isHeader = false;
            foreach ($headerKeywords as $kw) {
                if (str_contains($rowStr, $kw)) {
                    $isHeader = true;
                    break;
                }
            }
            if ($isHeader && $rIdx <= 2) {
                continue;
            }

            // Non-empty check
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if ($hasContent) {
                $dataRows[] = $row;
            }
        }

        $matched = [];
        $skippedCount = 0;

        foreach ($dataRows as $row) {
            $cells = array_values(array_map(fn ($c) => trim((string) $c), $row));
            if (count($cells) < 3) {
                $skippedCount++;
                continue;
            }

            // Find kecamatan & desa in cells
            $foundKec = null;
            $foundDesa = null;
            $kecColIdx = -1;
            $desaColIdx = -1;

            // 1. Try finding a cell matching a known kecamatan
            foreach ($cells as $cIdx => $cell) {
                $norm = Fsva::normalizeName($cell);
                if (isset($kecLookup[$norm])) {
                    $foundKec = $kecLookup[$norm];
                    $kecColIdx = $cIdx;
                    break;
                }
            }

            // 2. Try finding desa
            if ($foundKec) {
                $normK = Fsva::normalizeName($foundKec);
                foreach ($cells as $cIdx => $cell) {
                    if ($cIdx === $kecColIdx) {
                        continue;
                    }
                    $normD = Fsva::normalizeName($cell);
                    if (isset($desaLookup[$normK.'_'.$normD])) {
                        $foundDesa = $desaLookup[$normK.'_'.$normD]['desa'];
                        $desaColIdx = $cIdx;
                        break;
                    }
                }
            }

            // 3. If desa not yet found, check across all desa names
            if (! $foundDesa) {
                foreach ($cells as $cIdx => $cell) {
                    if ($cIdx === $kecColIdx) {
                        continue;
                    }
                    $normD = Fsva::normalizeName($cell);
                    if (isset($desasOnly[$normD])) {
                        $candidates = $desasOnly[$normD];
                        if ($foundKec) {
                            foreach ($candidates as $cand) {
                                if (Fsva::normalizeName($cand['kecamatan']) === Fsva::normalizeName($foundKec)) {
                                    $foundDesa = $cand['desa'];
                                    $desaColIdx = $cIdx;
                                    break;
                                }
                            }
                        } else {
                            $foundDesa = $candidates[0]['desa'];
                            $foundKec = $candidates[0]['kecamatan'];
                            $desaColIdx = $cIdx;
                            break;
                        }
                    }
                }
            }

            // If still no village found, check if column 2 is kecamatan and column 3 is desa
            if (! $foundDesa && isset($cells[2]) && isset($cells[3])) {
                $foundKec = strtoupper($cells[2]);
                $foundDesa = strtoupper($cells[3]);
                $kecColIdx = 2;
                $desaColIdx = 3;
            } elseif (! $foundDesa && isset($cells[0]) && isset($cells[1])) {
                $foundKec = strtoupper($cells[0]);
                $foundDesa = strtoupper($cells[1]);
                $kecColIdx = 0;
                $desaColIdx = 1;
            }

            if (! $foundKec || ! $foundDesa) {
                $skippedCount++;
                continue;
            }

            // Helper to clean numeric string (supports comma decimal "12,5" -> 12.5 and "%")
            $parseNum = function ($val, float $default = 0.0): float {
                if ($val === null || $val === '') {
                    return $default;
                }
                $clean = str_replace(['%', ' '], '', (string) $val);
                // If contains comma and no dot, replace comma with dot
                if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
                    $clean = str_replace(',', '.', $clean);
                } elseif (str_contains($clean, ',') && str_contains($clean, '.')) {
                    // Thousand dot, decimal comma e.g. 1.234,56
                    if (strrpos($clean, ',') > strrpos($clean, '.')) {
                        $clean = str_replace('.', '', $clean);
                        $clean = str_replace(',', '.', $clean);
                    } else {
                        // Thousand comma, decimal dot e.g. 1,234.56
                        $clean = str_replace(',', '', $clean);
                    }
                }
                return is_numeric($clean) ? (float) $clean : $default;
            };

            // Detect Year from cells if present
            $year = $defaultYear;
            foreach ($cells as $cIdx => $cell) {
                if ($cIdx !== $kecColIdx && $cIdx !== $desaColIdx && is_numeric($cell)) {
                    $val = (int) $cell;
                    if ($val >= 2000 && $val <= 2100) {
                        $year = $val;
                        break;
                    }
                }
            }

            // Extract numeric values from remaining cells in standard order or column index
            // Check if standard 19-column layout:
            // 0: No, 1: Tahun, 2: Kec, 3: Desa, 4: NCPR, 5: Energi, 6: Protein, 7: Cadangan, 8: Kemiskinan,
            // 9: Price CV, 10: PoU, 11: Sekolah, 12: Tanpa Air, 13: PPH, 14: Stunting, 15: IKP, 16: Rank, 17: Komposit, 18: Keterangan
            if (count($cells) >= 17 && $kecColIdx <= 3 && $desaColIdx <= 4) {
                $ncpr = $parseNum($cells[4] ?? 0);
                $energy = $parseNum($cells[5] ?? 0);
                $protein = $parseNum($cells[6] ?? 0);
                $foodRes = $parseNum($cells[7] ?? 0);
                $poverty = $parseNum($cells[8] ?? 0);
                $priceCv = $parseNum($cells[9] ?? 0);
                $pou = $parseNum($cells[10] ?? 0);
                $femaleSchool = $parseNum($cells[11] ?? 0);
                $noWater = $parseNum($cells[12] ?? 0);
                $pph = $parseNum($cells[13] ?? 0);
                $stunting = $parseNum($cells[14] ?? 0);
                $ikp = $parseNum($cells[15] ?? 0);
                $rank = (int) $parseNum($cells[16] ?? 0);
                $rawKomposit = $cells[17] ?? 1;
                $keterangan = $cells[18] ?? null;
            } else {
                // Collect remaining numeric cells
                $numericCells = [];
                foreach ($cells as $cIdx => $cell) {
                    if ($cIdx !== $kecColIdx && $cIdx !== $desaColIdx) {
                        $clean = trim($cell);
                        if ($clean !== '' && (is_numeric(str_replace([',', '%'], ['.', ''], $clean)))) {
                            $numericCells[] = $parseNum($clean);
                        }
                    }
                }

                $ncpr = $numericCells[0] ?? 0;
                $energy = $numericCells[1] ?? 0;
                $protein = $numericCells[2] ?? 0;
                $foodRes = $numericCells[3] ?? 0;
                $poverty = $numericCells[4] ?? 0;
                $priceCv = $numericCells[5] ?? 0;
                $pou = $numericCells[6] ?? 0;
                $femaleSchool = $numericCells[7] ?? 0;
                $noWater = $numericCells[8] ?? 0;
                $pph = $numericCells[9] ?? 0;
                $stunting = $numericCells[10] ?? 0;
                $ikp = $numericCells[11] ?? 0;
                $rank = (int) ($numericCells[12] ?? 0);
                $rawKomposit = $numericCells[13] ?? 1;
                $keterangan = null;
            }

            // Normalize komposit priority (1-6)
            $komposit = 1;
            if (is_numeric($rawKomposit)) {
                $komposit = max(1, min(6, (int) $rawKomposit));
            } else {
                $strKomposit = strtolower((string) $rawKomposit);
                if (str_contains($strKomposit, '1') || str_contains($strKomposit, 'sangat rentan')) {
                    $komposit = 1;
                } elseif (str_contains($strKomposit, '2') || str_contains($strKomposit, 'rentan')) {
                    $komposit = 2;
                } elseif (str_contains($strKomposit, '3') || str_contains($strKomposit, 'agak rentan')) {
                    $komposit = 3;
                } elseif (str_contains($strKomposit, '4') || str_contains($strKomposit, 'agak tahan')) {
                    $komposit = 4;
                } elseif (str_contains($strKomposit, '5') || str_contains($strKomposit, 'tahan')) {
                    $komposit = 5;
                } elseif (str_contains($strKomposit, '6') || str_contains($strKomposit, 'sangat tahan')) {
                    $komposit = 6;
                }
            }

            $matched[] = [
                'tahun' => $year,
                'kecamatan' => $foundKec,
                'desa' => $foundDesa,
                'ncpr' => $ncpr,
                'energy' => $energy,
                'protein' => $protein,
                'food_reserves' => $foodRes,
                'poverty' => $poverty,
                'price_cv' => $priceCv,
                'pou' => $pou,
                'female_school' => $femaleSchool,
                'no_water' => $noWater,
                'pph' => $pph,
                'stunting' => $stunting,
                'ikp' => $ikp,
                'rank' => $rank > 0 ? $rank : null,
                'komposit' => $komposit,
                'keterangan' => $keterangan,
            ];
        }

        return [
            'matched' => $matched,
            'skipped_count' => $skippedCount,
            'total_detected' => count($matched),
        ];
    }
}
