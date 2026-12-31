<?php

namespace App\Services\SignUps;

use App\Exceptions\SignUpException;
use App\Models\Form;
use App\Models\FormSlot;
use App\Models\FormSlotClaim;
use App\Models\FormSubmission;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Member;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Takes and frees the slots of a sign-up sheet, and keeps the invoice for paid slots in step. */
class SlotClaims
{
    /** Today where the synagogue is. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(ICalendar::timezone())->toDateString());
    }

    /**
     * Take slots for a member, all or none, with one invoice for those that have a price.
     *
     * @param  list<int>  $slotIds
     * @param  array<string, mixed>  $answers  already validated, see AnswerRules
     * @param  bool  $byOffice  the office can also fill past slots and closed sheets
     * @return Invoice|null the invoice, if any slot has a price
     *
     * @throws SignUpException
     */
    public function take(Form $form, Member $member, array $slotIds, array $answers = [], bool $byOffice = false, ?string $ip = null): ?Invoice
    {
        $slotIds = array_values(array_unique(array_map('intval', $slotIds)));

        if (! $byOffice && ! $form->is_active) {
            throw new SignUpException(__('This sign-up sheet is closed.'));
        }

        try {
            return DB::transaction(function () use ($form, $member, $slotIds, $answers, $byOffice, $ip) {
                $slots = $form->slots()->whereKey($slotIds)->lockForUpdate()->get();

                if ($slots->isEmpty() || $slots->count() !== count($slotIds)) {
                    throw new SignUpException(__('One of those slots is no longer on the sheet. Please choose again.'));
                }

                if (! $byOffice && $slots->contains(fn (FormSlot $slot) => $slot->date->toDateString() < self::today()->toDateString())) {
                    throw new SignUpException(__('One of those slots has already passed.'));
                }

                if (FormSlotClaim::whereIn('form_slot_id', $slotIds)->exists()) {
                    throw self::taken();
                }

                $submission = FormSubmission::create([
                    'form_id' => $form->id,
                    'member_id' => $member->id,
                    'data' => $answers,
                    'ip_address' => $ip,
                ]);

                // Before the invoice, so a slot someone else just took stops everything here.
                $claims = $slots->map(fn (FormSlot $slot) => FormSlotClaim::create([
                    'form_slot_id' => $slot->id,
                    'member_id' => $member->id,
                    'form_submission_id' => $submission->id,
                    'price' => $slot->price,
                ])->setRelation('slot', $slot));

                return $this->invoice($form, $member, $claims->filter(fn (FormSlotClaim $claim) => (float) $claim->price > 0)->values());
            });
        } catch (UniqueConstraintViolationException $e) {
            // Someone else took it between our check and our write.
            throw str_contains($e->getMessage(), 'form_slot_claims') ? self::taken() : $e;
        }
    }

    /**
     * Whether a member can cancel this themselves: not once the day has passed or money has been paid or is on its way.
     */
    public function memberCanCancel(FormSlotClaim $claim): bool
    {
        return $claim->slot->date->toDateString() >= self::today()->toDateString() && $this->chargeIsRemovable($claim);
    }

    /**
     * Free a slot, taking its charge off the invoice. A charge that has been paid, or whose line was changed by hand,
     * is left alone for the office to refund or adjust.
     *
     * @return bool false if a charge was left on the invoice
     */
    public function release(FormSlotClaim $claim): bool
    {
        return DB::transaction(function () use ($claim) {
            // Locked, so a payment arriving now is either seen here or finds the charge gone.
            $claim->setRelation('invoice', $claim->invoice()->lockForUpdate()->first());

            $removable = $this->chargeIsRemovable($claim);
            $invoice = $claim->invoice;
            $submission = $claim->submission;

            if ($removable && $invoice && $invoice->status !== 'cancelled') {
                $claim->invoiceItem->delete();
                $invoice->load('items');

                if ($invoice->items->isEmpty()) {
                    $invoice->update(['status' => 'cancelled', 'subtotal' => 0, 'total' => 0]);
                } else {
                    $invoice->calculateTotals();
                    $invoice->save();
                }
            }

            $claim->delete();

            // The answers go with the last slot they were given for.
            if ($submission && ! FormSlotClaim::where('form_submission_id', $submission->id)->exists()) {
                $submission->delete();
            }

            return $removable;
        });
    }

    private function chargeIsRemovable(FormSlotClaim $claim): bool
    {
        $invoice = $claim->invoice;

        if (! $invoice || $invoice->status === 'cancelled') {
            return true;
        }

        return $claim->invoiceItem !== null && (float) $invoice->amount_paid <= 0 && $invoice->pendingAmount() <= 0;
    }

    /** @param  Collection<int, FormSlotClaim>  $claims  those with a price, soonest first */
    private function invoice(Form $form, Member $member, Collection $claims): ?Invoice
    {
        if ($claims->isEmpty()) {
            return null;
        }

        $today = self::today();
        $firstDate = $claims->first()->slot->date;
        $total = round($claims->sum(fn (FormSlotClaim $claim) => (float) $claim->price), 2);

        $invoice = new Invoice([
            'member_id' => $member->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => $today,
            'due_date' => $firstDate->toDateString() > $today->toDateString() ? $firstDate : $today->addDays(30),
            'status' => 'open',
            'subtotal' => $total,
            'tax_amount' => 0,
            'total' => $total,
            'amount_paid' => 0,
            'notes' => $form->name,
        ]);
        $invoice->invoiceable()->associate($form);
        $invoice->save();

        foreach ($claims as $index => $claim) {
            $item = InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => "{$form->name} - {$claim->slot->label}, {$claim->slot->date->format('F j, Y')}",
                'gl_account_id' => $form->gl_account_id,
                'quantity' => 1,
                'unit_price' => $claim->price,
                'total' => $claim->price,
                'sort_order' => $index,
            ]);

            $claim->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]);
        }

        return $invoice;
    }

    private static function taken(): SignUpException
    {
        return new SignUpException(__('One of those slots was just taken. Please choose again.'));
    }
}
