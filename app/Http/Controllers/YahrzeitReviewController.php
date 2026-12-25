<?php

namespace App\Http\Controllers;

use App\Models\Yahrzeit;
use App\Services\PersonalDates\YahrzeitReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The office accepts or declines yahrzeits members added. See App\Services\PersonalDates\README.md. */
class YahrzeitReviewController extends Controller
{
    public function __construct(private readonly YahrzeitReview $review) {}

    public function index(): Response
    {
        return Inertia::render('yahrzeits/review', [
            'yahrzeits' => $this->review->pending()->with('members:id,first_name,last_name')->paginate(25)
                ->through(fn (Yahrzeit $yahrzeit) => $this->describe($yahrzeit) + [
                    'notes' => $yahrzeit->notes,
                    'submitted_on' => $yahrzeit->updated_at->toDateString(),
                    'matches' => $this->review->matches($yahrzeit)->map(fn (Yahrzeit $match) => $this->describe($match)),
                ]),
        ]);
    }

    public function accept(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['existing_id' => 'nullable|integer']);
        $existing = isset($validated['existing_id']) ? Yahrzeit::findOrFail($validated['existing_id']) : null;

        $this->review->accept($id, $existing);

        return back()->with('success', $existing
            ? __('The member is now linked to the existing yahrzeit.')
            : __('Added to the yahrzeit list.'));
    }

    public function decline(int $id): RedirectResponse
    {
        $this->review->decline($id);

        return back()->with('success', __('Declined. The member keeps it as a private date.'));
    }

    /** @return array<string, mixed> */
    private function describe(Yahrzeit $yahrzeit): array
    {
        return $yahrzeit->only(['id', 'name', 'hebrew_name', 'hebrew_day_of_death', 'hebrew_month_of_death', 'hebrew_year_of_death']) + [
            'date_of_death' => $yahrzeit->date_of_death?->toDateString(),
            'members' => $yahrzeit->members->map(fn ($member) => [
                'id' => $member->id,
                'name' => trim("{$member->first_name} {$member->last_name}"),
                'relationship' => $member->pivot->relationship,
            ]),
        ];
    }
}
