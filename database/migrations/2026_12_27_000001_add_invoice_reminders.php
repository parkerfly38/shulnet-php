<?php

use App\Services\InvoiceReminders\ReminderLetter;
use App\Services\InvoiceReminders\ReminderPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automated invoice reminders (issue #91). See App\Services\InvoiceReminders\README.md.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        ReminderPolicy::ENABLED => 'Email members reminders about unpaid invoices',
        ReminderPolicy::DAYS => 'Days from the due date to send invoice reminders, e.g. -7,0,30',
        ReminderPolicy::OFF_KINDS => 'Kinds of invoice that get no reminders',
        ReminderPolicy::SUBJECT => 'Subject line of invoice reminder emails',
    ];

    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->boolean('no_invoice_reminders')->default(false);
        });

        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            // Negative is before the due date.
            $table->integer('days_from_due');
            $table->string('email');
            $table->string('status', 20);
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            // What keeps a step from ever going out twice.
            $table->unique(['invoice_id', 'days_from_due']);
        });

        foreach (self::DESCRIPTIONS as $key => $description) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => ReminderPolicy::DEFAULTS[$key],
                    'group' => ReminderPolicy::GROUP,
                    'type' => $key === ReminderPolicy::ENABLED ? 'boolean' : 'string',
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget('setting_'.$key);
        }

        if (! DB::table('pdf_templates')->where('slug', ReminderLetter::SLUG)->exists()) {
            DB::table('pdf_templates')->insert([
                'name' => 'Invoice Reminder Email',
                'slug' => ReminderLetter::SLUG,
                'description' => 'Emailed to members about unpaid invoices, on the schedule under Invoice Reminders. The same wording is used before and after the due date.',
                'html_content' => ReminderLetter::defaultHtml(),
                'available_fields' => json_encode(ReminderLetter::availableFields()),
                'category' => 'letter',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pdf_templates')->where('slug', ReminderLetter::SLUG)->delete();
        DB::table('settings')->whereIn('key', array_keys(self::DESCRIPTIONS))->delete();
        Schema::dropIfExists('invoice_reminders');
        Schema::table('members', fn (Blueprint $table) => $table->dropColumn('no_invoice_reminders'));
    }
};
