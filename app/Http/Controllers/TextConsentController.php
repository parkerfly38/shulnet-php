<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\SmsConsent;
use App\Services\Sms\Consents;
use App\Services\Sms\SmsSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Agreeing to texts, or not: by the member, or by the office for someone who told them. */
class TextConsentController extends Controller
{
    public function __construct(private readonly Consents $consents) {}

    public function updateOwn(Request $request): RedirectResponse
    {
        $member = $request->user()->member;
        abort_if($member === null || $member->deceased || ! SmsSettings::ready(), 403);

        return $this->save($request, $member, SmsConsent::MEMBER);
    }

    public function updateMember(Request $request, Member $member): RedirectResponse
    {
        abort_if($member->deceased, 403);

        return $this->save($request, $member, SmsConsent::OFFICE);
    }

    private function save(Request $request, Member $member, string $source): RedirectResponse
    {
        $validated = $request->validate(['opted_in' => 'required|boolean', 'phone' => 'nullable|string|max:30']);

        if ($validated['opted_in']) {
            $this->consents->optIn($member, $validated['phone'] ?? null, $source);
        } else {
            $this->consents->optOut($member, $source);
        }

        return back()->with('success', __('Text message choice saved.'));
    }
}
