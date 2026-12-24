<?php

namespace App\Database\SqlServer;

use Illuminate\Database\Connection as DatabaseConnection;
use Illuminate\Support\Collection;

/**
 * Cascade and set-null deletes for SQL Server, done by triggers.
 *
 * SQL Server refuses foreign keys whose cascades can reach a table by two routes, such as a member's payments directly
 * and through their invoices. So SchemaGrammar creates every key without a delete action and notes the intended one on
 * it, and after migrations this writes one trigger per parent table that does the work.
 */
class DeleteRules
{
    /** The extended property holding a key's intended action. */
    public const PROPERTY = 'delete_rule';

    private const SUFFIX = '_delete_rules';

    public function __construct(private readonly DatabaseConnection $connection) {}

    /** Bring every trigger in line with the foreign keys that exist now. */
    public function apply(): void
    {
        $rules = $this->rules()->groupBy('parent');

        foreach ($this->triggers()->diff($rules->keys()) as $table) {
            $this->connection->statement('drop trigger '.$this->wrap($table.self::SUFFIX));
        }
        foreach ($rules as $table => $own) {
            $this->connection->unprepared($this->trigger($table, $own));
        }
    }

    /**
     * @param  Collection<int, object{child: string, column: string, action: string}>  $rules
     */
    public function trigger(string $table, Collection $rules): string
    {
        [$self, $others] = $rules->partition(fn (object $rule) => $rule->child === $table);
        $doomed = 'in (select id from @doomed)';
        $lines = ['insert into @doomed select id from deleted;'];

        // Rows in this table that go with the deleted ones, and theirs in turn: this trigger won't fire for them.
        if (($cascades = $self->where('action', 'cascade'))->isNotEmpty()) {
            $matches = $cascades->map(fn (object $rule) => $this->wrap($rule->column).' '.$doomed)->implode(' or ');
            $lines[] = 'while @@rowcount > 0 insert into @doomed select id from '.$this->wrap($table)
                ." where ({$matches}) and id not in (select id from @doomed);";
        }
        // Blank the links first, so a row that is both unlinked and deleted never blocks the delete.
        foreach ($self->concat($others)->where('action', 'set null') as $rule) {
            $column = $this->wrap($rule->column);
            $lines[] = 'update '.$this->wrap($rule->child)." set {$column} = null where {$column} {$doomed};";
        }
        foreach ($others->where('action', 'cascade') as $rule) {
            $lines[] = 'delete from '.$this->wrap($rule->child).' where '.$this->wrap($rule->column)." {$doomed};";
        }
        $lines[] = 'delete from '.$this->wrap($table)." where id {$doomed};";

        return 'create or alter trigger '.$this->wrap($table.self::SUFFIX).' on '.$this->wrap($table)
            ." instead of delete as begin\nset nocount on;\nif not exists (select 1 from deleted) return;\n"
            ."declare @doomed table (id bigint primary key);\n".implode("\n", $lines)."\nend";
    }

    /** @return Collection<int, object{parent: string, child: string, column: string, action: string}> */
    private function rules(): Collection
    {
        return collect($this->connection->select(
            'select object_name(fk.referenced_object_id) as parent, object_name(fk.parent_object_id) as child,'
            .' col_name(fkc.parent_object_id, fkc.parent_column_id) as [column], cast(p.value as nvarchar(20)) as action'
            .' from sys.foreign_keys fk join sys.foreign_key_columns fkc on fkc.constraint_object_id = fk.object_id'
            .' join sys.extended_properties p on p.class = 1 and p.major_id = fk.object_id and p.minor_id = 0 and p.name = ?'
            .' where fk.schema_id = schema_id() order by child, [column]',
            [self::PROPERTY],
        ));
    }

    /** @return Collection<int, string> the tables that have one of these triggers */
    private function triggers(): Collection
    {
        return collect($this->connection->select(
            'select object_name(t.parent_id) as [table] from sys.triggers t join sys.tables o on o.object_id = t.parent_id'
            .' where o.schema_id = schema_id() and t.name = object_name(t.parent_id) + ?',
            [self::SUFFIX],
        ))->pluck('table');
    }

    private function wrap(string $name): string
    {
        return $this->connection->getSchemaGrammar()->wrap($name);
    }
}
