<?php

namespace App\Services\Sms;

use App\Models\Member;
use App\Models\SmsConsent;
use App\Models\SmsStop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Who agreed to be texted, and at which number. Everything that sends asks here first.
 *
 * A member's agreement is for one number. STOP is about the number itself: it overrides every agreement for it, and
 * only a START from that phone lifts it.
 */
class Consents
{
    /** @return Builder<SmsConsent> the agreements that allow a text right now */
    public function active(): Builder
    {
        return SmsConsent::query()
            ->where('opted_in', true)
            ->whereNotIn('phone', SmsStop::select('phone'))
            ->whereHas('member', fn (Builder $q) => $this->living($q));
    }

    /** The number to text a member at, or null when they may not be texted. */
    public function phoneFor(Member $member): ?string
    {
        return $this->active()->where('member_id', $member->id)->value('phone');
    }

    /**
     * @param  iterable<int>  $memberIds
     * @return array<int, string> numbers keyed by member ID, without those who may not be texted
     */
    public function phonesFor(iterable $memberIds): array
    {
        return collect($memberIds)->unique()->chunk(500)
            ->flatMap(fn ($ids) => $this->active()->whereIn('member_id', $ids)->get(['member_id', 'phone']))
            ->mapWithKeys(fn (SmsConsent $c) => [$c->member_id => $c->phone])->all();
    }

    /**
     * For the consent form.
     *
     * @return array{opted_in: bool, phone: string, stopped: bool, source: ?string, changed_at: ?string}
     */
    public function describe(Member $member): array
    {
        $consent = $member->smsConsent;
        $phone = $consent->phone ?? PhoneNumber::normalize($member->phone1) ?? PhoneNumber::normalize($member->phone2);
        $stopped = $phone !== null && $this->isStopped($phone);

        return [
            'opted_in' => $consent !== null && $consent->opted_in && ! $stopped,
            'phone' => (string) $phone,
            'stopped' => $stopped,
            'source' => $consent?->source,
            'changed_at' => $consent?->updated_at?->toIso8601String(),
        ];
    }

    /** @throws ValidationException when the number can't be texted or has texted STOP */
    public function optIn(Member $member, ?string $number, string $source): void
    {
        $phone = PhoneNumber::normalize($number);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('Enter a full phone number, with the area code.')]);
        }

        if ($this->isStopped($phone)) {
            throw ValidationException::withMessages(['phone' => SmsSettings::usesMessagingService()
                ? __('This phone texted STOP. To get texts again, text START from it in reply to an earlier message.')
                : __('This phone texted STOP. To get texts again, text START from it to :number.', ['number' => SmsSettings::from()])]);
        }

        $this->record($member, $phone, true, $source);
    }

    public function optOut(Member $member, string $source): void
    {
        if ($consent = $member->smsConsent) {
            $this->record($member, $consent->phone, false, $source);
        }
    }

    /** The phone texted STOP, or Twilio says it did. */
    public function stop(string $phone): void
    {
        SmsStop::firstOrCreate(['phone' => $phone]);

        SmsConsent::where('phone', $phone)->get()->each->update(['opted_in' => false, 'source' => SmsConsent::TEXT]);
    }

    /** The phone texted START. That is agreement in itself, so it covers every member who has that number. */
    public function start(string $phone): void
    {
        SmsStop::where('phone', $phone)->delete();

        SmsConsent::where('phone', $phone)->get()->each->update(['opted_in' => true, 'source' => SmsConsent::TEXT]);

        // Numbers are stored as people wrote them, so they can only be compared here. Members who chose another number keep it.
        Member::query()->whereDoesntHave('smsConsent')->tap(fn (Builder $q) => $this->living($q))
            ->where(fn (Builder $q) => $q->whereNotNull('phone1')->orWhereNotNull('phone2'))
            ->select(['id', 'phone1', 'phone2'])->lazyById(500)
            ->filter(fn (Member $m) => in_array($phone, [PhoneNumber::normalize($m->phone1), PhoneNumber::normalize($m->phone2)], true))
            ->each(fn (Member $m) => $this->record($m, $phone, true, SmsConsent::TEXT));
    }

    public function isStopped(string $phone): bool
    {
        return SmsStop::where('phone', $phone)->exists();
    }

    private function record(Member $member, string $phone, bool $optedIn, string $source): void
    {
        SmsConsent::updateOrCreate(['member_id' => $member->id], ['phone' => $phone, 'opted_in' => $optedIn, 'source' => $source]);
        $member->unsetRelation('smsConsent');
    }

    private function living(Builder $members): Builder
    {
        return $members->where(fn (Builder $q) => $q->where('deceased', false)->orWhereNull('deceased'));
    }
}
