<?php

namespace App\Traits;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Records who created, changed or deleted the model, with before/after values.
 *
 * Models can declare:
 *  - $auditExclude: fields never recorded (noise such as last-seen timestamps)
 *  - $auditRedact: fields recorded as changed but without their values (sensitive data).
 *    Fields in $hidden are always redacted.
 *  - $auditSecurity: fields whose change is a security event (e.g. roles, password)
 *  - auditLabel(): a readable name for the record, e.g. "Invoice INV-0042"
 */
trait Auditable
{
    public const AUDIT_REDACTED = '[redacted]';

    private const AUDIT_ALWAYS_EXCLUDE = ['created_at', 'updated_at', 'remember_token', 'last_login_at'];

    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => $model->recordAudit('created', $model->auditValues(null, $model->getAttributes())));

        static::updated(function (Model $model) {
            $changed = array_intersect_key($model->getRawOriginal(), $model->getChanges());
            $changes = $model->auditValues($changed, $model->getChanges());

            if ($changes !== []) {
                $model->recordAudit('updated', $changes);
            }
        });

        static::deleted(fn (Model $model) => $model->recordAudit('deleted', $model->auditValues($model->getRawOriginal(), null)));
    }

    protected function recordAudit(string $event, array $changes): void
    {
        if (! AuditLogger::enabled()) {
            return;
        }

        $security = array_intersect(array_keys($changes), $this->auditSecurity ?? []) !== [];

        app(AuditLogger::class)->change(
            $event,
            $this,
            $changes,
            $security ? AuditLog::CATEGORY_SECURITY : AuditLog::CATEGORY_CHANGE,
        );
    }

    /**
     * Build {field: {old, new}} from raw attribute arrays, applying exclusions and redaction.
     */
    protected function auditValues(?array $old, ?array $new): array
    {
        $exclude = array_merge(self::AUDIT_ALWAYS_EXCLUDE, $this->auditExclude ?? []);
        $redact = array_merge($this->getHidden(), $this->auditRedact ?? []);
        $fields = array_diff(array_unique(array_merge(array_keys($old ?? []), array_keys($new ?? []))), $exclude, [$this->getKeyName()]);

        $changes = [];
        foreach ($fields as $field) {
            $before = $old[$field] ?? null;
            $after = $new[$field] ?? null;

            if ($old !== null && $new !== null && $before === $after) {
                continue;
            }

            // Skip empty fields on create/delete to keep entries readable
            if (($old === null || $new === null) && ($before ?? $after) === null) {
                continue;
            }

            if (in_array($field, $redact, true)) {
                $changes[$field] = [
                    'old' => $old === null || $before === null ? null : self::AUDIT_REDACTED,
                    'new' => $new === null || $after === null ? null : self::AUDIT_REDACTED,
                ];

                continue;
            }

            $changes[$field] = ['old' => $this->auditScalar($before), 'new' => $this->auditScalar($after)];
        }

        return $changes;
    }

    private function auditScalar(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_string($value) && strlen($value) > 2000) {
            return substr($value, 0, 2000).'…';
        }

        return is_scalar($value) || $value === null ? $value : json_encode($value);
    }

    public function auditLogs()
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('created_at')->latest('id');
    }
}
