<?php

namespace App\Services\Migration;

use App\Models\MigrationImport;
use App\Services\Migration\Contracts\EntityImporter;
use Illuminate\Support\Facades\DB;

/**
 * Runs an uploaded file through its adapter and importer. A dry run does every write inside a transaction
 * and rolls it back, so its counts and errors are exactly what a commit would produce. Each row runs in its
 * own savepoint: a rejected row leaves nothing behind, and the rest of the file still imports.
 */
class MigrationRunner
{
    private const MAX_ERRORS = 200;

    public function __construct(
        private readonly MigrationRegistry $registry,
        private readonly SpreadsheetReader $reader,
    ) {}

    /**
     * @return array{rows: int, created: int, updated: int, skipped: int, failed: int, errors: list<array{line: int, source_id: ?string, message: string}>, errors_truncated: bool, unmapped: array<string, list<string>>}
     */
    public function run(MigrationImport $import, bool $commit): array
    {
        $adapter = $this->registry->adapter($import->source);
        $importer = $this->registry->importer($import->entity);
        $context = new ImportContext($adapter->key(), $import->id, $import->value_maps ?? []);
        $columnMap = array_filter($import->column_map ?? []);
        $rows = $this->reader->read($import->path)['rows'];

        $summary = [
            'rows' => count($rows),
            EntityImporter::CREATED => 0,
            EntityImporter::UPDATED => 0,
            EntityImporter::SKIPPED => 0,
            'failed' => 0,
            'errors' => [],
            'errors_truncated' => false,
        ];

        DB::beginTransaction();

        try {
            foreach ($rows as $row) {
                $mapped = [];
                foreach ($columnMap as $field => $header) {
                    $mapped[$field] = $row['values'][$header] ?? null;
                }
                $mapped = $adapter->normalizeRow($importer->key(), $mapped);

                try {
                    $outcome = DB::transaction(fn () => $importer->import($mapped, $context));
                    $summary[$outcome]++;
                } catch (\Throwable $e) {
                    $summary['failed']++;

                    if (count($summary['errors']) < self::MAX_ERRORS) {
                        $summary['errors'][] = [
                            'line' => $row['line'],
                            'source_id' => Values::text($mapped['source_id'] ?? null),
                            'message' => $e instanceof RowException ? $e->getMessage() : 'Unexpected error: '.$e->getMessage(),
                        ];
                    } else {
                        $summary['errors_truncated'] = true;
                    }

                    if (! $e instanceof RowException) {
                        report($e);
                    }
                }
            }

            $commit ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $summary + ['unmapped' => $context->unmappedValues()];
    }
}
