<?php

namespace App\Services\Migration\Contracts;

use App\Services\Migration\ImportContext;

/**
 * Writes one kind of record (people, charges, payments, ...) into ShulNET, whatever system it came from.
 */
interface EntityImporter
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const SKIPPED = 'skipped';

    public function key(): string;

    public function label(): string;

    /** What must be imported first, shown on the upload screen. */
    public function description(): string;

    /**
     * The fields a column can be mapped to. Every importer has a required `source_id`.
     *
     * @return array<string, array{label: string, required?: bool, help?: string}>
     */
    public function fields(): array;

    /**
     * Fields whose values must be translated to ShulNET choices (charge type => GL account, ...).
     *
     * @return array<string, array{label: string, options: list<array{value: string, label: string}>}>
     */
    public function valueMaps(): array;

    /**
     * Import one row. Returns CREATED, UPDATED or SKIPPED (already imported); throws RowException to reject it.
     *
     * @param  array<string, mixed>  $row  field => raw value
     */
    public function import(array $row, ImportContext $context): string;
}
