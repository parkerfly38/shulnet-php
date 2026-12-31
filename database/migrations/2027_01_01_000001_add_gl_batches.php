<?php

use App\Services\GLBatches\BatchAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recorded GL batches (issue #99). See App\Services\GLBatches\README.md.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        BatchAccounts::DEPOSITS => 'GL accounts that receive money in GL batches, by payment method',
        BatchAccounts::UNASSIGNED => 'GL account for income that has no account of its own in GL batches',
    ];

    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->string('quickbooks_name')->nullable();
        });

        Schema::create('gl_batches', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_debits', 12, 2);
            $table->unsignedInteger('entry_count');
            $table->string('created_by_name');
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gl_batch_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gl_batch_id')->constrained('gl_batches')->cascadeOnDelete();
            // What keeps a payment from ever being in two batches, e.g. "payment:12".
            $table->string('source', 64)->unique();
            $table->date('entry_date');
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable();
            // Copied, not linked, so a batch never changes after it is made.
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('name')->nullable();
            $table->string('method', 50);
            $table->string('transaction_id')->nullable();
            $table->json('lines');
            $table->timestamps();
        });

        foreach (self::DESCRIPTIONS as $key => $description) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => '',
                    'group' => BatchAccounts::GROUP,
                    'type' => 'string',
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget('setting_'.$key);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::DESCRIPTIONS))->delete();
        Schema::dropIfExists('gl_batch_entries');
        Schema::dropIfExists('gl_batches');
        Schema::table('chart_of_accounts', fn (Blueprint $table) => $table->dropColumn('quickbooks_name'));
    }
};
