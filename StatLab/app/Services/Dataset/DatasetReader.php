<?php

namespace App\Services\Dataset;

/**
 * Membaca file CSV/TSV/TXT dan Excel (XLSX/XLS) menjadi array header + baris.
 *
 * CSV dibaca secara streaming (hemat memori, mendukung limit untuk pratinjau).
 *
 * XLSX dibaca dengan pembaca bawaan (ZipArchive + XMLReader) sehingga TIDAK membutuhkan paket tambahan;
 * jika phpoffice/phpspreadsheet terpasang, paket itu dipakai lebih dulu. XLS (format lama) hanya bisa
 * dibaca bila phpoffice/phpspreadsheet terpasang.
 *
 * Jenis file ditentukan dari ISI file (bukan hanya ekstensi), sehingga file .xls yang sebenarnya
 * berisi XLSX/CSV tetap terbaca.
 */
final class DatasetReader
{
    public const MAX_ROWS = 100000;

    /** XLSX di atas ukuran ini dibaca dengan pembaca bawaan lebih dulu (hemat memori). */
    private const NATIVE_FIRST_BYTES = 3 * 1024 * 1024;

    private const DELIMITERS = [',', ';', "\t", '|'];

    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>, encoding: ?string, delimiter: ?string, sheet: ?string}
     */
    public function read(
        string $path,
        string $format,
        ?string $sheet = null,
        ?int $limit = null,
        ?string $encoding = null,
        ?string $delimiter = null,
    ): array {
        if (! is_file($path)) {
            throw new DatasetReadException('File dataset tidak ditemukan di penyimpanan.');
        }

        if (in_array($format, ['xlsx', 'xls'], true)) {
            $real = $this->sniffFormat($path);

            if ($real !== 'text') {
                return $this->readSpreadsheet($path, $real, $sheet, $limit);
            }
        }

        return $this->readCsv($path, $limit, $encoding, $delimiter);
    }

    /**
     * Mengenali jenis file dari byte awalnya: 'xlsx' (ZIP), 'xls' (OLE2) atau 'text' (CSV/TSV).
     */
    private function sniffFormat(string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        if (str_starts_with($head, "PK\x03\x04")) {
            return 'xlsx';
        }

        if (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return 'xls';
        }

        if (str_contains($head, "\0")) {
            throw new DatasetReadException('Isi file tidak dikenali sebagai Excel maupun CSV. Simpan ulang file sebagai .xlsx atau CSV (UTF-8).');
        }

        if (preg_match('/<\s*(html|table)\b/i', $head)) {
            throw new DatasetReadException('File ini berisi HTML dengan ekstensi Excel. Buka di Excel lalu pilih Simpan Sebagai → .xlsx atau CSV.');
        }

        return 'text';
    }

    // ------------------------------------------------------------------ CSV

    private function readCsv(string $path, ?int $limit, ?string $encoding, ?string $delimiter): array
    {
        $encoding ??= $this->detectEncoding($path);
        $delimiter ??= $this->detectDelimiter($path, $encoding);

        $handle = $this->openStream($path, $encoding);
        $headers = null;
        $rows = [];

        while (($record = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($record === [null]) { // baris kosong
                continue;
            }

            if ($headers === null) {
                $headers = $this->normalizeHeaders($record);
                continue;
            }

            $rows[] = $this->fitRow($record, count($headers));

            if ($limit !== null && count($rows) >= $limit) {
                break;
            }

            if ($limit === null && count($rows) > self::MAX_ROWS) {
                fclose($handle);
                throw new DatasetReadException('Dataset melebihi batas '.number_format(self::MAX_ROWS).' baris.');
            }
        }

        fclose($handle);

        return [
            'headers' => $headers ?? [],
            'rows' => $rows,
            'encoding' => $encoding,
            'delimiter' => $delimiter,
            'sheet' => null,
        ];
    }

    private function detectEncoding(string $path): string
    {
        $sample = (string) file_get_contents($path, false, null, 0, 65536);
        $sample = mb_strcut($sample, 0, 65000, 'UTF-8'); // jangan memotong karakter multibyte

        return mb_check_encoding($sample, 'UTF-8') ? 'UTF-8' : 'Windows-1252';
    }

    private function detectDelimiter(string $path, string $encoding): string
    {
        $handle = $this->openStream($path, $encoding);
        $lines = [];

        while (count($lines) < 5 && ($line = fgets($handle)) !== false) {
            if (trim($line) !== '') {
                $lines[] = $line;
            }
        }

        fclose($handle);

        $sample = implode('', $lines);
        $best = ',';
        $bestCount = 0;

        foreach (self::DELIMITERS as $candidate) {
            $count = substr_count($sample, $candidate);

            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /** @return resource */
    private function openStream(string $path, string $encoding)
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new DatasetReadException('File dataset tidak dapat dibuka.');
        }

        if ($encoding !== 'UTF-8') {
            stream_filter_append($handle, 'convert.iconv.'.$encoding.'/UTF-8//TRANSLIT', STREAM_FILTER_READ);
        }

        return $handle;
    }

    // ---------------------------------------------------------------- Excel

    /**
     * @param  'xlsx'|'xls'  $type
     */
    private function readSpreadsheet(string $path, string $type, ?string $sheet, ?int $limit): array
    {
        $hasLibrary = class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class);
        $matrix = null;
        $sheetName = null;

        if ($type === 'xls') {
            if (! $hasLibrary) {
                throw new DatasetReadException(
                    'File .xls (format Excel lama) membutuhkan paket phpoffice/phpspreadsheet. '
                    .'Jalankan: composer require phpoffice/phpspreadsheet — atau buka file di Excel lalu simpan sebagai .xlsx / CSV.'
                );
            }

            try {
                [$matrix, $sheetName] = $this->readWithLibrary($path, $sheet, $limit);
            } catch (DatasetReadException $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new DatasetReadException('File Excel tidak dapat dibaca: '.$e->getMessage());
            }
        } else {
            // File besar: pembaca bawaan (streaming) jauh lebih hemat memori daripada PhpSpreadsheet,
            // yang memuat seluruh workbook sekaligus. PhpSpreadsheet tetap jadi cadangan.
            if ($hasLibrary && (int) @filesize($path) > self::NATIVE_FIRST_BYTES) {
                try {
                    [$matrix, $sheetName] = $this->readXlsxNative($path, $sheet, $limit);
                } catch (DatasetReadException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $matrix = null;
                }
            }

            if ($matrix === null && $hasLibrary) {
                try {
                    [$matrix, $sheetName] = $this->readWithLibrary($path, $sheet, $limit);
                } catch (DatasetReadException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $matrix = null; // coba pembaca bawaan di bawah
                }
            }

            if ($matrix === null) {
                try {
                    [$matrix, $sheetName] = $this->readXlsxNative($path, $sheet, $limit);
                } catch (DatasetReadException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    throw new DatasetReadException('File Excel tidak dapat dibaca: '.$e->getMessage());
                }
            }
        }

        $matrix = array_values(array_filter(
            $matrix,
            fn (array $row) => collect($row)->contains(fn ($cell) => $cell !== null && trim((string) $cell) !== '')
        ));

        $headerRow = array_shift($matrix) ?? [];
        $headers = $this->normalizeHeaders($headerRow);

        if ($limit === null && count($matrix) > self::MAX_ROWS) {
            throw new DatasetReadException('Dataset melebihi batas '.number_format(self::MAX_ROWS).' baris.');
        }

        if ($limit !== null) {
            $matrix = array_slice($matrix, 0, $limit);
        }

        $rows = array_map(fn (array $row) => $this->fitRow($row, count($headers)), $matrix);

        return [
            'headers' => $headers,
            'rows' => $rows,
            'encoding' => null,
            'delimiter' => null,
            'sheet' => $sheetName,
        ];
    }

    /**
     * Pembaca berbasis phpoffice/phpspreadsheet (XLSX dan XLS).
     *
     * @return array{0: array<int, array<int, mixed>>, 1: string}
     */
    private function readWithLibrary(string $path, ?string $sheet, ?int $limit): array
    {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $spreadsheet = $reader->load($path); // gaya sel dibutuhkan untuk mengenali kolom tanggal

        if (filled($sheet)) {
            $worksheet = $spreadsheet->getSheetByName($sheet);

            if ($worksheet === null) {
                foreach ($spreadsheet->getSheetNames() as $name) {
                    if (mb_strtolower(trim($name)) === mb_strtolower(trim($sheet))) {
                        $worksheet = $spreadsheet->getSheetByName($name);
                        break;
                    }
                }
            }
        } else {
            $worksheet = $spreadsheet->getActiveSheet();
        }

        if ($worksheet === null) {
            throw new DatasetReadException("Sheet \"{$sheet}\" tidak ditemukan di file Excel.");
        }

        $maxRows = $limit !== null ? $limit + 1 : self::MAX_ROWS + 2; // header + data
        $matrix = [];

        foreach ($worksheet->getRowIterator() as $row) {
            $cells = $row->getCellIterator();
            $cells->setIterateOnlyExistingCells(true);

            $values = [];
            $has = false;

            foreach ($cells as $cell) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($cell->getColumn()) - 1;

                try {
                    $value = $cell->getCalculatedValue();
                } catch (\Throwable $e) {
                    $value = $cell->getOldCalculatedValue();
                }

                if ((is_int($value) || is_float($value)) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                    $value = $this->excelSerialToString((float) $value, false);
                } elseif (is_bool($value)) {
                    $value = $value ? '1' : '0';
                } elseif (is_object($value)) {
                    $value = method_exists($value, '__toString') ? (string) $value : null;
                }

                if ($value !== null) {
                    $values[$col] = $value;
                    $has = $has || trim((string) $value) !== '';
                }
            }

            if (! $has) {
                continue;
            }

            $matrix[] = $this->denseRow($values);

            if (count($matrix) >= $maxRows) {
                break;
            }
        }

        $title = $worksheet->getTitle();
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return [$matrix, $title];
    }

    /**
     * Pembaca XLSX bawaan: hanya butuh ekstensi PHP zip + xml (aktif secara default di hampir semua instalasi).
     *
     * @return array{0: array<int, array<int, mixed>>, 1: string}
     */
    private function readXlsxNative(string $path, ?string $sheet, ?int $limit): array
    {
        if (! class_exists(\ZipArchive::class) || ! class_exists(\XMLReader::class)) {
            throw new DatasetReadException(
                'Membaca XLSX membutuhkan ekstensi PHP "zip" dan "xml". Aktifkan di php.ini (extension=zip), '
                .'atau jalankan: composer require phpoffice/phpspreadsheet'
            );
        }

        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            throw new DatasetReadException('File XLSX rusak atau bukan file Excel yang valid.');
        }

        try {
            $workbook = $this->zipXml($zip, 'xl/workbook.xml');

            if ($workbook === null) {
                throw new DatasetReadException('File XLSX tidak valid (xl/workbook.xml tidak ditemukan).');
            }

            // --- daftar sheet
            $sheets = [];

            foreach ($workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: [] as $node) {
                $attrs = $node->attributes(self::NS_REL);
                $rid = (string) ($attrs['id'] ?? '');

                if ($rid === '') {
                    $prefixed = $node->attributes('r', true);
                    $rid = (string) ($prefixed['id'] ?? '');
                }

                $sheets[] = [
                    'name' => (string) $node['name'],
                    'rid' => $rid,
                    'hidden' => in_array((string) $node['state'], ['hidden', 'veryHidden'], true),
                ];
            }

            $targets = [];
            $rels = $this->zipXml($zip, 'xl/_rels/workbook.xml.rels');

            foreach ($rels?->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                $targets[(string) $rel['Id']] = (string) $rel['Target'];
            }

            // --- pilih sheet
            $chosen = null;

            if (filled($sheet)) {
                foreach ($sheets as $candidate) {
                    if (mb_strtolower(trim($candidate['name'])) === mb_strtolower(trim($sheet))) {
                        $chosen = $candidate;
                        break;
                    }
                }

                if ($chosen === null) {
                    throw new DatasetReadException("Sheet \"{$sheet}\" tidak ditemukan di file Excel.");
                }
            } else {
                $active = 0;
                $view = $workbook->xpath('//*[local-name()="workbookView"]');

                if ($view && isset($view[0]['activeTab'])) {
                    $active = (int) $view[0]['activeTab'];
                }

                $chosen = $sheets[$active] ?? null;

                if ($chosen === null || $chosen['hidden']) {
                    $chosen = collect($sheets)->first(fn (array $x) => ! $x['hidden']) ?? ($sheets[0] ?? null);
                }
            }

            $sheetPath = null;

            if ($chosen !== null && isset($targets[$chosen['rid']])) {
                $target = $targets[$chosen['rid']];
                $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
                $sheetPath = str_replace('xl/../', '', $sheetPath);
            } elseif ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
                $sheetPath = 'xl/worksheets/sheet1.xml';
            }

            if ($sheetPath === null || $zip->locateName($sheetPath) === false) {
                throw new DatasetReadException('File XLSX tidak berisi sheet yang dapat dibaca.');
            }

            $sheetName = $chosen['name'] ?? 'Sheet1';

            // --- 1904 date system
            $date1904 = false;
            $props = $workbook->xpath('//*[local-name()="workbookPr"]');

            if ($props && isset($props[0]['date1904'])) {
                $date1904 = in_array(strtolower((string) $props[0]['date1904']), ['1', 'true'], true);
            }

            $strings = $this->readSharedStrings($zip);
            $dateStyles = $this->readDateStyles($zip);

            // --- baris data
            $reader = new \XMLReader;
            $flags = LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE;

            if (! @$reader->open('zip://'.$path.'#'.$sheetPath, null, $flags)) {
                $xml = $zip->getFromName($sheetPath);

                if ($xml === false || ! @$reader->XML($xml, null, $flags)) {
                    throw new DatasetReadException('Sheet pada file XLSX tidak dapat dibuka.');
                }
            }

            $maxRows = $limit !== null ? $limit + 1 : self::MAX_ROWS + 2; // header + data
            $matrix = [];

            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $node = $reader->expand();

                if (! $node instanceof \DOMElement) {
                    continue;
                }

                $values = [];
                $has = false;
                $next = 0;

                foreach ($node->childNodes as $cell) {
                    if (! $cell instanceof \DOMElement || $cell->localName !== 'c') {
                        continue;
                    }

                    $ref = $cell->getAttribute('r');
                    $col = $ref !== '' ? $this->columnIndex($ref) : $next;
                    $next = $col + 1;

                    $value = $this->xlsxCellValue($cell, $strings, $dateStyles, $date1904);

                    if ($value !== null) {
                        $values[$col] = $value;
                        $has = $has || trim($value) !== '';
                    }
                }

                if (! $has) {
                    continue;
                }

                $matrix[] = $this->denseRow($values);

                if (count($matrix) >= $maxRows) {
                    break;
                }
            }

            $reader->close();

            return [$matrix, $sheetName];
        } finally {
            $zip->close();
        }
    }

    private function zipXml(\ZipArchive $zip, string $name): ?\SimpleXMLElement
    {
        $data = $zip->getFromName($name);

        if ($data === false || $data === '') {
            return null;
        }

        $xml = @simplexml_load_string($data, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);

        return $xml === false ? null : $xml;
    }

    /** @return array<int, string> */
    private function readSharedStrings(\ZipArchive $zip): array
    {
        $data = $zip->getFromName('xl/sharedStrings.xml');

        if ($data === false || $data === '') {
            return [];
        }

        $reader = new \XMLReader;
        $strings = [];

        if (! @$reader->XML($data, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            return [];
        }

        while ($reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'si') {
                continue;
            }

            $node = $reader->expand();
            $strings[] = $node instanceof \DOMElement ? $this->textOf($node) : '';
        }

        $reader->close();

        return $strings;
    }

    /** Gabungan teks <t> dalam sebuah elemen, tanpa teks fonetik (rPh). */
    private function textOf(\DOMElement $element): string
    {
        $text = '';

        foreach ($element->getElementsByTagNameNS('*', 't') as $t) {
            if ($t->parentNode instanceof \DOMElement && $t->parentNode->localName === 'rPh') {
                continue;
            }

            $text .= $t->textContent;
        }

        return $text;
    }

    /**
     * Indeks gaya sel (atribut s) yang berformat tanggal/waktu.
     *
     * @return array<int, true>
     */
    private function readDateStyles(\ZipArchive $zip): array
    {
        $data = $zip->getFromName('xl/styles.xml');

        if ($data === false || $data === '') {
            return [];
        }

        $reader = new \XMLReader;

        if (! @$reader->XML($data, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            return [];
        }

        $custom = [];
        $styles = [];
        $inCellXfs = false;

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT) {
                if ($reader->localName === 'cellXfs') {
                    $inCellXfs = false;
                }

                continue;
            }

            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->localName === 'numFmt') {
                $custom[(int) $reader->getAttribute('numFmtId')] = (string) $reader->getAttribute('formatCode');
            } elseif ($reader->localName === 'cellXfs') {
                $inCellXfs = true;
            } elseif ($inCellXfs && $reader->localName === 'xf') {
                $styles[] = (int) $reader->getAttribute('numFmtId');
            }
        }

        $reader->close();

        $dateStyles = [];

        foreach ($styles as $index => $formatId) {
            if ($this->isDateFormat($formatId, $custom)) {
                $dateStyles[$index] = true;
            }
        }

        return $dateStyles;
    }

    /** @param  array<int, string>  $custom */
    private function isDateFormat(int $id, array $custom): bool
    {
        if (($id >= 14 && $id <= 22) || ($id >= 27 && $id <= 36) || ($id >= 45 && $id <= 47) || ($id >= 50 && $id <= 58)) {
            return true;
        }

        if (! isset($custom[$id])) {
            return false;
        }

        // buang teks dalam tanda kutip, karakter ter-escape, [warna]/[kondisi], dan padding
        $code = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]|_.|\*./s', '', $custom[$id]) ?? '';
        $code = str_ireplace('General', '', $code);

        return (bool) preg_match('/[dmyhs]/i', $code);
    }

    /**
     * @param  array<int, string>  $strings
     * @param  array<int, true>  $dateStyles
     */
    private function xlsxCellValue(\DOMElement $cell, array $strings, array $dateStyles, bool $date1904): ?string
    {
        $type = $cell->getAttribute('t');
        $style = $cell->getAttribute('s');
        $value = null;
        $inline = null;

        foreach ($cell->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }

            if ($child->localName === 'v') {
                $value = $child->textContent;
            } elseif ($child->localName === 'is') {
                $inline = $this->textOf($child);
            }
        }

        switch ($type) {
            case 's':
                return $value !== null ? ($strings[(int) $value] ?? null) : null;
            case 'inlineStr':
                return $inline;
            case 'str':
            case 'd':
                return $value;
            case 'b':
                return $value === null ? null : ($value === '1' ? '1' : '0');
            case 'e':
                return null; // #N/A, #DIV/0!, dst. dianggap data kosong
        }

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return $value;
        }

        if ($style !== '' && isset($dateStyles[(int) $style])) {
            return $this->excelSerialToString((float) $value, $date1904);
        }

        $number = (float) $value;

        return ($number == floor($number) && abs($number) < 1e15) ? (string) (int) $number : (string) $number;
    }

    /** Mengubah nomor seri tanggal Excel menjadi teks Y-m-d / Y-m-d H:i:s / H:i:s. */
    private function excelSerialToString(float $serial, bool $date1904): string
    {
        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);

        if ($seconds >= 86400) {
            $days++;
            $seconds -= 86400;
        }

        if ($days === 0 && ! $date1904) {
            return gmdate('H:i:s', $seconds); // hanya waktu
        }

        if ($date1904) {
            $base = '1904-01-01';
        } else {
            $base = $days < 61 ? '1899-12-31' : '1899-12-30'; // Excel menganggap 1900 kabisat
        }

        $date = (new \DateTimeImmutable($base, new \DateTimeZone('UTC')))
            ->modify("+{$days} days")
            ->modify("+{$seconds} seconds");

        return $seconds === 0 ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
    }

    /** 'AB12' → 27 (indeks kolom berbasis nol). */
    private function columnIndex(string $reference): int
    {
        $index = 0;

        foreach (str_split(strtoupper($reference)) as $char) {
            if ($char < 'A' || $char > 'Z') {
                break;
            }

            $index = $index * 26 + (ord($char) - 64);
        }

        return max($index - 1, 0);
    }

    /**
     * @param  array<int, mixed>  $values  indeks kolom => nilai (boleh bolong)
     * @return array<int, mixed>
     */
    private function denseRow(array $values): array
    {
        if ($values === []) {
            return [];
        }

        $row = array_fill(0, max(array_keys($values)) + 1, null);

        foreach ($values as $index => $value) {
            $row[$index] = $value;
        }

        return $row;
    }

    // -------------------------------------------------------------- Helpers

    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, string>
     */
    private function normalizeHeaders(array $raw): array
    {
        $headers = [];
        $seen = [];

        foreach (array_values($raw) as $i => $name) {
            $name = preg_replace('/^\x{FEFF}/u', '', (string) $name) ?? '';
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

            if ($name === '') {
                $name = 'kolom_'.($i + 1);
            }

            $base = $name;
            $n = 2;

            while (isset($seen[mb_strtolower($name)])) {
                $name = $base.'_'.$n++;
            }

            $seen[mb_strtolower($name)] = true;
            $headers[] = $name;
        }

        // buang kolom kosong di ujung kanan yang hanya berisi nama otomatis
        return $headers;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, string|null>
     */
    private function fitRow(array $row, int $width): array
    {
        $row = array_slice(array_pad(array_values($row), $width, null), 0, $width);

        return array_map(
            fn ($cell) => $cell === null ? null : (is_scalar($cell) ? (string) $cell : null),
            $row
        );
    }
}
