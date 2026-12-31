<?php

namespace App\Services\GLBatches;

use App\Models\ChartOfAccount;
use App\Models\Setting;
use Illuminate\Support\Collection;

/** Which accounts a batch uses: where money lands, by payment method, and where income with no account goes. */
class BatchAccounts
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'gl_batches';

    public const DEPOSITS = 'gl_deposit_accounts';

    public const UNASSIGNED = 'gl_unassigned_account';

    /** The deposit account for any method without its own. */
    public const DEFAULT_METHOD = 'default';

    /** "online" is a gift made on the giving page; "direct" is an invoice marked paid with no payment record. */
    public const METHODS = [
        'stripe', 'authorize_net', 'paypal', 'credit_card', 'ach', 'online', 'check', 'cash', 'wire_transfer', 'stock', 'other', 'direct',
    ];

    /** @var Collection<int, ChartOfAccount> */
    private Collection $accounts;

    /** @var array<string, int> */
    private array $deposits;

    private ?int $unassigned;

    public function __construct()
    {
        $this->accounts = ChartOfAccount::all()->keyBy('id');
        $this->deposits = self::deposits();
        $this->unassigned = self::unassigned();
    }

    /** @return array<string, int> account IDs by payment method */
    public static function deposits(): array
    {
        $saved = json_decode((string) Setting::get(self::DEPOSITS, ''), true);

        return array_map('intval', array_filter(is_array($saved) ? $saved : []));
    }

    public static function unassigned(): ?int
    {
        return (int) Setting::get(self::UNASSIGNED, '') ?: null;
    }

    /** @param  array<string, int|string|null>  $deposits  by payment method */
    public static function save(array $deposits, ?int $unassigned): void
    {
        Setting::set(self::DEPOSITS, json_encode((object) array_map('intval', array_filter($deposits))));
        Setting::set(self::UNASSIGNED, (string) $unassigned);
    }

    public static function uses(ChartOfAccount $account): bool
    {
        return self::unassigned() === $account->id || in_array($account->id, self::deposits(), true);
    }

    public function deposit(string $method): ?ChartOfAccount
    {
        return $this->accounts->get($this->deposits[$method] ?? 0)
            ?? $this->accounts->get($this->deposits[self::DEFAULT_METHOD] ?? 0);
    }

    /** The account for some income, or null when it has none and the office chose no account for that. */
    public function income(?int $accountId): ?ChartOfAccount
    {
        return $this->accounts->get($accountId ?? 0) ?? $this->accounts->get($this->unassigned ?? 0);
    }
}
