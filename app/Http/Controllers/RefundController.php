<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Payments\Refunds\RefundRefusedException;
use App\Services\Payments\Refunds\Refunds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Refunding a payment from the invoice page (Finance permission). */
class RefundController extends Controller
{
    public function __construct(private readonly Refunds $refunds) {}

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|min:0.01',
            'reason' => 'required|string|max:500',
            'method' => ['required', Rule::in([Refunds::ORIGINAL, Refunds::MANUAL])],
            'request_key' => 'required|uuid',
        ]);

        try {
            $refund = $this->refunds->refund(
                $payment,
                (float) $validated['amount'],
                $validated['reason'],
                $validated['method'],
                $validated['request_key'],
                $request->user(),
            );
        } catch (RefundRefusedException $e) {
            return back()->with('error', __('The refund did not go through: :reason', ['reason' => $e->getMessage()]));
        }

        return match ($refund->status) {
            Payment::STATUS_COMPLETED => back()->with('success', __('Refund recorded. The invoice balance has been updated.')),
            Payment::STATUS_PROCESSING => back()->with('error', __('We could not confirm this refund. Look it up in your payment processor, then answer the question under Payment History.')),
            default => back()->with('error', __('The refund did not go through: :reason', ['reason' => $refund->failure_reason])),
        };
    }

    /** Staff say whether an unclear refund went through. */
    public function answer(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate(['went_through' => 'required|boolean']);

        try {
            $this->refunds->answer($payment, (bool) $validated['went_through']);
        } catch (RefundRefusedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $validated['went_through']
            ? __('Refund recorded. The invoice balance has been updated.')
            : __('Marked as not refunded. You can try the refund again.'));
    }
}
