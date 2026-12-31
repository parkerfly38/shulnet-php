<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A calendar may belong to one board (issue #40).
 * Calendar.board_id is optional. When set, Calendar.public and Calendar.members_only stay false.
 * Deleting the board sets Calendar.board_id to null, which leaves the calendar administrators-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendars', function (Blueprint $table) {
            $table->foreignId('board_id')
                ->nullable()
                ->after('public')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('calendars', function (Blueprint $table) {
            $table->dropConstrainedForeignId('board_id');
        });
    }
};
