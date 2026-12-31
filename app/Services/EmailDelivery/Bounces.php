<?php

namespace App\Services\EmailDelivery;

use App\Models\EmailBounce;
use Illuminate\Support\Str;

/** The addresses that don't work, so nothing more is sent to them. */
class Bounces
{
    public function add(string $email, ?string $reason): void
    {
        // The first reason is kept: later ones only say that it bounced before.
        EmailBounce::firstOrCreate(['email' => self::normalize($email)], ['reason' => $reason === null ? null : Str::limit($reason, 250, '')]);
    }

    /** @return bool false if it wasn't listed */
    public function clear(string $email): bool
    {
        // Through the model, so it is in the audit log.
        return (bool) $this->find($email)?->delete();
    }

    public function find(?string $email): ?EmailBounce
    {
        return $email ? EmailBounce::where('email', self::normalize($email))->first() : null;
    }

    /**
     * @param  iterable<string|null>  $emails
     * @return list<string> those that bounced, in lower case
     */
    public function among(iterable $emails): array
    {
        return collect($emails)->filter()->map(self::normalize(...))->unique()->chunk(500)
            ->flatMap(fn ($chunk) => EmailBounce::whereIn('email', $chunk->values())->pluck('email'))->values()->all();
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
