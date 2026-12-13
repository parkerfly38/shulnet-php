<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class EmailCampaign extends Model
{
    protected $fillable = [
        'name',
        'description',
        'subject',
        'content',
        'opt_in_type', // 'single' or 'double'
        'is_active',
        'confirmation_subject',
        'confirmation_content',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get all members subscribed to this campaign
     */
    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'campaign_subscriptions')
            ->withPivot('status', 'confirmation_token', 'confirmed_at', 'unsubscribed_at')
            ->withTimestamps();
    }

    /**
     * Get confirmed subscribers only
     */
    public function confirmedSubscribers(): BelongsToMany
    {
        return $this->subscribers()->wherePivot('status', 'confirmed');
    }

    /**
     * Get pending subscribers (double opt-in not confirmed yet)
     */
    public function pendingSubscribers(): BelongsToMany
    {
        return $this->subscribers()->wherePivot('status', 'pending');
    }

    /**
     * Get all campaign emails
     */
    public function campaignEmails(): HasMany
    {
        return $this->hasMany(CampaignEmail::class, 'campaign_id');
    }

    /**
     * Get pending campaign emails
     */
    public function pendingEmails(): HasMany
    {
        return $this->hasMany(CampaignEmail::class, 'campaign_id')->where('status', 'pending');
    }

    /**
     * Get sent campaign emails
     */
    public function sentEmails(): HasMany
    {
        return $this->hasMany(CampaignEmail::class, 'campaign_id')->where('status', 'sent');
    }

    /**
     * Unforgeable token for a subscriber's unsubscribe link: the encrypted campaign and member
     * ids, as URL-safe base64 because a "/" would break the route.
     */
    public function unsubscribeToken(int $memberId): string
    {
        $payload = json_encode(['c' => $this->id, 'm' => $memberId]);

        return rtrim(strtr(base64_encode(Crypt::encryptString($payload)), '+/', '-_'), '=');
    }

    /**
     * Read an unsubscribe token back into [campaign id, member id], or null when it was not made here.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function idsFromUnsubscribeToken(string $token): ?array
    {
        $decoded = base64_decode(strtr($token, '-_', '+/'), true);

        try {
            $payload = $decoded === false ? null : json_decode(Crypt::decryptString($decoded), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($payload) || ! is_int($payload['c'] ?? null) || ! is_int($payload['m'] ?? null)) {
            return null;
        }

        return [$payload['c'], $payload['m']];
    }
}
