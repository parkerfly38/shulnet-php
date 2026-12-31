<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\DeviceToken;
use App\Models\PushNotificationLog;
use App\Models\User;
use App\Services\FirebaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Mockery;
use Tests\TestCase;

/** Banner push notifications through Firebase (issue #113), with Firebase itself faked. */
class BannerPushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function banner(): Banner
    {
        return Banner::create([
            'title' => 'Shul closed Monday',
            'message' => 'Snow day.',
            'type' => 'warning',
            'target_audience' => 'all',
            'start_date' => now()->subHour(),
            'send_as_push_notification' => true,
            'action_url' => 'https://example.org/news',
        ]);
    }

    private function device(string $token): DeviceToken
    {
        return DeviceToken::create(['user_id' => User::factory()->create()->id, 'token' => $token, 'device_type' => 'android']);
    }

    public function test_a_banner_is_sent_to_each_device_token(): void
    {
        $banner = $this->banner();
        $first = $this->device('token-one');
        $second = $this->device('token-two');

        $sent = [];
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')->twice()->andReturnUsing(function (CloudMessage $message) use (&$sent) {
            $sent[] = $message->jsonSerialize();

            return ['name' => 'projects/x/messages/1'];
        });

        $results = (new FirebaseService($messaging))->sendBannerNotification($banner, User::whereHas('activeDeviceTokens')->get());

        $this->assertSame(['success' => 2, 'failed' => 0, 'total' => 2], $results);
        $this->assertEqualsCanonicalizing(['token-one', 'token-two'], array_column($sent, 'token'));
        $this->assertSame('Shul closed Monday', $sent[0]['notification']['title']);
        $this->assertSame((string) $banner->id, $sent[0]['data']['banner_id']);
        $this->assertSame(2, PushNotificationLog::where('status', 'sent')->count());
        $this->assertNotNull($first->fresh()->last_used_at);
        $this->assertNotNull($banner->fresh()->push_notification_sent_at);
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_an_unregistered_device_is_turned_off_and_the_rest_still_get_it(): void
    {
        $banner = $this->banner();
        $gone = $this->device('uninstalled');
        $kept = $this->device('still-here');

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')->andReturnUsing(function (CloudMessage $message) {
            if ($message->jsonSerialize()['token'] === 'uninstalled') {
                throw new NotFound('Requested entity was not found.');
            }

            return [];
        });

        $results = (new FirebaseService($messaging))->sendBannerNotification($banner, User::whereHas('activeDeviceTokens')->get());

        $this->assertSame(['success' => 1, 'failed' => 1, 'total' => 2], $results);
        $this->assertFalse($gone->fresh()->is_active);
        $this->assertTrue($kept->fresh()->is_active);
        $this->assertSame('failed', PushNotificationLog::where('device_token', 'uninstalled')->value('status'));
    }

    public function test_a_bad_message_does_not_turn_off_the_device(): void
    {
        $device = $this->device('fine-token');

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')->andThrow(
            (new InvalidMessage('Invalid JSON payload received.'))->withErrors(['error' => ['details' => [['errorCode' => 'INVALID_ARGUMENT']]]])
        );

        (new FirebaseService($messaging))->sendBannerNotification($this->banner(), User::whereHas('activeDeviceTokens')->get());

        $this->assertTrue($device->fresh()->is_active);
    }

    public function test_a_malformed_token_is_turned_off(): void
    {
        $device = $this->device('not-a-token');

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')->andThrow(
            (new InvalidMessage('The registration token is not a valid FCM registration token'))->withErrors(['error' => ['details' => [['errorCode' => 'INVALID_ARGUMENT']]]])
        );

        (new FirebaseService($messaging))->sendBannerNotification($this->banner(), User::whereHas('activeDeviceTokens')->get());

        $this->assertFalse($device->fresh()->is_active);
    }

    public function test_validate_token_reads_the_valid_list(): void
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('validateRegistrationTokens')->andReturn(['valid' => ['good'], 'unknown' => [], 'invalid' => []], ['valid' => [], 'unknown' => [], 'invalid' => ['bad']]);
        $service = new FirebaseService($messaging);

        $this->assertTrue($service->validateToken('good'));
        $this->assertFalse($service->validateToken('bad'));
    }

    public function test_the_scheduled_command_skips_quietly_without_credentials(): void
    {
        config(['firebase.credentials' => null]);
        $banner = $this->banner();

        $this->artisan('banners:send-push-notifications')
            ->expectsOutput('Firebase is not configured; no push notifications sent.')
            ->assertExitCode(0);

        // Left pending, so it goes out once Firebase is set up.
        $this->assertNull($banner->fresh()->push_notification_sent_at);
    }

    public function test_the_scheduled_command_sends_pending_banners(): void
    {
        config(['firebase.credentials' => ['type' => 'service_account']]);
        $this->banner();
        $this->device('token-one');

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')->once()->andReturn([]);
        $this->app->instance(FirebaseService::class, new FirebaseService($messaging));

        $this->artisan('banners:send-push-notifications')
            ->expectsOutputToContain('1 sent, 0 failed out of 1 total')
            ->assertExitCode(0);
    }
}
