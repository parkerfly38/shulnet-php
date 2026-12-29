<?php

namespace App\Database\SqlServer;

use Illuminate\Database\SqlServerConnection;
use PDOStatement;

/** The `sqlsrv` connection, made to behave like the other databases. Registered in AppServiceProvider. */
class Connection extends SqlServerConnection
{
    /** The statement most recently prepared for reading. */
    private ?PDOStatement $reading = null;

    public function query()
    {
        return new QueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }

    public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        $this->reading = null;
        $rows = parent::select($query, $bindings, $useReadPdo, $fetchUsing);
        $statement = $this->reading;
        $this->reading = null;

        // A custom fetch mode returns shapes other than rows, so those are left alone.
        if ($rows === [] || $statement === null || $fetchUsing !== []) {
            return $rows;
        }

        return array_map((new RowTypes($statement))->apply(...), $rows);
    }

    public function cursor($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        $types = null;
        foreach (parent::cursor($query, $bindings, $useReadPdo, $fetchUsing) as $row) {
            if ($fetchUsing === []) {
                $types ??= new RowTypes($this->reading);
                $row = $types->apply($row);
            }
            yield $row;
        }
    }

    protected function prepared(PDOStatement $statement)
    {
        return $this->reading = parent::prepared($statement);
    }

    protected function getDefaultQueryGrammar()
    {
        return new QueryGrammar($this);
    }

    protected function getDefaultSchemaGrammar()
    {
        return new SchemaGrammar($this);
    }
}
