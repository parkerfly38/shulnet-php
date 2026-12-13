<?php

namespace App\Http\Controllers\Fundraising;

use App\Http\Controllers\Controller;
use App\Models\FundraisingUnsubscribe;
use App\Services\SettingsService;
use Illuminate\Http\Request;

/**
 * The unsubscribe link in appeal emails. Opening it asks for confirmation, so link scanners that
 * open every link don't unsubscribe anyone. Mail apps' one-click unsubscribe (RFC 8058) posts
 * to the same address; the routes are exempt from CSRF because the token is the proof.
 */
class UnsubscribeController extends Controller
{
    public function __construct(protected SettingsService $settings) {}

    public function show(string $token)
    {
        $email = $this->emailOr404($token);

        return $this->page($token, $email, FundraisingUnsubscribe::isUnsubscribed($email) ? 'done' : 'confirm');
    }

    public function unsubscribe(Request $request, string $token)
    {
        $email = $this->emailOr404($token);
        FundraisingUnsubscribe::unsubscribe($email);

        // One-click requests from mail apps only need a success status, not a page.
        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response('', 200);
        }

        return $this->page($token, $email, 'done');
    }

    public function resubscribe(string $token)
    {
        $email = $this->emailOr404($token);
        FundraisingUnsubscribe::resubscribe($email);

        return $this->page($token, $email, 'resubscribed');
    }

    private function emailOr404(string $token): string
    {
        return FundraisingUnsubscribe::emailFromToken($token) ?? abort(404);
    }

    private function page(string $token, string $email, string $state)
    {
        return response()->view('fundraising.unsubscribe', [
            'token' => $token,
            'email' => $email,
            'state' => $state,
            'organization' => $this->settings->organizationName(),
        ]);
    }
}
