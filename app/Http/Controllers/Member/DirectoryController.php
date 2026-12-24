<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use App\Services\MemberDirectory\MemberDirectory;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/** The directory members see, and each member's choices about their own entry. */
#[Group(name: 'Member Directory API')]
class DirectoryController extends Controller
{
    public function __construct(private readonly MemberDirectory $directory) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (! DirectoryPolicy::canView($request->user())) {
            return redirect()->route('dashboard')->with('error', __('The member directory is not available to you.'));
        }

        return Inertia::render('member/directory', [
            'entries' => $this->search($request),
            'search' => $request->string('search')->toString(),
            'canChoose' => DirectoryPolicy::isEligible($request->user()->member),
        ]);
    }

    public function updateChoices(Request $request): RedirectResponse
    {
        DirectoryPolicy::choose($this->chooser($request), $request->validate(DirectoryPolicy::rules()));

        return back()->with('success', __('Directory choices saved.'));
    }

    /** API: One page of the member directory, searched by name. Details a member hides are null or empty. */
    public function apiIndex(Request $request): JsonResponse
    {
        abort_unless(DirectoryPolicy::canView($request->user()), 403, __('The member directory is not available to you.'));

        return response()->json($this->search($request));
    }

    /** API: What the member shows in the directory */
    public function apiChoices(Request $request): JsonResponse
    {
        return $this->choicesResponse($this->chooser($request));
    }

    /** API: Change what the member shows in the directory */
    public function apiUpdateChoices(Request $request): JsonResponse
    {
        $member = $this->chooser($request);
        DirectoryPolicy::choose($member, $request->validate(DirectoryPolicy::rules()));

        return $this->choicesResponse($member);
    }

    private function search(Request $request): LengthAwarePaginator
    {
        $validated = $request->validate(['search' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1']);

        return $this->directory->search($validated['search'] ?? '')->withQueryString();
    }

    private function chooser(Request $request): Member
    {
        $user = $request->user();
        abort_unless(DirectoryPolicy::canView($user) && DirectoryPolicy::isEligible($user->member), 403, __('The member directory is not available to you.'));

        return $user->member;
    }

    private function choicesResponse(Member $member): JsonResponse
    {
        return response()->json([
            'choices' => DirectoryPolicy::choicesFor($member),
            'chosen' => $member->directory_choices !== null,
        ]);
    }
}
