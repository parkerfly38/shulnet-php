<?php

namespace App\Http\Controllers\Member;

use App\Exceptions\SignUpException;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormSlot;
use App\Models\FormSlotClaim;
use App\Models\Member;
use App\Services\PaymentService;
use App\Services\SignUps\AnswerRules;
use App\Services\SignUps\SlotClaims;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sign-up sheets in the member portal. Members see which slots are taken, never by whom, and never a linked care alert. */
class SignUpController extends Controller
{
    public function __construct(private readonly SlotClaims $claims) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }

        $upcoming = fn (Builder $query) => $query->whereDate('date', '>=', SlotClaims::today()->toDateString());

        $sheets = Form::signUpSheets()
            ->where('is_active', true)
            ->whereHas('slots', $upcoming)
            ->withCount(['slots as open_count' => fn (Builder $query) => $upcoming($query)->whereDoesntHave('claim')])
            ->withMin(['slots as next_date' => $upcoming], 'date')
            ->orderBy('next_date')
            ->orderBy('id')
            ->get();

        return Inertia::render('member/sign-ups/index', [
            'sheets' => $sheets->map(fn (Form $form) => $form->only(['id', 'name', 'description', 'open_count'])),
            'mine' => $this->upcomingClaims($member),
        ]);
    }

    public function show(Request $request, Form $form): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }

        $mine = $this->upcomingClaims($member, $form);
        abort_unless($form->is_sign_up && ($form->is_active || $mine !== []), 404);

        return Inertia::render('member/sign-ups/show', [
            'form' => $form->only(['id', 'name', 'description', 'schema', 'is_active']),
            'slots' => $form->slots()
                ->whereDate('date', '>=', SlotClaims::today()->toDateString())
                ->withExists('claim as is_taken')
                ->get()
                ->map(fn (FormSlot $slot) => $this->slot($slot) + ['is_taken' => (bool) $slot->is_taken]),
            'mine' => $mine,
        ]);
    }

    public function store(Request $request, Form $form): RedirectResponse
    {
        abort_unless($form->is_sign_up, 404);
        abort_unless($member = $request->user()->member, 403);

        $validated = $request->validate([
            'slot_ids' => 'required|array|min:1',
            'slot_ids.*' => 'integer',
            'payment_option' => 'required|in:invoice,pay_now',
            'answers' => 'nullable|array',
            ...AnswerRules::for($form, 'answers.'),
        ], ['slot_ids.required' => __('Choose at least one slot.')], AnswerRules::names($form, 'answers.'));

        // Only answers to this form's questions.
        $answers = array_intersect_key($validated['answers'] ?? [], array_flip(array_column($form->schema ?? [], 'id')));

        try {
            $invoice = $this->claims->take($form, $member, $validated['slot_ids'], $answers, ip: $request->ip());
        } catch (SignUpException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($invoice && $validated['payment_option'] === 'pay_now' && PaymentService::onlinePaymentsEnabled()) {
            return redirect()->route('member.invoices.pay', $invoice->id)
                ->with('success', __('You are signed up. Please complete payment.'));
        }

        return redirect()->route('member.sign-ups.show', $form)->with('success', $invoice
            ? __('You are signed up. Invoice :number has been added to your account.', ['number' => $invoice->invoice_number])
            : __('You are signed up. Thank you!'));
    }

    public function destroy(Request $request, FormSlotClaim $claim): RedirectResponse
    {
        abort_unless($request->user()->member && $claim->member_id === $request->user()->member->id, 404);

        if (! $this->claims->memberCanCancel($claim)) {
            return back()->with('error', __('Please contact the office to cancel this sign-up.'));
        }

        $form = $claim->slot->form;
        $this->claims->release($claim);

        // A closed sheet's page is gone once the member has nothing left on it.
        return ($form->is_active ? back() : redirect()->route('member.sign-ups.index'))
            ->with('success', __('Your sign-up is cancelled.'));
    }

    /** @return list<array<string, mixed>> */
    private function upcomingClaims(Member $member, ?Form $form = null): array
    {
        return FormSlotClaim::with(['slot.form:id,name', 'invoice', 'invoiceItem'])
            ->where('member_id', $member->id)
            ->whereHas('slot', fn (Builder $query) => $query
                ->whereDate('date', '>=', SlotClaims::today()->toDateString())
                ->when($form, fn (Builder $slots) => $slots->where('form_id', $form->id)))
            ->get()
            ->sortBy(fn (FormSlotClaim $claim) => $claim->slot->date->toDateString().$claim->slot->start_time)
            ->map(fn (FormSlotClaim $claim) => [
                'id' => $claim->id,
                'slot' => ['price' => $claim->price] + $this->slot($claim->slot),
                'form' => $claim->slot->form->only(['id', 'name']),
                'invoice' => $claim->invoice?->only(['id', 'invoice_number', 'status']),
                'can_cancel' => $this->claims->memberCanCancel($claim),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function slot(FormSlot $slot): array
    {
        return ['date' => $slot->date->toDateString()] + $slot->only(['id', 'label', 'start_time', 'price']);
    }

    private function noMember(): RedirectResponse
    {
        return redirect()->route('dashboard')->with('error', __('No member profile found.'));
    }
}
