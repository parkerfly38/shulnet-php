# Text messages (`App\Services\Sms`)

Texts members through Twilio (issue #95).

| Class | Does |
|---|---|
| `SmsSettings` | The Twilio account and quiet hours, from Settings → Integrations |
| `PhoneNumber` | `normalize()` turns a number as people write it into `+12125550123`, or null |
| `Consents` | Who may be texted, and at which number. `optIn()`, `optOut()`, and `stop()` and `start()` for keywords |
| `Audience` | Who a text is meant for: all members, a committee, an event's registrants, or chosen members |
| `Outbox` | Queues texts. `send()` for the office, `remind()` for one reminder |
| `Sender` | Hands queued texts to Twilio |
| `TwilioClient` | The API call and the webhook signature check. The only class that talks to Twilio |

Command: `sms:send` (every minute). Nothing is sent during a web request.
Screens: `TextMessageController` (`/admin/text-messages`, Text messages permission), and `TextConsentController` for the
form on the member page and in My Information.
Webhooks: `TwilioWebhookController`: `/webhooks/twilio/incoming` for replies and `/webhooks/twilio/status/{id}` for
delivery reports. Requests without a valid Twilio signature are refused.

To send a reminder from another module, call `Outbox::remind()`. It returns null when the member may not be texted.

## Rules

- Off until the office turns it on.
- Nobody is texted without agreeing. Consent is checked when a text is queued and again just before it is sent.
- A member agrees for one number (`sms_consents`). Changing the phone on the member record doesn't change it.
- STOP is about the number (`sms_stops`) and overrides everyone's consent for it. Only START from that phone lifts it;
  the office and the member portal can't.
- START is agreement for every living member with that number who hasn't chosen before.
- One text per phone, so a household that shares one gets it once. Deceased members get none.
- Event guests with no member record can't agree to texts, so they get none. The screen counts them.
- Quiet hours are in the `site_timezone` setting's time and hold every text, with no exception.
- A text still waiting after 24 hours is skipped, since the news is old.
- `sms_messages` has one row per recipient, claimed before it is sent. If Twilio doesn't answer, the text counts as
  failed and isn't tried again, since it may have arrived. If Twilio says to slow down, it goes back in the queue.
- Every text starts with the organization's name and ends with how to opt out.
