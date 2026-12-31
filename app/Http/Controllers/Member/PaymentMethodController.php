<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use App\Services\Autopay\Autopay;
use App\Services\Payments\AuthorizeNetEcheck;
use App\Services\Payments\BankPayments;
use App\Services\Payments\Vault\AuthorizeNetVault;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\SavedMethods;
use App\Services\Payments\Vault\StripeVault;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Payment Methods" in the member portal: saved cards and bank accounts, and autopay.
 */
class PaymentMethodController extends Controller
{
    public function __construct(private readonly SavedMethods $methods) {}

    public function index(Request $request, Autopay $autopay): Response
    {
        $member = $this->member($request);
        $enrollment = $autopay->enrollment($member);

        return Inertia::render('member/payment-methods', [
            'enabled' => SavedMethods::enabled(),
            'bankEnabled' => BankPayments::enabled(),
            'processor' => PaymentService::activeProcessor(),
            'stripePublicKey' => Setting::where('key', 'stripe_public_key')->value('value') ?: config('services.stripe.public_key'),
            'member' => ['name' => trim($member->first_name.' '.$member->last_name), 'email' => $member->email],
            'methods' => $this->methods->for($member)->map->summary()->values(),
            'autopay' => [
                'on' => (bool) $enrollment,
                'since' => $enrollment?->starts_on->toDateString(),
                'authorization' => $enrollment->authorization_text ?? $autopay->authorizationText(),
                'upcoming' => $enrollment ? $autopay->upcoming($enrollment)->take(12) : [],
            ],
        ]);
    }

    /** Stripe only: the browser uses the client secret to save a card or link a bank, then posts to store(). */
    public function setupIntent(Request $request, StripeVault $stripe): JsonResponse
    {
        $member = $this->member($request);
        abort_unless(SavedMethods::enabled() && PaymentService::activeProcessor() === 'stripe', 403, 'Payment methods can\'t be saved right now.');

        $type = $this->validatedType($request);

        return response()->json($stripe->createSetupIntent($member, $type, $this->methods->customerId($member)));
    }

    public function store(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        abort_unless(SavedMethods::enabled(), 403, 'Payment methods can\'t be saved right now.');

        try {
            $attributes = PaymentService::activeProcessor() === 'stripe'
                ? app(StripeVault::class)->confirmedMethod($member, $request->validate(['setup_intent_id' => 'required|string|max:255'])['setup_intent_id'])
                : $this->saveToAuthorizeNet($request, $member);

            $method = $this->methods->add($member, $attributes);
        } catch (PaymentDeclinedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':method is saved.', ['method' => $method->displayName()]));
    }

    public function makeDefault(Request $request, int $id): RedirectResponse
    {
        $method = $this->methods->find($this->member($request), $id) ?? abort(404);
        $this->methods->makeDefault($method);

        return back()->with('success', __(':method is now your default payment method.', ['method' => $method->displayName()]));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $method = $this->methods->find($this->member($request), $id) ?? abort(404);

        try {
            $this->methods->remove($method);
        } catch (PaymentDeclinedException $e) {
            return back()->with('error', __($e->getMessage()));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('The payment method could not be removed. Please try again later.'));
        }

        return back()->with('success', __(':method was removed.', ['method' => $method->displayName()]));
    }

    /** @return array<string, mixed> */
    private function saveToAuthorizeNet(Request $request, Member $member): array
    {
        $vault = app(AuthorizeNetVault::class);

        if ($this->validatedType($request) === SavedPaymentMethod::TYPE_CARD) {
            return $vault->saveCard($member, $request->validate([
                'card_number' => ['required', 'string', 'regex:/^[\d ]{13,23}$/'],
                'expiration_date' => ['required', 'string', 'regex:/^(0[1-9]|1[0-2])\/?\d{2}$/'],
                'cvv' => ['required', 'string', 'regex:/^\d{3,4}$/'],
            ]), $this->methods->customerId($member));
        }

        return $vault->saveBank($member, $request->validate([
            'account_name' => 'required|string|max:100',
            'routing_number' => ['required', 'regex:/^\d{9}$/'],
            'account_number' => ['required', 'regex:/^\d{4,17}$/'],
            'account_type' => ['required', Rule::in(AuthorizeNetEcheck::ACCOUNT_TYPES)],
            'authorized' => 'accepted',
        ]), $this->methods->customerId($member));
    }

    private function validatedType(Request $request): string
    {
        return $request->validate([
            'type' => ['required', Rule::in(BankPayments::enabled() ? SavedPaymentMethod::TYPES : [SavedPaymentMethod::TYPE_CARD])],
        ])['type'];
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(403, 'You must have a member profile to save payment methods.');
    }
}
