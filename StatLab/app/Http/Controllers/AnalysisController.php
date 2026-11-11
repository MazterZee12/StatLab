<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Dataset;
use App\Services\Dataset\ColumnProfiler;
use App\Services\Dataset\CompareMeansAnalyzer;
use App\Services\Dataset\CorrelateAnalyzer;
use App\Services\Dataset\DatasetAnalyzer;
use App\Services\Dataset\DatasetLoader;
use App\Services\Dataset\DatasetReadException;
use App\Services\Dataset\LoglinearAnalyzer;
use App\Services\Dataset\StatisticsCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dashboard analisis satu dataset: statistik otomatis, grafik, dan filter.
 * Semua pengaturan (filter + pilihan grafik) dibawa lewat query string, sehingga hasilnya
 * bisa di-bookmark dan ekspor selalu sama dengan yang tampil di layar.
 */
class AnalysisController extends Controller implements HasMiddleware
{
    private const EXPORT_DATA_ROWS = 10000;

    public function __construct(
        private readonly DatasetLoader $loader,
        private readonly DatasetAnalyzer $analyzer,
        private readonly StatisticsCalculator $calc,
        private readonly CompareMeansAnalyzer $compareMeans,
        private readonly CorrelateAnalyzer $correlate,
        private readonly LoglinearAnalyzer $loglinear,
    ) {}

    public static function middleware(): array
    {
        // Hanya pemilik dataset yang boleh melihat analisis; tidak ada aksi yang mengubah data.
        return [new Middleware('can:view,dataset')];
    }

    public function show(Request $request, Dataset $dataset): View
    {
        try {
            $analysis = $this->analyze($request, $dataset);
        } catch (DatasetReadException $e) {
            return view('datasets.analysis', ['dataset' => $dataset, 'error' => $e->getMessage()]);
        }

        return view('datasets.analysis', $analysis + ['dataset' => $dataset, 'error' => null]);
    }

