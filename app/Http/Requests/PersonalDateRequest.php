<?php

namespace App\Http\Requests;

use App\Models\PersonalEvent;
use App\Services\PersonalDates\PersonalDateRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PersonalDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->member !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // An existing date can't change between a yahrzeit, which the office reviews, and a private one.
        $types = match (true) {
            $this->routeIs('member.my-dates.yahrzeits.*') => ['yahrzeit'],
            $this->routeIs('member.my-dates.events.*') => PersonalEvent::TYPES,
            default => [...PersonalEvent::TYPES, 'yahrzeit'],
        };
        $yahrzeit = $this->input('type') === 'yahrzeit';
        $calendar = $this->input('calendar');

        return [
            'type' => ['required', Rule::in($types)],
            'name' => 'required|string|max:255',
            'relationship' => [Rule::requiredIf($yahrzeit), 'nullable', 'string', 'max:100'],
            'hebrew_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            ...PersonalDateRules::rules(is_string($calendar) ? $calendar : null, $yahrzeit),
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['calendar', 'day', 'month', 'year'])) {
                return;
            }

            $year = $this->input('year');
            if ($problem = PersonalDateRules::problem($this->input('calendar'), (int) $this->input('day'), (string) $this->input('month'), $year ? (int) $year : null)) {
                $validator->errors()->add(...$problem);
            }
        }];
    }
}
