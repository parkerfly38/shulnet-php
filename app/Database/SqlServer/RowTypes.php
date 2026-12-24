<?php

namespace App\Database\SqlServer;

use PDOStatement;

/**
 * Microsoft's driver returns IDs, counts and flags as text, and pads times. The other databases don't, and the app
 * compares IDs strictly, so this gives each value the type and format the app expects.
 */
class RowTypes
{
    /** @var array<string, callable(string): mixed> by column name */
    private array $converters = [];

    public function __construct(PDOStatement $statement)
    {
        for ($i = 0; $i < $statement->columnCount(); $i++) {
            $column = $statement->getColumnMeta($i);
            // Assigned even when null: of two columns with the same name, the later one is what the row holds.
            $this->converters[$column['name']] = self::converter($column['sqlsrv:decl_type'] ?? '');
        }
        $this->converters = array_filter($this->converters);
    }

    /** @param  object|array<string, mixed>  $row */
    public function apply(object|array $row): object|array
    {
        foreach ($this->converters as $name => $convert) {
            if (is_object($row) && isset($row->{$name})) {
                $row->{$name} = $convert($row->{$name});
            } elseif (is_array($row) && isset($row[$name])) {
                $row[$name] = $convert($row[$name]);
            }
        }

        return $row;
    }

    /** @return (callable(string): mixed)|null */
    public static function converter(string $type): ?callable
    {
        return match (strtok(strtolower($type), ' (')) {
            'bigint', 'int', 'smallint', 'tinyint', 'bit' => intval(...),
            'float', 'real' => floatval(...),
            // ".50" to "0.50"
            'decimal', 'numeric' => fn (string $value) => preg_replace('/^(-?)\./', '${1}0.', $value),
            // "09:30:00.0000000" to "09:30:00", keeping any real fraction
            'datetime', 'datetime2', 'time' => fn (string $value) => preg_replace('/\.0+$/', '', $value),
            default => null,
        };
    }
}
