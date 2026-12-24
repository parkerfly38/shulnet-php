<?php

namespace App\Services\MemberDirectory;

use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Who is in the member directory, who may open it, and what each person shows. */
class DirectoryPolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'member_directory';

    public const ENABLED = 'member_directory_enabled';

    /** Each default is a setting: this prefix and the field. */
    private const DEFAULT_PREFIX = 'member_directory_default_';

    /** Whether to be in the directory at all (as a name). The other fields only count when this is on. */
    public const LISTED = 'listed';

    public const HOUSEHOLD = 'household';

    /** What a member chooses, with the office's default until it is changed: a name and nothing else. */
    public const FIELDS = [
        self::LISTED => true,
        self::HOUSEHOLD => false,
        'phone1' => false,
        'phone2' => false,
        'email' => false,
        'address' => false,
    ];

    private const ADULT_AGE = 18;

    public static function enabled(): bool
    {
        return Setting::get(self::ENABLED, 'false') === 'true';
    }

    /** @return array<string, bool> what members who haven't chosen show */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::FIELDS as $field => $default) {
            $defaults[$field] = Setting::get(self::DEFAULT_PREFIX.$field, $default ? 'true' : 'false') === 'true';
        }

        return $defaults;
    }

    /** @param array<string, bool> $defaults */
    public static function save(bool $enabled, array $defaults): void
    {
        foreach (self::settings() as $key => $field) {
            Setting::set($key, ($field === null ? $enabled : $defaults[$field]) ? 'true' : 'false');
        }
    }

    /** @return array<string, string|null> each setting's key, and the field it is the default for */
    public static function settings(): array
    {
        $settings = [self::ENABLED => null];
        foreach (array_keys(self::FIELDS) as $field) {
            $settings[self::DEFAULT_PREFIX.$field] = $field;
        }

        return $settings;
    }

    /** @return array<string, bool> the member's choices, or the defaults; a field missing from the choices is hidden */
    public static function choicesFor(Member $member): array
    {
        return $member->directory_choices === null ? self::defaults() : self::complete($member->directory_choices);
    }

    /** @param array<string, bool> $choices every field, so that a later change of defaults alters nothing for this member */
    public static function choose(Member $member, array $choices): void
    {
        $member->forceFill(['directory_choices' => self::complete($choices)])->save();
    }

    /** @return array<string, string> validation rules for a full set of choices or defaults */
    public static function rules(string $prefix = ''): array
    {
        $rules = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $rules[$prefix.$field] = 'required|boolean';
        }

        return $rules;
    }

    /** Current members may open it. Former members, prospects, contacts and accounts with no member may not. */
    public static function canView(User $user): bool
    {
        return self::enabled() && $user->member !== null && self::isCurrentMember($user->member);
    }

    /** Whether the member can have an entry of their own, whatever they choose. Must agree with eligible(). */
    public static function isEligible(Member $member): bool
    {
        return self::isCurrentMember($member) && ! self::isMinor($member);
    }

    /** @return Builder<Member> */
    public static function eligible(): Builder
    {
        return Member::query()
            ->where('member_type', 'member')
            ->where('deceased', false)
            ->where(fn (Builder $query) => $query->whereNull('dob')
                ->orWhereDate('dob', '<=', now()->subYears(self::ADULT_AGE)->toDateString()));
    }

    /** Known to be under 18. Without a date of birth, nobody is. */
    public static function isMinor(Member $member): bool
    {
        return $member->dob !== null && $member->dob->toDateString() > now()->subYears(self::ADULT_AGE)->toDateString();
    }

    private static function isCurrentMember(Member $member): bool
    {
        return $member->member_type === 'member' && ! $member->deceased;
    }

    /** @return array<string, bool> every field, with hidden for any that is missing */
    private static function complete(array $choices): array
    {
        $complete = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $complete[$field] = (bool) ($choices[$field] ?? false);
        }

        return $complete;
    }
}
