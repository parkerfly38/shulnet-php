<?php

namespace App\Services\Autopay;

use App\Mail\AutopayFailedMail;
use App\Mail\AutopayReceiptMail;
use App\Models\EmailSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Emails members about autopay. A mail failure is logged, never thrown: the money record matters more.
 */
class AutopayMailer
{
    public function receipt(Payment $payment): void
    {
        $payment->loadMissing('invoice', 'member');
        $payment->invoice->refresh();
        $this->send($payment->member, new AutopayReceiptMail($payment));
    }

    public function failed(Invoice $invoice, string $reason): void
    {
        $this->send($invoice->member, new AutopayFailedMail($invoice, $reason));
    }

    private function send(?Member $member, Mailable $mail): void
    {
        $email = $member?->email ?: $member?->user?->email;

        if (! $email) {
            return;
        }

        EmailSetting::applyIfConfigured();

        try {
            Mail::to($email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
