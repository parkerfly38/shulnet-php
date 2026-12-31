<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email addresses that asked to stop getting fundraising appeals. Keyed by email because appeals
 * go to members and non-member donors alike and are de-duplicated by address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fundraising_unsubscribes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fundraising_unsubscribes');
    }
};
