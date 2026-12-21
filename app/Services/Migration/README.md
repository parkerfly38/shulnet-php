# Data migration (`App\Services\Migration`)

Imports exports from other synagogue management systems (issue #86). Self-contained: the admin screens
(`DataMigrationController`, `resources/js/pages/admin/data-migration`) only call into this folder.

## Pipeline

1. **Upload** a file for one record type (`MigrationImport`). `SpreadsheetReader` reads its header row and rows.
2. **Map columns**: `column_map` is field => header. `MigrationRegistry::suggestColumnMap` pre-fills it from
   field names, labels and the adapter's aliases.
3. **Map values**: `value_maps` is field => [raw value => ShulNET value], for the fields an importer lists in
   `valueMaps()` (charge type => GL account, fund => campaign, ...). `MigrationPreview` lists the distinct values.
4. **Dry run / commit**: `MigrationRunner` runs every row inside one transaction (rolled back for a dry run),
   each row in its own savepoint. A `RowException` rejects just that row.

## Idempotency

`migration_records` is a ledger keyed on (adapter key, entity, source ID) pointing at the ShulNET row created.
Importers check it through `ImportContext`: people, yahrzeits and honors are updated on re-import;
charges, pledges, payments and seats are skipped. Rows refer to each other by source IDs
(`person_id`, `account_id`, `charge_id`, `pledge_id`), resolved through the same ledger.

## Adding a source system

Write a `Contracts\SourceAdapter` in `Adapters/`, register it in `MigrationRegistry::ADAPTERS`, and give it:

- `columnAliases()`: that system's header names for each field, so mapping is pre-filled;
- `normalizeRow()`: any cleanup its format needs (split names, sign conventions, date formats).

Its `key()` goes into the ledger, so never change it once files have been imported. Adapters never write to
the database; importers (`Importers/`) do, and are shared by every source. Test with an anonymized sample
export from that system: it should import with balances that match the source.
