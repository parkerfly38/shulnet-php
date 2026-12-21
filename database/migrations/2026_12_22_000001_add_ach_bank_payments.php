<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ACH / bank account payments (issue #87). A bank payment is "pending" until the processor reports it settled,
 * and only then counts toward an invoice or a campaign. See App\Services\Payments\README.md.
 */
return new class extends Migration
{
    private const SETTINGS = [
        'ach_enabled' => ['type' => 'boolean', 'value' => 'false', 'description' => 'Let members and donors pay by bank account (ACH). Stripe and Authorize.Net only; turn on ACH / eCheck in your processor account first.'],
        'stripe_webhook_secret' => ['type' => 'password', 'value' => '', 'description' => 'Signing secret of the Stripe webhook that reports bank payment settlement (starts with whsec_).'],
    ];

    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('settled_at')->nullable()->after('paid_at');
            $table->string('failure_reason')->nullable()->after('settled_at');
            $table->index('transaction_id');
            $table->index(['payment_method', 'status']);
        });

        Schema::table('gifts', function (Blueprint $table) {
            // Null once the money is in hand. "pending" or "failed" gifts are hidden from every total.
            $table->string('settlement_status', 20)->nullable()->after('reference');
            $table->string('settlement_processor', 30)->nullable()->after('settlement_status');
            $table->index('settlement_status');
        });

        foreach (self::SETTINGS as $key => $meta) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $meta['value'],
                    'group' => 'general',
                    'type' => $meta['type'],
                    'description' => $meta['description'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Cache::forget("setting_{$key}");
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();

        Schema::table('gifts', function (Blueprint $table) {
            $table->dropIndex(['settlement_status']);
            $table->dropColumn(['settlement_status', 'settlement_processor']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
            $table->dropIndex(['payment_method', 'status']);
            $table->dropColumn(['settled_at', 'failure_reason']);
        });
    }
};
