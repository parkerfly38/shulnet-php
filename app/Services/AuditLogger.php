<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes audit entries. Recording never breaks the action being audited: failures
 * are reported and swallowed.
 */
class AuditLogger
{
    private static bool $enabled = true;

    /**
     * Run a callback without recording changes (e.g. demo seeding).
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = self::$enabled;
        self::$enabled = false;

        try {
            return $callback();
        } finally {
            self::$enabled = $previous;
        }
    }

    public static function enabled(): bool
    {
        return self::$enabled;
    }

    public function change(string $event, Model $model, ?array $changes, string $category = AuditLog::CATEGORY_CHANGE): ?AuditLog
    {
        return $this->write([
            'category' => $category,
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'description' => $this->labelFor($model),
            'changes' => $changes ?: null,
        ]);
    }

    public function security(string $event, ?User $user = null, ?string $description = null, array $metadata = []): ?AuditLog
    {
        return $this->write([
            'category' => AuditLog::CATEGORY_SECURITY,
            'event' => $event,
            'auditable_type' => $user?->getMorphClass(),
            'auditable_id' => $user?->getKey(),
            'description' => $description,
            'metadata' => $metadata ?: null,
        ], $user);
    }

    public function access(string $event, ?string $description, ?Model $subject = null, array $metadata = []): ?AuditLog
    {
        return $this->write([
            'category' => AuditLog::CATEGORY_ACCESS,
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }

    /**
     * @param  User|null  $actorFallback  who to attribute the entry to when nobody is signed in (e.g. a login event)
     */
    private function write(array $attributes, ?User $actorFallback = null): ?AuditLog
    {
        if (! self::$enabled) {
            return null;
        }

        try {
            $actor = Auth::user() ?? $actorFallback;
            $request = app()->runningInConsole() ? null : request();

            return AuditLog::create($attributes + [
                'user_id' => $actor?->getKey(),
                'user_name' => $actor?->name ?? 'System',
                'source' => $this->source(),
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function source(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'console';
        }

        return request()->is('api/*') ? 'api' : 'web';
    }

    private function labelFor(Model $model): string
    {
        if (method_exists($model, 'auditLabel')) {
            return Str::limit((string) $model->auditLabel(), 250);
        }

        return Str::headline(class_basename($model)).' #'.$model->getKey();
    }
}
