<?php

namespace Tests\Unit\Database;

use App\Database\SqlServer\Connection;
use App\Database\SqlServer\DeleteRules;
use App\Database\SqlServer\RowTypes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The SQL written for SQL Server, and how its values are read. Nothing here connects to a server. */
class SqlServerSchemaTest extends TestCase
{
    public function test_unique_indexes_leave_out_rows_with_blanks(): void
    {
        $connection = DB::connection('sqlsrv');
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->useDefaultSchemaGrammar();

        $table = new Blueprint($connection, 'event');
        $table->unique(['worship_service_id', 'service_date']);

        $this->assertSame([
            'create unique index "event_worship_service_id_service_date_unique" on "event" ("worship_service_id", "service_date")'
            .' where "worship_service_id" is not null and "service_date" is not null',
        ], $table->toSql());
    }

    public function test_foreign_keys_only_check_and_note_their_delete_rule(): void
    {
        $connection = DB::connection('sqlsrv');
        $connection->useDefaultSchemaGrammar();

        $table = new Blueprint($connection, 'payments');
        $table->foreign('member_id')->references('id')->on('members')->cascadeOnDelete();
        $table->foreign('seat_id')->references('id')->on('seats')->restrictOnDelete();
        $sql = $table->toSql();

        $this->assertCount(3, $sql);
        $this->assertStringEndsWith('foreign key ("member_id") references "members" ("id")', $sql[0]);
        $this->assertStringContainsString("N'delete_rule', N'cascade'", $sql[1]);
        $this->assertStringEndsWith('foreign key ("seat_id") references "seats" ("id")', $sql[2]);
    }

    public function test_the_delete_trigger_unlinks_then_cascades(): void
    {
        $connection = DB::connection('sqlsrv');
        $connection->useDefaultSchemaGrammar();

        $sql = (new DeleteRules($connection))->trigger('payments', collect([
            (object) ['child' => 'payments', 'column' => 'refund_of_id', 'action' => 'cascade'],
            (object) ['child' => 'charges', 'column' => 'payment_id', 'action' => 'cascade'],
            (object) ['child' => 'gifts', 'column' => 'payment_id', 'action' => 'set null'],
        ]));

        $this->assertStringContainsString('while @@rowcount > 0 insert into @doomed select id from "payments" where ("refund_of_id" in', $sql);
        $unlink = strpos($sql, 'update "gifts" set "payment_id" = null');
        $cascade = strpos($sql, 'delete from "charges"');
        $own = strpos($sql, 'delete from "payments"');
        $this->assertTrue($unlink !== false && $unlink < $cascade && $cascade < $own);
    }

    public function test_values_get_the_types_the_app_expects(): void
    {
        $this->assertSame(5, RowTypes::converter('bigint')('5'));
        $this->assertSame(1.5, RowTypes::converter('float')('1.5'));
        $this->assertSame('-0.50', RowTypes::converter('decimal')('-.50'));
        $this->assertSame('09:30:00', RowTypes::converter('time')('09:30:00.0000000'));
        $this->assertSame('2026-01-02 03:04:05.120', RowTypes::converter('datetime')('2026-01-02 03:04:05.120'));
        $this->assertNull(RowTypes::converter('nvarchar'));
    }

    public function test_a_column_is_sorted_by_once(): void
    {
        $sql = DB::connection('sqlsrv')->table('payments')->orderBy('id')->orderByDesc('paid_at')->orderByDesc('id')->toSql();

        $this->assertSame('select * from "payments" order by "id" asc, "paid_at" desc', str_replace(['[', ']'], '"', $sql));
    }
}
