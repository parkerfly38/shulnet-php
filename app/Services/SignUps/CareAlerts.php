<?php

namespace App\Services\SignUps;

use App\Models\Form;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The link from a sheet (a meal train) to a member care alert. Alerts are confidential: only staff who may see the note
 * can choose it or see it, and members are never told of it.
 */
class CareAlerts
{
    /** Open alerts this user can link, and the one already linked. */
    public function options(User $user, ?Form $form = null): Collection
    {
        return Note::query()->visibleTo($user)
            ->whereNotNull('member_care_alert')
            ->where(fn ($query) => $query->whereNull('completed_date')->orWhere('id', $form?->note_id))
            ->with('member:id,first_name,last_name')
            ->latest()
            ->get()
            ->map($this->summary(...));
    }

    /** What to show of a sheet's alert, or null if there is none or this user may not see it. */
    public function linked(User $user, Form $form): ?array
    {
        return $form->note && $form->note->isVisibleTo($user) ? $this->summary($form->note) : null;
    }

    /**
     * Refuse a link to an alert the user can't see. One that is already there can stay.
     *
     * @throws ValidationException
     */
    public function check(User $user, ?int $noteId, ?Form $form = null): void
    {
        if ($noteId === null || $noteId === $form?->note_id) {
            return;
        }

        if (! Note::query()->visibleTo($user)->whereNotNull('member_care_alert')->whereKey($noteId)->exists()) {
            throw ValidationException::withMessages(['note_id' => __('Choose a care alert from the list.')]);
        }
    }

    private function summary(Note $note): array
    {
        return [
            'id' => $note->id,
            'name' => $note->name,
            'alert' => $note->member_care_alert->label(),
            'member' => $note->member ? trim("{$note->member->first_name} {$note->member->last_name}") : null,
        ];
    }
}
