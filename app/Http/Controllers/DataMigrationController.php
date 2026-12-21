<?php

namespace App\Http\Controllers;

use App\Models\MigrationImport;
use App\Services\Migration\MigrationPreview;
use App\Services\Migration\MigrationRegistry;
use App\Services\Migration\MigrationRunner;
use App\Services\Migration\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin screens for migrating from another synagogue management system: upload, map, dry run, commit.
 * The work is done by App\Services\Migration; this controller only moves data between it and the pages.
 */
class DataMigrationController extends Controller
{
    public function __construct(
        private readonly MigrationRegistry $registry,
        private readonly MigrationPreview $preview,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/data-migration/index', [
            'imports' => MigrationImport::with('user:id,name')->latest()->limit(100)->get()
                ->map(fn (MigrationImport $i) => [
                    'id' => $i->id,
                    'source' => $this->registry->adapters()[$i->source]?->label() ?? $i->source,
                    'entity' => $this->registry->importers()[$i->entity]?->label() ?? $i->entity,
                    'original_filename' => $i->original_filename,
                    'row_count' => $i->row_count,
                    'status' => $i->status,
                    'created_at' => $i->created_at?->toIso8601String(),
                    'committed_at' => $i->committed_at?->toIso8601String(),
                    'user' => $i->user?->name,
                ]),
            'sources' => collect($this->registry->adapters())->map(fn ($a) => ['key' => $a->key(), 'label' => $a->label(), 'description' => $a->description()])->values(),
            'entities' => collect($this->registry->importers())->map(fn ($i) => ['key' => $i->key(), 'label' => $i->label(), 'description' => $i->description()])->values(),
        ]);
    }

    public function store(Request $request, SpreadsheetReader $reader): RedirectResponse
    {
        $validated = $request->validate([
            'source' => ['required', Rule::in(array_keys($this->registry->adapters()))],
            'entity' => ['required', Rule::in(array_keys($this->registry->importers()))],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
        ]);

        $path = $request->file('file')->store('migrations', 'local');
        $sheet = $reader->read($path);

        if ($sheet['headers'] === [] || $sheet['rows'] === []) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages(['file' => __('The file needs a header row and at least one data row.')]);
        }

        $import = MigrationImport::create([
            'source' => $validated['source'],
            'entity' => $validated['entity'],
            'original_filename' => $request->file('file')->getClientOriginalName(),
            'path' => $path,
            'headers' => $sheet['headers'],
            'row_count' => count($sheet['rows']),
            'column_map' => $this->registry->suggestColumnMap(
                $this->registry->adapter($validated['source']),
                $this->registry->importer($validated['entity']),
                $sheet['headers'],
            ),
            'status' => MigrationImport::STATUS_UPLOADED,
            'user_id' => $request->user()?->id,
        ]);

        $import->update(['value_maps' => $this->preview->suggestedValueMaps($import)]);

        return redirect()->route('admin.data-migration.show', $import);
    }

    public function show(MigrationImport $import): Response
    {
        $importer = $this->registry->importer($import->entity);

        return Inertia::render('admin/data-migration/show', [
            'import' => [
                'id' => $import->id,
                'source' => $this->registry->adapter($import->source)->label(),
                'entity' => $importer->label(),
                'entity_description' => $importer->description(),
                'original_filename' => $import->original_filename,
                'row_count' => $import->row_count,
                'headers' => $import->headers,
                'column_map' => (object) ($import->column_map ?? []),
                'status' => $import->status,
                'dry_run_summary' => $import->dry_run_summary,
                'dry_run_at' => $import->dry_run_at?->toIso8601String(),
                'commit_summary' => $import->commit_summary,
                'committed_at' => $import->committed_at?->toIso8601String(),
            ],
            'fields' => collect($importer->fields())->map(fn ($meta, $field) => [
                'field' => $field,
                'label' => $meta['label'],
                'required' => (bool) ($meta['required'] ?? false),
                'help' => $meta['help'] ?? null,
            ])->values(),
            ...$this->preview->build($import),
        ]);
    }

    /** Save the column mapping, then show the value mappings it needs. Resets any earlier dry run. */
    public function updateMapping(Request $request, MigrationImport $import): RedirectResponse
    {
        $importer = $this->registry->importer($import->entity);

        $validated = $request->validate([
            'column_map' => ['present', 'array'],
            'column_map.*' => ['nullable', 'string', Rule::in($import->headers)],
            'value_maps' => ['nullable', 'array'],
            'value_maps.*' => ['array'],
            'value_maps.*.*' => ['nullable', 'string', 'max:191'],
        ]);

        $columnMap = array_filter(array_intersect_key($validated['column_map'], $importer->fields()));
        $missing = collect($importer->fields())
            ->filter(fn ($meta, $field) => ($meta['required'] ?? false) && empty($columnMap[$field]))
            ->map(fn ($meta) => $meta['label']);

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['column_map' => __('Map a column to every required field: :fields.', ['fields' => $missing->implode(', ')])]);
        }

        $import->update([
            'column_map' => $columnMap,
            'value_maps' => array_intersect_key($validated['value_maps'] ?? [], $importer->valueMaps()),
            'status' => MigrationImport::STATUS_UPLOADED,
            'dry_run_summary' => null,
            'dry_run_at' => null,
        ]);

        $import->update(['value_maps' => $this->preview->suggestedValueMaps($import)]);

        return back()->with('success', __('Mapping saved. Run a dry run to check it.'));
    }

    public function dryRun(MigrationImport $import, MigrationRunner $runner): RedirectResponse
    {
        $this->allowLongRun();

        $import->update([
            'dry_run_summary' => $runner->run($import, commit: false),
            'dry_run_at' => now(),
            'status' => $import->status === MigrationImport::STATUS_COMMITTED ? $import->status : MigrationImport::STATUS_DRY_RUN,
        ]);

        return back()->with('success', __('Dry run finished. Nothing was saved.'));
    }

    public function commit(MigrationImport $import, MigrationRunner $runner): RedirectResponse
    {
        if (! $import->dry_run_at) {
            return back()->with('error', __('Run a dry run with the current mapping before importing.'));
        }

        $this->allowLongRun();

        $import->update([
            'commit_summary' => $runner->run($import, commit: true),
            'committed_at' => now(),
            'status' => MigrationImport::STATUS_COMMITTED,
        ]);

        return back()->with('success', __('Import finished.'));
    }

    public function destroy(MigrationImport $import): RedirectResponse
    {
        Storage::disk('local')->delete($import->path);
        $import->delete();

        return redirect()->route('admin.data-migration.index')->with('success', __('Upload deleted. Records already imported stay.'));
    }

    private function allowLongRun(): void
    {
        set_time_limit(600);
        ini_set('memory_limit', '1024M');
    }
}
