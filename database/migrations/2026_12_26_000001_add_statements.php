<?php

use App\Models\Member;
use App\Services\Statements\StatementLetters;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account statements and year-end tax statements (issue #90). See App\Services\Statements\README.md.
 */
return new class extends Migration
{
    private const DUES_SETTING = 'membership_dues_tax_deductible';

    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->boolean('tax_deductible')->default(false)->after('account_type');
        });

        // The seeded donation accounts and any the office named the same way. Everything else starts as not
        // deductible, so a statement never claims too much; the office can change either on the account.
        DB::table('chart_of_accounts')->where('account_type', 'revenue')
            ->where(fn ($q) => $q->whereRaw("LOWER(account_name) LIKE 'donation%'")->orWhereRaw("LOWER(account_name) LIKE 'contribution%'"))
            ->update(['tax_deductible' => true]);

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('benefit_value', 10, 2)->default(0)->after('total');
        });

        // Dues invoices from the nightly billing had nothing marking them as dues but their notes.
        DB::table('invoices')->whereNull('invoiceable_type')->where('notes', 'like', 'Membership dues for %')
            ->update(['invoiceable_type' => Member::class, 'invoiceable_id' => DB::raw('member_id')]);

        if (! DB::table('settings')->where('key', self::DUES_SETTING)->exists()) {
            DB::table('settings')->insert([
                'key' => self::DUES_SETTING,
                'value' => 'false',
                'group' => 'membership',
                'type' => 'boolean',
                'description' => 'Count membership dues as tax-deductible contributions on year-end tax statements',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        Cache::forget('setting_'.self::DUES_SETTING);

        Schema::create('statement_sends', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch')->index();
            $table->string('type', 20);
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('donor_id')->nullable()->constrained('donors')->nullOnDelete();
            $table->string('email');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('queued');
            $table->string('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['type', 'period_end']);
        });

        foreach (StatementLetters::TEMPLATES as $slug => $meta) {
            if (DB::table('pdf_templates')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('pdf_templates')->insert([
                'name' => $meta['name'],
                'slug' => $slug,
                'description' => $meta['description'],
                'html_content' => StatementLetters::defaultHtml($slug),
                'available_fields' => json_encode(StatementLetters::availableFields($slug)),
                'category' => 'letter',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pdf_templates')->whereIn('slug', array_keys(StatementLetters::TEMPLATES))->delete();
        Schema::dropIfExists('statement_sends');
        DB::table('settings')->where('key', self::DUES_SETTING)->delete();
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn('benefit_value'));
        Schema::table('chart_of_accounts', fn (Blueprint $table) => $table->dropColumn('tax_deductible'));
    }
};
