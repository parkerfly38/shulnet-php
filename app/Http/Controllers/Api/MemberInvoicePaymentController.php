<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutopayCharge;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\CardPayments;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\PaymentService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group(name: 'Member Dashboard API')]
class MemberInvoicePaymentController extends Controller
{
    /**
     * API: Pay an invoice by card
     *
     * ShulNET charges the card. Payments made elsewhere are not accepted: the office records those.
     */
    public function store(Request $request, $id, CardPayments $cards): JsonResponse
    {
        $member = $request->user()->member;

        if (! $member) {
            return $this->error('No member profile found.', 404);
        }

        $invoice = Invoice::find($id);

        if (! $invoice) {
            return $this->error('Invoice not found.', 404);
        }

        if ($invoice->member_id !== $member->id) {
            return $this->error('You do not have permission to pay this invoice.', 403);
        }

        if ($invoice->status === 'paid') {
            return $this->error('This invoice has already been paid.', 400);
        }

        // PayPal needs the member's approval in a browser, so it is paid on the website.
        if (! PaymentService::onlinePaymentsEnabled() || CardPayments::rules() === []) {
            return $this->error('Card payments are not available in the app. Please pay on the member website or contact the office.', 409);
        }

        if ($invoice->autopayCharge()->where('status', AutopayCharge::PROCESSING)->exists()) {
            return $this->error('Autopay is charging this invoice right now. Please check again in a few minutes.', 409);
        }

        $validated = $request->validate(
            ['amount' => 'required|numeric|decimal:0,2|min:0.01|max:'.$invoice->payableBalance()] + CardPayments::rules(),
            ['payment_method_id.required' => 'Send a payment_method_id from the Stripe SDK. ShulNET charges the card itself and does not record payments made elsewhere.'],
        );

        try {
            $payment = $cards->pay($invoice, (float) $validated['amount'], array_diff_key($validated, ['amount' => 1]));
        } catch (PaymentDeclinedException $e) {
            return $this->error('Payment failed: '.$e->getMessage(), 402);
        } catch (\Throwable $e) {
            report($e);

            return $this->error('We could not confirm this payment. Please contact the office before trying again, so you are not charged twice.', 500);
        }

        return response()->json($this->receipt($invoice, $payment));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }

    /** @return array<string, mixed> */
    private function receipt(Invoice $invoice, Payment $payment): array
    {
        return [
            'success' => true,
            'message' => $invoice->status === 'paid'
                ? 'Payment processed successfully! Invoice is now fully paid.'
                : 'Partial payment processed successfully!',
            'payment' => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'payment_method' => $payment->payment_method,
                'transaction_id' => $payment->transaction_id,
                'status' => $payment->status,
                'paid_at' => $payment->paid_at->toISOString(),
            ],
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'description' => $invoice->notes ?? 'Invoice',
                'total' => $invoice->total,
                'amount_paid' => $invoice->amount_paid,
                'balance' => $invoice->balance,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date,
                'items' => $invoice->items()->get()->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'amount' => $item->total,
                    'amount_paid' => $item->amount_paid,
                ]),
            ],
        ];
    }
}
