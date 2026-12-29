<?php

namespace App\Services\Migration;

use App\Services\Migration\Adapters\GenericAdapter;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\Contracts\SourceAdapter;
use App\Services\Migration\Importers\ChargesImporter;
use App\Services\Migration\Importers\HonorsImporter;
use App\Services\Migration\Importers\PaymentsImporter;
use App\Services\Migration\Importers\PeopleImporter;
use App\Services\Migration\Importers\PledgesImporter;
use App\Services\Migration\Importers\SeatsImporter;
use App\Services\Migration\Importers\YahrzeitsImporter;

/**
 * The source formats and record types the migration tool knows. Add an adapter here to support a new system.
 */
class MigrationRegistry
{
    /** Source formats. */
    private const ADAPTERS = [
        GenericAdapter::class,
    ];

    /** Record types, in the order they should be imported (later ones refer to earlier ones). */
    private const IMPORTERS = [
        PeopleImporter::class,
        YahrzeitsImporter::class,
        ChargesImporter::class,
        PledgesImporter::class,
        PaymentsImporter::class,
        SeatsImporter::class,
        HonorsImporter::class,
    ];

    /** @return array<string, SourceAdapter> */
    public function adapters(): array
    {
        return collect(self::ADAPTERS)->map(fn (string $class) => app($class))->keyBy(fn (SourceAdapter $a) => $a->key())->all();
    }

    /** @return array<string, EntityImporter> */
    public function importers(): array
    {
        return collect(self::IMPORTERS)->map(fn (string $class) => app($class))->keyBy(fn (EntityImporter $i) => $i->key())->all();
    }

    public function adapter(string $key): SourceAdapter
    {
        return $this->adapters()[$key] ?? throw new \InvalidArgumentException("Unknown source format {$key}.");
    }

    public function importer(string $key): EntityImporter
    {
        return $this->importers()[$key] ?? throw new \InvalidArgumentException("Unknown record type {$key}.");
    }

    /**
     * A first guess at the column mapping: each field gets the header that matches its name, label or an alias.
     *
     * @param  list<string>  $headers
     * @return array<string, string> field => header
     */
    public function suggestColumnMap(SourceAdapter $adapter, EntityImporter $importer, array $headers): array
    {
        $byKey = collect($headers)->keyBy(fn (string $h) => Values::key($h));
        $aliases = $adapter->columnAliases($importer->key());
        $map = [];

        foreach ($importer->fields() as $field => $meta) {
            $candidates = array_merge([$field, $meta['label']], $aliases[$field] ?? []);

            foreach ($candidates as $candidate) {
                $header = $byKey->get(Values::key($candidate));

                if ($header !== null && ! in_array($header, $map, true)) {
                    $map[$field] = $header;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * A first guess at a value mapping: a raw value maps to the option whose value or label matches it.
     *
     * @param  list<array{value: string, label: string}>  $options
     */
    public function suggestValue(string $raw, array $options): ?string
    {
        $key = Values::key($raw);

        foreach ($options as $option) {
            if ($key !== '' && (Values::key($option['value']) === $key || Values::key($option['label']) === $key)) {
                return $option['value'];
            }
        }

        return null;
    }
}
