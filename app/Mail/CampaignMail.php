<?php

namespace App\Mail;

use App\Models\CampaignEmail;
use App\Models\EmailCampaign;
use App\Models\Member;
use App\Services\EmailDelivery\DeliverySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * One email campaign (newsletter) message to one subscriber. It carries the subscriber's
 * unsubscribe address, also sent as List-Unsubscribe headers so mail apps can offer one-click unsubscribe.
 * The delivery token comes back in the mail provider's reports (App\Services\EmailDelivery).
 */
class CampaignMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public EmailCampaign $campaign,
        public CampaignEmail $campaignEmail,
        public Member $member,
        public string $unsubscribeUrl,
        public string $deliveryToken,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->campaignEmail->subject, metadata: ['delivery' => $this->deliveryToken]);
    }

    public function headers(): Headers
    {
        $track = DeliverySettings::tracking() ? 'true' : 'false';

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            // Symfony turns this into the provider's own switch, so an account that tracks by default doesn't.
            'X-Track' => "opens={$track}; clicks={$track}",
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.campaign', with: [
            'content' => $this->campaignEmail->content,
        ]);
    }
}
