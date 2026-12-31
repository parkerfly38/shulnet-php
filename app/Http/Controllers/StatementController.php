<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipTier;
use App\Models\StatementSend;
use App\Services\Statements\AccountStatements;
use App\Services\Statements\PaymentRecords;
use App\Services\Statements\StatementEmailException;
use App\Services\Statements\StatementLetters;
use App\Services\Statements\StatementMailer;
use App\Services\Statements\TaxStatements;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Admin → Statements: account statements and year-end tax statements, printed or emailed for everyone on
 * screen or the people ticked.
 */
class StatementController extends Controller
{
    private const SHOW = ['activity', 'balance', 'overdue', 'all'];

    /** Sent while the office waits. The scheduler sends the rest. */
    private const SEND_NOW = 10;

    public function __construct(
        private AccountStatements $accounts,
        private TaxStatements $taxes,
        private StatementLetters $letters,
        private StatementMailer $mailer,
    ) {}

    public function accounts(Request $request)
    {
        $filters = $this->accountFilters($request);
        $statements = $this->accountStatements($filters);
        $log = $this->sendLog(StatementSend::TYPE_ACCOUNT, $filters['from'], $filters['to']);

        return Inertia::render('admin/statements/accounts', [
            'filters' => ['from' => $filters['from']->toDateString(), 'to' => $filters['to']->toDateString(), 'show' => $filters['show'], 'tier' => $filters['tier']],
            'today' => PaymentRecords::today()->toDateString(),
            'tiers' => MembershipTier::orderBy('name')->get(['id', 'name']),
            'rows' => $statements->map(fn (array $s) => [
                'key' => (string) $s['member']->id,
                'name' => $this->name($s['member']),
                'email' => $s['member']->email ?: null,
                'opening' => $s['opening'],
                'charges' => $s['charges'],
                'payments' => $s['payments'],
                'closing' => $s['closing'],
                'overdue' => $s['overdue'],
                'send' => $log->get('m'.$s['member']->id),
            ])->values(),
        ]);
    }

    public function printAccounts(Request $request)
    {
        $filters = $this->accountFilters($request);
        $pages = $this->accountStatements($filters)->map(fn (array $s) => $this->letters->accountHtml($s));

        return $this->stream($pages, "account-statements-{$filters['to']->toDateString()}.pdf");
    }

    public function emailAccounts(Request $request)
    {
        $filters = $this->accountFilters($request);

        return $this->email($request, StatementSend::TYPE_ACCOUNT, $this->accountStatements($filters)->pluck('member'), $filters['from'], $filters['to']);
    }

    public function taxes(Request $request)
    {
        $year = $this->year($request);
        $log = $this->sendLog(StatementSend::TYPE_TAX, ...$this->calendarYear($year));

        return Inertia::render('admin/statements/taxes', [
            'year' => $year,
            'years' => range(max($year, PaymentRecords::today()->year), min($year, PaymentRecords::today()->year - 6)),
            'yearOver' => $year < PaymentRecords::today()->year,
            'rules' => [
                'accounts' => ChartOfAccount::where('tax_deductible', true)->orderBy('account_code')->get()->map->formatted_name,
                'dues' => TaxStatements::duesAreDeductible(),
            ],
            'rows' => $this->taxes->forYear($year)->map(fn (array $s, string $key) => [
                'key' => $key,
                'name' => $this->name($s['person']),
                'email' => $s['person']->email ?: null,
                'given' => $s['given'],
                'benefit' => $s['benefit'],
                'deductible' => $s['deductible'],
                'other' => $s['other_total'],
                'send' => $log->get($key),
            ])->values(),
        ]);
    }

    public function printTaxes(Request $request)
    {
        $year = $this->year($request);
        $pages = $this->taxes->forYear($year, $this->keys($request))->map(fn (array $s) => $this->letters->taxHtml($s));

        return $this->stream($pages, "tax-statements-{$year}.pdf");
    }

    public function emailTaxes(Request $request)
    {
        $year = $this->year($request);

        return $this->email($request, StatementSend::TYPE_TAX, $this->taxes->forYear($year, $this->keys($request))->pluck('person'), ...$this->calendarYear($year));
    }

