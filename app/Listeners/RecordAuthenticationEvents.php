<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes sign-in activity (including two-factor failures) to the audit log and keeps users.last_login_at current.
 */
class RecordAuthenticationEvents
{
    public function __construct(private AuditLogger $audit) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        $this->audit->security('login', $event->user, 'Signed in', array_filter([
            'guard' => $event->guard,
            'remember' => $event->remember ?: null,
        ]));
    }

    public function handleFailed(Failed $event): void
    {
        $this->audit->security(
            'login_failed',
            $event->user instanceof User ? $event->user : null,
            'Failed sign-in',
            // Only the identifier that was tried, never the password
            array_filter(['email' => $event->credentials['email'] ?? null, 'guard' => $event->guard]),
            // Whoever typed the password is unknown; the account is only the target
            byUser: false,
        );
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->security('logout', $event->user, 'Signed out');
        }
    }

    public function handleLockout(Lockout $event): void
    {
        $this->audit->security('lockout', null, 'Too many sign-in attempts', array_filter([
            'email' => $event->request->input('email'),
        ]), byUser: false);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->security('password_reset', $event->user, 'Password reset by email link');
        }
    }

    public function handleTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->security('two_factor_failed', $event->user, 'Wrong two-factor code', byUser: false);
        }
    }

    public function handleRecoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->security('recovery_code_used', $event->user, 'Signed in with a two-factor recovery code');
        }
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Logout::class => 'handleLogout',
            Lockout::class => 'handleLockout',
            PasswordReset::class => 'handlePasswordReset',
            TwoFactorAuthenticationFailed::class => 'handleTwoFactorFailed',
            RecoveryCodeReplaced::class => 'handleRecoveryCodeUsed',
        ];
    }
}
