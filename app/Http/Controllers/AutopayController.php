<?php

namespace App\Http\Controllers;

use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Services\Autopay\Autopay;
use App\Services\Autopay\RetryPolicy;
use App\Services\Payments\Vault\SavedMethods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The office's view of autopay: who is on it, what needs attention, and turning it off for a member.
 */
class AutopayController extends Controller
{
    public function index(Autopay $autopay, SavedMethods $methods): Response
    {
        return Inertia::render('admin/autopay', [
            'available' => SavedMethods::enabled(),
            'retryDays' => RetryPolicy::days(),
            'enrollments' => AutopayEnrollment::active()->with('member')->get()
                ->sortBy(fn (AutopayEnrollment $e) => [$e->member->last_name, $e->member->first_name])
                ->map(fn (AutopayEnrollment $enrollment) => [
                    'id' => $enrollment->id,
                    'member' => ['id' => $enrollment->member_id, 'name' => trim($enrollment->member->last_name.', '.$enrollment->member->first_name, ', ')],
                    'since' => $enrollment->starts_on->toDateString(),
                    'method' => $methods->default($enrollment->member)?->summary(),
                    'next' => $autopay->upcoming($enrollment)->first(),
                ])->values(),
            'problems' => AutopayCharge::whereIn('status', [AutopayCharge::FAILED, AutopayCharge::RETRYING])
                ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['paid', 'cancelled']))
                ->with('invoice.member')->latest('last_attempt_at')->get()
                ->map(fn (AutopayCharge $charge) => [
                    'id' => $charge->id,
                    'invoice_id' => $charge->invoice_id,
                    'invoice_number' => $charge->invoice->invoice_number,
                    'member' => trim($charge->invoice->member?->first_name.' '.$charge->invoice->member?->last_name),
                    'balance' => $charge->invoice->balance,
                    'status' => $charge->status,
                    'attempts' => $charge->attempts,
                    'next_attempt_on' => $charge->next_attempt_on?->toDateString(),
                    'reason' => $charge->last_error,
                ]),
        ]);
    }

    public function destroy(Request $request, AutopayEnrollment $enrollment, Autopay $autopay): RedirectResponse
    {
        $autopay->end($enrollment, $request->user());

        return back()->with('success', __('Autopay is off for :name.', [
            'name' => trim($enrollment->member->first_name.' '.$enrollment->member->last_name),
        ]));
    }
}
