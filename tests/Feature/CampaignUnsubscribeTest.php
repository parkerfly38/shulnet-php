<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\CampaignMail;
use App\Models\CampaignEmail;
use App\Models\EmailCampaign;
use App\Models\EmailSetting;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CampaignUnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    private EmailCampaign $campaign;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->campaign = EmailCampaign::create(['name' => 'Weekly Bulletin', 'opt_in_type' => 'single', 'is_active' => true]);
        $this->member = Member::factory()->create(['email' => 'reader@example.com']);
        $this->campaign->subscribers()->attach($this->member->id, ['status' => 'confirmed', 'confirmed_at' => now()]);
    }

    private function subscriptionStatus(): string
    {
        return DB::table('campaign_subscriptions')
            ->where('email_campaign_id', $this->campaign->id)
            ->where('member_id', $this->member->id)
            ->value('status');
    }

    private function url(): string
    {
        return route('campaigns.unsubscribe.show', ['token' => $this->campaign->unsubscribeToken($this->member->id)]);
    }

    public function test_opening_the_link_asks_for_confirmation_and_changes_nothing(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertSee('reader@example.com')
            ->assertSee('Weekly Bulletin')
            ->assertSee('<form method="POST" action="'.url('campaigns/unsubscribe').'/', false);

        $this->assertSame('confirmed', $this->subscriptionStatus());
    }

    public function test_posting_unsubscribes_and_resubscribe_restores(): void
    {
        $token = $this->campaign->unsubscribeToken($this->member->id);

        $this->post(route('campaigns.unsubscribe.store', ['token' => $token]))
            ->assertOk()
            ->assertSee('You are unsubscribed');
        $this->assertSame('unsubscribed', $this->subscriptionStatus());

        $this->get($this->url())->assertSee('Changed your mind? Resubscribe');

        $this->post(route('campaigns.unsubscribe.resubscribe', ['token' => $token]))->assertOk();
        $this->assertSame('confirmed', $this->subscriptionStatus());
    }

    public function test_one_click_post_from_a_mail_app_returns_an_empty_200(): void
    {
        // No session or CSRF token: mail apps post straight to the List-Unsubscribe address.
        $this->post($this->url(), ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertContent('');

        $this->assertSame('unsubscribed', $this->subscriptionStatus());
    }

    public function test_guessed_or_tampered_tokens_are_refused(): void
    {
        $token = $this->campaign->unsubscribeToken($this->member->id);
        $tampered = substr($token, 0, -4).(substr($token, -4) === 'AAAA' ? 'BBBB' : 'AAAA');

        foreach (['1', 'not-a-token', $tampered] as $bad) {
            $this->get(route('campaigns.unsubscribe.show', ['token' => $bad]))->assertNotFound();
            $this->post(route('campaigns.unsubscribe.store', ['token' => $bad]))->assertNotFound();
        }

        $this->assertSame('confirmed', $this->subscriptionStatus());
    }

    public function test_a_token_for_someone_not_subscribed_is_refused(): void
    {
        $other = EmailCampaign::create(['name' => 'Other', 'opt_in_type' => 'single', 'is_active' => true]);

        $this->post(route('campaigns.unsubscribe.store', ['token' => $other->unsubscribeToken($this->member->id)]))
            ->assertNotFound();
    }

    public function test_old_id_links_no_longer_unsubscribe_and_explain_how_to(): void
    {
        $this->get("/campaigns/{$this->campaign->id}/unsubscribe/{$this->member->id}")
            ->assertOk()
            ->assertSee('This unsubscribe link has expired');

        $this->assertSame('confirmed', $this->subscriptionStatus());
    }

    public function test_sent_campaign_emails_carry_one_click_unsubscribe_headers(): void
    {
        Mail::fake();
        EmailSetting::set('provider', 'log');
        EmailSetting::set('from_address', 'office@shul.example');

        CampaignEmail::create(['campaign_id' => $this->campaign->id, 'subject' => 'This week', 'content' => '<p>Hi {member_name}</p>', 'status' => 'pending']);
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);

        $this->actingAs($admin)->post(route('campaigns.send', $this->campaign))->assertRedirect();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            $headers = $mail->headers()->text;
            $prefix = url('campaigns/unsubscribe').'/';
            $this->assertMatchesRegularExpression('#^<'.preg_quote($prefix, '#').'[A-Za-z0-9_-]+>$#', $headers['List-Unsubscribe']);
            $token = substr($headers['List-Unsubscribe'], strlen($prefix) + 1, -1);

            $html = $mail->render();

            return $mail->hasTo('reader@example.com')
                && EmailCampaign::idsFromUnsubscribeToken($token) === [$this->campaign->id, $this->member->id]
                && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
                && $mail->unsubscribeUrl === $prefix.$token
                && str_contains($html, $prefix.$token)
                && str_contains($html, 'Hi '.$this->member->first_name);
        });
    }
}
