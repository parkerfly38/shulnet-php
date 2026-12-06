<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot of who acted, so the entry still reads correctly if the user is renamed or deleted
            $table->string('user_name')->nullable();
            $table->string('category', 20); // change | security | access
            $table->string('event', 50);    // created, updated, deleted, login, login_failed, exported, viewed, ...
            $table->nullableMorphs('auditable');
            $table->string('description')->nullable();
            $table->json('changes')->nullable();   // {field: {old, new}}; sensitive fields are marked redacted
            $table->json('metadata')->nullable();  // route, parameters, filters, attempted email, ...
            $table->string('source', 20)->nullable(); // web | api | console
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['category', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('event');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_login_at');
        });
    }
};
