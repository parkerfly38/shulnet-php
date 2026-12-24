# Microsoft SQL Server

ShulNET runs on SQL Server through Laravel's `sqlsrv` connection.

## Setup

1. Install Microsoft's [ODBC driver 18](https://learn.microsoft.com/sql/connect/odbc/download-odbc-driver-for-sql-server) and the `pdo_sqlsrv` PHP extension (`pecl install pdo_sqlsrv`). PHP's own `pdo_dblib` is not a substitute: use Microsoft's driver so Hebrew is stored correctly.
2. Create an empty database, and a login that owns it (`db_owner`), because the migrations create tables and triggers.
3. Set the connection in `.env`, then run `php artisan migrate`:

```env
DB_CONNECTION=sqlsrv
DB_HOST=127.0.0.1
DB_PORT=1433
DB_DATABASE=shulnet
DB_USERNAME=shulnet
DB_PASSWORD=
# The connection is encrypted and the server's certificate is checked.
# For a server with a self-signed certificate, such as a local one, set this to yes.
DB_TRUST_SERVER_CERTIFICATE=no
```

**Docker:** the ShulNET image leaves the driver out, because installing it accepts Microsoft's licence terms. To include it, build with `docker build --build-arg WITH_SQLSRV=true -t shulnet-php:sqlsrv .`

This sets up a new install. It does not move data from another database.

## How it differs from the other databases

The code is in `app/Database/SqlServer`. Write migrations and queries as usual; these happen by themselves:

- **Unique indexes** skip rows where any of the columns is blank. SQL Server would otherwise allow only one blank.
- **Cascade and set-null deletes** are done by triggers named `<table>_delete_rules`. SQL Server refuses keys whose cascades reach a table by two routes, such as a member's payments directly and through their invoices. The foreign keys themselves only check. `php artisan migrate` and `migrate:rollback` rewrite the triggers when they finish, so don't edit them by hand. If you add a foreign key outside a migration, it has no delete rule until the next migration runs.

- **Values** come back with the types the app expects. Microsoft's driver returns IDs, counts and flags as text.
- **Sorting** by the same column twice, which SQL Server refuses, keeps only the first.
- **Long lists of IDs** in `whereIn` are written into the SQL, because a query can carry at most 2,100 values.
- **Dates** are read year first, whatever the login's language.

`tests/Feature/DatabaseRulesTest.php` checks the main ones on whichever database the tests use.

## Testing

SQLite is the default database, and the GitHub tests run on SQLite only. After changing migrations, raw queries or `app/Database/SqlServer`, run the suite against an empty SQL Server database. Never use a real one, because the tests erase it:

```bash
DB_CONNECTION=sqlsrv DB_HOST=127.0.0.1 DB_PORT=1433 DB_DATABASE=shulnet_test DB_USERNAME=sa DB_PASSWORD=secret DB_TRUST_SERVER_CERTIFICATE=yes ./vendor/bin/phpunit
```

## Queries

- Group by the expression, not by its alias.
- Chunk long `whereIn` lists of text, and large inserts, to stay under 2,100 values.
