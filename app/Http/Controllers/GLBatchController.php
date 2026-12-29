<?php

namespace App\Http\Controllers;

use App\Exports\GLBatchExport;
use App\Models\ChartOfAccount;
use App\Models\GLBatch;
use App\Models\GLBatchEntry;
use App\Services\GLBatches\BatchAccounts;
use App\Services\GLBatches\GLBatches;
use App\Services\GLBatches\Journal;
use App\Services\Statements\PaymentRecords;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Batches of payments for the accounting software: preview, make, download, mark as entered, void. */
class GLBatchController extends Controller
{
    public function __construct(private readonly GLBatches $batches) {}

    public function index(Request $request): Response
    {
        [$start, $end] = $request->hasAny(['start_date', 'end_date']) ? $this->dates($request) : $this->batches->nextDates();
        $preview = $this->batches->preview($start, $end);

        return Inertia::render('admin/gl-batch/index', [
            'dates' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'preview' => [
                'count' => $preview['entries']->count(),
                'accounts' => Journal::byAccount($preview['lines']),
                'problems' => $preview['problems'],
                'earlier' => $preview['earlier'],
            ],
            'batches' => GLBatch::latest('id')->paginate(25)->withQueryString()->through($this->summary(...)),
            'accounts' => ChartOfAccount::active()->orderBy('account_code')->get()
                ->map(fn (ChartOfAccount $account) => ['id' => $account->id, 'name' => $account->formatted_name, 'type' => $account->account_type]),
            'methods' => BatchAccounts::METHODS,
            'chosen' => ['deposits' => (object) BatchAccounts::deposits(), 'unassigned' => BatchAccounts::unassigned()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            // QuickBooks allows 21 characters for a journal number, and each day adds a suffix.
            'number' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9-]+$/', 'unique:gl_batches,number'],
        ], ['number.regex' => __('Use only letters, numbers and dashes.')]);
        [$start, $end] = $this->dates($request);

        $batch = $this->batches->create($start, $end, $request->input('number'), $request->user()->name);

        return redirect()->route('admin.gl-batch.show', $batch)->with('success', __('Batch :number made.', ['number' => $batch->number]));
    }

    public function show(GLBatch $glBatch): Response
    {
        $entries = $glBatch->entries;

        return Inertia::render('admin/gl-batch/show', [
            'batch' => $this->summary($glBatch),
            'accounts' => Journal::byAccount(Journal::lines($entries->toArray())),
            'entries' => $entries->map(fn (GLBatchEntry $entry) => [
                'id' => $entry->id,
                'date' => $entry->entry_date->toDateString(),
                'correction' => str_starts_with($entry->source, 'undo:'),
                'amount' => (float) $entry->amount,
            ] + $entry->only(['reference', 'name', 'method'])),
        ]);
    }

    public function quickBooks(GLBatch $glBatch): HttpResponse
    {
        abort_if($glBatch->voided_at !== null, 404);

        return response(Journal::quickBooksCsv($glBatch), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$glBatch->number}-quickbooks.csv\"",
        ]);
    }

    public function details(GLBatch $glBatch): BinaryFileResponse
    {
        abort_if($glBatch->voided_at !== null, 404);

        return Excel::download(new GLBatchExport($glBatch), "{$glBatch->number}-details.xlsx");
    }

    public function posted(Request $request, GLBatch $glBatch): RedirectResponse
    {
        $request->validate(['posted' => 'required|boolean']);
        $this->batches->markPosted($glBatch, $request->boolean('posted'));

        return back()->with('success', __('Batch updated.'));
    }

    public function void(GLBatch $glBatch): RedirectResponse
    {
        $this->batches->void($glBatch);

        return redirect()->route('admin.gl-batch.index')->with('success', __('Batch :number voided. Its payments can go in a new batch.', ['number' => $glBatch->number]));
    }

    public function saveAccounts(Request $request): RedirectResponse
    {
        $account = fn (string ...$types) => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->whereIn('account_type', $types)];
        $request->validate([
            'deposits' => ['required', 'array:'.implode(',', [BatchAccounts::DEFAULT_METHOD, ...BatchAccounts::METHODS])],
            'deposits.*' => $account('asset'),
            'unassigned' => $account('revenue', 'liability'),
        ]);

        BatchAccounts::save($request->input('deposits'), $request->integer('unassigned') ?: null);

        return back()->with('success', __('Accounts for batches saved.'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function dates(Request $request): array
    {
        $dates = $request->validate([
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:'.PaymentRecords::today()->toDateString(),
        ], [
            'end_date.after_or_equal' => __('The end date must not be before the start date.'),
            'end_date.before_or_equal' => __('The end date must not be in the future.'),
        ]);

        return [CarbonImmutable::parse($dates['start_date']), CarbonImmutable::parse($dates['end_date'])];
    }

    private function summary(GLBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'number' => $batch->number,
            'start_date' => $batch->start_date->toDateString(),
            'end_date' => $batch->end_date->toDateString(),
            'total' => (float) $batch->total_debits,
            'count' => $batch->entry_count,
            'made_by' => $batch->created_by_name,
            'status' => $batch->status(),
        ];
    }
}
