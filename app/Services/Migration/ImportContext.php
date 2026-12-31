<?php

namespace App\Services\Migration;

use App\Models\Member;
use App\Models\MigrationRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * What an importer may use while importing a row: the source-ID ledger, the user's value mappings,
 * and a record of values that had no mapping (reported in the dry run).
 */
class ImportContext
{
    /** @var array<string, array<string, true>> field => raw values without a mapping */
    private array $unmapped = [];

    /**
     * @param  array<string, array<string, string>>  $valueMaps  field => [raw value => ShulNET value]
     */
    public function __construct(
        public readonly string $source,
        public readonly ?int $importId = null,
        private readonly array $valueMaps = [],
    ) {}

    /** The ShulNET model already imported for this source ID, if any. */
    public function find(string $entity, ?string $sourceId): ?Model
    {
        if ($sourceId === null || $sourceId === '') {
            return null;
        }

        $record = MigrationRecord::where('source', $this->source)
            ->where('entity', $entity)
            ->where('source_id', $sourceId)
            ->first();

        if (! $record || ! $record->model_type || ! class_exists($record->model_type)) {
            return null;
        }

        return $record->model_type::find($record->model_id);
    }

    public function imported(string $entity, string $sourceId): bool
    {
        return MigrationRecord::where('source', $this->source)
            ->where('entity', $entity)
            ->where('source_id', $sourceId)
            ->exists();
    }

    public function remember(string $entity, string $sourceId, ?Model $model): void
    {
        MigrationRecord::updateOrCreate(
            ['source' => $this->source, 'entity' => $entity, 'source_id' => $sourceId],
            ['model_type' => $model ? $model::class : null, 'model_id' => $model?->getKey(), 'migration_import_id' => $this->importId],
        );
    }

    /** The mapped ShulNET value for a raw value, or null (recorded as unmapped) when there is none. */
    public function mapValue(string $field, mixed $raw): ?string
    {
        $raw = Values::text($raw);

        if ($raw === null) {
            return null;
        }

        $mapped = $this->valueMaps[$field][$raw] ?? null;

        if ($mapped === null || $mapped === '') {
            $this->unmapped[$field][$raw] = true;

            return null;
        }

        return (string) $mapped;
    }

    /**
     * The member a row belongs to, by `person_id` or else `account_id` (the household's head).
     */
    public function member(array $row, bool $required = true): ?Member
    {
        $personId = Values::text($row['person_id'] ?? null);
        $accountId = Values::text($row['account_id'] ?? null);

        if ($personId !== null) {
            return $this->find('people', $personId)
                ?? throw new RowException("Unknown person ID \"{$personId}\". Import people first.");
        }

        if ($accountId !== null) {
            return $this->find('accounts', $accountId)
                ?? throw new RowException("Unknown account ID \"{$accountId}\". Import people first.");
        }

        if ($required) {
            throw new RowException('A person ID or an account ID is required.');
        }

        return null;
    }

    public static function sourceId(array $row): string
    {
        return Values::text($row['source_id'] ?? null) ?? throw new RowException('The source ID is empty.');
    }

    /** @return array<string, list<string>> */
    public function unmappedValues(): array
    {
        return array_map(fn (array $values) => array_keys($values), $this->unmapped);
    }
}
