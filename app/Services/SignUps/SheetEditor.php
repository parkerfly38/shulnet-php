<?php

namespace App\Services\SignUps;

use App\Models\Form;
use App\Models\FormSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves a sign-up sheet with its slots. A slot someone has taken can't be changed or removed until it is freed. */
class SheetEditor
{
    public const MAX_SLOTS = 300;

    /** Rules for the parts of a sheet that other forms don't have. */
    public static function rules(): array
    {
        return [
            'gl_account_id' => 'nullable|integer|exists:chart_of_accounts,id',
            'reminder_days' => 'nullable|integer|min:0|max:60',
            'note_id' => 'nullable|integer',
            'slots' => 'required|array|min:1|max:'.self::MAX_SLOTS,
            'slots.*.id' => 'nullable|integer',
            'slots.*.label' => 'required|string|max:255',
            'slots.*.date' => 'required|date_format:Y-m-d',
            'slots.*.start_time' => 'nullable|date_format:H:i',
            'slots.*.price' => 'nullable|numeric|min:0|max:999999|decimal:0,2',
        ];
    }

    /** Names for error messages, in place of "slots.0.label". */
    public static function names(): array
    {
        return [
            'slots.*.label' => __('slot name'),
            'slots.*.date' => __('slot date'),
            'slots.*.start_time' => __('slot time'),
            'slots.*.price' => __('slot price'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated form fields, with "slots"
     *
     * @throws ValidationException
     */
    public function save(Form $form, array $data): Form
    {
        $rows = collect($data['slots'])->map(fn (array $row) => [
            'id' => $row['id'] ?? null,
            'label' => $row['label'],
            'date' => $row['date'],
            'start_time' => $row['start_time'] ?? null,
            'price' => number_format((float) ($row['price'] ?? 0), 2, '.', ''),
        ]);

        if ($rows->contains(fn (array $row) => (float) $row['price'] > 0) && empty($data['gl_account_id'])) {
            throw ValidationException::withMessages(['gl_account_id' => __('Choose the GL account that paid slots are posted to.')]);
        }

        unset($data['slots']);

        return DB::transaction(function () use ($form, $data, $rows) {
            $form->fill($data)->save();

            $existing = $form->slots()->lockForUpdate()->get()->load('claim')->keyBy('id');
            $kept = [];

            foreach ($rows as $row) {
                $values = array_diff_key($row, ['id' => null]);

                if ($row['id'] === null) {
                    $form->slots()->create($values);

                    continue;
                }

                /** @var FormSlot|null $slot */
                $slot = $existing->get($row['id']);

                if (! $slot) {
                    throw ValidationException::withMessages(['slots' => __('The slots were changed by someone else. Reload the page and try again.')]);
                }

                $kept[] = $slot->id;
                $slot->fill($values);

                if ($slot->isDirty()) {
                    $this->refuseIfTaken($slot);
                    $slot->save();
                }
            }

            foreach ($existing->except($kept) as $slot) {
                $this->refuseIfTaken($slot);
                $slot->delete();
            }

            return $form;
        });
    }

    private function refuseIfTaken(FormSlot $slot): void
    {
        if ($slot->claim) {
            throw ValidationException::withMessages(['slots' => __('":slot" is taken. Free it on the sheet\'s page before changing or removing it.', [
                'slot' => $slot->getOriginal('label'),
            ])]);
        }
    }
}
