<?php

use App\Services\Fundraising\FundraisingLetterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The fundraising letters, editable under Settings → PDF Templates like the yahrzeit and honor letters.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (FundraisingLetterService::TEMPLATES as $slug => $meta) {
            if (DB::table('pdf_templates')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('pdf_templates')->insert([
                'name' => $meta['name'],
                'slug' => $slug,
                'description' => $meta['description'],
                'html_content' => FundraisingLetterService::defaultHtml($slug),
                'available_fields' => json_encode(FundraisingLetterService::availableFields($slug)),
                'category' => 'letter',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pdf_templates')->whereIn('slug', array_keys(FundraisingLetterService::TEMPLATES))->delete();
    }
};
