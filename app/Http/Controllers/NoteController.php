<?php

namespace App\Http\Controllers;

use App\Enums\NoteDepartment;
use App\Enums\Permission;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Models\Form;
use App\Models\Member;
use App\Models\Note;
use App\Models\User;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

#[Group('Synagogue Management')]
class NoteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->get('search');
        $assigned = $request->get('assigned');
        $perPage = $request->get('per_page', 15);

        $visible = Note::query()->visibleTo($request->user());

        $query = (clone $visible)
            ->with(['member', 'user'])
            ->select([
                'id', 'item_scope', 'name',
                'deadline_date', 'completed_date',
                'seen_date', 'note_text', 'added_by',
                'label', 'visibility', 'department', 'priority',
                'member_care_alert',
                'member_id', 'user_id', 'created_by',
                'created_at', 'updated_at',
            ])->orderBy('created_at', 'desc');

        if ($search) {
            $query->where('name', 'like', "%$search%");
        }

        // Filter for notes assigned to current user
        if ($assigned && auth()->user()) {
            $query->where('user_id', auth()->user()->id);
        }

        $notes = $query->paginate($perPage);

        // Statistics cover only the notes this user may see
        $stats = [
            'total' => (clone $visible)->count(),
            'high_priority' => (clone $visible)->where('priority', 'High')->count(),
            'medium_priority' => (clone $visible)->where('priority', 'Medium')->count(),
            'low_priority' => (clone $visible)->where('priority', 'Low')->count(),
            'completed' => (clone $visible)->whereNotNull('completed_date')->count(),
            'pending' => (clone $visible)->whereNull('completed_date')->count(),
            'overdue' => (clone $visible)->whereNull('completed_date')
                ->whereNotNull('deadline_date')
                ->where('deadline_date', '<', now())
                ->count(),
        ];

        return Inertia::render('notes/index', [
            'notes' => $notes,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'assigned' => $assigned,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $members = Member::select('id', 'first_name', 'last_name', 'email')
            ->orderBy('first_name')
            ->get();

        $users = User::select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return Inertia::render('notes/create', [
            'members' => $members,
            'users' => $users,
            'departments' => NoteDepartment::options(),
            'defaultDepartment' => NoteDepartment::defaultFor(auth()->user())?->value ?? 'general',
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreNoteRequest $request)
    {
        $validated = $request->validate([
            'item_scope' => 'required|in:User,Member,Contact',
            'name' => 'required|string|max:255',
            'deadline_date' => 'nullable|date',
            'note_text' => 'nullable|string',
            'label' => 'nullable|string|max:255',
            'added_by' => 'nullable|string|max:255',
            'visibility' => 'required|in:Member,Admin,Broadcast',
            'department' => $this->departmentRule(),
            'priority' => 'required|in:Low,Medium,High',
            'member_care_alert' => 'nullable|string|in:hospitalized,mourning,immediate_follow_up,other_emergency',
            'member_id' => 'nullable|exists:members,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        Note::create($this->withDepartment($validated, creating: true));

        return redirect('/admin/notes')
            ->with('success', 'Note created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Note $note)
    {
        Gate::authorize('view', $note);

        $note->load(['member', 'user', 'creator:id,name']);

        // Mark as seen if assigned to current user and not already seen
        if ($note->user_id === auth()->id() && ! $note->seen_date) {
            $note->update(['seen_date' => now()]);
        }

        $canManageForms = auth()->user()->hasPermission(Permission::Forms);

        return Inertia::render('notes/show', [
            'note' => $note,
            // Meal trains and other sign-up sheets for a care alert; null hides them from staff without the Forms area.
            'signUpSheets' => $note->member_care_alert && $canManageForms
                ? Form::signUpSheets()->select(['id', 'name', 'is_active'])->where('note_id', $note->id)->withCount(['slots', 'claims'])->latest()->get()
                : null,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Note $note)
    {
        Gate::authorize('update', $note);

        $note->load(['member', 'user']);

        $members = Member::select('id', 'first_name', 'last_name', 'email')
            ->orderBy('first_name')
            ->get();

        $users = User::select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return Inertia::render('notes/edit', [
            'note' => $note,
            'members' => $members,
            'users' => $users,
            'departments' => NoteDepartment::options(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateNoteRequest $request, Note $note)
    {
        $validated = $request->validate([
            'item_scope' => 'required|in:User,Member,Contact',
            'name' => 'required|string|max:255',
            'deadline_date' => 'nullable|date',
            'completed_date' => 'nullable|date',
            'note_text' => 'nullable|string',
            'label' => 'nullable|string|max:255',
            'added_by' => 'nullable|string|max:255',
            'visibility' => 'required|in:Member,Admin,Broadcast',
            'department' => $this->departmentRule(),
            'priority' => 'required|in:Low,Medium,High',
            'member_care_alert' => 'nullable|string|in:hospitalized,mourning,immediate_follow_up,other_emergency',
            'member_id' => 'nullable|exists:members,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        // Convert ISO datetime strings to MySQL format
        if (isset($validated['completed_date'])) {
            $validated['completed_date'] = Carbon::parse($validated['completed_date'])->format('Y-m-d H:i:s');
        }
        if (isset($validated['deadline_date'])) {
            $validated['deadline_date'] = Carbon::parse($validated['deadline_date'])->format('Y-m-d H:i:s');
        }

        $note->update($this->withDepartment($validated));

        return redirect('/admin/notes')
            ->with('success', 'Note updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Note $note)
    {
        Gate::authorize('delete', $note);

        $note->delete();

        return redirect('/admin/notes')
            ->with('success', 'Note deleted successfully.');
    }

    /**
     * Mark all user's assigned notes as seen.
     */
    public function markAllSeen()
    {
        if (auth()->user()) {
            Note::where('user_id', auth()->user()->id)
                ->whereNull('seen_date')
                ->update(['seen_date' => now()]);
        }

        return redirect()->back()
            ->with('success', 'All notifications marked as seen.');
    }

    /**
     * Download note as ICS calendar file.
     */
    public function downloadICS(Note $note)
    {
        Gate::authorize('view', $note);

        if (! $note->deadline_date) {
            return redirect()->back()
                ->with('error', 'Note has no deadline to export.');
        }

        $deadline = Carbon::parse($note->deadline_date);

        // Generate ICS content
        $ics = "BEGIN:VCALENDAR\r\n";
        $ics .= "VERSION:2.0\r\n";
        $ics .= "PRODID:-//ShulNet//Notes//EN\r\n";
        $ics .= "CALSCALE:GREGORIAN\r\n";
        $ics .= "METHOD:PUBLISH\r\n";
        $ics .= "BEGIN:VEVENT\r\n";
        $ics .= 'UID:'.md5($note->id.$note->created_at)."@shulnet\r\n";
        $ics .= 'DTSTAMP:'.now()->format('Ymd\THis\Z')."\r\n";
        $ics .= 'DTSTART:'.$deadline->format('Ymd\THis\Z')."\r\n";
        $ics .= 'DTEND:'.$deadline->addHour()->format('Ymd\THis\Z')."\r\n";
        $ics .= 'SUMMARY:'.$this->escapeICSString($note->name)."\r\n";

        if ($note->note_text) {
            $ics .= 'DESCRIPTION:'.$this->escapeICSString($note->note_text)."\r\n";
        }

        $ics .= 'PRIORITY:'.($note->priority === 'High' ? '1' : ($note->priority === 'Medium' ? '5' : '9'))."\r\n";
        $ics .= "STATUS:CONFIRMED\r\n";
        $ics .= "END:VEVENT\r\n";
        $ics .= "END:VCALENDAR\r\n";

        $filename = Str::slug($note->name).'.ics';

        return response($ics, 200)
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    /**
     * A department value, or "general" (or null) for a general synagogue note.
     */
    private function departmentRule(): array
    {
        return ['nullable', Rule::in([...NoteDepartment::values(), 'general'])];
    }

    /**
     * Normalise the submitted department. A new note with no department given
     * defaults to its author's department (see NoteDepartment::defaultFor).
     */
    private function withDepartment(array $validated, bool $creating = false): array
    {
        if (array_key_exists('department', $validated)) {
            $validated['department'] = $validated['department'] === 'general' ? null : $validated['department'];
        } elseif ($creating) {
            $validated['department'] = NoteDepartment::defaultFor(auth()->user())?->value;
        }

        return $validated;
    }

    /**
     * Escape special characters for ICS format.
     */
    private function escapeICSString(string $text): string
    {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(',', '\\,', $text);
        $text = str_replace(';', '\\;', $text);
        $text = str_replace("\n", '\\n', $text);

        return $text;
    }

    /**
     *  Get a paginated list of notes
     *
     * @group Notes
     *
     * @authenticated
     */
    public function apiIndex(Request $request)
    {
        $search = $request->get('search');
        $assigned = $request->get('assigned');
        $priority = $request->get('priority');
        $visibility = $request->get('visibility');
        $department = $request->get('department');
        $perPage = $request->get('per_page', 15);

        $query = Note::query()
            ->visibleTo($request->user())
            ->with(['member', 'user'])
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('note_text', 'like', "%{$search}%");
            });
        }

        if ($assigned && auth()->user()) {
            $query->where('user_id', auth()->user()->id);
        }

        if ($priority) {
            $query->where('priority', $priority);
        }

        if ($visibility) {
            $query->where('visibility', $visibility);
        }

        if ($department === 'general') {
            $query->whereNull('department');
        } elseif ($department) {
            $query->where('department', $department);
        }

        $notes = $query->paginate($perPage);

        return response()->json($notes);
    }

    /**
     *  Get a single note
     *
     * @group Notes
     *
     * @authenticated
     */
    public function apiShow(Note $note)
    {
        Gate::authorize('view', $note);

        $note->load(['member', 'user']);

        return response()->json([
            'data' => $note,
        ]);
    }

    /**
     *  Create a new note
     *
     * @group Notes
     *
     * @authenticated
     */
    public function apiStore(Request $request)
    {
        Gate::authorize('create', Note::class);

        $validated = $request->validate([
            'item_scope' => 'required|in:User,Member,Contact',
            'name' => 'required|string|max:255',
            'deadline_date' => 'nullable|date',
            'note_text' => 'nullable|string',
            'label' => 'nullable|string|max:255',
            'added_by' => 'nullable|string|max:255',
            'visibility' => 'required|in:Member,Admin,Broadcast',
            'department' => $this->departmentRule(),
            'priority' => 'required|in:Low,Medium,High',
            'member_id' => 'nullable|exists:members,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $note = Note::create($this->withDepartment($validated, creating: true));
        $note->load(['member', 'user']);

        return response()->json([
            'data' => $note,
            'message' => 'Note created successfully.',
        ], 201);
    }

    /**
     *  Update an existing note
     *
     * @group Notes
     *
     * @authenticated
     */
    public function apiUpdate(Request $request, Note $note)
    {
        Gate::authorize('update', $note);

        $validated = $request->validate([
            'item_scope' => 'sometimes|required|in:User,Member,Contact',
            'name' => 'sometimes|required|string|max:255',
            'deadline_date' => 'nullable|date',
            'completed_date' => 'nullable|date',
            'note_text' => 'nullable|string',
            'label' => 'nullable|string|max:255',
            'added_by' => 'nullable|string|max:255',
            'visibility' => 'sometimes|required|in:Member,Admin,Broadcast',
            'department' => $this->departmentRule(),
            'priority' => 'sometimes|required|in:Low,Medium,High',
            'member_id' => 'nullable|exists:members,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        // Convert ISO datetime strings to MySQL format
        if (isset($validated['completed_date'])) {
            $validated['completed_date'] = Carbon::parse($validated['completed_date'])->format('Y-m-d H:i:s');
        }
        if (isset($validated['deadline_date'])) {
            $validated['deadline_date'] = Carbon::parse($validated['deadline_date'])->format('Y-m-d H:i:s');
        }

        $note->update($this->withDepartment($validated));
        $note->load(['member', 'user']);

        return response()->json([
            'data' => $note,
            'message' => 'Note updated successfully.',
        ]);
    }

    /**
     *  Delete a note
     *
     * @group Notes
     *
     * @authenticated
     */
    public function apiDestroy(Note $note)
    {
        Gate::authorize('delete', $note);

        $note->delete();

        return response()->json([
            'message' => 'Note deleted successfully.',
        ]);
    }
}
