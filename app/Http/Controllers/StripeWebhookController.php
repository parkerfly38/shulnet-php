<?php

namespace App\Http\Controllers;

use App\Services\Payments\BankSettlement;
use App\Services\Payments\Contracts\ReportsSettlement;
use App\Services\Payments\StripeAch;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Stripe's reports about bank (ACH) payments: cleared, failed, or disputed (an ACH return after it cleared).
 * Card payments are confirmed on the spot, so their events match nothing here and are ignored.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeAch $stripe, BankSettlement $settlement): Response
    {
        try {
            $event = $stripe->webhookEvent($request->getContent(), (string) $request->header('Stripe-Signature'));
        } catch (\Throwable $e) {
            Log::warning('Rejected Stripe webhook: '.$e->getMessage());

            return response('Invalid webhook', 400);
        }

        $object = $event->data->object;

        match ($event->type) {
            'payment_intent.succeeded' => $settlement->apply('stripe', $object->id, ['status' => ReportsSettlement::SETTLED, 'reason' => null]),
            'payment_intent.payment_failed', 'payment_intent.canceled' => $settlement->apply('stripe', $object->id, [
                'status' => ReportsSettlement::FAILED,
                'reason' => $object->last_payment_error?->message ?? 'The bank debit failed.',
            ]),
            'charge.dispute.created' => $object->payment_intent
                ? $settlement->apply('stripe', (string) $object->payment_intent, [
                    'status' => ReportsSettlement::RETURNED,
                    'reason' => 'The bank returned or disputed the debit ('.($object->reason ?? 'no reason given').').',
                ])
                : 0,
            default => 0,
        };

        return response('ok');
    }
}
