<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use Auditable;

    /** Sensitive fields: the audit log notes the change but not the values. */
    protected array $auditRedact = ['allergies', 'special_accomodations'];

    protected $fillable = [
        'last_name',
        'first_name',
        'middle_name',
        'hebrew_name',
        'pronouns',
        'preferred_name',
        'allergies',
        'special_accomodations',
        'gender',
        'date_of_birth',
        'dob',
        'address',
        'picture_url',
        'email',
        'is_parent_email',
    ];

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(ParentModel::class, 'parent_student', 'student_id', 'parent_id');
    }

    public function classGrades(): HasMany
    {
        return $this->hasMany(ClassGrade::class, 'student_id');
    }

    public function examGrades(): HasMany
    {
        return $this->hasMany(ExamGrade::class, 'student_id');
    }

    public function subjectGrades(): HasMany
    {
        return $this->hasMany(SubjectGrade::class, 'student_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'student_id');
    }

    public function auditLabel(): string
    {
        return 'Student '.trim($this->first_name.' '.$this->last_name);
    }
}
