<?php

namespace App\Http\Controllers\Fundraising;

use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Models\FundraisingAppeal;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Pledge;
use App\Services\Fundraising\CampaignReportService;
use App\Services\Fundraising\EmailNotConfiguredException;
use App\Services\Fundraising\FundraisingLetterService;
use App\Services\Fundraising\FundraisingOutreachService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Letters, appeals, year-end receipts and exports for fundraising.
 */
class OutreachController extends Controller
{
    public function __construct(
        protected FundraisingLetterService $letters,
        protected FundraisingOutreachService $outreach,
        protected CampaignReportService $reports,
    ) {}

    /** Gifts chosen on screen, or every gift not yet thanked. */
    private function selectedGifts(Request $request, FundraisingCampaign $campaign)
    {
        $ids = array_filter((array) $request->input('gift_ids', []));

        return $campaign->gifts()->with(['member', 'donor', 'campaign.giftLevels', 'pledge'])
            ->when($ids, fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->whereNull('thanked_at'))
            ->orderBy('received_on')->get();
    }

    public function emailThankYous(Request $request, FundraisingCampaign $campaign)
    {
        $gifts = $this->selectedGifts($request, $campaign);

        try {
            $sent = $this->outreach->sendThankYous($gifts);
        } catch (EmailNotConfiguredException $e) {
            return back()->with('error', $e->getMessage());
        }
        $skipped = $gifts->count() - $sent;

        return back()->with('success', "Sent {$sent} thank-you ".str('email')->plural($sent).'.'
            .($skipped ? " {$skipped} had no email address or failed; print those instead." : ''));
    }

    public function printThankYous(Request $request, FundraisingCampaign $campaign)
    {
        $gifts = $this->selectedGifts($request, $campaign);

        if ($gifts->isEmpty()) {
            return back()->with('error', 'There are no thank-you letters to print.');
        }

        if ($request->boolean('mark_thanked')) {
            Gift::whereIn('id', $gifts->pluck('id'))->whereNull('thanked_at')->update(['thanked_at' => now()]);
        }

        return $this->letters->pdf($gifts->map(fn ($g) => $this->letters->thankYouHtml($g))->all())
            ->stream('thank-you-letters.pdf');
    }

    /** Pledges chosen on screen, or every pledge with money past due. */
    private function selectedPledges(Request $request, FundraisingCampaign $campaign)
    {
        $ids = array_filter((array) $request->input('pledge_ids', []));

        if (! $ids) {
            $ids = collect($this->reports->pledgeAging($campaign)['rows'])->where('overdue', '>', 0)->pluck('pledge_id')->all();
        }

        return Pledge::with(['member', 'donor', 'campaign'])->withSum('gifts', 'amount')
            ->where('campaign_id', $campaign->id)->whereIn('id', $ids ?: [0])->get();
    }

    public function emailReminders(Request $request, FundraisingCampaign $campaign)
    {
        $pledges = $this->selectedPledges($request, $campaign);

        try {
            $sent = $this->outreach->sendReminders($campaign, $pledges);
        } catch (EmailNotConfiguredException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Sent {$sent} pledge ".str('reminder')->plural($sent).'.'
            .($pledges->count() > $sent ? ' '.($pledges->count() - $sent).' had no email address; print those instead.' : ''));
    }

    public function printReminders(Request $request, FundraisingCampaign $campaign)
    {
        $pledges = $this->selectedPledges($request, $campaign);

        if ($pledges->isEmpty()) {
            return back()->with('error', 'No pledges have money past due.');
        }

        $aging = collect($this->reports->pledgeAging($campaign)['rows'])->keyBy('pledge_id');

        return $this->letters->pdf($pledges->map(fn ($p) => $this->letters->reminderHtml($p, $aging[$p->id] ?? []))->all())
            ->stream('pledge-reminders.pdf');
    }

