<?php

namespace App\Http\Controllers;

use App\Models\BookableResource;
use App\Models\ChartOfAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The rooms and items that can be booked, and when. Bookings themselves are in BookingController. */
class BookableResourceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/bookings/resources', [
            'resources' => BookableResource::withCount('bookings')->orderBy('kind', 'desc')->orderBy('name')->get()
                ->map(fn (BookableResource $resource) => $resource->only(['id', 'name', 'kind', 'is_active', 'fee', 'weekly_hours', 'bookings_count'])),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        BookableResource::create($this->validated($request));

        return redirect()->route('admin.bookings.resources.index')->with('success', __('Saved.'));
    }

    public function edit(BookableResource $resource): Response
    {
        return $this->form($resource);
    }

    /** Bookings already made keep their time and fee. */
    public function update(Request $request, BookableResource $resource): RedirectResponse
    {
        $resource->update($this->validated($request));

        return redirect()->route('admin.bookings.resources.index')->with('success', __('Saved.'));
    }

    public function destroy(BookableResource $resource): RedirectResponse
    {
        if ($resource->bookings()->exists()) {
            return back()->with('error', __('This has bookings, so it can\'t be deleted. You can close it to requests instead.'));
        }
        $resource->delete();

        return redirect()->route('admin.bookings.resources.index')->with('success', __('Deleted.'));
    }

    private function form(?BookableResource $resource): Response
    {
        return Inertia::render('admin/bookings/resource-form', [
            'resource' => $resource?->only(['id', ...$resource->getFillable()]),
            'glAccounts' => ChartOfAccount::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $resource?->gl_account_id))
                ->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'kind' => ['required', Rule::in(BookableResource::KINDS)],
            'description' => 'nullable|string|max:5000',
            'is_active' => 'required|boolean',
            'weekly_hours' => 'present|array:0,1,2,3,4,5,6',
            'weekly_hours.*.from' => 'required|date_format:H:i',
            'weekly_hours.*.to' => 'required|date_format:H:i|after:weekly_hours.*.from',
            'notice_days' => 'required|integer|min:0|max:365',
            'advance_days' => 'nullable|integer|min:1|max:1825|gte:notice_days',
            'max_hours' => 'nullable|integer|min:1|max:8760',
            'buffer_minutes' => 'required|integer|min:0|max:1440',
            'allows_overnight' => 'required|boolean',
            'fee' => 'required|numeric|min:0|max:99999999',
            'gl_account_id' => [Rule::requiredIf((float) $request->input('fee') > 0), 'nullable', 'integer', 'exists:chart_of_accounts,id'],
        ], ['weekly_hours.*.to.after' => __('Closing time must be after opening time.')]);
    }
}
