<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds (issue #89): a refund is a payment with a negative amount that points at the one it returns.
 * See App\Services\Payments\Refunds\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('refund_of_id')->nullable()->after('member_id')->constrained('payments')->cascadeOnDelete();
            $table->string('refund_reason', 500)->nullable()->after('failure_reason');
            $table->foreignId('refunded_by')->nullable()->after('refund_reason')->constrained('users')->nullOnDelete();
            // One per form shown, so sending the form twice refunds once.
            $table->uuid('refund_key')->nullable()->unique()->after('refunded_by');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['refund_key']);
            $table->dropConstrainedForeignId('refund_of_id');
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['refund_reason', 'refund_key']);
        });
    }
};
