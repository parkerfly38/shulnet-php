<?php

use App\Services\WorshipSchedule\SchedulePolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rule-based service schedule and weekly schedule email (issue #94). See App\Services\WorshipSchedule\README.md.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        SchedulePolicy::CALENDAR => 'Calendar that service times are put on',
        SchedulePolicy::WEEK_STARTS => 'First day of the weekly schedule, 0 (Sunday) to 6',
        SchedulePolicy::EMAIL_ENABLED => 'Email members the weekly schedule',
        SchedulePolicy::EMAIL_DAY => 'Day the weekly schedule is emailed, 0 (Sunday) to 6',
        SchedulePolicy::EMAIL_HOUR => 'Hour the weekly schedule is emailed, 0 to 23, in the site time zone',
        SchedulePolicy::EMAIL_SINCE => 'When the email settings last changed; no email due before then is sent',
    ];

    public function up(): void
    {
        Schema::create('worship_services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable(); // null: no end time
            $table->boolean('active')->default(true);
            $table->json('rules'); // see App\Services\WorshipSchedule\ServiceRule
            $table->json('skipped_dates')->nullable(); // Y-m-d dates the office cancelled
            $table->timestamps();
        });

        Schema::table('event', function (Blueprint $table) {
            // Set on events the schedule made. is_exception marks one changed by hand, which the schedule then leaves alone.
            $table->foreignId('worship_service_id')->nullable()->constrained('worship_services')->nullOnDelete();
            $table->date('service_date')->nullable();
            $table->unique(['worship_service_id', 'service_date']);
        });

        Schema::create('schedule_emails', function (Blueprint $table) {
            $table->id();
            $table->date('week_start');
            $table->string('email');
            $table->string('status', 20);
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            // What keeps a week from ever going out twice to one address.
            $table->unique(['week_start', 'email']);
        });

        Schema::create('schedule_unsubscribes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamps();
        });

        foreach (self::DESCRIPTIONS as $key => $description) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => SchedulePolicy::DEFAULTS[$key],
                    'group' => SchedulePolicy::GROUP,
                    'type' => $key === SchedulePolicy::EMAIL_ENABLED ? 'boolean' : 'string',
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
        Schema::dropIfExists('schedule_unsubscribes');
        Schema::dropIfExists('schedule_emails');

        Schema::table('event', function (Blueprint $table) {
            $table->dropForeign(['worship_service_id']);
            $table->dropUnique(['worship_service_id', 'service_date']);
            $table->dropColumn(['worship_service_id', 'service_date']);
        });

        Schema::dropIfExists('worship_services');
    }
};
