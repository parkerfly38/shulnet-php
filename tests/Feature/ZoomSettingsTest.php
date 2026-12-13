<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\ZoomService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZoomSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function configureZoom(array $overrides = []): void
    {
        foreach (array_merge([
            'zoom_enabled' => 'true',
            'zoom_account_id' => 'acct-123',
            'zoom_client_id' => 'client-123',
            'zoom_client_secret' => 'secret-123',
            'zoom_user_id' => 'me',
        ], $overrides) as $key => $value) {
            Setting::set($key, $value);
        }
    }

    // Credentials entered on the Settings page are enough to turn Zoom on; .env is not consulted.
    public function test_zoom_is_enabled_from_database_settings(): void
    {
        $this->configureZoom();

        $this->assertTrue((new ZoomService())->isEnabled());
    }

    public function test_zoom_is_off_when_a_credential_is_blank(): void
    {
        $this->configureZoom(['zoom_client_secret' => '  ']);

        $this->assertFalse((new ZoomService())->isEnabled());
    }

    public function test_zoom_is_off_when_disabled_in_settings(): void
    {
        $this->configureZoom(['zoom_enabled' => 'false']);

        $this->assertFalse((new ZoomService())->isEnabled());
    }

    // The OAuth call uses the stored credentials and the meeting is created for the stored Zoom user.
    public function test_create_meeting_uses_stored_credentials_and_user(): void
    {
        $this->configureZoom(['zoom_user_id' => 'host@example.org']);

        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'tok'])),
            new Response(201, [], json_encode(['id' => 987, 'join_url' => 'https://zoom.us/j/987'])),
        ]));
        $stack->push(Middleware::history($history));

        $result = (new ZoomService(new Client(['handler' => $stack])))->createMeeting(['topic' => 'Board']);

        $this->assertSame(987, $result['meeting_id']);
        $this->assertSame('account_id=acct-123', explode('&', (string) $history[0]['request']->getBody())[1]);
        $this->assertSame('Basic '.base64_encode('client-123:secret-123'), $history[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame('/v2/users/host%40example.org/meetings', $history[1]['request']->getUri()->getPath());
    }

    // Upgrading installs that kept ZOOM_* in .env get those values copied into blank settings only.
    public function test_migration_copies_env_values_into_blank_settings(): void
    {
        Setting::set('zoom_account_id', '');
        Setting::set('zoom_client_id', 'entered-by-admin');
        Setting::set('zoom_user_id', 'me');

        putenv('ZOOM_ACCOUNT_ID=env-acct');
        putenv('ZOOM_CLIENT_ID=env-client');
        putenv('ZOOM_USER_ID=env-user');

        try {
            $migration = require database_path('migrations/2026_12_13_000001_move_zoom_credentials_from_env_to_settings.php');
            $migration->up();
        } finally {
            putenv('ZOOM_ACCOUNT_ID');
            putenv('ZOOM_CLIENT_ID');
            putenv('ZOOM_USER_ID');
        }

        $this->assertSame('env-acct', Setting::get('zoom_account_id'));
        $this->assertSame('entered-by-admin', Setting::get('zoom_client_id'));
        $this->assertSame('env-user', Setting::get('zoom_user_id'));
    }
}
