<?php

use App\Services\InvoiceReminders\ReminderPolicy;
use App\Services\Sms\SmsSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Text messages through Twilio (issue #95). See App\Services\Sms\README.md.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        SmsSettings::ENABLED => 'Send text messages through Twilio',
        SmsSettings::ACCOUNT_SID => 'Twilio Account SID',
        SmsSettings::AUTH_TOKEN => 'Twilio Auth Token',
        SmsSettings::FROM => 'Twilio phone number or messaging service SID that texts come from',
        SmsSettings::COUNTRY_CODE => 'Country code for phone numbers written without one',
        SmsSettings::QUIET_START => 'No texts go out from this time',
        SmsSettings::QUIET_END => 'Texts held during quiet hours go out at this time',
    ];

    public function up(): void
    {
        Schema::create('sms_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained('members')->cascadeOnDelete();
            // International form, such as +12125550123, here and in the tables below.
            $table->string('phone', 20)->index();
            $table->boolean('opted_in');
            // "member", "office" or "text".
            $table->string('source', 20);
            $table->timestamps();
        });

        Schema::create('sms_stops', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->timestamps();
        });

        Schema::create('sms_batches', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->string('audience', 20);
            $table->string('audience_name')->nullable();
            $table->string('created_by_name');
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            // Null for automatic reminders.
            $table->foreignId('sms_batch_id')->nullable()->constrained('sms_batches')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('phone', 20);
            // "office", "yahrzeit", "honor" or "invoice".
            $table->string('kind', 20);
            $table->text('body');
            $table->string('status', 20)->index();
            $table->string('error')->nullable();
            $table->string('twilio_sid', 40)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::table('invoice_reminders', function (Blueprint $table) {
            // A reminder can go by text alone.
            $table->string('email')->nullable()->change();
            $table->string('phone', 20)->nullable();
        });

        foreach (self::DESCRIPTIONS as $key => $description) {
            $this->addSetting($key, SmsSettings::DEFAULTS[$key], 'integrations', match ($key) {
                SmsSettings::ENABLED => 'boolean',
                SmsSettings::AUTH_TOKEN => 'password',
                SmsSettings::QUIET_START, SmsSettings::QUIET_END => 'time',
                default => 'text',
            }, $description);
        }

        $this->addSetting('honor_reminder_text', 'false', 'jewish_calendar', 'boolean', 'Also text Torah honor reminders to members who agreed to texts');
        $this->addSetting(ReminderPolicy::TEXT, 'false', ReminderPolicy::GROUP, 'boolean', 'Also text invoice reminders to members who agreed to texts');
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', [...array_keys(self::DESCRIPTIONS), 'honor_reminder_text', ReminderPolicy::TEXT])->delete();

        // Reminders sent only by text have no address to go back to.
        DB::table('invoice_reminders')->whereNull('email')->update(['email' => '']);
        Schema::table('invoice_reminders', function (Blueprint $table) {
            $table->dropColumn('phone');
            $table->string('email')->nullable(false)->change();
        });

        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_batches');
        Schema::dropIfExists('sms_stops');
        Schema::dropIfExists('sms_consents');
    }

    private function addSetting(string $key, string $value, string $group, string $type, string $description): void
    {
        if (! DB::table('settings')->where('key', $key)->exists()) {
            DB::table('settings')->insert([
                'key' => $key, 'value' => $value, 'group' => $group, 'type' => $type, 'description' => $description,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Cache::forget('setting_'.$key);
    }
};
