<?php

namespace App\Services\Payments;

use App\Enums\Permission;
use App\Mail\BankPaymentFailedMail;
use App\Models\EmailSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the office about a payment problem.
 */
class FinanceNotifier
{
    /**
     * Email everyone who can see finances. A mail failure is logged, never thrown: the money record matters more.
     *
     * @param  list<string>  $lines
     */
    public function notify(string $subject, array $lines, string $url): void
    {
        $recipients = User::whereNotNull('email')->get()
            ->filter(fn (User $user) => $user->hasPermission(Permission::Finance))
            ->pluck('email')->unique()->values();

        Log::warning($subject, ['details' => $lines]);

        if ($recipients->isEmpty()) {
            return;
        }

        try {
            EmailSetting::configureMailer();
        } catch (\Throwable) {
            // Email Settings not filled in: fall back to the mailer in .env.
        }

        try {
            Mail::to($recipients->all())->send(new BankPaymentFailedMail($subject, $lines, $url));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
