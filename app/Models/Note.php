<?php

namespace App\Models;

use App\Enums\MemberCareAlert;
use App\Enums\NoteDepartment;
use App\Enums\UserRole;
use App\Traits\Auditable;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    use Auditable;

    /** Fields not recorded in the audit log. */
    protected array $auditExclude = ['seen_date'];

    /** Sensitive fields: the audit log notes the change but not the values. */
    protected array $auditRedact = ['note_text'];

    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    protected $table = 'notes';

    protected $fillable = [
        'item_scope',
        'name',
        'deadline_date',
        'completed_date',
        'seen_date',
        'note_text',
        'added_by',
        'label',
        'visibility',
        'department',
        'priority',
        'member_care_alert',
        'member_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'member_care_alert' => MemberCareAlert::class,
            'department' => NoteDepartment::class,
        ];
    }

    protected static function booted(): void
    {
        // Record the author so they keep access to notes they wrote for another department.
        static::creating(function (Note $note) {
            $note->created_by ??= auth()->id();
        });
    }

    /**
     * Limit to the notes a user may see:
     * - Administrators see every note.
     * - Administrators and Synagogue Administrators see general (untagged) notes.
     * - School Administrators, Cemetery Administrators and Gabbaim see their department's notes.
     * - Everyone sees notes assigned to them and notes they wrote.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(UserRole::Admin)) {
            return $query;
        }

        $departments = array_map(fn ($department) => $department->value, NoteDepartment::forUser($user));

        return $query->where(function (Builder $q) use ($user, $departments) {
            $q->where('user_id', $user->id)->orWhere('created_by', $user->id);

            if (NoteDepartment::seesGeneral($user)) {
                $q->orWhereNull('department');
            }

            if ($departments !== []) {
                $q->orWhereIn('department', $departments);
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->hasRole(UserRole::Admin) || $this->user_id === $user->id || $this->created_by === $user->id) {
            return true;
        }

        return $this->department === null
            ? NoteDepartment::seesGeneral($user)
            : in_array($this->department, NoteDepartment::forUser($user), true);
    }

    /**
     * Get the member that this note belongs to.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the user that this note is assigned to.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who wrote this note.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel(): string
    {
        return 'Note #'.$this->getKey();
    }
}
