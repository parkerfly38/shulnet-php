<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use App\Services\MemberDirectory\MemberDirectory;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The office's side of the member directory: turning it on, its defaults, and a copy to print. */
class MemberDirectoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/member-directory', [
            'enabled' => DirectoryPolicy::enabled(),
            'defaults' => DirectoryPolicy::defaults(),
            'counts' => [
                'eligible' => DirectoryPolicy::eligible()->count(),
                'chosen' => DirectoryPolicy::eligible()->whereNotNull('directory_choices')->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(['enabled' => 'required|boolean', 'defaults' => 'required|array'] + DirectoryPolicy::rules('defaults.'));

        DirectoryPolicy::save((bool) $validated['enabled'], array_map('boolval', $validated['defaults']));

        return back()->with('success', __('Directory settings saved.'));
    }

    /** For members who ask the office, or have no login. */
    public function updateMember(Request $request, Member $member): RedirectResponse
    {
        DirectoryPolicy::choose($member, $request->validate(DirectoryPolicy::rules()));

        return back()->with('success', __('Directory choices saved.'));
    }

    /** What members see, all on one page to print or save as PDF. */
    public function print(MemberDirectory $directory, SettingsService $settings): View
    {
        return view('member-directory.print', [
            'organization' => $settings->organizationName(),
            'entries' => $directory->all(),
        ]);
    }
}
