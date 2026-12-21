<?php

namespace App\Services\Migration\Adapters;

use App\Services\Migration\Contracts\SourceAdapter;
use App\Services\Migration\Values;

/**
 * Any CSV or Excel export with a header row. The column mapping screen does the work; the aliases below
 * only pre-fill it with the header names synagogue systems commonly use.
 */
class GenericAdapter implements SourceAdapter
{
    private const ALIASES = [
        'people' => [
            'source_id' => ['person id', 'member id', 'individual id', 'contact id', 'id'],
            'account_id' => ['household id', 'family id', 'account number', 'account', 'household'],
            'relationship' => ['relation', 'role', 'family role', 'household role'],
            'member_type' => ['type', 'status', 'membership status'],
            'first_name' => ['first', 'given name', 'firstname'],
            'middle_name' => ['middle'],
            'last_name' => ['last', 'surname', 'family name', 'lastname'],
            'email' => ['email address', 'e-mail'],
            'phone1' => ['phone', 'home phone', 'primary phone', 'mobile', 'cell'],
            'phone2' => ['work phone', 'secondary phone', 'alternate phone'],
            'address_line_1' => ['address', 'address 1', 'street', 'address1'],
            'address_line_2' => ['address 2', 'address2', 'apt'],
            'zip' => ['zip code', 'postal code', 'postcode'],
            'dob' => ['date of birth', 'birth date', 'birthday', 'birthdate'],
            'hebrew_name' => ['hebrew'],
        ],
        'yahrzeits' => [
            'source_id' => ['yahrzeit id', 'deceased id', 'id'],
            'person_id' => ['mourner id', 'member id'],
            'account_id' => ['household id', 'account number'],
            'name' => ['deceased', 'deceased name', 'name of deceased'],
            'date_of_death' => ['date of death', 'death date', 'english date of death'],
            'hebrew_day_of_death' => ['hebrew day'],
            'hebrew_month_of_death' => ['hebrew month'],
            'hebrew_year_of_death' => ['hebrew year'],
        ],
        'charges' => [
            'source_id' => ['charge id', 'transaction id', 'id'],
            'person_id' => ['member id'],
            'account_id' => ['household id', 'account number', 'account'],
            'date' => ['charge date', 'transaction date', 'posted'],
            'due_date' => ['due', 'due on'],
            'charge_type' => ['type', 'category', 'fund', 'item', 'account code'],
            'description' => ['memo', 'note', 'details'],
        ],
        'pledges' => [
            'source_id' => ['pledge id', 'id'],
            'person_id' => ['member id'],
            'account_id' => ['household id', 'account number', 'account'],
            'campaign' => ['fund', 'appeal', 'campaign name'],
            'amount' => ['pledge amount', 'pledged'],
            'pledged_on' => ['date', 'pledge date'],
        ],
        'payments' => [
            'source_id' => ['payment id', 'transaction id', 'id'],
            'person_id' => ['member id'],
            'account_id' => ['household id', 'account number', 'account'],
            'date' => ['payment date', 'date received', 'received'],
            'method' => ['payment method', 'payment type', 'tender'],
            'reference' => ['check number', 'check no', 'reference number', 'confirmation'],
            'charge_id' => ['applied to', 'charge'],
            'pledge_id' => ['pledge'],
            'campaign' => ['fund', 'appeal'],
        ],
        'seats' => [
            'source_id' => ['seat assignment id', 'assignment id', 'id'],
            'person_id' => ['member id'],
            'account_id' => ['household id', 'account number', 'account'],
            'season' => ['year', 'holiday', 'event'],
            'seat' => ['seat number', 'seat label', 'location'],
            'occupant_name' => ['occupant', 'seat holder', 'name'],
        ],
        'honors' => [
            'source_id' => ['honor id', 'kibbud id', 'id'],
            'person_id' => ['member id'],
            'account_id' => ['household id', 'account number'],
            'honor' => ['kibbud', 'aliyah', 'honor type'],
            'portion' => ['parsha', 'parashah', 'torah portion'],
        ],
    ];

    public function key(): string
    {
        return 'generic';
    }

    public function label(): string
    {
        return 'Generic CSV / Excel export';
    }

    public function description(): string
    {
        return 'Any spreadsheet with a header row and one record per row. You choose which column holds each field.';
    }

    public function columnAliases(string $entity): array
    {
        return self::ALIASES[$entity] ?? [];
    }

    public function normalizeRow(string $entity, array $row): array
    {
        return array_map(fn ($value) => is_string($value) ? (Values::text($value) ?? null) : $value, $row);
    }
}
