<?php

namespace App\Services\Payments\Vault;

use App\Models\AutopayEnrollment;
use App\Models\Member;
use App\Models\SavedPaymentMethod;
use App\Services\Payments\BankPayments;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A member's saved cards and bank accounts: listing, the default, and removing. Only methods held by the
 * active processor count, so switching processors hides the old one's methods instead of charging them.
 */
class SavedMethods
{
    /** Processors that can keep payment methods. */
    public const PROCESSORS = ['stripe', 'authorize_net'];

    public static function enabled(): bool
    {
        return in_array(PaymentService::activeProcessor(), self::PROCESSORS, true) && PaymentService::onlinePaymentsEnabled();
    }

    public static function vault(string $processor): PaymentVault
    {
        return match ($processor) {
            'stripe' => app(StripeVault::class),
            'authorize_net' => app(AuthorizeNetVault::class),
            default => throw new \InvalidArgumentException("{$processor} can't keep payment methods."),
        };
    }

    /** @return Collection<int, SavedPaymentMethod> */
    public function for(Member $member): Collection
    {
        return $this->usable($member)->orderByDesc('is_default')->orderByDesc('id')->get();
    }

    public function find(Member $member, int $id): ?SavedPaymentMethod
    {
        return $this->usable($member)->find($id);
    }

    public function default(Member $member): ?SavedPaymentMethod
    {
        return $this->usable($member)->where('is_default', true)->first();
    }

    /** The member's customer at the active processor, including from methods they have since removed. */
    public function customerId(Member $member): ?string
    {
        return SavedPaymentMethod::withTrashed()
            ->where('member_id', $member->id)
            ->where('processor', PaymentService::activeProcessor())
            ->latest('id')
            ->value('gateway_customer_id');
    }

    /**
     * Record a method the vault has saved. Saving the same one again updates it. A member's first becomes the default.
     *
     * @param  array<string, mixed>  $attributes  from StripeVault or AuthorizeNetVault
     */
    public function add(Member $member, array $attributes): SavedPaymentMethod
    {
        return DB::transaction(function () use ($member, $attributes) {
            Member::whereKey($member->id)->lockForUpdate()->first();

            $method = SavedPaymentMethod::withTrashed()->firstOrNew([
                'processor' => $attributes['processor'],
                'gateway_method_id' => $attributes['gateway_method_id'],
            ]);

            if ($method->exists && $method->member_id !== $member->id) {
                throw new PaymentDeclinedException('That payment method is already saved for another member.');
            }

            $needsDefault = ! $this->default($member);
            $method->fill($attributes + ['member_id' => $member->id]);
            $method->is_default = $needsDefault || ($method->is_default && ! $method->trashed());
            $method->deleted_at = null;
            $method->save();

            if ($needsDefault) {
                $this->makeDefault($method);
            }

            return $method;
        });
    }

    public function makeDefault(SavedPaymentMethod $method): void
    {
        DB::transaction(function () use ($method) {
            SavedPaymentMethod::where('member_id', $method->member_id)->where('is_default', true)
                ->whereKeyNot($method->id)->get()
                ->each->update(['is_default' => false]);
            $method->update(['is_default' => true]);
        });
    }

    /**
     * Remove a method here and at the processor. The next newest becomes the default, except on autopay, where
     * the member has to choose what gets charged.
     *
     * @throws PaymentDeclinedException when autopay is using it
     */
    public function remove(SavedPaymentMethod $method): void
    {
        if ($method->is_default && AutopayEnrollment::active()->where('member_id', $method->member_id)->exists()) {
            throw new PaymentDeclinedException('Autopay uses this payment method. Make another one the default, or turn autopay off, before removing it.');
        }

        self::vault($method->processor)->forget($method);

        DB::transaction(function () use ($method) {
            $wasDefault = $method->is_default;
            $method->update(['is_default' => false]);
            $method->delete();

            if ($wasDefault && $next = $this->for($method->member)->first()) {
                $this->makeDefault($next);
            }
        });
    }

    /** @return Builder<SavedPaymentMethod> */
    private function usable(Member $member): Builder
    {
        return SavedPaymentMethod::query()
            ->where('member_id', $member->id)
            ->where('processor', self::enabled() ? PaymentService::activeProcessor() : 'none')
            ->when(! BankPayments::enabled(), fn (Builder $q) => $q->where('type', SavedPaymentMethod::TYPE_CARD));
    }
}
