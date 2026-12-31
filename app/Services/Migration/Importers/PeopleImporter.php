<?php

namespace App\Services\Migration\Importers;

use App\Models\Member;
use App\Models\MemberRelationship;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * People and their households. The first person of each account (household) becomes the account holder:
 * charges, payments and pledges given by account ID land on them, and everyone else in the account is linked
 * to them as family. List each household's head first.
 */
class PeopleImporter implements EntityImporter
{
    private const TEXT_FIELDS = [
        'title', 'first_name', 'middle_name', 'last_name', 'email', 'phone1', 'phone2', 'address_line_1',
        'address_line_2', 'city', 'state', 'zip', 'country', 'gender', 'hebrew_name', 'father_hebrew_name',
        'mother_hebrew_name',
    ];

    private const DATE_FIELDS = ['dob', 'anniversary_date'];

    public function key(): string
    {
        return 'people';
    }

    public function label(): string
    {
        return 'People and households';
    }

    public function description(): string
    {
        return 'Import first. Every other record type refers to people by person ID or account ID.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Person ID', 'required' => true, 'help' => "The other system's unique ID for this person."],
            'account_id' => ['label' => 'Account / household ID', 'help' => 'People with the same account ID are linked as a family.'],
            'relationship' => ['label' => 'Relationship to account holder'],
            'member_type' => ['label' => 'Member type'],
            'title' => ['label' => 'Title'],
            'first_name' => ['label' => 'First name', 'required' => true],
            'middle_name' => ['label' => 'Middle name'],
            'last_name' => ['label' => 'Last name', 'required' => true],
            'email' => ['label' => 'Email', 'help' => 'An existing ShulNET member with this email is updated instead of duplicated.'],
            'phone1' => ['label' => 'Phone'],
            'phone2' => ['label' => 'Second phone'],
            'address_line_1' => ['label' => 'Address line 1'],
            'address_line_2' => ['label' => 'Address line 2'],
            'city' => ['label' => 'City'],
            'state' => ['label' => 'State'],
            'zip' => ['label' => 'ZIP'],
            'country' => ['label' => 'Country'],
            'dob' => ['label' => 'Date of birth'],
            'anniversary_date' => ['label' => 'Anniversary'],
            'gender' => ['label' => 'Gender'],
            'hebrew_name' => ['label' => 'Hebrew name'],
            'father_hebrew_name' => ['label' => "Father's Hebrew name"],
            'mother_hebrew_name' => ['label' => "Mother's Hebrew name"],
            'deceased' => ['label' => 'Deceased (yes/no)'],
        ];
    }

    public function valueMaps(): array
    {
        $relationships = [['value' => 'head', 'label' => 'Account holder (head of household)']];
        foreach (MemberRelationship::RELATIONSHIP_TYPES as $value => $label) {
            $relationships[] = ['value' => $value, 'label' => $label];
        }

        return [
            'member_type' => [
                'label' => 'Member type',
                'options' => [
                    ['value' => 'member', 'label' => 'Member'],
                    ['value' => 'contact', 'label' => 'Contact'],
                    ['value' => 'prospect', 'label' => 'Prospect'],
                    ['value' => 'former', 'label' => 'Former member'],
                ],
            ],
            'relationship' => ['label' => 'Relationship', 'options' => $relationships],
        ];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);
        $attributes = $this->attributes($row, $context);

        $member = $context->find('people', $sourceId);
        if (! $member && ! empty($attributes['email'])) {
            $member = Member::where('email', $attributes['email'])->first();
        }

        $outcome = $member ? self::UPDATED : self::CREATED;

        if ($member) {
            // Fill what the source has; never blank out data already in ShulNET.
            $member->fill(array_filter($attributes, fn ($v) => $v !== null && $v !== ''))->save();
        } else {
            if (empty($attributes['first_name']) || empty($attributes['last_name'])) {
                throw new RowException('First and last name are required.');
            }
            $attributes['member_type'] ??= 'member';
            $member = Member::create($attributes);
        }

        $context->remember('people', $sourceId, $member);
        $this->linkHousehold($member, $row, $context);

        return $outcome;
    }

    /** @return array<string, mixed> */
    private function attributes(array $row, ImportContext $context): array
    {
        $attributes = [];

        foreach (self::TEXT_FIELDS as $field) {
            $attributes[$field] = Values::text($row[$field] ?? null);
        }

        foreach (self::DATE_FIELDS as $field) {
            $attributes[$field] = Values::date($row[$field] ?? null);
        }

        if (array_key_exists('member_type', $row)) {
            $attributes['member_type'] = $context->mapValue('member_type', $row['member_type']);
        }

        if (Values::text($row['deceased'] ?? null) !== null) {
            $attributes['deceased'] = Values::bool($row['deceased']);
        }

        if ($attributes['email'] !== null && ! filter_var($attributes['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RowException("\"{$attributes['email']}\" is not an email address.");
        }

        return $attributes;
    }

    private function linkHousehold(Member $member, array $row, ImportContext $context): void
    {
        $accountId = Values::text($row['account_id'] ?? null);

        if ($accountId === null) {
            return;
        }

        $holder = $context->find('accounts', $accountId);

        if (! $holder) {
            $context->remember('accounts', $accountId, $member);

            return;
        }

        if ($holder->is($member)) {
            return;
        }

        $type = $context->mapValue('relationship', $row['relationship'] ?? null);
        $type = ($type === null || $type === 'head') ? 'other' : $type;

        MemberRelationship::firstOrCreate([
            'member_id' => $holder->id,
            'related_member_id' => $member->id,
        ], ['relationship_type' => $type]);
    }
}
