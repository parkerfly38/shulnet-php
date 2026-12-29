<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms and items that members book (issue #100). See App\Services\Bookings\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookable_resources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 10); // room or item
            $table->text('description')->nullable();
            // Whether members can ask for it. The office can always book it.
            $table->boolean('is_active')->default(true);
            // Weekday (0 is Sunday) to {"from": "HH:MM", "to": "HH:MM"}. A day that is missing is closed.
            $table->json('weekly_hours');
            $table->unsignedSmallInteger('notice_days')->default(0);
            $table->unsignedSmallInteger('advance_days')->nullable();
            $table->unsignedSmallInteger('max_hours')->nullable();
            // Kept free between two bookings, to clean and set up.
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->boolean('allows_overnight')->default(false);
            $table->decimal('fee', 10, 2)->default(0);
            $table->foreignId('gl_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bookable_resource_id')->constrained('bookable_resources');
            // Null when the office books for the synagogue itself.
            $table->foreignId('member_id')->nullable()->constrained('members')->cascadeOnDelete();
            $table->string('title');
            // Wall-clock times where the synagogue is, like event times.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 10); // pending, approved, declined or cancelled
            $table->decimal('fee', 10, 2)->default(0);
            $table->text('notes')->nullable();
            // What the office told the member with its decision.
            $table->text('office_note')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $table->timestamps();

            $table->index(['bookable_resource_id', 'status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('bookable_resources');
    }
};
