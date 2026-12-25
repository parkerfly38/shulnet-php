<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photo albums kept in the HTML Publisher asset library (issue #103). See App\Services\PhotoAlbums\README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('html_assets', function (Blueprint $table) {
            // The filesystem disk the file is on. The storage setting can change later, so it can't tell.
            $table->string('disk', 20)->default('public');
            // Private files have no public address; the application checks who is asking.
            $table->boolean('is_private')->default(false);
            $table->string('thumb_path')->nullable();
        });

        // Until now the CloudFlare and Azure choices kept files on this server.
        DB::table('html_assets')->where('storage_provider', 's3')->update(['disk' => 's3']);

        Schema::create('photo_albums', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('members_only')->default(true);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('album_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_album_id')->constrained('photo_albums')->cascadeOnDelete();
            // Each photo has its own file, so an album's privacy never affects a file used elsewhere.
            $table->foreignId('html_asset_id')->unique()->constrained('html_assets')->cascadeOnDelete();
            $table->string('caption')->nullable();
            // The first photo is the cover.
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('album_photos');
        Schema::dropIfExists('photo_albums');
        Schema::table('html_assets', function (Blueprint $table) {
            $table->dropColumn(['disk', 'is_private', 'thumb_path']);
        });
    }
};
