<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\DeviceToken;
use App\Models\PushNotificationLog;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use Illuminate\Support\Collection;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\MessagingException;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

class FirebaseService
{
    protected Messaging $messaging;

    /** Tests pass a fake; otherwise the client is built from the configured credentials. */
    public function __construct(?Messaging $messaging = null)
    {
        $this->messaging = $messaging ?? (new Factory)->withServiceAccount(config('firebase.credentials'))->createMessaging();
    }

    /** Whether there are credentials to send with. Without them this class can't be created. */
    public static function configured(): bool
    {
        $credentials = config('firebase.credentials');

        return is_array($credentials) || (is_string($credentials) && is_file($credentials));
    }

    /**
     * Send push notification for a banner to specific users
     */
    public function sendBannerNotification(Banner $banner, Collection $users): array
    {
        $results = [
            'success' => 0,
            'failed' => 0,
            'total' => 0,
        ];

        foreach ($users as $user) {
            $deviceTokens = $user->activeDeviceTokens;
            
            foreach ($deviceTokens as $deviceToken) {
                $results['total']++;
                $result = $this->sendToDevice($banner, $user, $deviceToken);
                
                if ($result['success']) {
                    $results['success']++;
                } else {
                    $results['failed']++;
                }
            }
        }

        // Mark banner as sent
        $banner->update(['push_notification_sent_at' => now()]);

        return $results;
    }

    /**
     * Send notification to a specific device
     */
    protected function sendToDevice(Banner $banner, User $user, DeviceToken $deviceToken): array
    {
        try {
            $notification = Notification::create(
                $banner->title,
                $banner->message
            );

            $data = array_merge(
                [
                    'banner_id' => (string) $banner->id,
                    'type' => $banner->type,
                    'action_url' => $banner->action_url ?? '',
                ],
                $banner->push_notification_data ?? []
            );

            // SDK 8 removed CloudMessage::withTarget(); calling it threw an Error the catch below never saw.
            $message = CloudMessage::new()
                ->withToken($deviceToken->token)
                ->withNotification($notification)
                ->withData($data);

            if ($banner->action_url) {
                // Add click action for Android
                $message = $message->withAndroidConfig([
                    'notification' => [
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    ],
                ]);
            }

            $this->messaging->send($message);

            // Log success
            PushNotificationLog::create([
                'banner_id' => $banner->id,
                'user_id' => $user->id,
                'device_token' => $deviceToken->token,
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            Log::channel('firebase')->info('Push notification sent',
            [
                'banner_id' => $banner->id,
                'user_id' => $user->id,
                'device_token' => $deviceToken->token,
            ]);

            $deviceToken->markAsUsed();

            return ['success' => true];

        } catch (MessagingException $e) {
            // Stop sending to a device that uninstalled the app or whose token is malformed
            if ($this->isDeadToken($e)) {
                $deviceToken->deactivate();
            }

            // Log failure
            PushNotificationLog::create([
                'banner_id' => $banner->id,
                'user_id' => $user->id,
                'device_token' => $deviceToken->token,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'sent_at' => now(),
            ]);

            Log::channel('firebase')->error('Failed to send push notification',
            [
                'banner_id' => $banner->id,
                'user_id' => $user->id,
                'device_token' => $deviceToken->token,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * FCM answers 404 (UNREGISTERED) for an uninstalled app, and 400 INVALID_ARGUMENT naming the
     * registration token for a malformed one. Other 400s are about the message, not the device.
     */
    protected function isDeadToken(MessagingException $e): bool
    {
        if ($e instanceof NotFound) {
            return true;
        }

        $codes = collect($e->errors()['error']['details'] ?? [])->pluck('errorCode')->filter();

        return $codes->contains('UNREGISTERED')
            || ($codes->contains('INVALID_ARGUMENT') && str_contains(strtolower($e->getMessage()), 'registration token'));
    }

    /**
     * Send notification to specific tokens
     */
    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): array
    {
        try {
            $notification = Notification::create($title, $body);
            
            $message = CloudMessage::new()
                ->withNotification($notification)
                ->withData($data);

            $result = $this->messaging->sendMulticast($message, $tokens);

            // Devices that uninstalled the app or were reset
            DeviceToken::whereIn('token', [...$result->unknownTokens(), ...$result->invalidTokens()])->update(['is_active' => false]);

            return [
                'success' => $result->successes()->count(),
                'failed' => $result->failures()->count(),
            ];

        } catch (MessagingException $e) {
            return [
                'success' => 0,
                'failed' => count($tokens),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Validate a device token
     */
    public function validateToken(string $token): bool
    {
        // The SDK reports bad tokens in its result rather than throwing, so check the valid list.
        try {
            return in_array($token, $this->messaging->validateRegistrationTokens([$token])['valid'], true);
        } catch (MessagingException $e) {
            return false;
        }
    }
}