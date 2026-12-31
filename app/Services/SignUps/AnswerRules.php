<?php

namespace App\Services\SignUps;

use App\Models\Form;
use Illuminate\Validation\Rule;

/** Validation rules for the answers to a form's questions. Shared by public forms and sign-up sheets. */
class AnswerRules
{
    /** @param  string  $prefix  where the answers sit in the request, such as "answers." */
    public static function for(Form $form, string $prefix = ''): array
    {
        $rules = [];

        foreach ($form->schema ?? [] as $field) {
            $options = is_array($field['options'] ?? null) ? [Rule::in($field['options'])] : [];

            $rules[$prefix.$field['id']] = [
                ($field['required'] ?? false) ? 'required' : 'nullable',
                ...match ($field['type']) {
                    'text' => ['string', 'max:255'],
                    'textarea' => ['string'],
                    'date' => ['date'],
                    'boolean' => ['boolean'],
                    'select' => $options,
                    'multiselect' => ['array', ...$options],
                    default => [],
                },
            ];
        }

        return $rules;
    }

    /** Readable names for error messages, in place of "answers.field_123". */
    public static function names(Form $form, string $prefix = ''): array
    {
        return collect($form->schema ?? [])->mapWithKeys(fn (array $field) => [$prefix.$field['id'] => $field['label']])->all();
    }
}
