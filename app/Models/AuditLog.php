<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * An append-only audit entry. Entries cannot be edited or deleted through the
 * application; only `audit:prune` removes them once they pass their retention period.
 */
class AuditLog extends Model
{
    public const CATEGORY_CHANGE = 'change';

    public const CATEGORY_SECURITY = 'security';

    public const CATEGORY_ACCESS = 'access';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public static function categories(): array
    {
        return [self::CATEGORY_CHANGE, self::CATEGORY_SECURITY, self::CATEGORY_ACCESS];
    }

    /**
     * Audited record types, keyed by the short name used in URLs and filters.
     *
     * @return array<string, class-string<Model>>
     */
    public static function auditableTypes(): array
    {
        return [
            'invoice' => Invoice::class,
            'invoice-item' => InvoiceItem::class,
            'payment' => Payment::class,
            'membership-period' => MembershipPeriod::class,
            'gl-batch' => GLBatch::class,
            'chart-of-account' => ChartOfAccount::class,
            'seat-assignment' => SeatAssignment::class,
            'member' => Member::class,
            'deed' => Deed::class,
            'gravesite' => Gravesite::class,
            'interment' => Interment::class,
            'sms-consent' => SmsConsent::class,
            'sms-batch' => SmsBatch::class,
            'student' => Student::class,
            'note' => Note::class,
            'user' => User::class,
            'yahrzeit' => Yahrzeit::class,
            'setting' => Setting::class,
            'email-setting' => EmailSetting::class,
            'email-bounce' => EmailBounce::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
