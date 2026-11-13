<?php

namespace App\Http\Controllers;

use App\Http\Requests\CleanDatasetRequest;
use App\Http\Requests\StoreDatasetRequest;
use App\Http\Requests\UpdateColumnsRequest;
use App\Models\Activity;
use App\Models\Dataset;
use App\Models\DatasetColumn;
use App\Services\Dataset\ColumnProfiler;
use App\Services\Dataset\ColumnProjector;
use App\Services\Dataset\DataEditException;
use App\Services\Dataset\DataEditor;
use App\Services\Dataset\DatasetCleaner;
use App\Services\Dataset\DatasetLoader;
use App\Services\Dataset\DatasetReader;
use App\Services\Dataset\DatasetReadException;
use App\Services\Dataset\UploadLimits;
use App\Services\Dataset\VariableEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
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
    /** Jumlah baris per halaman di pratinjau. Bila data lebih banyak, halaman bertambah otomatis. */
    public const PREVIEW_PER_PAGE = 100;

    public static function middleware(): array
    {
        return [
            new Middleware('can:create,'.Dataset::class, only: ['create', 'store']),
            new Middleware('can:view,dataset', only: ['show']),
            new Middleware('can:download,dataset', only: ['download']),
            new Middleware('can:update,dataset', only: ['columns', 'updateColumns', 'clean', 'data', 'updateData']),
            new Middleware('can:delete,dataset', only: ['destroy']),
        ];
    }

    public function index(Request $request): View|RedirectResponse
    {
        $datasets = $request->user()->datasets()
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
        return view('datasets.create', ['limits' => UploadLimits::current()]);
    }

    public function store(StoreDatasetRequest $request, DatasetReader $reader, ColumnProfiler $profiler): RedirectResponse
    {
        // Berkas besar butuh lebih banyak memori dan waktu untuk dibaca dan dianalisis.
        UploadLimits::prepareForHeavyWork();

        $file = $request->file('file');
        $format = $this->resolveFormat($file->getClientOriginalExtension());
        $size = (int) $file->getSize();

        // Ekstensi ditetapkan eksplisit; store() menebak ekstensi dari MIME sehingga XLSX bisa tersimpan sebagai .zip.
        $path = $file->storeAs(
            'datasets/'.$request->user()->id,
            bin2hex(random_bytes(20)).'.'.($format === 'csv' ? 'csv' : $format),
            'local'
        );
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

    public function show(Request $request, Dataset $dataset, DatasetReader $reader): View
    {
        $dataset->load('columns', 'user');

        $perPage = self::PREVIEW_PER_PAGE;
        $total = (int) $dataset->total_rows;
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) $request->query('page', 1)));

        $headers = [];
        $rows = [];
        $previewError = null;

        try {
            // Cukup membaca sampai akhir halaman yang diminta; kunci array = nomor baris sebenarnya (mulai 0).
            $preview = $this->readDataset($dataset, $reader, $page * $perPage);
            $headers = $preview['headers'];
            $rows = array_slice($preview['rows'], ($page - 1) * $perPage, $perPage, true);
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
            'previewPage' => $page,
            'previewPages' => $pages,
            'previewPerPage' => $perPage,
            'previewTotal' => $total,
            'activeLayer' => (new DatasetLoader($reader))->layer($dataset),
            'missingCells' => (int) $dataset->columns->sum('missing_count'),
        ]);
    }

    public function columns(Dataset $dataset): View
    {
        $columns = $dataset->columns;

        return view('datasets.columns', [
            'dataset' => $dataset,
            'columns' => $columns,
            'rows' => $this->variableRows($columns),
        ]);
    }

    public function updateColumns(UpdateColumnsRequest $request, Dataset $dataset, VariableEditor $editor): RedirectResponse
    {
        $result = $editor->apply($dataset, $request->orderedColumns(), $request->deletedIds());

        $summary = ($result['updated'] + $result['added']).' variabel disimpan';
        if ($result['added'] > 0) {
            $summary .= ' · '.$result['added'].' ditambah';
        }
        if ($result['deleted'] > 0) {
            $summary .= ' · '.$result['deleted'].' dihapus';
        }

        Activity::record($request->user()->id, 'configured', $dataset, $summary, $result);

        return redirect()
            ->to(route('datasets.show', $dataset).'#variabel')
            ->with('success', 'Pengaturan variabel disimpan ('.$summary.').');
    }

    /**
     * Baris untuk tabel Atur variabel. Bila penyimpanan sebelumnya gagal validasi, isian pengguna
     * (termasuk variabel baru dan yang ditandai hapus) dipulihkan dari old input.
     *
     * @param  \Illuminate\Support\Collection<int, DatasetColumn>  $columns
     * @return array<int, array<string, mixed>>
     */
    private function variableRows($columns): array
    {
        $fields = ['column_name', 'format_type', 'width', 'decimals', 'currency_symbol', 'measurement_scale', 'variable_role'];
        $byId = $columns->keyBy('id');
        $old = old('columns');
        $rows = [];

        $fromModel = fn (DatasetColumn $c) => [
            'key' => $c->id,
            'is_new' => false,
            'deleted' => false,
            'detected_type' => $c->detected_type,
            'column_name' => $c->column_name,
            'format_type' => $c->format_type,
            'width' => $c->width,
            'decimals' => $c->decimals,
            'currency_symbol' => $c->currency_symbol,
            'measurement_scale' => $c->measurement_scale,
            'variable_role' => $c->variable_role,
        ];

        if (! is_array($old)) {
            return $columns->map($fromModel)->values()->all();
        }

        foreach ($old as $key => $input) {
            $model = is_int($key) ? $byId->get($key) : null;
            $isNew = $model === null;

            if ($isNew && ! (is_string($key) && preg_match('/^new_\d+$/', $key))) {
                continue;
            }

            $row = $isNew
                ? ['key' => $key, 'is_new' => true, 'deleted' => false, 'detected_type' => null]
                : $fromModel($model);

            foreach ($fields as $field) {
                if (is_array($input) && array_key_exists($field, $input)) {
                    $row[$field] = $input[$field];
                }
            }

            $rows[] = $row;
        }

        foreach ((array) old('deleted_ids', []) as $id) {
            if ($byId->has((int) $id)) {
                $rows[] = ['deleted' => true] + $fromModel($byId->get((int) $id));
            }
        }

        return $rows;
    }

    /** Editor data: tabel yang bisa diubah, dengan halaman dan filter "baris berisi sel kosong". */
    public function data(Request $request, Dataset $dataset, DataEditor $editor): View
    {
        $dataset->load('columns');

        $onlyMissing = $request->boolean('missing');
        $page = null;
        $error = null;

        try {
            $page = $editor->page($dataset, (int) $request->query('page', 1), DataEditor::PER_PAGE, $onlyMissing);
        } catch (DatasetReadException $e) {
            $error = $e->getMessage();
        }

        return view('datasets.data', [
            'dataset' => $dataset,
            'columns' => $dataset->columns->values(),
            'page' => $page,
            'error' => $error,
            'onlyMissing' => $onlyMissing,
            'version' => $editor->version($dataset),
            'perPage' => DataEditor::PER_PAGE,
        ]);
    }

    /**
     * Menyimpan perubahan dari editor data (JSON): sel diganti/dikosongkan/diisi, baris dihapus, baris baru.
     * Semuanya atomik: satu sel tidak valid membatalkan seluruh penyimpanan.
     */
    public function updateData(Request $request, Dataset $dataset, DataEditor $editor): JsonResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'string', 'max:64'],
            'cells' => ['sometimes', 'array', 'max:'.DataEditor::MAX_CELLS_PER_SAVE],
            'cells.*.row' => ['required', 'integer', 'min:0'],
            'cells.*.col' => ['required', 'integer', 'min:0'],
            'cells.*.value' => ['nullable', 'string', 'max:'.(DataEditor::MAX_CELL_LENGTH + 200)],
            'deleted_rows' => ['sometimes', 'array', 'max:'.DataEditor::MAX_DELETES_PER_SAVE],
            'deleted_rows.*' => ['integer', 'min:0'],
            'inserts' => ['sometimes', 'array', 'max:'.DataEditor::MAX_INSERTS_PER_SAVE],
            'inserts.*.key' => ['required', 'string', 'max:40'],
            'inserts.*.after' => ['required', 'integer', 'min:-1'],
            'inserts.*.values' => ['required', 'array'],
            'inserts.*.values.*' => ['nullable', 'string', 'max:'.(DataEditor::MAX_CELL_LENGTH + 200)],
        ]);

        $cells = array_map(fn (array $c) => [
            'row' => (int) $c['row'],
            'col' => (int) $c['col'],
            'value' => $c['value'] ?? '',
        ], $validated['cells'] ?? []);

        $deleted = array_values(array_unique(array_map('intval', $validated['deleted_rows'] ?? [])));

        $inserts = array_map(fn (array $i) => [
            'key' => (string) $i['key'],
            'after' => (int) $i['after'],
            'values' => $i['values'],
        ], array_values($validated['inserts'] ?? []));

        try {
            $summary = $editor->apply($dataset, $validated['version'], $cells, $deleted, $inserts);
        } catch (DataEditException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors], $e->status);
        } catch (DatasetReadException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => []], 500);
        }

        $description = DataEditor::describe($summary);

        if ($summary['updated_cells'] + $summary['deleted_rows'] + $summary['inserted_rows'] > 0) {
            Activity::record($request->user()->id, 'edited', $dataset, $description, $summary);
        }

        $message = $description === 'Tidak ada perubahan' ? 'Tidak ada perubahan untuk disimpan.' : 'Perubahan disimpan ('.$description.').';

        // Dipakai pada pemuatan ulang halaman berikutnya (flash).
        session()->flash('success', $message);

        return response()->json(['message' => $message, 'summary' => $summary]);
    }

    public function clean(
        CleanDatasetRequest $request,
        Dataset $dataset,
        DatasetReader $reader,
        DatasetCleaner $cleaner,
        ColumnProfiler $profiler,
    ): RedirectResponse {
        try {
            // Mulai dari salinan hasil edit bila ada, jika tidak dari file asli (bukan dari hasil bersih
            // sebelumnya), sehingga pembersihan bisa diulang dengan opsi berbeda.
            $columns = $dataset->columns()->get();
            $dataset->setRelation('columns', $columns);
            $data = (new DatasetLoader($reader))->loadCleaningBase($dataset);
        } catch (DatasetReadException $e) {
            return back()->with('error', $e->getMessage());
        }

        $headers = $data['headers'];

        // Restricted numeric diperlakukan sebagai teks agar nol di depan ("007") tidak hilang.
        $types = $columns->map(fn (DatasetColumn $c) => $c->format_type === 'restricted_numeric' ? 'text' : $c->assigned_type)->all();

        $result = $cleaner->clean($headers, $data['rows'], $types, $request->options());

        if ($result['rows'] === []) {
            return redirect()
                ->to(route('datasets.show', $dataset).'#pembersihan')
                ->with('error', 'Dengan opsi ini semua baris terhapus. Longgarkan opsi pembersihan lalu coba lagi.');
        }

        $disk = Storage::disk('local');
        $directory = 'datasets/'.$dataset->user_id;
        $relative = "{$directory}/cleaned_{$dataset->id}_".now()->format('YmdHis').'.csv';

        $disk->makeDirectory($directory);
        $cleaner->writeCsv($disk->path($relative), $headers, $result['rows']);

        $stats = $profiler->profile($headers, $result['rows']);
        $previousCleaned = $dataset->cleaned_path;

        DB::transaction(function () use ($dataset, $columns, $stats, $result, $relative) {
            $dataset->update([
                'cleaned_path' => $relative,
                'status' => 'cleaned',
                'total_rows' => count($result['rows']),
                'cleaning_log' => $result['log'],
            ]);

            // File hasil bersih memuat seluruh variabel saat ini sesuai urutan position,
            // jadi indeks kolom di file itu = urutan variabel.
            foreach ($columns->values() as $i => $column) {
                $column->update([
                    'cleaned_index' => $i,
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
        $version = $request->query('version');
        $disk = Storage::disk('local');

        [$path, $suffix] = match ($version) {
            'cleaned' => [$dataset->cleaned_path, '_bersih'],
            'edited' => [$dataset->edited_path, '_edit'],
            default => [$dataset->stored_path, null],
        };

        abort_unless($path && $disk->exists($path), 404);

        $filename = $suffix === null
            ? $dataset->original_filename
            : pathinfo($dataset->original_filename, PATHINFO_FILENAME).$suffix.'.csv';

        return $disk->download($path, $filename);
    }

    public function destroy(Request $request, Dataset $dataset): RedirectResponse
    {
        // Dicatat atas nama pemilik, supaya muncul di riwayatnya (dataset_id jadi null setelah dihapus).
        Activity::record(
            $dataset->user_id,
            'deleted',
            $dataset,
            $dataset->original_filename,
        );

        Storage::disk('local')->delete(array_filter([$dataset->stored_path, $dataset->cleaned_path, $dataset->edited_path]));

        $dataset->delete();

        return redirect()
            ->route('datasets.index')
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
        return (new DatasetLoader($reader))->load($dataset, $limit);
    }
}
