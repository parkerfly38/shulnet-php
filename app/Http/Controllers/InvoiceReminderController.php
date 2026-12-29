<?php

namespace App\Http\Controllers;

use App\Models\EmailSetting;
use App\Models\PdfTemplate;
use App\Services\InvoiceReminders\InvoiceKind;
use App\Services\InvoiceReminders\ReminderLetter;
use App\Services\InvoiceReminders\ReminderPolicy;
use App\Services\Sms\SmsSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The office's settings for automatic invoice reminders. */
class InvoiceReminderController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/invoice-reminders', [
            'settings' => [
                'enabled' => ReminderPolicy::enabled(),
                'days' => ReminderPolicy::days(),
                'kinds' => array_values(array_column(array_filter(InvoiceKind::cases(), ReminderPolicy::covers(...)), 'value')),
                'subject' => ReminderPolicy::subject(),
                'text' => ReminderPolicy::text(),
            ],
            'kinds' => array_map(fn (InvoiceKind $kind) => ['value' => $kind->value, 'label' => $kind->label()], InvoiceKind::cases()),
            'subjectFields' => array_column(ReminderLetter::availableFields(), 'name'),
            'templateId' => PdfTemplate::where('slug', ReminderLetter::SLUG)->value('id'),
            'textReady' => SmsSettings::ready(),
            'emailReady' => (bool) EmailSetting::get('from_address'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'days' => 'required|array|min:1|max:12',
            'days.*' => 'required|integer|between:-90,730|distinct',
            'kinds' => 'present|array',
            'kinds.*' => [Rule::enum(InvoiceKind::class)],
            'subject' => 'required|string|max:200',
            'text' => 'sometimes|boolean',
        ], [
            'days.required' => __('Add at least one reminder.'),
            'days.*.required' => __('Enter a number of days.'),
            'days.*.between' => __('Reminders can go out from 90 days before the due date to 730 days after.'),
            'days.*.distinct' => __('Two reminders are set for the same day.'),
        ]);

        ReminderPolicy::save($request->boolean('enabled'), array_map('intval', $validated['days']), $validated['kinds'], $validated['subject'], $request->boolean('text'));

        return back()->with('success', __('Invoice reminder settings saved.'));
    }
}
