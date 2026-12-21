<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One uploaded file from another system, with its column mapping and the last dry run / commit result.
        Schema::create('migration_imports', function (Blueprint $table) {
            $table->id();
            $table->string('source', 50);
            $table->string('entity', 30);
            $table->string('original_filename');
            $table->string('path');
            $table->json('headers');
            $table->unsignedInteger('row_count')->default(0);
            $table->json('column_map')->nullable();
            $table->json('value_maps')->nullable();
            $table->string('status', 20)->default('uploaded'); // uploaded, dry_run, committed
            $table->json('dry_run_summary')->nullable();
            $table->timestamp('dry_run_at')->nullable();
            $table->json('commit_summary')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Ledger of every source record already imported, so re-running a file never duplicates it.
        Schema::create('migration_records', function (Blueprint $table) {
            $table->id();
            $table->string('source', 50);
            $table->string('entity', 30);
            $table->string('source_id', 191);
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->foreignId('migration_import_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['source', 'entity', 'source_id']);
            $table->index(['model_type', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_records');
        Schema::dropIfExists('migration_imports');
    }
};
