<?php

namespace App\Http\Controllers;

use App\Http\Requests\CleanDatasetRequest;
use App\Http\Requests\StoreDatasetRequest;
use App\Http\Requests\UpdateColumnsRequest;
use App\Models\Activity;
use App\Models\Dataset;
use App\Models\DatasetColumn;
use App\Services\Dataset\ColumnProfiler;
use App\Services\Dataset\DatasetCleaner;
use App\Services\Dataset\DatasetReader;
use App\Services\Dataset\DatasetReadException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DatasetController extends Controller implements HasMiddleware
{
    private const PREVIEW_ROWS = 15;

    public static function middleware(): array
    {
        return [
            new Middleware('can:create,'.Dataset::class, only: ['create', 'store']),
            new Middleware('can:view,dataset', only: ['show']),
            new Middleware('can:download,dataset', only: ['download']),
            new Middleware('can:update,dataset', only: ['columns', 'updateColumns', 'clean']),
            new Middleware('can:delete,dataset', only: ['destroy']),
        ];
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Admin punya halaman sendiri untuk melihat semua dataset.
        if ($user->isAdmin()) {
            return redirect()->route('admin.datasets.index');
        }

        $datasets = $user->datasets()
            ->when($request->string('q')->toString(), function ($query, string $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%")
                        ->orWhere('original_filename', 'like', "%{$keyword}%");
                });
            })
            ->when(
                $request->string('status')->toString(),
                fn ($query, string $status) => $query->where('status', $status)
            )
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('datasets.index', compact('datasets'));
    }

    public function create(): View
    {
        return view('datasets.create');
    }

    public function store(StoreDatasetRequest $request, DatasetReader $reader, ColumnProfiler $profiler): RedirectResponse
    {
        $file = $request->file('file');
        $format = $this->resolveFormat($file->getClientOriginalExtension());
        $size = (int) $file->getSize();

        $path = $file->store('datasets/'.$request->user()->id, 'local');
        $absolute = Storage::disk('local')->path($path);

        try {
            $data = $reader->read($absolute, $format, sheet: $request->input('sheet_name'));

            if ($data['headers'] === [] || $data['rows'] === []) {
                throw new DatasetReadException('File tidak berisi data. Pastikan baris pertama adalah nama kolom dan ada minimal satu baris data.');
            }

            $columns = $profiler->profile($data['headers'], $data['rows']);

            $dataset = DB::transaction(function () use ($request, $file, $format, $path, $size, $data, $columns) {
                $dataset = $request->user()->datasets()->create([
                    'name' => $request->input('name') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                    'original_filename' => $file->getClientOriginalName(),
                    'stored_path' => $path,
                    'file_format' => $format,
                    'sheet_name' => $data['sheet'],
                    'encoding' => $data['encoding'],
                    'delimiter' => $data['delimiter'],
                    'file_size' => $size,
                    'total_rows' => count($data['rows']),
                    'total_columns' => count($data['headers']),
                    'status' => 'uploaded',
                ]);

                $dataset->columns()->createMany($columns);

                Activity::record($request->user()->id, 'uploaded', $dataset, $file->getClientOriginalName(), [
                    'rows' => count($data['rows']),
                    'columns' => count($data['headers']),
                ]);

                return $dataset;
            });
        } catch (DatasetReadException $e) {
            Storage::disk('local')->delete($path);

            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        return redirect()
            ->route('datasets.show', $dataset)
            ->with('success', 'Dataset berhasil diunggah. Periksa tipe variabel di tab "Variabel" sebelum menganalisis.');
    }

    public function show(Dataset $dataset, DatasetReader $reader): View
    {
        $dataset->load('columns', 'user');

        $headers = [];
        $rows = [];
        $previewError = null;

        try {
            $preview = $this->readDataset($dataset, $reader, self::PREVIEW_ROWS);
            $headers = $preview['headers'];
            $rows = $preview['rows'];
        } catch (DatasetReadException $e) {
            $previewError = $e->getMessage();
        }

        return view('datasets.show', [
            'dataset' => $dataset,
            'activities' => $dataset->activities()->latest('created_at')->latest('id')->limit(50)->get(),
            'columns' => $dataset->columns,
            'headers' => $headers,
            'rows' => $rows,
            'previewError' => $previewError,
            'missingCells' => (int) $dataset->columns->sum('missing_count'),
        ]);
    }

    public function columns(Dataset $dataset): View
    {
        return view('datasets.columns', [
            'dataset' => $dataset,
            'columns' => $dataset->columns,
        ]);
    }

    public function updateColumns(UpdateColumnsRequest $request, Dataset $dataset): RedirectResponse
    {
        DB::transaction(function () use ($request, $dataset) {
            foreach ($request->validated('columns') as $columnId => $attributes) {
                DatasetColumn::query()
                    ->where('dataset_id', $dataset->id)
                    ->whereKey($columnId)
                    ->update([
                        'assigned_type' => $attributes['assigned_type'],
                        'measurement_scale' => $attributes['measurement_scale'],
                        'variable_role' => $attributes['variable_role'],
                    ]);
            }

            if ($dataset->status === 'uploaded') {
                $dataset->update(['status' => 'configured']);
            }

            Activity::record($request->user()->id, 'configured', $dataset, count($request->validated('columns')).' variabel disimpan');
        });

        return redirect()
            ->to(route('datasets.show', $dataset).'#variabel')
            ->with('success', 'Pengaturan variabel disimpan.');
    }

    public function clean(
        CleanDatasetRequest $request,
        Dataset $dataset,
        DatasetReader $reader,
        DatasetCleaner $cleaner,
        ColumnProfiler $profiler,
    ): RedirectResponse {
        try {
            // Selalu mulai dari file asli, sehingga pembersihan bisa diulang dengan opsi berbeda.
            $original = $reader->read(
                Storage::disk('local')->path($dataset->stored_path),
                $dataset->file_format,
                sheet: $dataset->sheet_name,
                encoding: $dataset->encoding,
                delimiter: $dataset->delimiter,
            );
        } catch (DatasetReadException $e) {
            return back()->with('error', $e->getMessage());
        }

        $columns = $dataset->columns()->get();
        $types = $columns->pluck('assigned_type')->all();

        $result = $cleaner->clean($original['headers'], $original['rows'], $types, $request->options());

        if ($result['rows'] === []) {
            return redirect()
                ->to(route('datasets.show', $dataset).'#pembersihan')
                ->with('error', 'Dengan opsi ini semua baris terhapus. Longgarkan opsi pembersihan lalu coba lagi.');
        }

        $disk = Storage::disk('local');
        $directory = 'datasets/'.$dataset->user_id;
        $relative = "{$directory}/cleaned_{$dataset->id}_".now()->format('YmdHis').'.csv';

        $disk->makeDirectory($directory);
        $cleaner->writeCsv($disk->path($relative), $original['headers'], $result['rows']);

        $stats = $profiler->profile($original['headers'], $result['rows']);
        $previousCleaned = $dataset->cleaned_path;

        DB::transaction(function () use ($dataset, $columns, $stats, $result, $relative) {
            $dataset->update([
                'cleaned_path' => $relative,
                'status' => 'cleaned',
                'total_rows' => count($result['rows']),
                'cleaning_log' => $result['log'],
            ]);

            foreach ($columns->values() as $i => $column) {
                $column->update([
                    'missing_count' => $stats[$i]['missing_count'],
                    'unique_count' => $stats[$i]['unique_count'],
                ]);
            }

            Activity::record(
                $dataset->user_id,
                'cleaned',
                $dataset,
                'Baris '.number_format($result['log']['rows_before'] ?? 0).' → '.number_format(count($result['rows'])),
                ['options' => $result['log']['options'] ?? null],
            );
        });

        if ($previousCleaned) {
            $disk->delete($previousCleaned);
        }

        return redirect()
            ->to(route('datasets.show', $dataset).'#pembersihan')
            ->with('success', 'Dataset berhasil dibersihkan.');
    }

    public function download(Request $request, Dataset $dataset): StreamedResponse
    {
        $cleaned = $request->query('version') === 'cleaned';
        $path = $cleaned ? $dataset->cleaned_path : $dataset->stored_path;
        $disk = Storage::disk('local');

        abort_unless($path && $disk->exists($path), 404);

        $filename = $cleaned
            ? pathinfo($dataset->original_filename, PATHINFO_FILENAME).'_bersih.csv'
            : $dataset->original_filename;

        return $disk->download($path, $filename);
    }

    public function destroy(Request $request, Dataset $dataset): RedirectResponse
    {
        $byAdmin = $request->user()->id !== $dataset->user_id;

        // Dicatat atas nama pemilik, supaya muncul di riwayatnya (dataset_id jadi null setelah dihapus).
        Activity::record(
            $dataset->user_id,
            'deleted',
            $dataset,
            $byAdmin ? 'Dihapus oleh admin ('.$request->user()->name.')' : $dataset->original_filename,
        );

        Storage::disk('local')->delete(array_filter([$dataset->stored_path, $dataset->cleaned_path]));

        $dataset->delete();

        return redirect()
            ->route($byAdmin ? 'admin.datasets.index' : 'datasets.index')
            ->with('success', 'Dataset dihapus.');
    }

    private function resolveFormat(string $extension): string
    {
        return match (strtolower($extension)) {
            'xlsx' => 'xlsx',
            'xls' => 'xls',
            default => 'csv', // csv, txt
        };
    }

    /**
     * Membaca versi aktif dataset (hasil bersih jika ada, jika tidak file asli).
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|null>>}
     */
    private function readDataset(Dataset $dataset, DatasetReader $reader, ?int $limit): array
    {
        $disk = Storage::disk('local');

        if ($dataset->cleaned_path && $disk->exists($dataset->cleaned_path)) {
            return $reader->read($disk->path($dataset->cleaned_path), 'csv', limit: $limit, encoding: 'UTF-8', delimiter: ',');
        }

        return $reader->read(
            $disk->path($dataset->stored_path),
            $dataset->file_format,
            sheet: $dataset->sheet_name,
            limit: $limit,
            encoding: $dataset->encoding,
            delimiter: $dataset->delimiter,
        );
    }
}
