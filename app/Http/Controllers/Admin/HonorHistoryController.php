<?php

namespace App\Http\Controllers\Admin;

use App\Exports\HonorHistoryExport;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\HonorHistory\HonorHistory;
use App\Services\HonorHistory\HonorTypes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Honors received by member, and members who have waited longest for one. */
class HonorHistoryController extends Controller
{
    private const RECEIVED = 'received';

    private const WAITING = 'waiting';

    private const DEFAULT_MONTHS = 6;

    public function __construct(private readonly HonorHistory $history) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('admin/gabbai/history', [
            'filters' => $filters,
            'member' => $filters['member_id'] ? Member::find($filters['member_id'], ['id', 'first_name', 'last_name']) : null,
            'types' => HonorTypes::onRecord(),
            'rows' => $this->rows($filters),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $rows = $this->rows($filters);

        return $filters['view'] === self::WAITING
            ? Excel::download(HonorHistoryExport::waiting($rows), "not-honored-{$filters['months']}-months.xlsx")
            : Excel::download(HonorHistoryExport::received($rows), "honors-{$filters['from']}-to-{$filters['to']}.xlsx");
    }

    /** @return array{view: string, from: string, to: string, months: int, honor: ?string, member_id: ?int} */
    private function filters(Request $request): array
    {
        $today = HonorHistory::today();
        // Either date may be left out, so the order is checked against the default for the other one.
        $request->merge([
            'from' => $request->input('from') ?: $today->subYear()->toDateString(),
            'to' => $request->input('to') ?: $today->toDateString(),
        ]);
        $validated = $request->validate([
            'view' => 'nullable|in:'.self::RECEIVED.','.self::WAITING,
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'months' => 'nullable|integer|between:1,120',
            'honor' => 'nullable|string|max:255',
            'member_id' => 'nullable|integer|exists:members,id',
        ], ['to.after_or_equal' => __('The end date must not be before the start date.')]);

        return [
            'view' => $validated['view'] ?? self::RECEIVED,
            'from' => $validated['from'],
            'to' => $validated['to'],
            'months' => (int) ($validated['months'] ?? self::DEFAULT_MONTHS),
            'honor' => $validated['honor'] ?? null,
            'member_id' => isset($validated['member_id']) ? (int) $validated['member_id'] : null,
        ];
    }

    private function rows(array $filters): Collection
    {
        return $filters['view'] === self::WAITING
            ? $this->history->waiting($filters['months'], $filters['honor'], $filters['member_id'])
            : $this->history->received($filters['from'], $filters['to'], $filters['honor'], $filters['member_id']);
    }
}
