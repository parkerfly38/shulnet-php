<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purim basket campaigns: members send baskets to each other (issue #101). See App\Services\PurimBaskets\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('basket_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            // Printed at the top of each card.
            $table->string('greeting', 100)->nullable();
            // The last day members can order.
            $table->date('closes_on');
            $table->decimal('price', 10, 2);
            // The most one sender pays, however many they send. Null for no limit.
            $table->decimal('all_price', 10, 2)->nullable();
            $table->foreignId('gl_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            // IDs of members who get no basket.
            $table->json('left_out')->nullable();
            $table->boolean('is_open')->default(false);
            // When returned baskets were matched and senders invoiced.
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('basket_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('basket_campaign_id')->constrained('basket_campaigns')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            // The sender as named on cards, such as "The Cohen Family".
            $table->string('card_name', 60);
            $table->boolean('send_to_all')->default(false);
            $table->boolean('reciprocate')->default(false);
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamps();

            $table->unique(['basket_campaign_id', 'member_id']);
        });

        Schema::create('basket_gifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('basket_order_id')->constrained('basket_orders')->cascadeOnDelete();
            // The recipient.
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            // Added by matching, not chosen by the sender.
            $table->boolean('is_returned')->default(false);

            $table->unique(['basket_order_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('basket_gifts');
        Schema::dropIfExists('basket_orders');
        Schema::dropIfExists('basket_campaigns');
    }
};
