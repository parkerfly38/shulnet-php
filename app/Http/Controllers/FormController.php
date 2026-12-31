<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\ChartOfAccount;
use App\Models\Form;
use App\Models\FormSlot;
use App\Models\FormSubmission;
use App\Services\SignUps\AnswerRules;
use App\Services\SignUps\CareAlerts;
use App\Services\SignUps\SheetEditor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Dedoc\Scramble\Attributes\Group;

#[Group(name: 'Synagogue Management')]
class FormController extends Controller
{
    public function __construct(private readonly SheetEditor $sheets, private readonly CareAlerts $careAlerts) {}

    /**
     * Display a listing of forms
     */
    public function index()
    {
        $forms = Form::withCount(['submissions', 'slots', 'claims'])
            ->latest()
            ->get();

        return Inertia::render('forms/index', [
            'forms' => $forms,
        ]);
    }

    /**
     * Show the form for creating a new form
     */
    public function create(Request $request)
    {
        return Inertia::render('forms/create', [
            // From "Start a meal train" on a care alert, or a link straight to a new sheet.
            'isSignUp' => $request->boolean('sign_up') || $request->filled('care_alert'),
            'careAlertId' => $request->integer('care_alert') ?: null,
            ...$this->sheetOptions($request),
        ]);
    }

    /**
     * Store a newly created form
     */
    public function store(Request $request)
    {
        $isSignUp = $request->boolean('is_sign_up');
        $validated = $this->validateForm($request, $isSignUp);

        if ($isSignUp) {
            $this->careAlerts->check($request->user(), $validated['note_id'] ?? null);
            $form = $this->sheets->save(new Form(['is_sign_up' => true]), $validated);

            return redirect()
                ->route('admin.forms.show', $form)
                ->with('success', __('Sign-up sheet created.'));
        }

        $form = Form::create($validated);

        return redirect()
            ->route('admin.forms.show', $form)
            ->with('success', 'Form created successfully.');
    }

    /**
     * Display the specified form
     */
    public function show(Request $request, Form $form)
    {
        $form->loadCount('submissions');

        if ($form->is_sign_up) {
            return $this->showSheet($request, $form);
        }

        return Inertia::render('forms/show', [
            'form' => $form,
        ]);
    }

    /**
     * Show the form for editing the specified form
     */
    public function edit(Request $request, Form $form)
    {
        return Inertia::render('forms/edit', [
            'form' => $form,
            'slots' => $form->is_sign_up
                ? $form->slots()->select(['id', 'label', 'date', 'start_time', 'price'])->withExists('claim as is_taken')->get()
                : [],
            ...$this->sheetOptions($request, $form),
        ]);
    }

    /**
     * Update the specified form
     */
    public function update(Request $request, Form $form)
    {
        // A form stays the kind it was made as.
        $validated = $this->validateForm($request, $form->is_sign_up);

        if ($form->is_sign_up) {
            $this->careAlerts->check($request->user(), $validated['note_id'] ?? null, $form);
            $this->sheets->save($form, $validated);

            return redirect()
                ->route('admin.forms.show', $form)
                ->with('success', __('Sign-up sheet saved.'));
        }

        $form->update($validated);

        return redirect()
            ->route('admin.forms.show', $form)
            ->with('success', 'Form updated successfully.');
    }

    /**
     * Remove the specified form
     */
    public function destroy(Form $form)
    {
        // Members are counting on these, and some may have been invoiced.
        if ($form->claims()->exists()) {
            return back()->with('error', __('Members have signed up on this sheet. Free their slots first, or make the sheet inactive.'));
        }

        $form->delete();

        return redirect()
            ->route('admin.forms.index')
            ->with('success', 'Form deleted successfully.');
    }

    /**
     * Preview a form (public)
     */
    public function preview(Form $form)
    {
        return Inertia::render('forms/preview', [
            'form' => $form,
        ]);
    }

    /**
     * Submit a form (public)
     */
    public function submit(Request $request, Form $form)
    {
        // Slots are taken by members, in the member portal.
        abort_if($form->is_sign_up, 404);

        if (! $form->is_active) {
            return back()->with('error', 'This form is not accepting submissions.');
        }

        $validated = $request->validate(AnswerRules::for($form));

        FormSubmission::create([
            'form_id' => $form->id,
            'data' => $validated,
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Form submitted successfully!');
    }

    /**
     * View submissions for a form
     */
    public function submissions(Form $form)
    {
        $submissions = $form->submissions()
            ->with('member:id,first_name,last_name')
            ->latest()
            ->paginate(50);

        return Inertia::render('forms/submissions', [
            'form' => $form,
            'submissions' => $submissions,
        ]);
    }

    private function validateForm(Request $request, bool $isSignUp): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            // A sign-up sheet knows who is signing up, so it may ask nothing else.
            'schema' => $isSignUp ? 'present|array' : 'required|array',
            'schema.*.id' => 'required|string',
            'schema.*.type' => 'required|in:text,textarea,boolean,select,multiselect,date',
            'schema.*.label' => 'required|string',
            'schema.*.description' => 'nullable|string',
            'schema.*.required' => 'boolean',
            'schema.*.options' => 'nullable|array',
            'is_active' => 'boolean',
            ...($isSignUp ? SheetEditor::rules() : []),
        ], [], SheetEditor::names());
    }

    /** What the sign-up part of the create and edit pages chooses from. */
    private function sheetOptions(Request $request, ?Form $form = null): array
    {
        return [
            'glAccounts' => ChartOfAccount::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $form?->gl_account_id))
                ->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
            'careAlerts' => $this->careAlerts->options($request->user(), $form),
        ];
    }

    /** A sign-up sheet's page for the office: every slot and who took it. */
    private function showSheet(Request $request, Form $form)
    {
        $slots = $form->slots()
            ->with(['claim.member:id,first_name,last_name,email', 'claim.invoice:id,invoice_number,status'])
            ->get();

        return Inertia::render('forms/sign-up-sheet', [
            'form' => [
                ...$form->only(['id', 'name', 'description', 'is_active', 'reminder_days']),
                'has_questions' => ($form->schema ?? []) !== [],
                'gl_account' => $form->glAccount?->formatted_name,
            ],
            'slots' => $slots->map(fn (FormSlot $slot) => [
                ...$slot->only(['id', 'label', 'start_time', 'price']),
                'date' => $slot->date->toDateString(),
                'claim' => $slot->claim ? [
                    ...$slot->claim->only(['id', 'price']),
                    'member' => $slot->claim->member->only(['id', 'first_name', 'last_name', 'email']),
                    'invoice' => $slot->claim->invoice?->only(['id', 'invoice_number', 'status']),
                    'reminded_at' => $slot->claim->reminded_at,
                ] : null,
            ]),
            'careAlert' => $this->careAlerts->linked($request->user(), $form),
            'canSeeInvoices' => $request->user()->hasPermission(Permission::Finance),
        ]);
    }
}
