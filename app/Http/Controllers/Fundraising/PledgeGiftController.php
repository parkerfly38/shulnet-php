<?php

namespace App\Http\Controllers\Fundraising;

use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Member;
use App\Models\Pledge;
use App\Models\Yahrzeit;
use App\Services\Fundraising\PledgeService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff entry of pledges and gifts for a campaign.
 */
class PledgeGiftController extends Controller
{
    public function __construct(protected PledgeService $pledges) {}

    public function storePledge(Request $request, FundraisingCampaign $campaign)
    {
        $validated = $request->validate($this->giverRules() + [
            'amount' => 'required|numeric|min:1|max:9999999999',
            'schedule' => ['required', Rule::in(Pledge::SCHEDULES)],
            'installments' => 'required_unless:schedule,one_time|nullable|integer|min:1|max:120',
            'first_due_on' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ] + $this->dedicationRules());

        $giver = $this->resolveGiver($validated);

        $this->pledges->createPledge($campaign, [
            'member_id' => $giver['member_id'],
            'donor_id' => $giver['donor_id'],
            'amount' => $validated['amount'],
            'schedule' => $validated['schedule'],
            'installments' => $validated['schedule'] === 'one_time' ? 1 : (int) $validated['installments'],
            'first_due_on' => $validated['first_due_on'],
            'notes' => $validated['notes'] ?? null,
        ] + $this->dedication($validated));

        return back()->with('success', $giver['member_id']
            ? 'Pledge recorded and billed to the member\'s invoices.'
            : 'Pledge recorded.');
    }

    public function updatePledge(Request $request, Pledge $pledge)
    {
        $validated = $request->validate(['notes' => 'nullable|string|max:2000'] + $this->dedicationRules());

        $pledge->update(['notes' => $validated['notes'] ?? null] + $this->dedication($validated));

        return back()->with('success', 'Pledge updated.');
    }

    public function cancelPledge(Pledge $pledge)
    {
        $this->pledges->cancelPledge($pledge);

        return back()->with('success', 'Pledge cancelled. Its unpaid invoices were cancelled; gifts already received are kept.');
    }

    public function recordPledgePayment(Request $request, Pledge $pledge)
    {
        $validated = $request->validate($this->moneyRules() + [
            'amount' => 'required|numeric|min:0.01|max:'.max(0.01, $pledge->balance),
        ]);

        $this->pledges->recordOfficeGift($pledge->campaign, $validated, $pledge);

        return back()->with('success', 'Payment recorded.');
    }

    public function storeGift(Request $request, FundraisingCampaign $campaign)
    {
        $validated = $request->validate($this->giverRules() + $this->moneyRules() + [
            'amount' => 'required|numeric|min:0.01|max:9999999999',
        ] + $this->dedicationRules());

        $giver = $this->resolveGiver($validated);

        $this->pledges->recordOfficeGift($campaign, $validated, null, $giver + $this->dedication($validated) + [
            'is_anonymous' => $validated['is_anonymous'] ?? false,
        ]);

        return back()->with('success', 'Gift recorded.');
    }

    public function updateGift(Request $request, Gift $gift)
    {
        $validated = $request->validate([
            'benefit_value' => 'nullable|numeric|min:0|max:'.$gift->amount,
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'thanked' => 'nullable|boolean',
        ] + $this->dedicationRules());

        $gift->update([
            'benefit_value' => $validated['benefit_value'] ?? 0,
            'reference' => $validated['reference'] ?? $gift->reference,
            'notes' => $validated['notes'] ?? null,
            'thanked_at' => array_key_exists('thanked', $validated)
                ? ($validated['thanked'] ? ($gift->thanked_at ?? now()) : null)
                : $gift->thanked_at,
        ] + ($request->has('dedication_type') ? $this->dedication($validated) : []));

        return back()->with('success', 'Gift updated.');
    }

    public function destroyGift(Gift $gift)
    {
        if ($gift->payment_id || $gift->invoice_item_id) {
            return back()->with('error', 'This gift came from an invoice payment. Change the payment on the invoice instead.');
        }

        $gift->delete();

        return back()->with('success', 'Gift deleted.');
    }

    /**
     * Members and non-member donors matching a search, for the pledge and gift forms.
     */
    public function people(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $escape = fn (string $term) => '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $like = $escape($q);
        // "Sarah Cohen" matches when every word is in the first name, last name or email.
        $match = function ($query) use ($q, $escape) {
            foreach (preg_split('/\s+/', $q) as $word) {
                $term = $escape($word);
                $query->where(fn ($w) => $w->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            }

            return $query;
        };

        if ($request->query('type') === 'yahrzeit') {
            return response()->json(Yahrzeit::where('name', 'like', $like)->orderBy('name')->limit(10)->get(['id', 'name'])
                ->map(fn ($y) => ['id' => $y->id, 'label' => $y->name]));
        }

        $members = $match(Member::query())->orderBy('last_name')->limit(10)->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn ($m) => ['type' => 'member', 'id' => $m->id, 'label' => trim("{$m->first_name} {$m->last_name}"), 'email' => $m->email]);

        $donors = $match(Donor::query())->orderBy('last_name')->limit(10)->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn ($d) => ['type' => 'donor', 'id' => $d->id, 'label' => trim("{$d->first_name} {$d->last_name}"), 'email' => $d->email]);

        return response()->json($members->concat($donors)->values());
    }

    private function giverRules(): array
    {
        return [
            'member_id' => 'nullable|required_without_all:donor_id,new_donor|exists:members,id',
            'donor_id' => 'nullable|exists:donors,id',
            'new_donor' => 'nullable|array',
            'new_donor.first_name' => 'required_with:new_donor|string|max:100',
            'new_donor.last_name' => 'required_with:new_donor|string|max:100',
            'new_donor.email' => 'nullable|email|max:255',
            'new_donor.phone' => 'nullable|string|max:50',
            'new_donor.address_line_1' => 'nullable|string|max:255',
            'new_donor.city' => 'nullable|string|max:100',
            'new_donor.state' => 'nullable|string|max:100',
            'new_donor.zip' => 'nullable|string|max:20',
        ];
    }

    private function moneyRules(): array
    {
        return [
            'method' => ['required', Rule::in(Gift::METHODS)],
            'received_on' => 'required|date|before_or_equal:today',
            'reference' => 'nullable|string|max:255',
            'benefit_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    private function dedicationRules(): array
    {
        return [
            'dedication_type' => ['nullable', Rule::in(Pledge::DEDICATION_TYPES)],
            'dedication_name' => 'nullable|required_if:dedication_type,honor,memory|string|max:255',
            'yahrzeit_id' => 'nullable|exists:yahrzeit,id',
            'is_anonymous' => 'nullable|boolean',
        ];
    }

    private function dedication(array $validated): array
    {
        $type = $validated['dedication_type'] ?? 'none';

        return [
            'dedication_type' => $type,
            'dedication_name' => $type === 'none' ? null : ($validated['dedication_name'] ?? null),
            'yahrzeit_id' => $type === 'memory' ? ($validated['yahrzeit_id'] ?? null) : null,
            'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
        ];
    }

    /** @return array{member_id: ?int, donor_id: ?int} */
    private function resolveGiver(array $validated): array
    {
        if (! empty($validated['member_id'])) {
            return ['member_id' => (int) $validated['member_id'], 'donor_id' => null];
        }

        if (! empty($validated['donor_id'])) {
            return ['member_id' => null, 'donor_id' => (int) $validated['donor_id']];
        }

        return ['member_id' => null, 'donor_id' => Donor::findOrCreateFrom($validated['new_donor'])->id];
    }
}
