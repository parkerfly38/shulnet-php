<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public calendar, iCal feeds, recurring events and guest event registration (issue #85).
 *
 * - calendars.slug names a calendar's public page and feed (/calendar?calendar={slug}, /calendar/feeds/{slug}.ics).
 * - event_series holds a repeat rule. Each occurrence is a real `event` row (series_id, original_start), so RSVPs,
 *   ticket types and Zoom work per occurrence. is_exception marks an occurrence edited on its own; series edits skip it.
 * - members.calendar_token is the secret in a member's private feed URL.
 * - event_r_s_v_p_s.donor_id links a guest registration to a Donor contact; payment_reference holds the processor's id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendars', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
            $table->text('description')->nullable()->after('slug');
        });

        $used = [];
        foreach (DB::table('calendars')->orderBy('id')->get(['id', 'name']) as $calendar) {
            $base = Str::slug($calendar->name) ?: 'calendar';
            $slug = $base;
            for ($i = 2; in_array($slug, $used, true); $i++) {
                $slug = $base.'-'.$i;
            }
            $used[] = $slug;
            DB::table('calendars')->where('id', $calendar->id)->update(['slug' => $slug]);
        }

        Schema::create('event_series', function (Blueprint $table) {
            $table->id();
            $table->dateTime('starts_at'); // first occurrence's start; the rule counts from here
            $table->unsignedInteger('duration_minutes')->nullable(); // null: occurrences have no end time
            $table->string('frequency', 10); // daily, weekly, monthly
            $table->unsignedSmallInteger('interval')->default(1);
            $table->json('by_day')->nullable(); // weekly: ["MO","WE"]
            $table->string('monthly_mode', 12)->nullable(); // day_of_month or weekday ("2nd Tuesday")
            $table->date('until')->nullable();
            $table->unsignedSmallInteger('count')->nullable();
            $table->json('exdates')->nullable(); // Y-m-d dates removed from the series
            $table->timestamps();
        });

        Schema::table('event', function (Blueprint $table) {
            $table->foreignId('series_id')->nullable()->after('calendar_id')->constrained('event_series')->cascadeOnDelete();
            $table->dateTime('original_start')->nullable()->after('series_id');
            $table->boolean('is_exception')->default(false)->after('original_start');
            $table->index(['series_id', 'original_start']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->string('calendar_token', 64)->nullable()->unique();
        });

        Schema::table('event_r_s_v_p_s', function (Blueprint $table) {
            $table->foreignId('donor_id')->nullable()->after('member_id')->constrained('donors')->nullOnDelete();
            $table->string('payment_reference')->nullable()->after('total_amount');
        });
    }

    public function down(): void
    {
        Schema::table('event_r_s_v_p_s', function (Blueprint $table) {
            $table->dropForeign(['donor_id']);
            $table->dropColumn(['donor_id', 'payment_reference']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['calendar_token']);
            $table->dropColumn('calendar_token');
        });

        Schema::table('event', function (Blueprint $table) {
            $table->dropForeign(['series_id']);
            $table->dropIndex(['series_id', 'original_start']);
            $table->dropColumn(['series_id', 'original_start', 'is_exception']);
        });

        Schema::dropIfExists('event_series');

        Schema::table('calendars', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'description']);
        });
    }
};
