<?php

namespace App\Services\MemberDirectory;

use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** The entries themselves. Every screen, the API and the printed copy get them here, with hidden fields already blank. */
class MemberDirectory
{
    private const PER_PAGE = 30;

    public function __construct(private readonly Household $household) {}

    /** One page of entries, searched by name only: matching on anything else would give away hidden fields. */
    public function search(string $name = ''): LengthAwarePaginator
    {
        $query = $this->listed();
        foreach ($this->words($name) as $word) {
            $query->where(fn (Builder $either) => $either
                ->whereRaw("first_name like ? escape '!'", [$word])
                ->orWhereRaw("last_name like ? escape '!'", [$word]));
        }
        $page = $query->paginate(self::PER_PAGE);

        return $page->setCollection($this->entries($page->getCollection()));
    }

    /** @return Collection<int, array<string, mixed>> everyone, for the printed copy */
    public function all(): Collection
    {
        return $this->entries($this->listed()->get());
    }

    /** @return Builder<Member> */
    private function listed(): Builder
    {
        $listedByDefault = DirectoryPolicy::defaults()[DirectoryPolicy::LISTED];

        return DirectoryPolicy::eligible()
            ->where(fn (Builder $query) => $query
                ->where('directory_choices->'.DirectoryPolicy::LISTED, true)
                ->when($listedByDefault, fn (Builder $either) => $either->orWhereNull('directory_choices')))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');
    }

    /** @return list<string> a LIKE pattern for each word */
    private function words(string $name): array
    {
        return array_map(
            fn (string $word) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%',
            preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        );
    }

    /**
     * @param  Collection<int, Member>  $members
     * @return Collection<int, array<string, mixed>>
     */
    private function entries(Collection $members): Collection
    {
        $shows = $members->mapWithKeys(fn (Member $member) => [$member->id => DirectoryPolicy::choicesFor($member)]);
        $households = $this->household->names($members->filter(fn (Member $member) => $shows[$member->id][DirectoryPolicy::HOUSEHOLD]));

        // Blank and hidden look the same, so an entry never says that something is being hidden.
        return $members->toBase()->map(fn (Member $member) => [
            'id' => $member->id,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'household' => $households[$member->id] ?? [],
            'phone1' => $shows[$member->id]['phone1'] ? ($member->phone1 ?: null) : null,
            'phone2' => $shows[$member->id]['phone2'] ? ($member->phone2 ?: null) : null,
            'email' => $shows[$member->id]['email'] ? ($member->email ?: null) : null,
            'address' => $shows[$member->id]['address'] ? $this->address($member) : [],
        ])->values();
    }

    /** @return list<string> its lines */
    private function address(Member $member): array
    {
        $region = trim($member->state.' '.$member->zip);

        return array_values(array_filter([
            $member->address_line_1,
            $member->address_line_2,
            implode(', ', array_filter([$member->city, $region])),
            $member->country,
        ]));
    }
}
