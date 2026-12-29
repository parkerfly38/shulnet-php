<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dates members add for themselves (issue #104). See App\Services\PersonalDates\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('yahrzeit', function (Blueprint $table) {
            // official, pending or declined. Everything already here, or added by the office, is official.
            $table->string('review_status', 20)->default('official')->index();
        });

        Schema::create('personal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('type', 20); // birthday, anniversary
            $table->string('name');
            $table->string('calendar', 10); // hebrew, gregorian
            $table->unsignedTinyInteger('day');
            $table->string('month', 20); // a Hebrew month's name, or 1 to 12
            $table->unsignedSmallInteger('year')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_events');

        // Without the column, dates the office never accepted would join the official list.
        Schema::getConnection()->table('yahrzeit')->where('review_status', '!=', 'official')->delete();

        Schema::table('yahrzeit', function (Blueprint $table) {
            $table->dropIndex(['review_status']);
        });
        Schema::table('yahrzeit', function (Blueprint $table) {
            $table->dropColumn('review_status');
        });
    }
};
