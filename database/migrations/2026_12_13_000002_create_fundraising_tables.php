<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fundraising campaigns: a campaign has gift levels, pledges and gifts. Member pledges bill through
 * invoice lines (invoice_items.pledge_id); every dollar received is recorded once, as a gift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fundraising_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->decimal('goal_amount', 12, 2)->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status')->default('draft'); // draft, active, closed
            $table->foreignId('gl_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->foreignId('compare_campaign_id')->nullable()->constrained('fundraising_campaigns')->nullOnDelete();
            $table->boolean('is_public')->default(false);
            $table->boolean('show_donor_wall')->default(false);
            $table->text('thank_you_message')->nullable();
            $table->timestamps();
        });

        Schema::create('fundraising_gift_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('fundraising_campaigns')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 12, 2);
            $table->string('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('donors', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->string('country')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('pledges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('fundraising_campaigns')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('donor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('pledged_on');
            $table->string('schedule')->default('one_time'); // one_time, monthly, quarterly, annually
            $table->unsignedSmallInteger('installments')->default(1);
            $table->date('first_due_on');
            $table->string('dedication_type')->default('none'); // none, honor, memory
            $table->string('dedication_name')->nullable();
            $table->foreignId('yahrzeit_id')->nullable()->constrained('yahrzeit')->nullOnDelete();
            $table->boolean('is_anonymous')->default(false);
            $table->string('status')->default('active'); // active, fulfilled, cancelled
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
        });

        Schema::create('gifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('fundraising_campaigns')->cascadeOnDelete();
            $table->foreignId('pledge_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('donor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            // Fair market value of anything the donor received; tax receipts subtract it.
            $table->decimal('benefit_value', 12, 2)->default(0);
            $table->date('received_on');
            $table->string('method'); // online, check, cash, wire_transfer, stock, other
            $table->string('reference')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dedication_type')->default('none');
            $table->string('dedication_name')->nullable();
            $table->foreignId('yahrzeit_id')->nullable()->constrained('yahrzeit')->nullOnDelete();
            $table->boolean('is_anonymous')->default(false);
            $table->timestamp('thanked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'received_on']);
            $table->index('received_on');
        });

        Schema::create('fundraising_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('fundraising_campaigns')->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('audience'); // all_members, not_given, lapsed, open_pledges
            $table->unsignedInteger('sent_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('pledge_id')->nullable()->after('gl_account_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pledge_id');
        });

        Schema::dropIfExists('fundraising_appeals');
        Schema::dropIfExists('gifts');
        Schema::dropIfExists('pledges');
        Schema::dropIfExists('donors');
        Schema::dropIfExists('fundraising_gift_levels');
        Schema::dropIfExists('fundraising_campaigns');
    }
};
