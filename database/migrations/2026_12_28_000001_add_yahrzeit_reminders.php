<?php

use App\Services\YahrzeitReminders\ReminderPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic yahrzeit reminders (issue #92). See App\Services\YahrzeitReminders\README.md.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        ReminderPolicy::ENABLED => 'Send mourners reminders before a yahrzeit',
        ReminderPolicy::DAYS => 'Days before the yahrzeit to send reminders, e.g. 10 or 10,3',
        ReminderPolicy::CHANNELS => 'How yahrzeit reminders are sent: email, push or both',
    ];

    public function up(): void
    {
        Schema::create('yahrzeit_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('yahrzeit_id')->constrained('yahrzeit')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            // The Hebrew year the yahrzeit falls in.
            $table->unsignedSmallInteger('hebrew_year');
            $table->unsignedSmallInteger('days_before');
            $table->string('status', 20);
            // "email", "push" or "email,push".
            $table->string('sent_by', 20)->nullable();
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            // What keeps a reminder from ever going out twice.
            $table->unique(['yahrzeit_id', 'member_id', 'hebrew_year', 'days_before'], 'yahrzeit_reminders_step_unique');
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
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::DESCRIPTIONS))->delete();
        Schema::dropIfExists('yahrzeit_reminders');
    }
};