    public function export(Request $request, Dataset $dataset): StreamedResponse|RedirectResponse
    {
        if (! class_exists(Spreadsheet::class)) {
            return back()->with('error', 'Ekspor Excel membutuhkan paket phpoffice/phpspreadsheet. Jalankan: composer require phpoffice/phpspreadsheet');
        }

        try {
            $analysis = $this->analyze($request, $dataset);
        } catch (DatasetReadException $e) {
            return back()->with('error', $e->getMessage());
        }

        $spreadsheet = $this->buildWorkbook($dataset, $analysis);

        // Riwayat ekspor dicatat untuk pemilik dataset.
        if ($request->user()->id === $dataset->user_id) {
            Activity::record($dataset->user_id, 'exported', $dataset, 'Excel · '.number_format($analysis['filteredCount']).' baris');
        }

        $filename = (Str::slug($dataset->name) ?: 'dataset').'_analisis.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    // ------------------------------------------------------------------ Analisis

    /** @return array<string, mixed> */
    private function analyze(Request $request, Dataset $dataset): array
    {
        $data = $this->loader->load($dataset);

        $analysis = $this->analyzer->analyze(
            $dataset->columns()->get(),
            $data['headers'],
            $data['rows'],
            $request->query(),
        );

        // Compare Means memakai baris yang sama dengan sisa dashboard (sudah terfilter).
        $analysis['compareMeans'] = $this->compareMeans->build($analysis['columns'], $analysis['allRows'], $request->query());

        // Correlate (bivariate, partial, distances) juga memakai baris terfilter yang sama.
        $analysis['correlate'] = $this->correlate->build($analysis['columns'], $analysis['allRows'], $request->query());

        // Loglinear (general, logit, model selection) memakai baris terfilter yang sama.
        $analysis['loglinear'] = $this->loglinear->build($analysis['columns'], $analysis['allRows'], $request->query());

        return $analysis;
    }

    // -------------------------------------------------------------------- Excel

    private function buildWorkbook(Dataset $dataset, array $a): Spreadsheet
    {
        $book = new Spreadsheet;

        // 1. Ringkasan
        $sheet = $book->getActiveSheet()->setTitle('Ringkasan');
        $truncated = $a['filteredCount'] > self::EXPORT_DATA_ROWS;
        $summary = [
            ['Laporan analisis StatLab', null],
            ['Dataset', $dataset->name],
            ['File', $dataset->original_filename],
            ['Versi data', $dataset->version_label],
            ['Dibuat pada', now()->format('d M Y H:i')],
            ['Jumlah baris (semua)', $a['totalCount']],
            ['Jumlah baris (setelah filter)', $a['filteredCount']],
            ['Sel kosong (setelah filter)', $a['missingCells']],
            ['Filter aktif', $a['filterDescriptions'] === [] ? 'Tidak ada' : implode('; ', $a['filterDescriptions'])],
            ['Catatan', 'Varians dan simpangan baku memakai rumus sampel (pembagi n-1). Modus kosong bila tidak ada nilai yang berulang.'],
        ];
        if ($truncated) {
            $summary[] = ['Catatan data', 'Sheet "Data" dibatasi '.number_format(self::EXPORT_DATA_ROWS).' baris pertama; statistik tetap dihitung dari seluruh baris terfilter.'];
        }
        foreach ($summary as $i => $line) {
            $this->writeRow($sheet, $i + 1, $line);
        }
        $sheet->getStyle('A1:A'.count($summary))->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(32);
        $sheet->getColumnDimension('B')->setWidth(90);

        // 2. Statistik
        $sheet = $book->createSheet()->setTitle('Statistik');
        $this->writeRow($sheet, 1, ['Variabel', 'N', 'Mean', 'Median', 'Modus', 'Min', 'Max', 'Range', 'Varians', 'Simpangan baku']);
        foreach ($a['stats'] as $i => ['column' => $column, 'stats' => $s]) {
            $this->writeRow($sheet, $i + 2, [
                $column->column_name, $s['n'], $s['mean'], $s['median'],
                $s['modes'] === [] ? 'Tidak ada' : implode(', ', array_map(fn ($m) => StatisticsCalculator::format($m), $s['modes'])),
                $s['min'], $s['max'], $s['range'], $s['variance'], $s['std_dev'],
            ]);
        }
        $this->styleHeader($sheet, 10);

        // 3. Frekuensi (kolom kategorik)
        $sheet = $book->createSheet()->setTitle('Frekuensi');
        $row = 1;
        foreach ($a['categoricalColumns'] as $column) {
            $freq = $this->calc->frequencies($this->analyzer->labels($a['allRows'], $column->position - 1), 50);
            $this->writeRow($sheet, $row, [$column->column_name]);
            $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12);
            $this->writeRow($sheet, ++$row, ['Kategori', 'Jumlah', 'Persen (%)']);
            $this->styleHeader($sheet, 3, $row);
            foreach ($freq as $item) {
                $this->writeRow($sheet, ++$row, [$item['label'], $item['count'], $item['percent']]);
            }
            $row += 2;
        }
        if ($row === 1) {
            $this->writeRow($sheet, 1, ['Tidak ada variabel kategorik.']);
        }
        $sheet->getColumnDimension('A')->setWidth(32);

        // 4. Compare Means, 5. Correlate, dan 6. Loglinear (hanya bila pengguna sudah menjalankan satu uji)
        $this->writeResultSheet($book, 'Compare Means', $a['compareMeans']['result'] ?? null);
        $this->writeResultSheet($book, 'Correlate', $a['correlate']['result'] ?? null);
        $this->writeResultSheet($book, 'Loglinear', $a['loglinear']['result'] ?? null);

        // 7. Data hasil filter
        $sheet = $book->createSheet()->setTitle('Data');
        $this->writeRow($sheet, 1, $a['headers']);
        $this->styleHeader($sheet, count($a['headers']));

        $numericIndexes = $a['columns']->where('assigned_type', 'numeric')->pluck('position')->map(fn ($p) => $p - 1)->flip()->all();
        foreach (array_slice($a['allRows'], 0, self::EXPORT_DATA_ROWS) as $i => $dataRow) {
            $cells = [];
            foreach ($dataRow as $k => $cell) {
                $cells[] = (isset($numericIndexes[$k]) && ! ColumnProfiler::isMissing($cell))
                    ? (ColumnProfiler::toNumber($cell) ?? $cell)
                    : $cell;
            }
            $this->writeRow($sheet, $i + 2, $cells);
        }
        $sheet->freezePane('A2');

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Menulis satu hasil uji (judul, kesimpulan, catatan, lalu semua tabel) ke sheet baru.
     * Tidak melakukan apa pun bila pengguna belum menjalankan uji.
     *
     * @param  array<string, mixed>|null  $result
     */
    private function writeResultSheet(Spreadsheet $book, string $sheetTitle, ?array $result): void
    {
        if ($result === null) {
            return;
        }

        $sheet = $book->createSheet()->setTitle($sheetTitle);
        $row = 1;
        $this->writeRow($sheet, $row, [$result['title']]);
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(13);
        $this->writeRow($sheet, ++$row, ['Kesimpulan', $result['conclusion']]);
        foreach ($result['notes'] as $note) {
            $this->writeRow($sheet, ++$row, ['Catatan', $note]);
        }
        $row += 2;
        foreach ($result['tables'] as $table) {
            $this->writeRow($sheet, $row, [$table['title']]);
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $this->writeRow($sheet, ++$row, $table['headers']);
            $this->styleHeader($sheet, count($table['headers']), $row);
            foreach ($table['rows'] as $cells) {
                $this->writeRow($sheet, ++$row, $cells);
            }
            $row += 2;
        }
        $sheet->getColumnDimension('A')->setWidth(34);
        foreach (range('B', 'J') as $letter) {
            $sheet->getColumnDimension($letter)->setWidth(18);
        }
    }

    /**
     * Menulis satu baris dengan tipe sel eksplisit. Teks TIDAK PERNAH dibaca sebagai rumus,
     * sehingga sel seperti "=HYPERLINK(...)" dari file unggahan tidak dieksekusi saat dibuka di Excel.
     *
     * @param  array<int, mixed>  $cells
     */
    private function writeRow(Worksheet $sheet, int $row, array $cells): void
    {
        foreach (array_values($cells) as $i => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $coordinate = Coordinate::stringFromColumnIndex($i + 1).$row;

            if (is_int($value) || is_float($value)) {
                $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_NUMERIC);
            } else {
                $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
            }
        }
    }

    private function styleHeader(Worksheet $sheet, int $columns, int $row = 1): void
    {
        $range = 'A'.$row.':'.Coordinate::stringFromColumnIndex(max(1, $columns)).$row;
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getFill()->setFillType('solid')->getStartColor()->setRGB('EEF2FF');
    }
}
