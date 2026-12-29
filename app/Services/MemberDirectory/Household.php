<?php

namespace App\Services\MemberDirectory;

use App\Models\Member;
use App\Models\MemberRelationship;
use Illuminate\Support\Collection;

/** The spouse and children named in an entry, when they may be named. */
class Household
{
    private const CHILD = ['child', 'son', 'daughter'];

    /**
     * @param  Collection<int, Member>  $members
     * @return array<int, list<string>> names by member ID, spouse first
     */
    public function names(Collection $members): array
    {
        $ids = $members->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        // A relationship says what the related member is to the member, and the office may enter it from either side.
        $relationships = MemberRelationship::with(['member', 'relatedMember'])
            ->where(fn ($query) => $query->whereIn('member_id', $ids)->whereIn('relationship_type', ['spouse', ...self::CHILD]))
            ->orWhere(fn ($query) => $query->whereIn('related_member_id', $ids)->whereIn('relationship_type', ['spouse', 'parent']))
            ->orderBy('id')
            ->get();

        $spouses = $children = [];
        foreach ($relationships as $relationship) {
            $type = $relationship->relationship_type;
            if ($type === 'spouse') {
                $spouses[$relationship->member_id][] = $relationship->relatedMember;
                $spouses[$relationship->related_member_id][] = $relationship->member;
            } elseif ($type === 'parent') {
                $children[$relationship->related_member_id][] = $relationship->member;
            } else {
                $children[$relationship->member_id][] = $relationship->relatedMember;
            }
        }

        $names = [];
        foreach ($ids as $id) {
            $names[$id] = collect($spouses[$id] ?? [])->filter($this->agrees(...))
                ->concat(collect($children[$id] ?? [])->filter($this->childMayBeNamed(...)))
                ->unique('id')
                ->map(fn (Member $person) => trim($person->first_name.' '.$person->last_name))
                ->values()->all();
        }

        return $names;
    }

    /** Naming an adult takes their own choice as well: to be listed, and to show their household. */
    private function agrees(Member $person): bool
    {
        $choices = DirectoryPolicy::choicesFor($person);

        return DirectoryPolicy::isEligible($person) && $choices[DirectoryPolicy::LISTED] && $choices[DirectoryPolicy::HOUSEHOLD];
    }

    /** A parent decides for a child under 18. Grown children have households of their own; an unknown age needs the child's choice. */
    private function childMayBeNamed(Member $child): bool
    {
        return match (true) {
            $child->dob === null => $this->agrees($child),
            DirectoryPolicy::isMinor($child) => ! $child->deceased && in_array($child->member_type, ['member', 'contact'], true),
            default => false,
        };
    }
}
