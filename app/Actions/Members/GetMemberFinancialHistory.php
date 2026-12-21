<?php

namespace App\Actions\Members;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Pledge;

/**
 * A member's billing and giving history for their admin page: recent invoices with what's paid and owed,
 * and their pledges with what's been given against each.
 */
class GetMemberFinancialHistory
{
    private const LIMIT = 50;

    /**
     * @return array{invoices: list<array<string, mixed>>, pledges: list<array<string, mixed>>, balance: float}
     */
    public function handle(Member $member): array
    {
        $invoices = Invoice::where('member_id', $member->id)
            ->with('items:id,invoice_id,description')
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->get();

        $pledges = Pledge::where('member_id', $member->id)
            ->with('campaign:id,name')
            ->withSum('gifts', 'amount')
            ->orderByDesc('pledged_on')->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        return [
            'balance' => round((float) $invoices->whereNotIn('status', ['cancelled', 'draft'])->sum(fn (Invoice $i) => max(0, $i->balance)), 2),
            'invoices' => $invoices->take(self::LIMIT)->map(fn (Invoice $i) => [
                'id' => $i->id,
                'invoice_number' => $i->invoice_number,
                'invoice_date' => $i->invoice_date?->toDateString(),
                'description' => $i->items->pluck('description')->filter()->implode(', '),
                'total' => (float) $i->total,
                'amount_paid' => (float) $i->amount_paid,
                'balance' => $i->status === 'cancelled' ? 0.0 : max(0, $i->balance),
                'status' => $i->status,
            ])->values()->all(),
            'pledges' => $pledges->map(fn (Pledge $p) => [
                'id' => $p->id,
                'campaign_id' => $p->campaign_id,
                'campaign' => $p->campaign?->name,
                'pledged_on' => $p->pledged_on?->toDateString(),
                'amount' => (float) $p->amount,
                'paid' => $p->paid_amount,
                'balance' => $p->balance,
                'status' => $p->status,
            ])->values()->all(),
        ];
    }
}
