<?php

namespace App\Database\SqlServer;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\SqlServerGrammar;
use Illuminate\Support\Fluent;
use RuntimeException;

/** Makes the migrations mean the same thing on SQL Server as on the other databases. */
class SchemaGrammar extends SqlServerGrammar
{
    /**
     * SQL Server's unique indexes treat blanks (NULL) as equal, so only one row could leave an optional column blank.
     * Indexing only the rows with every column filled in gives the usual rule: blanks never clash.
     */
    public function compileUnique(Blueprint $blueprint, Fluent $command)
    {
        $filled = array_map(fn ($column) => $this->wrap($column).' is not null', $command->columns);

        return sprintf('create unique index %s on %s (%s) where %s%s',
            $this->wrap($command->index),
            $this->wrapTable($blueprint),
            $this->columnize($command->columns),
            implode(' and ', $filled),
            $command->online ? ' with (online = on)' : ''
        );
    }

    /** The key only checks; what should happen on delete is noted on it for DeleteRules, which explains why. */
    public function compileForeign(Blueprint $blueprint, Fluent $command)
    {
        $action = strtolower((string) $command->onDelete);
        $command->onDelete = null; // SQL Server has no "restrict" either; its default already refuses the delete.
        $key = parent::compileForeign($blueprint, $command);
        $command->onDelete = $action ?: null;

        if (! in_array($action, ['cascade', 'set null'], true)) {
            return $key;
        }
        if ((array) $command->references !== ['id'] || count($command->columns) !== 1) {
            throw new RuntimeException("On SQL Server, a delete rule needs a single-column key to an id: {$command->index}.");
        }

        return [$key, sprintf(
            'declare @schema sysname = schema_name(); exec sp_addextendedproperty %s, %s, \'SCHEMA\', @schema, \'TABLE\', %s, \'CONSTRAINT\', %s',
            $this->quoteString(DeleteRules::PROPERTY),
            $this->quoteString($action),
            $this->quoteString($this->getTablePrefix().$blueprint->getTable()),
            $this->quoteString($command->index),
        )];
    }
}
