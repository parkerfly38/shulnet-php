<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-up sheets: forms with dated slots that members take (issue #102). See App\Services\SignUps\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('is_sign_up')->default(false);
            // Where the price of paid slots is posted.
            $table->foreignId('gl_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            // Days before a slot to email whoever took it. Null sends none.
            $table->unsignedSmallInteger('reminder_days')->nullable();
            // The member care alert a meal train is for.
            $table->foreignId('note_id')->nullable()->constrained('notes')->nullOnDelete();
        });

        Schema::table('form_submissions', function (Blueprint $table) {
            // Set for sign-up sheets only; other forms are anonymous.
            $table->foreignId('member_id')->nullable()->constrained('members')->cascadeOnDelete();
        });

        Schema::create('form_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('label');
            $table->date('date');
            $table->string('start_time', 5)->nullable(); // HH:MM
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();

            $table->index(['form_id', 'date']);
        });

        Schema::create('form_slot_claims', function (Blueprint $table) {
            $table->id();
            // Unique: a slot can't be taken twice, even by two people at the same moment.
            $table->foreignId('form_slot_id')->unique()->constrained('form_slots')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('form_submission_id')->nullable()->constrained('form_submissions')->nullOnDelete();
            $table->decimal('price', 10, 2)->default(0);
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $table->dateTime('reminded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_slot_claims');
        Schema::dropIfExists('form_slots');

        Schema::table('form_submissions', fn (Blueprint $table) => $table->dropConstrainedForeignId('member_id'));

        Schema::table('forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('note_id');
            $table->dropConstrainedForeignId('gl_account_id');
            $table->dropColumn(['is_sign_up', 'reminder_days']);
        });
    }
};
