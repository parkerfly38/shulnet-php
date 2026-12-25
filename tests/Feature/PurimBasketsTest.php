<?php

namespace Tests\Feature;

use App\Models\BasketCampaign;
use App\Models\BasketOrder;
use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\InvoiceReminders\InvoiceKind;
use App\Services\PurimBaskets\BasketOrders;
use App\Services\PurimBaskets\BasketPdf;
use App\Services\PurimBaskets\CampaignClosing;
use App\Services\PurimBaskets\SenderLists;
use App\Services\PurimBaskets\VisualText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurimBasketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 15:00:00');
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    private function member(string $first, array $attributes = []): Member
    {
        return Member::factory()->create(['user_id' => null, 'member_type' => 'member', 'deceased' => false, 'dob' => '1980-01-01', 'first_name' => $first, 'last_name' => 'Test', ...$attributes]);
    }

    private function campaign(array $attributes = []): BasketCampaign
    {
        $account = ChartOfAccount::firstOrCreate(['account_code' => '4400'], ['account_name' => 'Purim', 'account_type' => 'revenue', 'is_active' => true]);

        return BasketCampaign::create(['name' => 'Purim 5787', 'closes_on' => '2027-03-10', 'price' => 5, 'gl_account_id' => $account->id, 'is_open' => true, ...$attributes]);
    }

    /** @param  list<Member>  $to */
    private function order(BasketCampaign $campaign, Member $from, array $to = [], bool $all = false, bool $reciprocate = false, bool $byOffice = false): BasketOrder
    {
        return app(BasketOrders::class)->save($campaign, $from, [
            'card_name' => $from->first_name,
            'send_to_all' => $all,
            'reciprocate' => $reciprocate,
            'recipient_ids' => array_map(fn (Member $member) => $member->id, $to),
        ], $byOffice);
    }

    private function close(BasketCampaign $campaign): int
    {
        return app(CampaignClosing::class)->close($campaign);
    }

    private function choices(array $more = []): array
    {
        return ['card_name' => 'The Tests', 'send_to_all' => false, 'reciprocate' => false, 'recipient_ids' => [], ...$more];
    }

    private function login(Member $member): User
    {
        $user = User::factory()->create();
        $member->update(['user_id' => $user->id]);

        return $user->refresh();
    }

    /** @return list<string> */
    private function sendersTo(BasketCampaign $campaign, Member $member): array
    {
        return app(SenderLists::class)->for($campaign)->firstWhere('name', "{$member->first_name} Test")['senders'] ?? [];
    }

    /** The PDF's text, page after page. */
    private function text(string $pdf): string
    {
        $file = tempnam(sys_get_temp_dir(), 'baskets');
        file_put_contents($file, $pdf);
        exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null', $output, $status);
        unlink($file);
        if ($status !== 0) {
            $this->markTestSkipped('pdftotext is not installed.');
        }

        return implode("\n", $output);
    }

    // --- Invoices

    public function test_each_sender_gets_one_invoice_with_the_right_total(): void
    {
        [$ann, $ben, $cara, $dan] = array_map($this->member(...), ['Ann', 'Ben', 'Cara', 'Dan']);
        $campaign = $this->campaign(['price' => 5.25]);
        $this->order($campaign, $ann, [$ben, $cara, $dan]);
        // Ben gets a basket from Ann and Cara; he chose only Cara, so one goes back to Ann.
        $this->order($campaign, $ben, [$cara], reciprocate: true);
        $this->order($campaign, $cara, [$ben]);
        $this->assertSame(0, Invoice::count());

        $this->assertSame(3, $this->close($campaign));

        $invoices = Invoice::with('items')->get()->keyBy('member_id');
        $this->assertCount(3, $invoices);
        $this->assertSame(['15.75', '10.50', '5.25'], [$invoices[$ann->id]->total, $invoices[$ben->id]->total, $invoices[$cara->id]->total]);
        $this->assertSame([['1.00', '5.25'], ['1.00', '5.25']], $invoices[$ben->id]->items->map(fn ($item) => [$item->quantity, $item->total])->all());

        foreach ($invoices as $invoice) {
            $this->assertEqualsWithDelta((float) $invoice->total, $invoice->items->sum(fn ($item) => (float) $item->total), 0.001);
            $this->assertSame([$campaign->gl_account_id], $invoice->items->pluck('gl_account_id')->unique()->all());
            $this->assertSame('2027-03-31', $invoice->due_date->toDateString());
            $this->assertSame(InvoiceKind::Baskets, InvoiceKind::of($invoice));
        }
    }

    public function test_the_price_for_everyone_is_the_most_a_sender_pays(): void
    {
        $members = array_map($this->member(...), ['Ann', 'Ben', 'Cara', 'Dan', 'Eve']);
        [$ann, $ben, $cara, $dan, $eve] = $members;
        $campaign = $this->campaign(['price' => 5, 'all_price' => 12]);
        $this->order($campaign, $ann, all: true);                       // 4 people: 20, limited to 12
        $this->order($campaign, $ben, [$cara, $dan]);                   // 2 people: 10
        $this->order($campaign, $cara, [$ben, $dan], reciprocate: true); // 2 and Ann back: 15, limited to 12
        $this->close($campaign);

        $totals = Invoice::pluck('total', 'member_id');
        $this->assertSame(['12.00', '10.00', '12.00'], [$totals[$ann->id], $totals[$ben->id], $totals[$cara->id]]);
        $this->assertSame(1, Invoice::where('member_id', $ann->id)->sole()->items()->count());
    }

    public function test_closing_twice_does_not_invoice_twice(): void
    {
        $campaign = $this->campaign();
        $this->order($campaign, $this->member('Ann'), [$this->member('Ben')]);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/purim-baskets/{$campaign->id}/close")->assertSessionHas('success');
        $this->actingAs($admin)->post("/admin/purim-baskets/{$campaign->id}/close")->assertSessionHas('error');

        $this->assertSame(1, Invoice::count());
    }

    public function test_an_order_that_reaches_nobody_is_not_invoiced(): void
    {
        $campaign = $this->campaign();
        $order = $this->order($campaign, $this->member('Ann'), reciprocate: true);

        $this->assertSame(0, $this->close($campaign));
        $this->assertNull($order->refresh()->invoice_id);
    }

    public function test_closing_needs_the_gl_account(): void
    {
        $campaign = $this->campaign(['gl_account_id' => null]);
        $this->order($campaign, $this->member('Ann'), [$this->member('Ben')]);

        $this->actingAs($this->admin())->post("/admin/purim-baskets/{$campaign->id}/close")->assertSessionHas('error');
        $this->assertNull($campaign->refresh()->closed_at);
    }

    // --- Matching

    public function test_send_to_all_reaches_current_adult_members_only(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $mourner = $this->member('Mourner');
        $this->member('Former', ['member_type' => 'former']);
        $this->member('Late', ['deceased' => true]);
        $this->member('Kid', ['dob' => '2020-01-01']);
        $campaign = $this->campaign(['left_out' => [$mourner->id]]);
        $order = $this->order($campaign, $ann, all: true);
        $this->close($campaign);

        $this->assertEqualsCanonicalizing([$ben->id, $cara->id], $order->gifts()->pluck('member_id')->all());
        $this->assertSame('10.00', Invoice::sole()->total);
    }

    public function test_baskets_are_returned_only_by_those_who_asked_and_not_twice(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $campaign = $this->campaign();
        $this->order($campaign, $ann, all: true, reciprocate: true);
        $ben = $this->order($campaign, $ben, [$ann], reciprocate: true);
        $cara = $this->order($campaign, $cara, reciprocate: true);
        $this->close($campaign);

        $this->assertSame([[$ann->id, false]], $ben->gifts()->get()->map(fn ($gift) => [$gift->member_id, $gift->is_returned])->all());
        $this->assertSame([[$ann->id, true]], $cara->gifts()->get()->map(fn ($gift) => [$gift->member_id, $gift->is_returned])->all());
        $this->assertSame(['Ben', 'Cara'], $this->sendersTo($campaign, $ann));
    }

    public function test_someone_who_leaves_before_closing_is_neither_sent_to_nor_charged_for(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $campaign = $this->campaign();
        $this->order($campaign, $ann, [$ben, $cara]);
        $cara->update(['member_type' => 'former']);
        $this->close($campaign);

        $this->assertSame('5.00', Invoice::sole()->total);
        $this->assertSame([], $this->sendersTo($campaign, $cara));
    }

    // --- Late orders and reopening

    public function test_a_late_order_is_invoiced_right_away_and_leaves_the_others_alone(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $campaign = $this->campaign();
        $this->order($campaign, $ann, [$ben], reciprocate: true);
        $this->close($campaign);

        $this->actingAs($this->admin())->post("/admin/purim-baskets/{$campaign->id}/orders", $this->choices([
            'member_id' => $ben->id, 'recipient_ids' => [$cara->id], 'reciprocate' => true,
        ]))->assertSessionHas('success');

        $totals = Invoice::pluck('total', 'member_id');
        $this->assertEquals([$ann->id => '5.00', $ben->id => '10.00'], $totals->all());
        $this->assertSame(['The Tests'], $this->sendersTo($campaign, $cara));

        // An invoiced order stays as it is.
        $this->actingAs($this->admin())->post("/admin/purim-baskets/{$campaign->id}/orders", $this->choices(['member_id' => $ben->id, 'send_to_all' => true]))->assertSessionHas('error');
        $this->assertSame(2, Invoice::count());
    }

    public function test_reopening_cancels_the_invoices_and_keeps_what_senders_chose(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $campaign = $this->campaign();
        $all = $this->order($campaign, $ann, all: true);
        $one = $this->order($campaign, $ben, [$cara], reciprocate: true);
        $this->close($campaign);

        app(CampaignClosing::class)->reopen($campaign);

        $this->assertSame(['cancelled'], Invoice::pluck('status')->unique()->all());
        $this->assertSame(0, $all->gifts()->count());
        $this->assertSame([$cara->id], $one->gifts()->pluck('member_id')->all());

        $this->close($campaign);
        $this->assertEquals(['10.00', '10.00'], Invoice::where('status', 'open')->pluck('total')->all());
    }

    public function test_a_campaign_with_a_payment_cannot_be_reopened(): void
    {
        $campaign = $this->campaign();
        $this->order($campaign, $this->member('Ann'), [$this->member('Ben')]);
        $this->close($campaign);
        $invoice = Invoice::sole();
        // A bank payment that hasn't cleared counts too.
        Payment::create(['invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'amount' => 5, 'status' => Payment::STATUS_PENDING, 'payment_method' => 'ach', 'paid_at' => now()]);

        $this->actingAs($this->admin())->post("/admin/purim-baskets/{$campaign->id}/reopen")->assertSessionHas('error');

        $this->assertSame('open', $invoice->refresh()->status);
        $this->assertNotNull($campaign->refresh()->closed_at);
    }

    // --- The member portal

    public function test_a_member_orders_changes_and_cancels(): void
    {
        [$ann, $ben, $cara] = array_map($this->member(...), ['Ann', 'Ben', 'Cara']);
        $campaign = $this->campaign();
        $user = $this->login($ann);

        $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['recipient_ids' => [$ben->id]]))->assertSessionHas('success');
        $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['recipient_ids' => [$cara->id]]))->assertSessionHas('success');
        $this->assertSame([$cara->id], BasketOrder::sole()->gifts()->pluck('member_id')->all());

        $this->actingAs($user)->get('/member/purim-baskets')->assertInertia(fn (Assert $page) => $page->has('campaigns', 1)->where('campaigns.0.has_order', true));
        $this->actingAs($user)->delete("/member/purim-baskets/{$campaign->id}")->assertSessionHas('success');
        $this->assertSame(0, BasketOrder::count());
    }

    public function test_members_cannot_order_nothing_themselves_or_someone_off_the_list(): void
    {
        $ann = $this->member('Ann');
        $former = $this->member('Former', ['member_type' => 'former']);
        $campaign = $this->campaign();
        $user = $this->login($ann);

        foreach ([[], [$ann->id], [$former->id]] as $ids) {
            $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['recipient_ids' => $ids]))->assertSessionHas('error');
        }
        $this->assertSame(0, BasketOrder::count());
    }

    public function test_members_cannot_order_after_the_last_day_or_once_closed_or_before_opening(): void
    {
        [$ann, $ben] = array_map($this->member(...), ['Ann', 'Ben']);
        $user = $this->login($ann);
        $closed = $this->campaign();
        $this->close($closed);

        foreach ([$this->campaign(['closes_on' => '2027-02-28']), $this->campaign(['is_open' => false]), $closed] as $campaign) {
            $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['recipient_ids' => [$ben->id]]))->assertSessionHas('error');
            $this->actingAs($user)->get("/member/purim-baskets/{$campaign->id}")->assertNotFound();
        }
        $this->assertSame(0, BasketOrder::count());
    }

    public function test_members_who_are_not_in_the_directory_are_not_named(): void
    {
        [$ann, $ben, $private] = array_map($this->member(...), ['Ann', 'Ben', 'Private']);
        $private->forceFill(['directory_choices' => ['listed' => false]])->save();
        $campaign = $this->campaign();
        $user = $this->login($ann);

        $this->actingAs($user)->get("/member/purim-baskets/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->where('people', [['id' => $ben->id, 'name' => 'Ben Test']])
            ->where('everyone', 2));
        $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['recipient_ids' => [$private->id]]))->assertSessionHas('error');

        // Sending to everyone reaches them, still without naming them.
        $this->actingAs($user)->post("/member/purim-baskets/{$campaign->id}", $this->choices(['send_to_all' => true]))->assertSessionHas('success');
        $this->close($campaign);
        $this->assertSame(['The Tests'], $this->sendersTo($campaign, $private));
        $this->actingAs($user)->get("/member/purim-baskets/{$campaign->id}")->assertOk()->assertDontSee('Private Test')
            ->assertInertia(fn (Assert $page) => $page->where('order.count', 2)->where('order.recipients', []));
    }

    public function test_a_member_is_not_told_who_is_sending_to_them_before_closing(): void
    {
        [$ann, $ben] = array_map($this->member(...), ['Ann', 'Ben']);
        $campaign = $this->campaign();
        $this->order($campaign, $ann, [$ben]);
        $this->order($campaign, $ben, reciprocate: true);
        $user = $this->login($ben);

        $this->actingAs($user)->get("/member/purim-baskets/{$campaign->id}")->assertInertia(fn (Assert $page) => $page->where('order.returned', [])->where('order.count', 0));
        $this->close($campaign);
        $this->actingAs($user)->get("/member/purim-baskets/{$campaign->id}")->assertInertia(fn (Assert $page) => $page->where('order.returned.0.name', 'Ann Test')->where('order.total', 5));
    }

    // --- The office

    public function test_the_office_sets_up_a_campaign_and_prices_lock_once_someone_orders(): void
    {
        $admin = $this->admin();
        $account = $this->campaign()->gl_account_id;
        $data = ['name' => 'Purim 5788', 'description' => null, 'greeting' => null, 'closes_on' => '2028-03-01', 'price' => 6, 'all_price' => null, 'gl_account_id' => $account, 'left_out' => [], 'is_open' => true];

        $this->actingAs($admin)->post('/admin/purim-baskets', [...$data, 'gl_account_id' => null, 'all_price' => 5])->assertSessionHasErrors(['gl_account_id', 'all_price']);
        $this->actingAs($admin)->post('/admin/purim-baskets', $data)->assertSessionHasNoErrors();
        $campaign = BasketCampaign::where('name', 'Purim 5788')->sole();

        $this->order($campaign, $this->member('Ann'), [$this->member('Ben')]);
        $this->actingAs($admin)->put("/admin/purim-baskets/{$campaign->id}", [...$data, 'name' => 'Purim', 'price' => 99])->assertSessionHasNoErrors();
        $this->assertSame(['Purim', '6.00'], [$campaign->refresh()->name, $campaign->price]);

        $this->actingAs($admin)->delete("/admin/purim-baskets/{$campaign->id}")->assertSessionHas('error');
        $this->assertModelExists($campaign);
    }

    public function test_the_campaign_page_shows_totals_before_and_after_closing(): void
    {
        [$ann, $ben] = array_map($this->member(...), ['Ann', 'Ben']);
        $mourner = $this->member('Mourner');
        $campaign = $this->campaign(['left_out' => [$mourner->id]]);
        $this->order($campaign, $ann, [$ben]);
        $this->order($campaign, $ben, reciprocate: true);
        $admin = $this->admin();

        $check = fn () => $this->actingAs($admin)->get("/admin/purim-baskets/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->has('people', 2)->has('senders', 3)
            ->where('orders.0.chosen', 1)->where('orders.0.total', 5)
            ->where('orders.1.returned', 1)->where('orders.1.total', 5));
        $check();
        $this->close($campaign);
        $check();

        foreach (['', '/create', "/{$campaign->id}/edit"] as $page) {
            $this->actingAs($admin)->get('/admin/purim-baskets'.$page)->assertOk();
        }
    }

    public function test_only_fundraising_staff_get_in(): void
    {
        $campaign = $this->campaign();
        $user = $this->login($this->member('Ann'));

        $this->actingAs($user)->get('/admin/purim-baskets')->assertForbidden();
        $this->actingAs($user)->get("/admin/purim-baskets/{$campaign->id}/labels")->assertForbidden();
    }

    // --- Labels and cards

    public function test_labels_and_cards_wait_for_closing(): void
    {
        $campaign = $this->campaign();
        $this->order($campaign, $this->member('Ann'), [$this->member('Ben')]);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/admin/purim-baskets/{$campaign->id}/labels")->assertNotFound();
        $this->close($campaign);
        foreach (['labels', 'cards'] as $print) {
            $response = $this->actingAs($admin)->get("/admin/purim-baskets/{$campaign->id}/{$print}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_labels_and_cards_list_every_sender_for_each_recipient(): void
    {
        // More senders than one label or one card holds.
        $senders = collect(range(1, 300))->map(fn (int $n) => sprintf('Family%03d', $n));
        $recipients = collect([
            ['name' => 'Ben Test', 'address' => ['1 Main Street', 'Springfield, NJ 07081'], 'senders' => $senders->all()],
            ['name' => 'Cara Test', 'address' => [], 'senders' => ['Solo']],
        ]);

        foreach ([app(BasketPdf::class)->labels($recipients), app(BasketPdf::class)->cards($this->campaign(), $recipients)] as $pdf) {
            $text = $this->text($pdf);
            preg_match_all('/Family\d{3}/', $text, $found);
            $this->assertEqualsCanonicalizing($senders->all(), $found[0]);
            $this->assertSame(1, substr_count($text, 'Solo'));
            $this->assertStringContainsString('1 of ', $text);
        }
    }

    public function test_hebrew_is_put_in_drawing_order(): void
    {
        $this->assertSame('ןהכ דוד', VisualText::line('דוד כהן'));
        $this->assertSame('Ann • ןהכ דוד • Ben', VisualText::line('Ann • דוד כהן • Ben'));
        $this->assertSame('ביבא לת ,12 לצרה', VisualText::line('הרצל 12, תל אביב'));
        $this->assertSame('The Tests (5)', VisualText::line('The Tests (5)'));
        // Vowel points stay after their letter.
        $this->assertSame('םוֹלשָׁ', VisualText::line('שָׁלוֹם'));
    }
}
