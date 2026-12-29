<?php

use App\Services\Modules\ModulePolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('settings')->where('key', ModulePolicy::DISABLED)->exists()) {
            DB::table('settings')->insert([
                'key' => ModulePolicy::DISABLED,
                'value' => '',
                'group' => ModulePolicy::GROUP,
                'type' => 'text',
                'description' => 'Modules left out of the menus',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Cache::forget('setting_'.ModulePolicy::DISABLED);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', ModulePolicy::DISABLED)->delete();
        Cache::forget('setting_'.ModulePolicy::DISABLED);
    }
};