    private function appealFromRequest(Request $request, FundraisingCampaign $campaign): FundraisingAppeal
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:20000',
            'audience' => ['required', Rule::in(FundraisingAppeal::AUDIENCES)],
        ]);

        return (new FundraisingAppeal($validated))->setRelation('campaign', $campaign)->forceFill(['campaign_id' => $campaign->id]);
    }

    public function previewAppeal(Request $request, FundraisingCampaign $campaign)
    {
        $appeal = $this->appealFromRequest($request, $campaign);
        $audience = $this->outreach->audience($campaign, $appeal->audience);
        $sample = $audience->first() ?? ['email' => '', 'first_name' => 'Sarah', 'full_name' => 'Sarah Cohen', 'balance' => 360.0];

        return response()->json([
            'count' => $audience->count(),
            'unsubscribed' => $this->outreach->unsubscribedCount($campaign, $appeal->audience),
            'html' => $this->outreach->appealHtml($appeal, $sample),
            'sample' => $sample['full_name'],
        ]);
    }

    public function sendAppeal(Request $request, FundraisingCampaign $campaign)
    {
        $appeal = $this->appealFromRequest($request, $campaign);
        $appeal->sent_by = $request->user()->id;
        $appeal->save();

        try {
            $sent = $this->outreach->sendAppeal($appeal);
        } catch (EmailNotConfiguredException $e) {
            $appeal->delete();

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('fundraising.show', [$campaign, 'tab' => 'outreach'])
            ->with('success', "Appeal sent to {$sent} ".str('person')->plural($sent).'.');
    }

    public function taxReceipts(Request $request)
    {
        $year = (int) $request->query('year', now()->subMonths(2)->year);

        $givers = $this->reports->giftsForYear($year)->map(fn ($gifts, $key) => [
            'key' => $key,
            'name' => $gifts->first()->giver_name,
            'email' => $gifts->first()->giver_email,
            'gift_count' => $gifts->count(),
            'total' => round((float) $gifts->sum('amount'), 2),
            'deductible' => round((float) $gifts->sum(fn ($g) => $g->deductible_amount), 2),
        ])->sortBy('name')->values();

        $years = Gift::query()->pluck('received_on')->map(fn ($d) => $d->year)->unique()->sortDesc()->values();

        return Inertia::render('admin/fundraising/tax-receipts', [
            'year' => $year,
            'years' => $years->contains($year) ? $years : $years->push($year)->sortDesc()->values(),
            'givers' => $givers,
        ]);
    }

    public function printTaxReceipts(Request $request)
    {
        $validated = $request->validate(['year' => 'required|integer|min:2000|max:2100', 'keys' => 'nullable|array', 'keys.*' => 'string']);
        $keys = $validated['keys'] ?? null;

        $pages = $this->reports->giftsForYear($validated['year'])
            ->filter(fn ($gifts, $key) => $keys === null || in_array($key, $keys, true))
            ->sortBy(fn ($gifts) => $gifts->first()->giver_name)
            ->map(fn ($gifts) => $this->letters->taxReceiptHtml($gifts, $validated['year']))
            ->values()->all();

        if (! $pages) {
            return back()->with('error', 'No gifts were recorded that year.');
        }

        return $this->letters->pdf($pages)->stream("contribution-statements-{$validated['year']}.pdf");
    }

    public function emailTaxReceipts(Request $request)
    {
        $validated = $request->validate(['year' => 'required|integer|min:2000|max:2100', 'keys' => 'nullable|array', 'keys.*' => 'string']);
        try {
            $sent = $this->outreach->sendTaxReceipts($validated['year'], $validated['keys'] ?? null);
        } catch (EmailNotConfiguredException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Emailed {$sent} contribution ".str('statement')->plural($sent).'.');
    }

    public function donors(Request $request)
    {
        $donors = Donor::withSum('gifts', 'amount')->withCount('gifts')->orderBy('last_name')->orderBy('first_name')->get();

        return Inertia::render('admin/fundraising/donors', ['donors' => $donors]);
    }

    public function updateDonor(Request $request, Donor $donor)
    {
        $donor->update($request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address_line_1' => 'nullable|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
        ]));

        return back()->with('success', 'Donor updated.');
    }

    /**
     * CSV of one of the campaign's lists.
     */
    public function export(Request $request, FundraisingCampaign $campaign): StreamedResponse
    {
        $type = $request->query('type', 'donors');

        [$header, $rows] = match ($type) {
            'gifts' => [
                ['Date', 'Name', 'Email', 'Amount', 'Benefit value', 'Method', 'Reference', 'Pledge #', 'Dedication', 'Anonymous', 'Thanked'],
                $campaign->gifts()->with(['member', 'donor'])->orderBy('received_on')->get()->map(fn (Gift $g) => [
                    $g->received_on->toDateString(), $g->giver_name, $g->giver_email, $g->amount, $g->benefit_value, $g->method,
                    $g->reference, $g->pledge_id, $g->dedication_text, $g->is_anonymous ? 'Yes' : 'No', $g->thanked_at?->toDateString(),
                ]),
            ],
            'pledges' => [
                ['Pledged on', 'Name', 'Email', 'Pledged', 'Paid', 'Balance', 'Schedule', 'Installments', 'First due', 'Status', 'Dedication'],
                $campaign->pledges()->with(['member', 'donor'])->withSum('gifts', 'amount')->orderBy('pledged_on')->get()->map(fn (Pledge $p) => [
                    $p->pledged_on->toDateString(), $p->giver_name, $p->giver_email, $p->amount, $p->paid_amount, $p->balance,
                    $p->schedule, $p->installments, $p->first_due_on->toDateString(), $p->status, $p->dedication_text,
                ]),
            ],
            'aging' => [
                ['Name', 'Email', 'Pledged', 'Paid', 'Not yet due', '1-30 days', '31-60 days', '61-90 days', 'Over 90 days'],
                collect($this->reports->pledgeAging($campaign)['rows'])->map(fn ($r) => [
                    $r['name'], $r['email'], $r['pledged'], $r['paid'], ...array_values($r['buckets']),
                ]),
            ],
            'not_given' => [
                ['First name', 'Last name', 'Email', 'Phone'],
                $this->reports->notYetGiven($campaign)->map(fn ($m) => [$m->first_name, $m->last_name, $m->email, $m->phone1]),
            ],
            'lapsed' => [
                ['Name', 'Email', 'Gave to '.($campaign->compareCampaign?->name ?? 'comparison campaign')],
                $this->reports->lapsed($campaign)->map(fn ($r) => [$r['name'], $r['email'], $r['committed']]),
            ],
            default => [
                ['Name', 'Email', 'Pledged', 'Paid', 'Balance', 'Level', 'Last gift', 'Anonymous', 'Dedications'],
                $this->reports->donors($campaign)->map(fn ($r) => [
                    $r['name'], $r['email'], $r['pledged'], $r['paid'], $r['balance'], $r['level'], $r['last_gift_on'],
                    $r['is_anonymous'] ? 'Yes' : 'No', $r['dedications']->implode('; '),
                ]),
            ],
        };

        $filename = str($campaign->slug.'-'.$type)->slug().'.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                // Keep spreadsheet apps from treating a name like "=SUM(...)" as a formula.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, (array) $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
