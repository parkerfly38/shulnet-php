<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\EmailDelivery\Bounces;
use Illuminate\Http\RedirectResponse;

/** The office says a member's address works again. */
class EmailBounceController extends Controller
{
    public function destroy(Member $member, Bounces $bounces): RedirectResponse
    {
        abort_unless($member->email && $bounces->clear($member->email), 404);

        return back()->with('success', __('Emails to this address are on again.'));
    }
}
