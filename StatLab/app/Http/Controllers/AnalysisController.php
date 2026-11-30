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
use App\Services\Dataset\GlmAnalyzer;
use App\Services\Dataset\LoglinearAnalyzer;
use App\Services\Dataset\ResultExplainer;
use App\Services\Dataset\StatisticsCalculator;
use App\Services\Dataset\WordReportBuilder;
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

    /** Baris per halaman pada tabel data di dashboard; halaman bertambah otomatis bila data lebih banyak. */
    private const DATA_PER_PAGE = 100;

    /** Tabel data pada laporan Word dibatasi agar berkas tetap ringan dan mudah dibuka. */
    private const WORD_DATA_ROWS = 500;

    public function __construct(
        private readonly DatasetLoader $loader,
        private readonly DatasetAnalyzer $analyzer,
        private readonly StatisticsCalculator $calc,
        private readonly CompareMeansAnalyzer $compareMeans,
        private readonly CorrelateAnalyzer $correlate,
        private readonly LoglinearAnalyzer $loglinear,
        private readonly GlmAnalyzer $glm,
        private readonly ResultExplainer $explainer,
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

        // Tabel data di dasbor: seluruh baris (hasil filter) dibagi per 100 baris.
        $total = (int) $analysis['filteredCount'];
        $pages = max(1, (int) ceil($total / self::DATA_PER_PAGE));
        $page = min($pages, max(1, (int) $request->query('dp', 1)));

        $analysis['dataRows'] = array_slice($analysis['allRows'], ($page - 1) * self::DATA_PER_PAGE, self::DATA_PER_PAGE);
        $analysis['dataPage'] = $page;
        $analysis['dataPages'] = $pages;
        $analysis['dataPerPage'] = self::DATA_PER_PAGE;
        $analysis['dataOffset'] = ($page - 1) * self::DATA_PER_PAGE;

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

    public function exportWord(Request $request, Dataset $dataset): StreamedResponse|RedirectResponse
    {
        try {
            $analysis = $this->analyze($request, $dataset);
        } catch (DatasetReadException $e) {
            return back()->with('error', $e->getMessage());
        }

        $path = tempnam(sys_get_temp_dir(), 'statlab_docx_');

        try {
            $this->buildWordReport($dataset, $analysis)->save($path);
            $content = (string) file_get_contents($path);
        } catch (\Throwable $e) {
            return back()->with('error', 'Laporan Word gagal dibuat: '.$e->getMessage());
        } finally {
            @unlink($path);
        }

        if ($request->user()->id === $dataset->user_id) {
            Activity::record($dataset->user_id, 'exported', $dataset, 'Word · '.number_format($analysis['filteredCount']).' baris');
        }

        $filename = (Str::slug($dataset->name) ?: 'dataset').'_analisis.docx';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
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

        // General Linear Model (univariate, multivariate, repeated measures) memakai baris terfilter yang sama.
        $analysis['glm'] = $this->glm->build($analysis['columns'], $analysis['allRows'], $request->query());

        $analysis['explain'] = $this->explanations($dataset, $analysis);

        return $analysis;
    }

    /**
     * Penjelasan otomatis untuk tiap bagian dashboard, dirakit dari angka data peneliti itu sendiri.
     *
     * @param  array<string, mixed>  $a
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function explanations(Dataset $dataset, array $a): array
    {
        $charts = $a['charts'];
        $totalCells = max(1, (int) $a['filteredCount'] * (int) $dataset->total_columns);

        return [
            'summary' => $this->explainer->summary(
                (int) $a['filteredCount'], (int) $a['totalCount'], (int) $dataset->total_columns,
                $a['numericColumns']->count(), $a['categoricalColumns']->count(),
                (int) $a['missingCells'], $totalCells, $a['missingByColumn'], $a['filterDescriptions'],
            ),
            'variable' => $a['focusColumn'] && $a['focus'] ? $this->explainer->variable($a['focusColumn']->column_name, $a['focus']) : [],
            'statsOverview' => $this->explainer->statsOverview($a['stats']),
            'histogram' => $charts['histogram'] ? $this->explainer->histogram($charts['histogram']['column'], $charts['histogram'], $a['focus']) : [],
            'bar' => $charts['category'] ? $this->explainer->bar($charts['category']['column'], $charts['category']['items']) : [],
            'pie' => $charts['category'] ? $this->explainer->pie($charts['category']['column'], $charts['category']['items']) : [],
            'scatter' => $charts['scatter'] ? $this->explainer->scatter($charts['scatter']) : [],
        ];
    }

    // --------------------------------------------------------------------- Word

    /** @param  array<string, mixed>  $a */
    private function buildWordReport(Dataset $dataset, array $a): WordReportBuilder
    {
        $fmt = fn ($v, int $d = 2) => StatisticsCalculator::format($v, $d);
        $word = new WordReportBuilder;

        $word->title('Laporan analisis: '.$dataset->name);
        $word->labeled('File', $dataset->original_filename);
        $word->labeled('Versi data', $dataset->version_label);
        $word->labeled('Dibuat pada', now()->format('d M Y H:i'));
        $word->labeled('Jumlah baris', number_format($a['filteredCount']).($a['filterDescriptions'] !== [] ? ' dari '.number_format($a['totalCount']).' (setelah filter)' : ''));
        $word->labeled('Jumlah variabel', number_format($dataset->total_columns));
        $word->labeled('Sel kosong', number_format($a['missingCells']));
        $word->labeled('Filter aktif', $a['filterDescriptions'] === [] ? 'Tidak ada' : implode('; ', $a['filterDescriptions']));

        $this->wordExplanation($word, 'Penjelasan ringkasan data', $a['explain']['summary'] ?? []);

        // Statistik
        $word->heading('Statistik variabel numerik');
        if ($a['stats'] === []) {
            $word->text('Belum ada variabel numerik.', italic: true);
        } else {
            $rows = [];
            foreach ($a['stats'] as ['column' => $column, 'stats' => $s]) {
                $rows[] = [
                    $column->column_name, (int) $s['n'], $fmt($s['mean']), $fmt($s['median']),
                    $s['modes'] === [] ? '-' : implode(', ', array_map(fn ($m) => $fmt($m), array_slice($s['modes'], 0, 3))),
                    $fmt($s['min']), $fmt($s['max']), $fmt($s['range']), $fmt($s['variance'], 3), $fmt($s['std_dev'], 3),
                ];
            }
            $word->table(['Variabel', 'N', 'Mean', 'Median', 'Modus', 'Min', 'Max', 'Range', 'Varians', 'Std. dev'], $rows);
            $word->text('Varians dan simpangan baku memakai rumus sampel (n − 1). Sel kosong diabaikan.', italic: true, color: '66728A');
            $this->wordExplanation($word, 'Penjelasan statistik', array_merge($a['explain']['variable'] ?? [], $a['explain']['statsOverview'] ?? []));
        }

        // Interpretasi grafik
        $chartExplain = [
            'Histogram' => $a['explain']['histogram'] ?? [],
            'Bar chart' => $a['explain']['bar'] ?? [],
            'Pie chart' => $a['explain']['pie'] ?? [],
            'Scatter plot' => $a['explain']['scatter'] ?? [],
        ];
        foreach ($chartExplain as $chartName => $sections) {
            $this->wordExplanation($word, 'Cara membaca '.$chartName, $sections);
        }

        // Frekuensi
        if ($a['categoricalColumns']->isNotEmpty()) {
            $word->heading('Frekuensi variabel kategorik');
            foreach ($a['categoricalColumns'] as $column) {
                $freq = $this->calc->frequencies($this->analyzer->labels($a['allRows'], $column->position - 1), 50);
                $word->heading($column->column_name, 2);
                $word->table(
                    ['Kategori', 'Jumlah', 'Persen (%)'],
                    array_map(fn ($item) => [$item['label'], (int) $item['count'], $fmt($item['percent'])], $freq)
                );
            }
        }

        // Hasil uji yang sudah dijalankan
        $tests = array_filter([
            $a['compareMeans']['result'] ?? null,
            $a['correlate']['result'] ?? null,
            $a['loglinear']['result'] ?? null,
            $a['glm']['result'] ?? null,
        ]);

        foreach ($tests as $result) {
            $word->heading($result['title']);
            $word->labeled('Kesimpulan', $result['conclusion']);

            foreach ($result['tables'] as $table) {
                $pcols = $table['pcols'] ?? [];
                $word->heading($table['title'], 2);
                $word->table(
                    array_map('strval', $table['headers']),
                    array_map(function (array $cells) use ($pcols) {
                        $out = [];
                        foreach (array_values($cells) as $i => $v) {
                            $out[] = match (true) {
                                $v === null => '-',
                                is_string($v) => $v,
                                in_array($i, $pcols, true) => $v < 0.001 ? '< 0.001' : number_format($v, 3, '.', ''),
                                is_int($v) => $v,
                                default => number_format($v, 3, '.', ''),
                            };
                        }

                        return $out;
                    }, $table['rows'])
                );
            }

            if ($result['notes'] !== []) {
                $word->bullets($result['notes']);
            }

            $this->wordExplanation($word, 'Penjelasan hasil: mengapa hasilnya begini?', $result['explanation'] ?? []);
        }

        // Data
        $word->heading('Data'.($a['filterDescriptions'] !== [] ? ' hasil filter' : ''));
        $shown = array_slice($a['allRows'], 0, self::WORD_DATA_ROWS);
        $word->table(
            $a['headers'],
            array_map(fn (array $row) => array_map(fn ($cell) => ColumnProfiler::isMissing($cell) ? '' : (string) $cell, $row), $shown),
            fontHalfPoints: 16,
        );

        if ($a['filteredCount'] > self::WORD_DATA_ROWS) {
            $word->text('Tabel dibatasi '.number_format(self::WORD_DATA_ROWS).' baris pertama dari '.number_format($a['filteredCount']).' baris. Gunakan Unduh Excel untuk data lengkap.', italic: true, color: '66728A');
        }

        return $word;
    }

    /**
     * Menulis penjelasan (judul bagian + paragraf + poin) ke laporan Word. Tidak menulis apa pun bila kosong.
     *
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function wordExplanation(WordReportBuilder $word, string $heading, array $sections): void
    {
        if ($sections === []) {
            return;
        }

        $word->heading($heading, 2);
        foreach ($sections as $section) {
            $word->text($section['title'], bold: true);
            foreach ($section['paragraphs'] as $paragraph) {
                $word->text($paragraph);
            }
            if (! empty($section['items'])) {
                $word->bullets($section['items']);
            }
        }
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

        // Penjelasan bagian non-uji (ringkasan, statistik, grafik)
        $this->writeExplanationSheet($book, [
            'Ringkasan data' => $a['explain']['summary'] ?? [],
            'Statistik variabel' => $a['explain']['variable'] ?? [],
            'Statistik semua variabel' => $a['explain']['statsOverview'] ?? [],
            'Histogram' => $a['explain']['histogram'] ?? [],
            'Bar chart' => $a['explain']['bar'] ?? [],
            'Pie chart' => $a['explain']['pie'] ?? [],
            'Scatter plot' => $a['explain']['scatter'] ?? [],
        ]);

        // 4. Compare Means, 5. Correlate, dan 6. Loglinear (hanya bila pengguna sudah menjalankan satu uji)
        $this->writeResultSheet($book, 'Compare Means', $a['compareMeans']['result'] ?? null);
        $this->writeResultSheet($book, 'Correlate', $a['correlate']['result'] ?? null);
        $this->writeResultSheet($book, 'Loglinear', $a['loglinear']['result'] ?? null);
        $this->writeResultSheet($book, 'General Linear Model', $a['glm']['result'] ?? null);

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
     * Sheet "Penjelasan": penjelasan ringkasan, statistik, dan grafik. Tidak dibuat bila semuanya kosong.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $groups
     */
    private function writeExplanationSheet(Spreadsheet $book, array $groups): void
    {
        $groups = array_filter($groups, fn ($sections) => $sections !== []);
        if ($groups === []) {
            return;
        }

        $sheet = $book->createSheet()->setTitle('Penjelasan');
        $row = 0;
        foreach ($groups as $groupTitle => $sections) {
            $this->writeRow($sheet, ++$row, [$groupTitle]);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(12);
            foreach ($sections as $section) {
                $text = implode(' ', $section['paragraphs']).(! empty($section['items']) ? ' '.implode('; ', $section['items']).'.' : '');
                $this->writeRow($sheet, ++$row, [$section['title'], $text]);
                $sheet->getStyle('B'.$row)->getAlignment()->setWrapText(true);
            }
            $row++;
        }
        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(120);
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
        foreach ($result['explanation'] ?? [] as $section) {
            $this->writeRow($sheet, ++$row, ['Penjelasan: '.$section['title'], implode(' ', $section['paragraphs']).(! empty($section['items']) ? ' '.implode('; ', $section['items']).'.' : '')]);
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
