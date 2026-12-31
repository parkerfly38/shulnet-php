<?php

namespace App\Http\Controllers;

use App\Models\Committee;
use App\Models\Event;
use App\Models\Member;
use App\Models\SmsBatch;
use App\Models\SmsMessage;
use App\Services\Events\ICalendar;
use App\Services\Sms\Audience;
use App\Services\Sms\Outbox;
use App\Services\Sms\SmsSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The office writes texts to members here, and sees what became of each one. */
class TextMessageController extends Controller
{
    /** How long after an event its registrants can still be chosen. */
    private const PAST_EVENT_DAYS = 30;

    public function __construct(private readonly Outbox $outbox) {}

    public function index(): Response
    {
        return Inertia::render('admin/text-messages/index', [
            'ready' => SmsSettings::ready(),
            'quietUntil' => SmsSettings::quietUntil()?->toIso8601String(),
            'timezone' => ICalendar::timezone(),
            'prefix' => $this->outbox->prefix(),
            'suffix' => $this->outbox->suffix(),
            'maxLength' => Outbox::MAX_LENGTH,
            'committees' => Committee::orderBy('name')->get(['id', 'name']),
            'events' => Event::whereHas('rsvps')
                ->where('event_start', '>=', now(ICalendar::timezone())->subDays(self::PAST_EVENT_DAYS)->toDateString())
                ->orderBy('event_start')->limit(200)->get(['id', 'name', 'event_start'])
                ->map(fn (Event $event) => ['id' => $event->id, 'name' => $event->name, 'date' => Carbon::parse($event->event_start)->toDateString()]),
            'batches' => SmsBatch::withCount($this->counts())->latest('id')->paginate(20)->through($this->summary(...)),
        ]);
    }

    /** How many people a text would reach, before it is sent. */
    public function count(Request $request): JsonResponse
    {
        $audience = $this->audience($request);
        $members = $audience->members()->pluck('id');
        $recipients = $this->outbox->recipients($audience);

        return response()->json([
            'members' => $members->count(),
            'texts' => $recipients->count(),
            'guests' => $audience->guests(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['body' => 'required|string|max:'.Outbox::MAX_LENGTH]);

        if (! SmsSettings::ready()) {
            return back()->with('error', __('Text messages are not set up.'));
        }

        $batch = $this->outbox->send($this->audience($request), $request->string('body')->trim()->toString(), $request->user());

        return $batch === null
            ? back()->with('error', __('Nobody in this group has agreed to texts, so nothing was sent.'))
            : redirect()->route('text-messages.show', $batch);
    }

    /** One text the office sent, person by person. */
    public function show(SmsBatch $smsBatch): Response
    {
        return Inertia::render('admin/text-messages/log', [
            'batch' => $this->summary($smsBatch->loadCount($this->counts())),
            'quietUntil' => SmsSettings::quietUntil()?->toIso8601String(),
            'timezone' => ICalendar::timezone(),
            'filters' => ['status' => null, 'member' => null],
            'messages' => $smsBatch->messages()->with('member:id,first_name,last_name')->orderBy('id')->paginate(50)->through($this->row(...)),
        ]);
    }

    /** Every text, the automatic reminders included, newest first. */
    public function log(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(SmsMessage::STATUSES)],
            'member' => 'nullable|integer|exists:members,id',
        ]) + ['status' => null, 'member' => null];

        return Inertia::render('admin/text-messages/log', [
            'batch' => null,
            'quietUntil' => SmsSettings::quietUntil()?->toIso8601String(),
            'timezone' => ICalendar::timezone(),
            'filters' => ['status' => $filters['status'], 'member' => $filters['member']
                ? Member::find($filters['member'], ['id', 'first_name', 'last_name']) : null],
            'messages' => SmsMessage::with('member:id,first_name,last_name')
                ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
                ->when($filters['member'], fn ($q, $id) => $q->where('member_id', $id))
                ->latest('id')->paginate(50)->withQueryString()->through($this->row(...)),
        ]);
    }

    public function cancel(SmsBatch $smsBatch): RedirectResponse
    {
        $count = $this->outbox->cancel($smsBatch);

        return back()->with($count ? 'success' : 'error', $count
            ? __('Texts cancelled: :count', ['count' => $count])
            : __('These texts have already gone out.'));
    }

    private function audience(Request $request): Audience
    {
        $validated = $request->validate([
            'audience' => ['required', Rule::in(Audience::KINDS)],
            'committee_id' => 'required_if:audience,'.Audience::COMMITTEE.'|nullable|integer|exists:committees,id',
            'event_id' => 'required_if:audience,'.Audience::EVENT.'|nullable|integer|exists:event,id',
            'member_ids' => 'required_if:audience,'.Audience::CHOSEN.'|array|max:500',
            'member_ids.*' => 'integer',
        ], [
            'committee_id.*' => __('Choose a committee.'),
            'event_id.*' => __('Choose an event.'),
            'member_ids.required_if' => __('Choose at least one member.'),
        ]);

        return new Audience($validated['audience'], match ($validated['audience']) {
            Audience::COMMITTEE => (int) $validated['committee_id'],
            Audience::EVENT => (int) $validated['event_id'],
            default => null,
        }, $validated['member_ids'] ?? []);
    }

    /** @return array<string, mixed> for withCount() */
    private function counts(): array
    {
        $in = fn (string ...$statuses) => fn ($q) => $q->whereIn('status', $statuses);

        return [
            'messages as total',
            'messages as waiting' => $in(SmsMessage::QUEUED, SmsMessage::SENDING),
            'messages as sent' => $in(SmsMessage::SENT),
            'messages as delivered' => $in(SmsMessage::DELIVERED),
            'messages as failed' => $in(SmsMessage::FAILED, SmsMessage::UNDELIVERED),
            'messages as not_sent' => $in(SmsMessage::SKIPPED, SmsMessage::CANCELLED),
        ];
    }

    private function summary(SmsBatch $batch): array
    {
        return $batch->only(['id', 'body', 'audience', 'audience_name', 'created_by_name', 'total', 'waiting', 'sent', 'delivered', 'failed', 'not_sent'])
            + ['created_at' => $batch->created_at->toIso8601String()];
    }

    private function row(SmsMessage $message): array
    {
        return $message->only(['id', 'sms_batch_id', 'member_id', 'phone', 'kind', 'body', 'status', 'error'])
            + [
                'member' => trim("{$message->member->first_name} {$message->member->last_name}"),
                'at' => ($message->sent_at ?? $message->created_at)->toIso8601String(),
            ];
    }
}
