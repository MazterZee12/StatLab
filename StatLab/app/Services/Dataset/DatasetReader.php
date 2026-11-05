<?php

namespace App\Services\Dataset;

/**
 * Membaca file CSV/TSV/TXT dan Excel (XLSX/XLS) menjadi array header + baris.
 *
 * CSV dibaca secara streaming (hemat memori, mendukung limit untuk pratinjau).
 * Excel membutuhkan paket phpoffice/phpspreadsheet.
 */
final class DatasetReader
{
    public const MAX_ROWS = 100000;

    private const DELIMITERS = [',', ';', "\t", '|'];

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

        return match ($format) {
            'xlsx', 'xls' => $this->readSpreadsheet($path, $sheet, $limit),
            default => $this->readCsv($path, $limit, $encoding, $delimiter),
        };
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

    private function readSpreadsheet(string $path, ?string $sheet, ?int $limit): array
    {
        if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            throw new DatasetReadException(
                'Membaca file Excel membutuhkan paket phpoffice/phpspreadsheet. Jalankan: composer require phpoffice/phpspreadsheet'
            );
        }

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);

            $worksheet = filled($sheet)
                ? $spreadsheet->getSheetByName($sheet)
                : $spreadsheet->getActiveSheet();

            if ($worksheet === null) {
                throw new DatasetReadException("Sheet \"{$sheet}\" tidak ditemukan di file Excel.");
            }

            $matrix = $worksheet->toArray(null, true, true, false);
            $sheetName = $worksheet->getTitle();
        } catch (DatasetReadException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new DatasetReadException('File Excel tidak dapat dibaca: '.$e->getMessage());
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
