<?php

namespace Database\Seeders;

use App\Services\MemberDirectory\DirectoryPolicy;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/** Turns the member directory on, with members who share a lot, a little, or nothing. The rest show only a name. */
class MemberDirectorySeeder extends Seeder
{
    use SeedsDemoData;

    /** What each of the first members shows; null leaves the office's defaults. */
    private const CHOICES = [
        [DirectoryPolicy::LISTED, DirectoryPolicy::HOUSEHOLD, 'phone1', 'email', 'address'],
        null,
        [DirectoryPolicy::LISTED, DirectoryPolicy::HOUSEHOLD, 'email'],
        [DirectoryPolicy::LISTED, 'phone1'],
        [], // asked to be left out
    ];

    public function run(): void
    {
        DirectoryPolicy::save(enabled: true, defaults: DirectoryPolicy::FIELDS);

        foreach ($this->demoMembers(count(self::CHOICES)) as $index => $member) {
            // A choice made since the last run stands.
            if (self::CHOICES[$index] !== null && $member->directory_choices === null) {
                DirectoryPolicy::choose($member, array_fill_keys(self::CHOICES[$index], true));
            }
        }
    }
}
