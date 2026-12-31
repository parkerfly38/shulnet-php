<?php

namespace Tests\Feature;

use App\Models\EmailSetting;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EncryptedSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function raw(string $table, string $key): ?string
    {
        return DB::table($table)->where('key', $key)->value('value');
    }

    public function test_a_secret_setting_is_stored_encrypted_and_read_back_as_plaintext(): void
    {
        Setting::set('stripe_secret_key', 'sk_test_123');

        $stored = $this->raw('settings', 'stripe_secret_key');
        $this->assertStringStartsWith(Setting::ENCRYPTED_PREFIX, $stored);
        $this->assertStringNotContainsString('sk_test_123', $stored);

        $this->assertSame('sk_test_123', Setting::get('stripe_secret_key'));
        // Code that queries the table directly gets plaintext too.
        $this->assertSame('sk_test_123', Setting::where('key', 'stripe_secret_key')->value('value'));
        $this->assertSame('sk_test_123', Setting::whereIn('key', ['stripe_secret_key'])->pluck('value', 'key')['stripe_secret_key']);
    }

    public function test_ordinary_settings_stay_plaintext(): void
    {
        Setting::set('site_name', 'Beth Shalom');

        $this->assertSame('Beth Shalom', $this->raw('settings', 'site_name'));
    }

    public function test_any_password_type_setting_is_encrypted(): void
    {
        Setting::create(['key' => 'future_api_secret', 'value' => 'abc', 'group' => 'integrations', 'type' => 'password']);

        $this->assertStringStartsWith(Setting::ENCRYPTED_PREFIX, $this->raw('settings', 'future_api_secret'));
        $this->assertSame('abc', Setting::where('key', 'future_api_secret')->first()->value);
    }

    public function test_every_password_setting_is_listed_as_secret(): void
    {
        $this->seed(SettingSeeder::class);

        $unlisted = DB::table('settings')->where('type', 'password')->pluck('key')
            ->reject(fn ($key) => in_array($key, Setting::SECRET_KEYS, true));

        // Listed keys skip the cache by key alone, so each password setting belongs in SECRET_KEYS.
        $this->assertSame([], $unlisted->values()->all());
    }

    public function test_secrets_are_never_cached(): void
    {
        Setting::set('stripe_secret_key', 'sk_test_123');
        EmailSetting::set('sendgrid_api_key', 'SG.secret');

        Setting::get('stripe_secret_key');
        EmailSetting::get('sendgrid_api_key');
        Setting::get('site_name');

        $this->assertFalse(Cache::has('setting_stripe_secret_key'));
        $this->assertFalse(Cache::has('email_setting_sendgrid_api_key'));
        $this->assertTrue(Cache::has('setting_site_name'));
    }

    public function test_a_plaintext_value_from_before_still_reads_and_is_encrypted_on_save(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'paypal_secret'], ['value' => 'old-plain', 'group' => 'payment', 'type' => 'password']);

        $this->assertSame('old-plain', Setting::get('paypal_secret'));

        Setting::set('paypal_secret', 'new-secret');
        $this->assertStringStartsWith(Setting::ENCRYPTED_PREFIX, $this->raw('settings', 'paypal_secret'));
        $this->assertSame('new-secret', Setting::get('paypal_secret'));
    }

    public function test_the_migration_encrypts_existing_secrets_and_can_be_undone(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'zoom_client_secret'], ['value' => 'zoom-plain', 'group' => 'integrations', 'type' => 'password']);
        DB::table('settings')->updateOrInsert(['key' => 'site_name'], ['value' => 'Beth Shalom', 'group' => 'general', 'type' => 'text']);
        DB::table('email_settings')->insert(['key' => 'smtp_password', 'value' => 'mail-plain']);
        DB::table('email_settings')->insert(['key' => 'smtp_host', 'value' => 'smtp.example.com']);
        Cache::put('setting_zoom_client_secret', 'zoom-plain');

        $migration = require database_path('migrations/2027_01_11_000001_encrypt_secret_settings.php');
        $migration->up();

        $this->assertStringStartsWith(Setting::ENCRYPTED_PREFIX, $this->raw('settings', 'zoom_client_secret'));
        $this->assertStringStartsWith(EmailSetting::ENCRYPTED_PREFIX, $this->raw('email_settings', 'smtp_password'));
        $this->assertSame('Beth Shalom', $this->raw('settings', 'site_name'));
        $this->assertSame('smtp.example.com', $this->raw('email_settings', 'smtp_host'));
        $this->assertFalse(Cache::has('setting_zoom_client_secret'));
        $this->assertSame('zoom-plain', Setting::get('zoom_client_secret'));
        $this->assertSame('mail-plain', EmailSetting::get('smtp_password'));

        // Running it twice doesn't encrypt twice.
        $migration->up();
        $this->assertSame('zoom-plain', Setting::get('zoom_client_secret'));

        $migration->down();
        $this->assertSame('zoom-plain', $this->raw('settings', 'zoom_client_secret'));
        $this->assertSame('mail-plain', $this->raw('email_settings', 'smtp_password'));
    }

    public function test_a_secret_encrypted_with_another_key_reads_as_null(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'stripe_secret_key'], ['value' => Setting::ENCRYPTED_PREFIX.'not-a-valid-payload', 'group' => 'payment', 'type' => 'password']);

        $this->assertNull(Setting::get('stripe_secret_key'));
        $this->assertSame('fallback', Setting::get('stripe_secret_key', 'fallback'));
    }

    public function test_the_settings_page_never_sends_a_secret_and_saving_the_mask_keeps_it(): void
    {
        $this->seed(SettingSeeder::class);
        Setting::set('stripe_secret_key', 'sk_live_keep');
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/settings')->assertOk();
        $this->assertStringNotContainsString('sk_live_keep', $response->getContent());
        $response->assertInertia(fn ($page) => $page->where('settings', fn ($groups) => collect($groups)->flatten(1)
            ->firstWhere('key', 'stripe_secret_key')['value'] === Setting::MASK));

        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['stripe_secret_key' => Setting::MASK, 'site_name' => 'Beth Shalom']])
            ->assertSessionHasNoErrors();
        $this->assertSame('sk_live_keep', Setting::get('stripe_secret_key'));

        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['stripe_secret_key' => 'sk_live_new']]);
        $this->assertSame('sk_live_new', Setting::get('stripe_secret_key'));

        // Remove: a blank value clears it.
        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['stripe_secret_key' => '']]);
        $this->assertNull(Setting::get('stripe_secret_key'));
    }

    public function test_email_provider_secrets_are_encrypted_and_used_as_plaintext(): void
    {
        EmailSetting::set('from_address', 'office@example.com');
        EmailSetting::set('provider', 'smtp');
        EmailSetting::set('smtp_host', 'smtp.example.com');
        EmailSetting::set('smtp_password', 'mail-secret');

        $this->assertStringStartsWith(EmailSetting::ENCRYPTED_PREFIX, $this->raw('email_settings', 'smtp_password'));
        $this->assertSame('smtp.example.com', $this->raw('email_settings', 'smtp_host'));

        EmailSetting::configureMailer();
        $this->assertSame('mail-secret', config('mail.mailers.smtp.password'));

        $this->assertSame('mail-secret', EmailSetting::getAll()['smtp_password']);
    }
}
