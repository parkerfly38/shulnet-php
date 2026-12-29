<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saved payment methods and autopay (issue #88). Only gateway tokens are stored, never card or account
 * numbers. See App\Services\Payments\Vault\README.md and App\Services\Autopay\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('processor', 30);
            $table->string('type', 10); // card or bank
            $table->string('gateway_customer_id');
            $table->string('gateway_method_id');
            // For display only: "Visa ending in 4242", "Test Bank ending in 6789".
            $table->string('label', 60)->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            // Kept after removal so the member's gateway customer is reused.
            $table->softDeletes();
            $table->index(['member_id', 'processor']);
            $table->unique(['processor', 'gateway_method_id']);
        });

        Schema::create('autopay_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            // Invoices due before this date are never charged.
            $table->date('starts_on');
            // What the member agreed to, kept after autopay ends as proof of authorization.
            $table->text('authorization_text');
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['member_id', 'ended_at']);
        });

        Schema::create('autopay_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->date('next_attempt_on')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_on']);
        });

        if (! DB::table('settings')->where('key', 'autopay_retry_days')->exists()) {
            DB::table('settings')->insert([
                'key' => 'autopay_retry_days',
                'value' => '3,7',
                'group' => 'general',
                'type' => 'text',
                'description' => 'Days to wait before each retry of a failed autopay charge, separated by commas.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Cache::forget('setting_autopay_retry_days');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'autopay_retry_days')->delete();
        Schema::dropIfExists('autopay_charges');
        Schema::dropIfExists('autopay_enrollments');
        Schema::dropIfExists('saved_payment_methods');
    }
};
