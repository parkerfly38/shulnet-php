<?php

namespace App\Services\Migration\Contracts;

/**
 * One source format (another system's export). An adapter only knows that format: which headers mean which
 * ShulNET field, and how to clean a row. Everything that writes to ShulNET lives in the entity importers.
 */
interface SourceAdapter
{
    /** Stable key, stored in the source-ID ledger. Never change it once files have been imported. */
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /**
     * Header names this format uses for each field of an entity, used to pre-fill the column mapping.
     *
     * @return array<string, list<string>> field => header names
     */
    public function columnAliases(string $entity): array;

    /**
     * Clean one mapped row (field => raw value) before the importer sees it, e.g. split a combined name.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeRow(string $entity, array $row): array;
}
