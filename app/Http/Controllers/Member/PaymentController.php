<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\AuthorizeNetEcheck;
use App\Services\Payments\BankPaymentException;
use App\Services\Payments\BankPayments;
use App\Services\Payments\StripeAch;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PaymentController extends Controller
{
    private const PAYMENTS_OFF = 'Online payment isn\'t available yet. Please contact the office to pay this invoice.';

    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * Show payment form for an invoice
     */
    public function create(Request $request, $invoiceId)
    {
        $user = $request->user();
        $member = $user->member;

        if (! $member) {
            abort(403, 'You must have a member profile to make payments.');
        }

        $invoice = Invoice::with('items')->findOrFail($invoiceId);

        // Verify the invoice belongs to this member
        if ($invoice->member_id !== $member->id) {
            abort(403, 'You do not have permission to pay this invoice.');
        }

        // Check if invoice is already paid
        if ($invoice->status === 'paid') {
            return redirect()->route('member.invoices.show', $invoice->id)
                ->with('error', 'This invoice has already been paid.');
        }

        if (! PaymentService::onlinePaymentsEnabled()) {
            return redirect()->route('member.invoices.show', $invoice->id)
                ->with('error', self::PAYMENTS_OFF);
        }

        $processor = $this->paymentService->getActiveProcessor();

        $stripePublicKey = \App\Models\Setting::where('key', 'stripe_public_key')->value('value')
            ?: config('services.stripe.public_key');

        if ($invoice->payableBalance() <= 0) {
            return redirect()->route('member.invoices.show', $invoice->id)
                ->with('error', 'A bank payment for this invoice is still clearing.');
        }

        return Inertia::render('member/payment', [
            'invoice' => array_merge($invoice->toArray(), [
                // Money already on its way from a bank account can't be paid twice.
                'balance' => $invoice->payableBalance(),
                'pending_amount' => $invoice->pendingAmount(),
            ]),
            'achEnabled' => BankPayments::enabled(),
            'member' => $member,
            'processor' => $processor,
            'stripePublicKey' => $stripePublicKey,
        ]);
    }

    /**
     * Process the payment
     */
    public function store(Request $request, $invoiceId)
    {
        $user = $request->user();
        $member = $user->member;

        if (! $member) {
            abort(403, 'You must have a member profile to make payments.');
        }

        $invoice = Invoice::findOrFail($invoiceId);

        // Verify the invoice belongs to this member
        if ($invoice->member_id !== $member->id) {
            abort(403, 'You do not have permission to pay this invoice.');
        }

        // Check if invoice is already paid
        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice has already been paid.');
        }

        if (! PaymentService::onlinePaymentsEnabled()) {
            return back()->with('error', self::PAYMENTS_OFF);
        }

        // Validate payment amount
        $request->validate([
            'amount' => 'required|numeric|min:0.01|max:'.$invoice->payableBalance(),
        ]);

        $paymentAmount = (float) $request->amount;

        if ($request->input('method') === 'bank') {
            return $this->storeBankPayment($request, $invoice, $member, $paymentAmount);
        }

        $processor = $this->paymentService->getActiveProcessor();

        // Prepare payment details based on processor
        $paymentDetails = [
            'invoice_id' => $invoice->id,
            'member_id' => $member->id,
            'description' => "Invoice #{$invoice->invoice_number}",
        ];

        // Add processor-specific details
        if ($processor === 'stripe') {
            $request->validate([
                'payment_method_id' => 'required|string',
            ]);
            $paymentDetails['payment_method_id'] = $request->payment_method_id;
        } elseif ($processor === 'authorize_net') {
            $request->validate([
                'card_number' => 'required|string',
                'expiration_date' => 'required|string',
                'cvv' => 'required|string',
            ]);
            $paymentDetails = array_merge($paymentDetails, [
                'card_number' => $request->card_number,
                'expiration_date' => $request->expiration_date,
                'cvv' => $request->cvv,
            ]);
        } elseif ($processor === 'paypal') {
            $request->validate([
                'order_id' => 'required|string',
            ]);
            $paymentDetails['order_id'] = $request->order_id;
        }

        // Process the payment
        $result = $this->paymentService->processPayment($paymentAmount, $paymentDetails);

        if ($result['success']) {
            // Create payment record
            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'member_id' => $member->id,
                'amount' => $paymentAmount,
                'payment_method' => $processor,
                'transaction_id' => $result['transaction_id'] ?? $result['order_id'] ?? null,
                'status' => 'completed',
                'payment_details' => $result['details'] ?? null,
                'paid_at' => now(),
            ]);

            // Spreads the payment over the lines and records gifts for any pledge lines.
            $invoice->applyPayment($payment);
            $newStatus = $invoice->status;

            $message = $newStatus === 'paid'
                ? 'Payment processed successfully! Invoice is now fully paid.'
                : 'Partial payment processed successfully!';

            return redirect()->route('member.invoices.show', $invoice->id)
                ->with('success', $message);
        } else {
            // Create failed payment record
            Payment::create([
                'invoice_id' => $invoice->id,
                'member_id' => $member->id,
                'amount' => $paymentAmount,
                'payment_method' => $processor,
                'status' => 'failed',
                'payment_details' => ['error' => $result['error']],
            ]);

            return back()->with('error', 'Payment failed: '.($result['error'] ?? 'Unknown error'));
        }
    }

    /**
     * Start a Stripe bank (ACH) payment: the browser uses the client secret to link the member's bank account
     * and confirm, then posts the intent back to store().
     */
    public function bankIntent(Request $request, $invoiceId, StripeAch $stripe): JsonResponse
    {
        $member = $request->user()->member ?? abort(403, 'You must have a member profile to make payments.');
        $invoice = Invoice::findOrFail($invoiceId);

        abort_unless($invoice->member_id === $member->id, 403, 'You do not have permission to pay this invoice.');
        abort_unless(BankPayments::enabled() && PaymentService::activeProcessor() === 'stripe', 403, 'Bank payments are not available.');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.5|max:'.$invoice->payableBalance(),
        ]);

        return response()->json($stripe->createIntent(
            (float) $validated['amount'],
            ['kind' => 'invoice', 'invoice_id' => $invoice->id, 'member_id' => $member->id],
            "Invoice #{$invoice->invoice_number}",
        ));
    }

    /**
     * A bank payment is recorded as pending; it counts toward the invoice only once the bank settles it.
     */
    private function storeBankPayment(Request $request, Invoice $invoice, \App\Models\Member $member, float $amount): RedirectResponse
    {
        if (! BankPayments::enabled()) {
            return back()->with('error', 'Bank payments are not available. Please pay by card or contact the office.');
        }

        $processor = PaymentService::activeProcessor();

        try {
            if ($processor === 'stripe') {
                $validated = $request->validate(['payment_intent_id' => 'required|string|max:255']);
                $result = app(StripeAch::class)->confirmedIntent(
                    $validated['payment_intent_id'],
                    $amount,
                    ['kind' => 'invoice', 'invoice_id' => $invoice->id],
                );
            } else {
                $account = $request->validate([
                    'account_name' => 'required|string|max:100',
                    'routing_number' => ['required', 'regex:/^\d{9}$/'],
                    'account_number' => ['required', 'regex:/^\d{4,17}$/'],
                    'account_type' => ['required', Rule::in(AuthorizeNetEcheck::ACCOUNT_TYPES)],
                    'authorized' => 'accepted',
                ]);
                $result = app(AuthorizeNetEcheck::class)->charge($amount, [
                    'name' => $account['account_name'],
                    'routing_number' => $account['routing_number'],
                    'account_number' => $account['account_number'],
                    'account_type' => $account['account_type'],
                ], "Invoice #{$invoice->invoice_number}");
            }
        } catch (BankPaymentException $e) {
            return back()->with('error', 'Bank payment failed: '.$e->getMessage());
        }

        $payment = app(BankPayments::class)->recordInvoicePayment($invoice, $member, $amount, $result);

        $message = match (true) {
            $payment->status === Payment::STATUS_COMPLETED => 'Bank payment received. Thank you!',
            isset($result['details']['verification_url']) => 'Bank payment started. Stripe will send two small deposits to your account; confirm their amounts with the link on this invoice to finish the payment.',
            default => 'Bank payment submitted. It usually takes 3 to 5 business days to clear; the invoice shows Pending until then.',
        };

        return redirect()->route('member.invoices.show', $invoice->id)->with('success', $message);
    }

    /**
     * Get Stripe setup intent for payment method
     */
    public function setupIntent(Request $request)
    {
        if ($this->paymentService->getActiveProcessor() !== 'stripe') {
            abort(403, 'Stripe is not the active payment processor.');
        }

        \Stripe\Stripe::setApiKey(config('services.stripe.secret_key'));

        $intent = \Stripe\SetupIntent::create();

        return response()->json([
            'client_secret' => $intent->client_secret,
        ]);
    }
}