    private function email(Request $request, string $type, Collection $people, CarbonImmutable $from, CarbonImmutable $to)
    {
        set_time_limit(300);

        try {
            $queued = $this->mailer->queue($type, $people, $from, $to, $request->user());
            $result = $this->mailer->sendQueued(self::SEND_NOW, $queued['batch']);
        } catch (StatementEmailException $e) {
            return back()->with('error', $e->getMessage());
        }

        $later = $queued['queued'] - $result['sent'] - $result['failed'];

        $message = implode(' ', array_filter([
            __('Emailed :count.', ['count' => $result['sent']]),
            $later > 0 ? __(':count more will go out over the next few minutes.', ['count' => $later]) : null,
            $queued['no_email'] ? __(':count have no email address; print those instead.', ['count' => $queued['no_email']]) : null,
            $result['failed'] ? __(':count failed; see the list for why.', ['count' => $result['failed']]) : null,
        ]));

        return back()->with($result['failed'] ? 'error' : 'success', $message);
    }

    private function stream(Collection $pages, string $filename)
    {
        if ($pages->isEmpty()) {
            return back()->with('error', __('There are no statements to print.'));
        }

        set_time_limit(300);

        return $this->letters->pdf($pages->values()->all())->stream($filename);
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, show: string, tier: ?int, keys: ?list<string>} */
    private function accountFilters(Request $request): array
    {
        $today = PaymentRecords::today();
        $validated = $request->validate([
            'from' => 'nullable|date|after_or_equal:2000-01-01',
            'to' => ['nullable', 'date', 'before:2100-01-01', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'show' => ['nullable', Rule::in(self::SHOW)],
            'tier' => 'nullable|integer',
        ]);

        $to = CarbonImmutable::parse($validated['to'] ?? $today)->startOfDay();

        return [
            'from' => CarbonImmutable::parse($validated['from'] ?? $to->startOfYear())->startOfDay(),
            'to' => $to,
            'show' => $validated['show'] ?? 'activity',
            'tier' => isset($validated['tier']) ? (int) $validated['tier'] : null,
            'keys' => $this->keys($request),
        ];
    }

    private function accountStatements(array $filters): Collection
    {
        $members = Member::whereIn('id', Invoice::whereNotNull('member_id')->select('member_id'))
            ->when($filters['keys'] !== null, fn ($q) => $q->whereIn('id', $filters['keys']))
            ->when($filters['tier'], fn ($q, $tier) => $q->whereHas('membershipPeriods', fn ($q) => $q->where('membership_tier_id', $tier)
                ->whereDate('begin_date', '<=', $filters['to'])
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $filters['from']))))
            ->orderBy('last_name')->orderBy('first_name')->get();

        return $this->accounts->forMembers($members, $filters['from'], $filters['to'])->filter(fn (array $s) => match ($filters['show']) {
            'balance' => $s['closing'] > 0,
            'overdue' => $s['overdue'] > 0,
            'activity' => $s['lines'] || $s['closing'] != 0,
            default => true,
        });
    }

    private function year(Request $request): int
    {
        // Until the fall, "the" tax year is the one that just ended.
        return (int) ($request->validate(['year' => 'nullable|integer|min:2000|max:2099'])['year'] ?? PaymentRecords::today()->subMonths(9)->year);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function calendarYear(int $year): array
    {
        return [CarbonImmutable::create($year), CarbonImmutable::create($year, 12, 31)];
    }

    /**
     * The people ticked, comma separated to keep print links short. Null means everyone on screen.
     *
     * @return ?list<string>
     */
    private function keys(Request $request): ?array
    {
        $keys = $request->validate(['keys' => ['nullable', 'string', 'regex:/^[md]?\d+(,[md]?\d+)*$/']])['keys'] ?? null;

        return $keys === null ? null : explode(',', $keys);
    }

    /** The latest email of this statement to each person. */
    private function sendLog(string $type, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return StatementSend::where('type', $type)->whereDate('period_start', $from)->whereDate('period_end', $to)
            ->orderBy('id')->get()->keyBy('giver_key')
            ->map(fn (StatementSend $s) => ['status' => $s->status, 'error' => $s->error, 'sent_at' => $s->sent_at?->toIso8601String()]);
    }

    private function name($person): string
    {
        return trim($person->last_name.', '.$person->first_name, ', ');
    }
}
