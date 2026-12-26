<?php

namespace Database\Seeders;

use App\Models\Donor;
use App\Models\FundraisingCampaign;
use App\Models\FundraisingUnsubscribe;
use App\Models\Gift;
use App\Models\Yahrzeit;
use App\Services\Fundraising\PledgeService;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/** Last year's appeal, this year's in progress, and a building campaign with pledges paid by the month. */
class FundraisingSeeder extends Seeder
{
    use SeedsDemoData;

    public function __construct(private readonly PledgeService $pledges) {}

    public function run(): void
    {
        if (FundraisingCampaign::exists()) {
            return;
        }

        $members = $this->demoMembers(10);
        $donors = collect([
            ['first_name' => 'Evelyn', 'last_name' => 'Marsh', 'email' => 'evelyn.marsh.demo@example.test', 'city' => 'Portland', 'state' => 'ME', 'notes' => 'Grew up in the congregation.'],
            ['first_name' => 'Bernard', 'last_name' => 'Fox', 'email' => 'bernard.fox.demo@example.test', 'phone' => '207-555-0181'],
        ])->map(fn (array $donor) => Donor::findOrCreateFrom($donor));
        $year = now()->year;

        $lastYear = $this->appeal($year - 1, 15000, 'closed');
        foreach ([[0, 180], [1, 360], [2, 1000], [4, 54], [7, 500]] as $i => [$member, $amount]) {
            $this->gift($lastYear, $amount, 'check', now()->subYear()->subDays(40 - $i * 9), ['member_id' => $members[$member]->id]);
        }
        $this->gift($lastYear, 250, 'online', now()->subYear(), ['donor_id' => $donors[0]->id]);

        $current = $this->appeal($year, 18000, 'active', $lastYear->id);
        $this->currentGifts($current, $members, $donors);

        $current->appeals()->create([
            'subject' => 'Help us reach our goal',
            'body' => "Dear friends,\n\nYour gifts keep our doors open to everyone. Please join us with a gift this year.",
            'audience' => 'not_given',
            'sent_count' => 24,
            'sent_at' => now()->subDays(12),
            'sent_by' => $this->admin()->id,
        ]);
        FundraisingUnsubscribe::firstOrCreate(['email' => 'no.appeals.demo@example.test']);

        $this->buildingCampaign($members, $donors);
    }

    private function appeal(int $year, int $goal, string $status, ?int $compareTo = null): FundraisingCampaign
    {
        $active = $status === 'active';
        $campaign = FundraisingCampaign::create([
            'name' => "Annual Appeal {$year}",
            'description' => 'Annual gifts support our services, school and care for one another.',
            'goal_amount' => $goal,
            'starts_on' => $active ? now()->subMonths(2) : now()->subMonths(14),
            'ends_on' => $active ? now()->addMonths(2) : now()->subMonths(10),
            'status' => $status,
            'gl_account_id' => $this->account('4200')->id,
            'compare_campaign_id' => $compareTo,
            'is_public' => $active,
            'show_donor_wall' => $active,
            'thank_you_message' => 'Thank you! Your gift makes our community possible.',
        ]);
        foreach ([['Friend', 54], ['Chai', 180], ['Double Chai', 360], ['Pillar', 1800]] as $order => [$name, $amount]) {
            $campaign->giftLevels()->create(['name' => $name, 'amount' => $amount, 'sort_order' => $order]);
        }

        return $campaign;
    }

