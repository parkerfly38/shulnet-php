<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\FundraisingMail;
use App\Models\Donor;
use App\Models\EmailSetting;
use App\Models\FundraisingCampaign;
use App\Models\FundraisingUnsubscribe;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Pledge;
use App\Models\Setting;
use App\Models\User;
use App\Services\Fundraising\CampaignReportService;
use App\Services\Fundraising\PledgeService;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FundraisingTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(array $attributes = []): FundraisingCampaign
    {
        $campaign = FundraisingCampaign::create($attributes + [
            'name' => 'Kol Nidre Appeal',
            'goal_amount' => 10000,
            'status' => 'active',
            'starts_on' => now()->subMonth()->toDateString(),
        ]);
        $campaign->giftLevels()->createMany([
            ['name' => 'Chai', 'amount' => 180, 'sort_order' => 0],
            ['name' => 'Patron', 'amount' => 1800, 'sort_order' => 1],
        ]);

        return $campaign;
    }

    private function configureEmail(): void
    {
        foreach (['provider' => 'smtp', 'from_address' => 'office@shul.example', 'smtp_host' => 'smtp.shul.example', 'smtp_port' => '587'] as $key => $value) {
            EmailSetting::set($key, $value);
        }
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function pledgeFor(FundraisingCampaign $campaign, Member $member, array $data = []): Pledge
    {
        return app(PledgeService::class)->createPledge($campaign, $data + [
            'member_id' => $member->id,
            'amount' => 1000,
            'schedule' => 'one_time',
            'installments' => 1,
            'first_due_on' => now()->toDateString(),
        ]);
    }

    // A member's pledge is billed as one invoice per installment; uneven cents land on the first.
    public function test_member_pledge_is_billed_in_installments(): void
    {
        $campaign = $this->campaign();
        $member = Member::factory()->create();

        $pledge = $this->pledgeFor($campaign, $member, ['amount' => 100, 'schedule' => 'monthly', 'installments' => 3, 'first_due_on' => '2026-01-31']);

        $invoices = Invoice::where('invoiceable_type', Pledge::class)->where('invoiceable_id', $pledge->id)->orderBy('due_date')->get();
        $this->assertCount(3, $invoices);
        $this->assertSame(['33.34', '33.33', '33.33'], $invoices->pluck('total')->all());
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $invoices->map(fn ($i) => $i->due_date->toDateString())->all());
        $this->assertSame($pledge->id, $invoices->first()->items->first()->pledge_id);
        $this->assertSame('open', $invoices->first()->status);
    }

    // Paying a pledge invoice from the invoice screen records a gift and settles the pledge.
    public function test_paying_a_pledge_invoice_records_a_gift(): void
    {
        $campaign = $this->campaign();
        $pledge = $this->pledgeFor($campaign, Member::factory()->create(), ['amount' => 500]);
        $invoice = $pledge->invoiceItems()->first()->invoice;

        $this->actingAs($this->admin())
            ->post("/admin/invoices/{$invoice->id}/mark-as-paid", ['payment_method' => 'check'])
            ->assertSessionHasNoErrors();

        $gift = Gift::sole();
        $this->assertSame('500.00', $gift->amount);
        $this->assertSame('check', $gift->method);
        $this->assertSame($pledge->id, $gift->pledge_id);
        $this->assertSame('fulfilled', $pledge->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    // Recording a payment on the pledge pays its invoices oldest first, so both stay in step.
    public function test_office_payment_on_a_pledge_pays_its_invoices(): void
    {
        $campaign = $this->campaign();
        $pledge = $this->pledgeFor($campaign, Member::factory()->create(), ['amount' => 300, 'schedule' => 'monthly', 'installments' => 3]);

        $this->actingAs($this->admin())
            ->post("/admin/fundraising/pledges/{$pledge->id}/payments", [
                'amount' => 150, 'method' => 'check', 'received_on' => now()->toDateString(), 'reference' => '1042',
            ])->assertSessionHasNoErrors();

        $invoices = Invoice::where('invoiceable_id', $pledge->id)->orderBy('due_date')->get();
        $this->assertSame(['paid', 'partial', 'open'], $invoices->pluck('status')->all());
        $this->assertSame(150.0, $pledge->fresh()->paid_amount);
        $this->assertSame(150.0, $pledge->fresh()->balance);
        $this->assertSame(2, Gift::count());
        $this->assertSame('1042', Gift::first()->reference);
    }

    public function test_gift_from_a_new_non_member_creates_a_donor(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/gifts", [
            'new_donor' => ['first_name' => 'Ruth', 'last_name' => 'Adler', 'email' => 'ruth@example.org'],
            'amount' => 250,
            'benefit_value' => 50,
            'method' => 'cash',
            'received_on' => now()->toDateString(),
            'dedication_type' => 'memory',
            'dedication_name' => 'Esther Adler',
        ])->assertSessionHasNoErrors();

        $gift = Gift::with('donor')->sole();
        $this->assertSame('Ruth Adler', $gift->giver_name);
        $this->assertSame('In memory of Esther Adler', $gift->dedication_text);
        $this->assertSame(200.0, $gift->deductible_amount);
        $this->assertNull($gift->member_id);
    }

    public function test_cancelling_a_pledge_cancels_its_unpaid_invoices(): void
    {
        $campaign = $this->campaign();
        $pledge = $this->pledgeFor($campaign, Member::factory()->create(), ['amount' => 200, 'schedule' => 'monthly', 'installments' => 2]);
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 100, 'method' => 'cash'], $pledge);

        $this->actingAs($this->admin())->post("/admin/fundraising/pledges/{$pledge->id}/cancel")->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $pledge->fresh()->status);
        $this->assertSame(['paid', 'cancelled'], Invoice::where('invoiceable_id', $pledge->id)->orderBy('due_date')->pluck('status')->all());
        $this->assertSame(1, Gift::count(), 'money already received stays recorded');
    }

    public function test_summary_counts_levels_participation_and_aging(): void
    {
        Carbon::setTestNow('2026-06-15');
        $campaign = $this->campaign();
        [$a, $b] = Member::factory()->count(2)->create(['member_type' => 'member']);
        Member::factory()->create(['member_type' => 'member', 'deceased' => true]);

        $this->pledgeFor($campaign, $a, ['amount' => 1800, 'schedule' => 'monthly', 'installments' => 3, 'first_due_on' => '2026-03-01']);
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 200, 'method' => 'check'], null, ['donor_id' => Donor::create(['first_name' => 'Al', 'last_name' => 'Ng'])->id]);

        $reports = app(CampaignReportService::class);
        $summary = $reports->summary($campaign);

        $this->assertSame(1800.0, $summary['pledged']);
        $this->assertSame(200.0, $summary['raised']);
        $this->assertSame(2000.0, $summary['committed']);
        $this->assertSame(2, $summary['donor_count']);
        $this->assertSame(50.0, $summary['participation_rate'], 'one of two living members');
        $this->assertSame(1, collect($summary['by_level'])->firstWhere('level', 'Patron')['donors']);
        $this->assertSame(1, collect($summary['by_level'])->firstWhere('level', 'Chai')['donors']);
        $this->assertSame([$b->id], $reports->notYetGiven($campaign)->pluck('id')->all());

        // Installments of 600 were due Mar 1, Apr 1, May 1: 106, 75 and 45 days late.
        $aging = $reports->pledgeAging($campaign);
        $this->assertSame(['current' => 0.0, '1_30' => 0.0, '31_60' => 600.0, '61_90' => 600.0, 'over_90' => 600.0], $aging['totals']);

        Carbon::setTestNow();
    }

    public function test_lapsed_donors_gave_to_the_comparison_campaign_only(): void
    {
        $last = $this->campaign(['name' => 'Appeal 5786', 'status' => 'closed']);
        $now = $this->campaign(['name' => 'Appeal 5787', 'compare_campaign_id' => $last->id]);
        [$stayed, $lapsed] = Member::factory()->count(2)->create();

        foreach ([$stayed, $lapsed] as $m) {
            app(PledgeService::class)->recordOfficeGift($last, ['amount' => 100, 'method' => 'cash'], null, ['member_id' => $m->id]);
        }
        app(PledgeService::class)->recordOfficeGift($now, ['amount' => 150, 'method' => 'cash'], null, ['member_id' => $stayed->id]);

        $reports = app(CampaignReportService::class);
        $this->assertSame(['m'.$lapsed->id], $reports->lapsed($now->fresh())->pluck('key')->all());
        $this->assertSame(50.0, $reports->comparison($now->fresh())['retention_rate']);
    }

    public function test_campaign_dashboard_renders(): void
    {
        $campaign = $this->campaign();
        $this->pledgeFor($campaign, Member::factory()->create());

        $this->actingAs($this->admin())->get("/admin/fundraising/{$campaign->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/fundraising/show')
                ->where('summary.pledged', 1000)
                ->has('pledges', 1));

        $this->actingAs($this->admin())->get('/admin/fundraising')->assertOk();
    }

    public function test_create_campaign_with_gift_levels(): void
    {
        $this->actingAs($this->admin())->post('/admin/fundraising', [
            'name' => 'Capital Campaign',
            'goal_amount' => 500000,
            'status' => 'draft',
            'is_public' => true,
            'gift_levels' => [['name' => 'Builder', 'amount' => 5000], ['name' => 'Pillar', 'amount' => 25000]],
        ])->assertRedirect();

        $campaign = FundraisingCampaign::sole();
        $this->assertSame('capital-campaign', $campaign->slug);
        $this->assertSame(['Builder', 'Pillar'], $campaign->giftLevels->pluck('name')->all());
    }

    public function test_fundraising_needs_the_fundraising_permission(): void
    {
        $member = User::factory()->create(['roles' => [UserRole::Member]]);
        $this->actingAs($member)->get('/admin/fundraising')->assertForbidden();

        $officeStaff = User::factory()->create(['roles' => [UserRole::SynagogueAdmin]]);
        $this->actingAs($officeStaff)->get('/admin/fundraising')->assertOk();
    }

    public function test_thank_yous_are_emailed_and_marked(): void
    {
        Mail::fake();
        $this->configureEmail();
        $campaign = $this->campaign();
        $member = Member::factory()->create(['email' => 'giver@example.org']);
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 180, 'method' => 'check'], null, ['member_id' => $member->id]);

        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/thank-yous")->assertSessionHasNoErrors();

        Mail::assertSent(FundraisingMail::class, fn ($mail) => $mail->hasTo('giver@example.org')
            && str_contains($mail->body, 'Kol Nidre Appeal') && $mail->pdfContent !== null);
        $this->assertNotNull(Gift::sole()->thanked_at);
    }

    public function test_appeal_goes_to_members_who_have_not_given(): void
    {
        Mail::fake();
        $this->configureEmail();
        $campaign = $this->campaign();
        $gave = Member::factory()->create(['member_type' => 'member']);
        $notYet = Member::factory()->create(['member_type' => 'member', 'first_name' => 'Dana']);
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 50, 'method' => 'cash'], null, ['member_id' => $gave->id]);

        $payload = ['audience' => 'not_given', 'subject' => 'Please join us', 'body' => 'Dear {{first_name}}, <b>thank you</b>.'];

        $this->actingAs($this->admin())->postJson("/admin/fundraising/{$campaign->id}/appeals/preview", $payload)
            ->assertOk()->assertJson(['count' => 1]);

        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/appeals", $payload)->assertRedirect();

        Mail::assertSent(FundraisingMail::class, 1);
        Mail::assertSent(FundraisingMail::class, fn ($mail) => $mail->hasTo($notYet->email)
            && str_contains($mail->body, 'Dear Dana')
            && str_contains($mail->body, '&lt;b&gt;'), );
        $this->assertSame(1, $campaign->appeals()->sole()->sent_count);
    }

    public function test_appeal_has_an_unsubscribe_link_and_headers(): void
    {
        Mail::fake();
        $this->configureEmail();
        $campaign = $this->campaign();
        $member = Member::factory()->create(['member_type' => 'member']);

        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/appeals", [
            'audience' => 'all_members', 'subject' => 'Please give', 'body' => 'Hello',
        ])->assertRedirect();

        Mail::assertSent(FundraisingMail::class, function (FundraisingMail $mail) use ($member) {
            $headers = $mail->headers()->text;
            $token = str($mail->unsubscribeUrl)->afterLast('/unsubscribe/')->toString();

            return FundraisingUnsubscribe::emailFromToken($token) === mb_strtolower($member->email)
                && str_contains($mail->body, e($mail->unsubscribeUrl))
                && $headers['List-Unsubscribe'] === '<'.$mail->unsubscribeUrl.'>'
                && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
    }

    public function test_unsubscribe_link_asks_first_then_unsubscribes_and_can_be_undone(): void
    {
        $token = FundraisingUnsubscribe::token('Dana@Example.com');

        // Opening the link (as a mail scanner would) changes nothing.
        $this->get("/fundraising/unsubscribe/{$token}")->assertOk()->assertSee('Stop fundraising appeals?')->assertSee('dana@example.com');
        $this->assertFalse(FundraisingUnsubscribe::isUnsubscribed('dana@example.com'));

        // No CSRF token: mail apps post here directly.
        $this->post("/fundraising/unsubscribe/{$token}")->assertOk()->assertSee('You are unsubscribed');
        $this->assertTrue(FundraisingUnsubscribe::isUnsubscribed('DANA@example.com'));

        $this->post("/fundraising/unsubscribe/{$token}/resubscribe")->assertOk()->assertSee('You are subscribed again');
        $this->assertFalse(FundraisingUnsubscribe::isUnsubscribed('dana@example.com'));

        $this->post("/fundraising/unsubscribe/{$token}", ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertContent('');
        $this->assertTrue(FundraisingUnsubscribe::isUnsubscribed('dana@example.com'));
    }

    public function test_bad_unsubscribe_token_is_not_found(): void
    {
        $this->get('/fundraising/unsubscribe/not-a-real-token')->assertNotFound();
        $this->post('/fundraising/unsubscribe/'.rtrim(strtr(base64_encode('{"iv":"x"}'), '+/', '-_'), '='))->assertNotFound();
        $this->assertSame(0, FundraisingUnsubscribe::count());
    }

    public function test_unsubscribed_people_are_left_out_of_appeals_but_still_get_receipts(): void
    {
        Mail::fake();
        $this->configureEmail();
        $campaign = $this->campaign();
        $stays = Member::factory()->create(['member_type' => 'member']);
        $leaves = Member::factory()->create(['member_type' => 'member']);
        FundraisingUnsubscribe::unsubscribe(strtoupper($leaves->email));

        $payload = ['audience' => 'all_members', 'subject' => 'Please give', 'body' => 'Hello'];
        $this->actingAs($this->admin())->postJson("/admin/fundraising/{$campaign->id}/appeals/preview", $payload)
            ->assertOk()->assertJson(['count' => 1, 'unsubscribed' => 1]);
        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/appeals", $payload)->assertRedirect();

        Mail::assertSent(FundraisingMail::class, 1);
        Mail::assertSent(FundraisingMail::class, fn ($mail) => $mail->hasTo($stays->email));

        // A thank-you for their own gift still goes out.
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 50, 'method' => 'cash'], null, ['member_id' => $leaves->id]);
        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/thank-yous")->assertSessionHasNoErrors();
        Mail::assertSent(FundraisingMail::class, fn ($mail) => $mail->hasTo($leaves->email) && $mail->unsubscribeUrl === null);
    }

    public function test_email_without_email_settings_says_so(): void
    {
        $campaign = $this->campaign();
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 18, 'method' => 'cash'], null, ['member_id' => Member::factory()->create()->id]);

        $this->actingAs($this->admin())->post("/admin/fundraising/{$campaign->id}/thank-yous")
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'Email is not set up'));
        $this->assertNull(Gift::sole()->thanked_at);
    }

    public function test_tax_receipts_print_and_exports_download(): void
    {
        $campaign = $this->campaign();
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 360, 'method' => 'check', 'received_on' => '2026-03-01'], null, ['member_id' => Member::factory()->create()->id]);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/fundraising/tax-receipts?year=2026')
            ->assertInertia(fn ($page) => $page->has('givers', 1)->where('givers.0.total', 360));

        $this->actingAs($admin)->get('/admin/fundraising/tax-receipts/print?year=2026')
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $csv = $this->actingAs($admin)->get("/admin/fundraising/{$campaign->id}/export?type=gifts")->assertOk()->streamedContent();
        $this->assertStringContainsString('360', $csv);
    }

    public function test_public_page_takes_an_online_gift(): void
    {
        Mail::fake();
        $this->configureEmail();
        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        $campaign = $this->campaign(['is_public' => true]);

        $this->mock(PaymentService::class, function ($mock) {
            $mock->shouldReceive('getActiveProcessor')->andReturn('stripe');
            $mock->shouldReceive('processPayment')->once()->withArgs(fn ($amount) => $amount === 180.0)
                ->andReturn(['success' => true, 'transaction_id' => 'pi_123']);
        });

        $this->get("/give/{$campaign->slug}")->assertOk()->assertInertia(fn ($page) => $page->component('give/show')->where('payment.enabled', true));

        $this->post("/give/{$campaign->slug}", [
            'amount' => 180, 'first_name' => 'Noa', 'last_name' => 'Katz', 'email' => 'noa@example.org', 'payment_method_id' => 'pm_x',
        ])->assertRedirect("/give/{$campaign->slug}")->assertSessionHas('gift_thanks');

        $gift = Gift::with('donor')->sole();
        $this->assertSame('online', $gift->method);
        $this->assertSame('pi_123', $gift->reference);
        $this->assertSame('noa@example.org', $gift->donor->email);
        $this->assertNotNull($gift->thanked_at, 'the receipt went out');
        Mail::assertSent(FundraisingMail::class);
    }

    public function test_public_page_is_hidden_unless_public(): void
    {
        $campaign = $this->campaign(['is_public' => false]);
        $this->get("/give/{$campaign->slug}")->assertNotFound();

        $draft = $this->campaign(['name' => 'Draft', 'is_public' => true, 'status' => 'draft']);
        $this->get("/give/{$draft->slug}")->assertNotFound();
    }

    public function test_public_gift_is_refused_when_online_payments_are_off(): void
    {
        $campaign = $this->campaign(['is_public' => true]);

        $this->post("/give/{$campaign->slug}", ['amount' => 50, 'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@b.org'])
            ->assertSessionHas('error');
        $this->assertSame(0, Gift::count());
    }

    public function test_widget_shows_progress(): void
    {
        $campaign = $this->campaign(['is_public' => true]);
        app(PledgeService::class)->recordOfficeGift($campaign, ['amount' => 2500, 'method' => 'cash'], null, ['donor_id' => Donor::create(['first_name' => 'X', 'last_name' => 'Y'])->id]);

        $this->get("/give/{$campaign->slug}/widget")->assertOk()->assertSee('25%')->assertSee('Kol Nidre Appeal');
    }

    public function test_member_can_pledge_from_the_portal(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create(['roles' => [UserRole::Member]]);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post('/member/pledges', [
            'campaign_id' => $campaign->id, 'amount' => 360, 'schedule' => 'monthly', 'installments' => 2,
        ])->assertRedirect('/member/pledges');

        $this->assertSame(2, Invoice::where('member_id', $member->id)->count());

        $this->actingAs($user)->get('/member/pledges')->assertOk()
            ->assertInertia(fn ($page) => $page->has('pledges', 1)->where('pledges.0.amount', 360)->has('campaigns', 1));
    }

    // Online invoice payments now spread over the lines too, so pledge lines paid online record gifts.
    public function test_apply_payment_spreads_over_lines(): void
    {
        $campaign = $this->campaign();
        $pledge = $this->pledgeFor($campaign, Member::factory()->create(), ['amount' => 100]);
        $invoice = $pledge->invoiceItems()->first()->invoice;

        $payment = Payment::create(['invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'amount' => 40, 'payment_method' => 'stripe', 'status' => 'completed', 'transaction_id' => 'pi_9', 'paid_at' => now()]);
        $invoice->applyPayment($payment);

        $this->assertSame('40.00', $invoice->items()->first()->amount_paid);
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('online', Gift::sole()->method);
        $this->assertSame('active', $pledge->fresh()->status);
    }
}
