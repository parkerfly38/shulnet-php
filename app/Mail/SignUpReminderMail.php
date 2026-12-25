<?php

namespace App\Mail;

use App\Models\Form;
use App\Models\FormSlot;
use App\Models\Member;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** Reminds a member of the slots they took on a sign-up sheet. */
class SignUpReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  Collection<int, FormSlot>  $slots  soonest first */
    public function __construct(public Form $form, public Member $member, public Collection $slots) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Reminder: {$this->form->name}, {$this->slots->first()->date->format('F j')}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.sign-up-reminder', with: [
            'organization' => app(SettingsService::class)->organizationName(),
            'url' => route('member.sign-ups.show', $this->form),
        ]);
    }
}
