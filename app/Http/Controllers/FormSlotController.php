<?php

namespace App\Http\Controllers;

use App\Exceptions\SignUpException;
use App\Models\Form;
use App\Models\FormSlot;
use App\Models\Member;
use App\Services\SignUps\SlotClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The office filling and freeing the slots of a sign-up sheet. */
class FormSlotController extends Controller
{
    public function __construct(private readonly SlotClaims $claims) {}

    public function claim(Request $request, Form $form, FormSlot $slot): RedirectResponse
    {
        abort_unless($form->is_sign_up, 404);
        $validated = $request->validate(['member_id' => 'required|integer|exists:members,id']);

        try {
            $invoice = $this->claims->take($form, Member::findOrFail($validated['member_id']), [$slot->id], byOffice: true);
        } catch (SignUpException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $invoice
            ? __('Signed up, with invoice :number.', ['number' => $invoice->invoice_number])
            : __('Signed up.'));
    }

    public function release(Form $form, FormSlot $slot): RedirectResponse
    {
        if (! $slot->claim) {
            return back()->with('error', __('That slot is already open.'));
        }

        $invoice = $slot->claim->invoice;

        if (! $this->claims->release($slot->claim)) {
            return back()->with('success', __('The slot is open again. Its charge is still on invoice :number, so refund or adjust that if needed.', [
                'number' => $invoice->invoice_number,
            ]));
        }

        return back()->with('success', __('The slot is open again.'));
    }
}
