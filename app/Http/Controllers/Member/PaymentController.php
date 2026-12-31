<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\AutopayCharge;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Payments\AuthorizeNetEcheck;
use App\Services\Payments\BankPaymentException;
use App\Services\Payments\BankPayments;
use App\Services\Payments\CardPayments;
use App\Services\Payments\PayPal\PayPalCheckout;
use App\Services\Payments\StripeAch;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\InvoiceCharger;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\SavedMethods;
use App\Services\PaymentService;
use App\Services\PayPalPaymentGateway;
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

        $stripePublicKey = Setting::where('key', 'stripe_public_key')->value('value')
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
            'savedMethods' => app(SavedMethods::class)->for($member)->map->summary()->values(),
            'member' => $member,
            'processor' => $processor,
            'stripePublicKey' => $stripePublicKey,
            'paypal' => $processor === 'paypal' ? [
                'clientId' => config('services.paypal.client_id'),
                'currency' => app(PayPalPaymentGateway::class)->currency(),
            ] : null,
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

        // A PayPal order sent twice gets the first answer, even if it paid the invoice in full.
        if ($request->filled('order_id') && $payment = app(PayPalCheckout::class)->recorded($invoice, $request->string('order_id'))) {
            return $this->paid($invoice, $payment);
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

        if ($this->autopayIsCharging($invoice)) {
            return back()->with('error', __('Autopay is charging this invoice right now. Please check again in a few minutes.'));
        }

        if ($request->filled('saved_payment_method_id')) {
            return $this->storeSavedMethodPayment($request, $invoice, $member, $paymentAmount);
        }

        if ($request->input('method') === 'bank') {
            return $this->storeBankPayment($request, $invoice, $member, $paymentAmount);
        }

        $processor = $this->paymentService->getActiveProcessor();

        if ($processor === 'paypal') {
            $orderId = $request->validate(['order_id' => 'required|string|max:64'])['order_id'];

            return $this->charge($invoice, fn () => app(PayPalCheckout::class)->pay($invoice, $paymentAmount, $orderId));
        }

        $card = $request->validate(CardPayments::rules());

        return $this->charge($invoice, fn () => app(CardPayments::class)->pay($invoice, $paymentAmount, $card));
    }

    /** Pay with a card or bank account the member saved earlier. */
    private function storeSavedMethodPayment(Request $request, Invoice $invoice, Member $member, float $amount): RedirectResponse
    {
        $method = app(SavedMethods::class)->find($member, $request->integer('saved_payment_method_id')) ?? abort(404);

        // The same submission sent twice makes the same key; a declined try is recorded, so the next one differs.
        $key = implode('-', ['pay', $invoice->id, $method->id, (int) round($amount * 100), $invoice->payments()->count()]);

        return $this->charge($invoice, fn () => app(InvoiceCharger::class)->charge($invoice, $method, $amount, $key));
    }

    /**
     * Run a charge that follows InvoiceCharger's exceptions, and tell the member how it went.
     *
     * @param  \Closure(): Payment  $charge
     */
    private function charge(Invoice $invoice, \Closure $charge): RedirectResponse
    {
        try {
            $payment = $charge();
        } catch (PaymentDeclinedException $e) {
            return back()->with('error', 'Payment failed: '.$e->getMessage());
        } catch (GatewayUnavailableException $e) {
            report($e);

            return back()->with('error', __('Payments are not available right now. You were not charged. Please try again later.'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('We could not confirm this payment. Please contact the office before trying again, so you are not charged twice.'));
        }

        return $this->paid($invoice, $payment);
    }

    private function paid(Invoice $invoice, Payment $payment): RedirectResponse
    {
        return redirect()->route('member.invoices.show', $invoice->id)->with('success', match (true) {
            $payment->status === Payment::STATUS_PENDING && $payment->payment_method === 'paypal' => __('PayPal is reviewing this payment. The invoice shows Pending until PayPal releases it.'),
            $payment->status === Payment::STATUS_PENDING => 'Bank payment submitted. It usually takes 3 to 5 business days to clear; the invoice shows Pending until then.',
            $invoice->status === 'paid' => 'Payment processed successfully! Invoice is now fully paid.',
            default => 'Partial payment processed successfully!',
        });
    }

    private function autopayIsCharging(Invoice $invoice): bool
    {
        return $invoice->autopayCharge()->where('status', AutopayCharge::PROCESSING)->exists();
    }

    /** Create the PayPal order for the member to approve; the browser then posts its ID to store(). */
    public function paypalOrder(Request $request, $invoiceId, PayPalCheckout $paypal): JsonResponse
    {
        $member = $request->user()->member ?? abort(403, 'You must have a member profile to make payments.');
        $invoice = Invoice::findOrFail($invoiceId);

        abort_unless($invoice->member_id === $member->id, 403, 'You do not have permission to pay this invoice.');
        abort_unless(PaymentService::activeProcessor() === 'paypal' && PaymentService::onlinePaymentsEnabled(), 403, self::PAYMENTS_OFF);
        abort_if($invoice->status === 'paid', 409, __('This invoice has already been paid.'));
        abort_if($this->autopayIsCharging($invoice), 409, __('Autopay is charging this invoice right now. Please check again in a few minutes.'));

        $validated = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:'.$invoice->payableBalance(),
        ]);

        try {
            return response()->json(['id' => $paypal->createOrder($invoice, (float) $validated['amount'])]);
        } catch (GatewayUnavailableException $e) {
            report($e);

            return response()->json(['message' => __('Payments are not available right now. You were not charged. Please try again later.')], 503);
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
    private function storeBankPayment(Request $request, Invoice $invoice, Member $member, float $amount): RedirectResponse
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
}
