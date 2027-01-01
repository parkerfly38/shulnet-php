<?php

namespace Database\Seeders;

use App\Models\BasketCampaign;
use App\Services\JewishCalendar\HebrewDay;
use App\Services\PersonalDates\PersonalDateRules;
use App\Services\PurimBaskets\BasketOrders;
use App\Services\PurimBaskets\CampaignClosing;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Last Purim's baskets, closed and invoiced, and the next ones, taking orders. */
class PurimBasketSeeder extends Seeder
{
    use SeedsDemoData;

    /** Ordering ends this many days before Purim. */
    private const CLOSES_BEFORE = 14;

    public function run(BasketOrders $orders, CampaignClosing $closing): void
    {
        if (BasketCampaign::exists()) {
            return;
        }

        $year = HebrewDay::fromDate(now()->toDateString())->year;
        // Too late to order for this year's: show the year after.
        $next = $this->closesOn($year)->isAfter(now()->addWeek()) ? $year : $year + 1;

        $lastClose = $this->closesOn($next - 1);
        // Last year's orders are placed on last year's closing date, when every sender must already be an adult.
        $members = $this->demoMembers(8, $lastClose);
        Carbon::withTestNow($lastClose->setTime(12, 0), function () use ($orders, $closing, $members, $next, $lastClose) {
            $campaign = $this->campaign($next - 1, $lastClose);
            $this->order($orders, $campaign, $members, 0, [1, 2, 3], reciprocate: true);
            $this->order($orders, $campaign, $members, 1, [0]);
            $this->order($orders, $campaign, $members, 2, [], sendToAll: true);
            $this->order($orders, $campaign, $members, 4, [0, 3, 5]);
            $closing->close($campaign);

            foreach ($campaign->orders()->with('invoice')->orderBy('id')->get() as $index => $order) {
                // One sender never paid.
                if ($order->invoice && $index !== 3) {
                    $this->pay($order->invoice, $index % 2 ? 'check' : 'stripe', now()->addDays(5 + $index), 'DEMO-BASKETS-'.($index + 1));
                }
            }
        });

        $campaign = $this->campaign($next, $this->closesOn($next));
        $this->order($orders, $campaign, $members, 0, [1, 4]);
        $this->order($orders, $campaign, $members, 3, [0, 1, 2, 5], reciprocate: true);
        $this->order($orders, $campaign, $members, 6, [], sendToAll: true);
    }

    private function closesOn(int $hebrewYear): CarbonImmutable
    {
        $purim = HebrewDay::fromJd(HebrewDay::jdOf($hebrewYear, PersonalDateRules::monthNumber('Adar'), 14));

        return CarbonImmutable::parse($purim->date())->subDays(self::CLOSES_BEFORE);
    }

    private function campaign(int $hebrewYear, CarbonImmutable $closesOn): BasketCampaign
    {
        return BasketCampaign::create([
            'name' => "Purim Baskets {$hebrewYear}",
            'description' => 'Send mishloach manot to friends in the community. Each person gets one basket with a card naming everyone who sent it.',
            'greeting' => 'Happy Purim!',
            'closes_on' => $closesOn->toDateString(),
            'price' => 5,
            'all_price' => 54,
            'gl_account_id' => $this->account('4900')->id,
            'is_open' => true,
        ]);
    }

    /** @param  list<int>  $recipients  positions in $members */
    private function order(BasketOrders $orders, BasketCampaign $campaign, Collection $members, int $sender, array $recipients, bool $sendToAll = false, bool $reciprocate = false): void
    {
        $orders->save($campaign, $members[$sender], [
            'card_name' => 'The '.mb_substr($members[$sender]->last_name, 0, 40).' Family',
            'send_to_all' => $sendToAll,
            'reciprocate' => $reciprocate,
            'recipient_ids' => array_map(fn (int $position) => $members[$position]->id, $recipients),
        ], byOffice: true);
    }
}
