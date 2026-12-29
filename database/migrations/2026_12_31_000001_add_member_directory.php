<?php

use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            // What the member shows in the directory. Null: hasn't chosen, so the office's defaults apply.
            $table->json('directory_choices')->nullable();
        });

        foreach (DirectoryPolicy::settings() as $key => $field) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $field !== null && DirectoryPolicy::FIELDS[$field] ? 'true' : 'false',
                    'group' => DirectoryPolicy::GROUP,
                    'type' => 'boolean',
                    'description' => $field === null
                        ? 'Whether members can open the member directory'
                        : "Whether members who haven't chosen show this in the directory: {$field}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget('setting_'.$key);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('group', DirectoryPolicy::GROUP)->delete();

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('directory_choices');
        });
    }
};
