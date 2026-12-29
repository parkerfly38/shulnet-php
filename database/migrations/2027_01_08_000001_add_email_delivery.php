<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campaign delivery statistics and bounced addresses (issue #96). See App\Services\EmailDelivery\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_email_id')->constrained('campaign_emails')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('email');
            // Goes out with the email and comes back in the provider's reports.
            $table->string('token', 40)->unique();
            $table->string('status', 20);
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('complained_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_email_id', 'member_id']);
        });

        Schema::create('email_bounces', function (Blueprint $table) {
            $table->id();
            // Lower case.
            $table->string('email')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_bounces');
        Schema::dropIfExists('email_deliveries');
    }
};