    private function currentGifts(FundraisingCampaign $campaign, $members, $donors): void
    {
        $yahrzeit = Yahrzeit::orderBy('id')->first();

        $this->gift($campaign, 1800, 'check', now()->subDays(50), ['member_id' => $members[2]->id], thanked: true);
        $this->gift($campaign, 360, 'online', now()->subDays(41), ['member_id' => $members[0]->id, 'dedication_type' => 'honor', 'dedication_name' => 'Rabbi Cohen'], thanked: true);
        $this->gift($campaign, 180, 'cash', now()->subDays(30), ['member_id' => $members[5]->id, 'is_anonymous' => true]);
        // Part of this paid for a dinner, which the tax receipt takes off.
        $this->gift($campaign, 500, 'check', now()->subDays(22), ['donor_id' => $donors[0]->id], benefit: 75);
        $this->gift($campaign, 118, 'online', now()->subDays(9), [
            'donor_id' => $donors[1]->id, 'dedication_type' => 'memory',
            'dedication_name' => $yahrzeit->name ?? 'Eli Feldman', 'yahrzeit_id' => $yahrzeit?->id,
        ]);

        // From a bank account and still clearing, so it isn't in any total yet.
        Gift::create([
            'campaign_id' => $campaign->id, 'member_id' => $members[6]->id, 'amount' => 720, 'received_on' => now()->toDateString(),
            'method' => 'online', 'reference' => 'DEMO-ACH-GIFT', 'settlement_status' => Gift::SETTLEMENT_PENDING, 'settlement_processor' => 'stripe',
        ]);

        $this->pledges->createPledge($campaign, [
            'member_id' => $members[3]->id, 'amount' => 540, 'pledged_on' => now()->subDays(35)->toDateString(),
            'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => now()->addDays(25)->toDateString(),
        ]);
    }

    private function buildingCampaign($members, $donors): void
    {
        $campaign = FundraisingCampaign::create([
            'name' => 'Building for the Future',
            'description' => 'A new roof and an accessible entrance.',
            'goal_amount' => 250000,
            'starts_on' => now()->subMonths(5),
            'ends_on' => now()->addMonths(19),
            'status' => 'active',
            'gl_account_id' => $this->account('4210')->id,
        ]);
        // Always in earlier months, whatever today's date.
        $firstDue = now()->startOfMonth()->subMonths(3)->addDays(9);

        foreach ([[1, 3600, 24], [4, 1800, 12]] as [$position, $amount, $months]) {
            $pledge = $this->pledges->createPledge($campaign, [
                'member_id' => $members[$position]->id, 'amount' => $amount, 'pledged_on' => $firstDue->copy()->subDays(12)->toDateString(),
                'schedule' => 'monthly', 'installments' => $months, 'first_due_on' => $firstDue->toDateString(),
            ]);
            for ($month = 0; $month < 3; $month++) {
                $this->pledges->recordOfficeGift($campaign, [
                    'amount' => $amount / $months, 'method' => 'check',
                    'received_on' => $firstDue->copy()->addMonths($month)->toDateString(), 'reference' => 'DEMO-PLEDGE-'.$pledge->id.'-'.($month + 1),
                ], $pledge);
            }
        }

        // Paid in full, and one from someone who isn't a member.
        $paid = $this->pledges->createPledge($campaign, [
            'member_id' => $members[8]->id, 'amount' => 1000, 'pledged_on' => now()->subDays(60)->toDateString(),
            'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => now()->subDays(20)->toDateString(),
        ]);
        $this->pledges->recordOfficeGift($campaign, ['amount' => 1000, 'method' => 'wire_transfer', 'received_on' => now()->subDays(28)->toDateString()], $paid);
        $this->pledges->createPledge($campaign, [
            'donor_id' => $donors[0]->id, 'amount' => 5000, 'pledged_on' => now()->subDays(15)->toDateString(),
            'schedule' => 'annually', 'installments' => 5, 'first_due_on' => now()->addMonth()->toDateString(),
        ]);
    }

    private function gift(FundraisingCampaign $campaign, float $amount, string $method, $receivedOn, array $giver, float $benefit = 0, bool $thanked = false): void
    {
        $this->pledges->recordOfficeGift($campaign, [
            'amount' => $amount, 'method' => $method, 'received_on' => $receivedOn->toDateString(), 'benefit_value' => $benefit,
        ], null, $giver);

        if ($thanked) {
            $campaign->gifts()->latest('id')->first()->update(['thanked_at' => $receivedOn->copy()->addDays(2)]);
        }
    }
}
