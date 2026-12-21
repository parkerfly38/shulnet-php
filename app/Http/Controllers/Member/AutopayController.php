<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Services\Autopay\Autopay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A member turning autopay on or off for themselves.
 */
class AutopayController extends Controller
{
    public function __construct(private readonly Autopay $autopay) {}

    public function store(Request $request): RedirectResponse
    {
        $member = $request->user()->member ?? abort(403, 'You must have a member profile to use autopay.');
        $request->validate(['authorized' => 'accepted']);

        try {
            $this->autopay->enroll($member);
        } catch (\DomainException $e) {
            return back()->with('error', __($e->getMessage()));
        }

        return back()->with('success', __('Autopay is on.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $member = $request->user()->member ?? abort(403, 'You must have a member profile to use autopay.');

        if ($enrollment = $this->autopay->enrollment($member)) {
            $this->autopay->end($enrollment, $request->user());
        }

        return back()->with('success', __('Autopay is off.'));
    }
}
