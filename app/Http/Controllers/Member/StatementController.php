<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Statements\AccountStatements;
use App\Services\Statements\PaymentRecords;
use App\Services\Statements\StatementLetters;
use App\Services\Statements\TaxStatements;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** "My Statements" in the member portal: a member downloads their own account and tax statements. */
class StatementController extends Controller
{
    /** How many finished years of tax statements are offered. */
    private const TAX_YEARS = 4;

    public function __construct(
        private AccountStatements $accounts,
        private TaxStatements $taxes,
        private StatementLetters $letters,
    ) {}

    public function index(Request $request)
    {
        $member = $this->member($request);
        $today = PaymentRecords::today();

        return Inertia::render('member/statements', [
            'today' => $today->toDateString(),
            'balance' => $this->accounts->forMembers(collect([$member]), $today, $today)->first()['closing'],
            // Only finished years; this year's total can still change.
            'taxYears' => collect(range($today->year - 1, $today->year - self::TAX_YEARS))
                ->map(fn (int $year) => $this->taxes->forYear($year, ['m'.$member->id])->first())->filter()
                ->map(fn (array $s) => ['year' => $s['year'], 'given' => $s['given'], 'deductible' => $s['deductible']])->values(),
        ]);
    }

    public function account(Request $request)
    {
        $member = $this->member($request);
        $validated = $request->validate([
            'from' => 'required|date|after_or_equal:2000-01-01',
            'to' => 'required|date|after_or_equal:from|before:2100-01-01',
        ]);

        $statement = $this->accounts->forMembers(collect([$member]), CarbonImmutable::parse($validated['from'])->startOfDay(), CarbonImmutable::parse($validated['to'])->startOfDay())->first();

        return $this->letters->pdf([$this->letters->accountHtml($statement)])->download('account-statement-'.$statement['to']->toDateString().'.pdf');
    }

    public function tax(Request $request, int $year)
    {
        $member = $this->member($request);
        abort_unless($year < PaymentRecords::today()->year, 404);
        $statement = $this->taxes->forYear($year, ['m'.$member->id])->first();
        abort_unless($statement, 404);

        return $this->letters->pdf([$this->letters->taxHtml($statement)])->download("tax-statement-{$year}.pdf");
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(403, 'You must have a member profile to view statements.');
    }
}
