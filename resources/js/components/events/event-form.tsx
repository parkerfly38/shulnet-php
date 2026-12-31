import { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Calendar as CalendarIcon, Clock, Globe, MapPin, Repeat, Ticket, Type } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { describeRule, Frequency, RecurrenceRule, WEEKDAYS, weekdayCode, weekdayPositionLabel } from '@/lib/recurrence';

export interface CalendarOption {
    id: number;
    name: string;
    members_only: boolean;
    public: boolean;
}

export interface EventFormValues {
    calendar_id: string;
    title: string;
    tagline: string;
    description: string;
    start_date: string;
    start_time: string;
    end_date: string;
    end_time: string;
    all_day: boolean;
    location: string;
    members_only: boolean;
    public: boolean;
    registration_required: boolean;
    registration_starts: string;
    registration_ends: string;
    maxrsvp: string;
    allow_guests: boolean;
    max_guests: string;
    repeat: boolean;
    frequency: Frequency;
    interval: string;
    by_day: string[];
    monthly_mode: 'day_of_month' | 'weekday';
    ends: 'until' | 'count';
    until: string;
    count: string;
    scope: 'this' | 'all';
}

/** Form values from an existing event (as EventController::formData sends it), or blank for a new one. */
export function initialEventValues(event?: Partial<Omit<EventFormValues, 'maxrsvp' | 'max_guests'>> & { series?: (RecurrenceRule & { occurrences: number }) | null; maxrsvp?: number | string | null; max_guests?: number | string | null }, calendarId = ''): EventFormValues {
    const series = event?.series ?? null;
    return {
        calendar_id: event?.calendar_id ? String(event.calendar_id) : calendarId,
        title: event?.title ?? '',
        tagline: event?.tagline ?? '',
        description: event?.description ?? '',
        start_date: event?.start_date ?? '',
        start_time: event?.start_time ?? '',
        end_date: event?.end_date ?? '',
        end_time: event?.end_time ?? '',
        all_day: event?.all_day ?? false,
        location: event?.location ?? '',
        members_only: event?.members_only ?? false,
        public: event?.public ?? true,
        registration_required: event?.registration_required ?? false,
        registration_starts: event?.registration_starts ?? '',
        registration_ends: event?.registration_ends ?? '',
        maxrsvp: event?.maxrsvp != null ? String(event.maxrsvp) : '',
        allow_guests: event?.allow_guests ?? false,
        max_guests: event?.max_guests != null ? String(event.max_guests) : '',
        repeat: !!series,
        frequency: series?.frequency ?? 'weekly',
        interval: String(series?.interval ?? 1),
        by_day: series?.by_day ?? [],
        monthly_mode: series?.monthly_mode ?? 'day_of_month',
        ends: series?.count ? 'count' : 'until',
        until: series?.until ?? '',
        count: series?.count ? String(series.count) : '',
        scope: 'this',
    };
}

interface Props {
    calendars: CalendarOption[];
    initial: EventFormValues;
    /** POST for a new event, PUT for an existing one. */
    action: { method: 'post' | 'put'; url: string };
    /** Set when editing an occurrence of a repeating event. */
    series?: { occurrences: number; is_exception: boolean } | null;
    submitLabel: string;
}

export default function EventForm({ calendars, initial, action, series, submitLabel }: Props) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm<EventFormValues>(initial);
    const err = (key: string) => (errors as Record<string, string | undefined>)[key];

    const inSeries = !!series;
    const editingSeries = inSeries && data.scope === 'all';
    // The repeat rule can be set on a new or single event, or when editing the whole series.
    const showRepeat = !inSeries || editingSeries;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (action.method === 'post') post(action.url);
        else put(action.url);
    };

    const toggleDay = (code: string) => {
        // With no days chosen the start date's weekday is implied, so the first click adds to it.
        const startDay = weekdayCode(data.start_date);
        const current = data.by_day.length === 0 && startDay ? [startDay] : data.by_day;
        setData('by_day', current.includes(code) ? current.filter((d) => d !== code) : [...current, code]);
    };

    const rulePreview =
        data.repeat && data.start_date
            ? describeRule(
                  {
                      frequency: data.frequency,
                      interval: Number(data.interval) || 1,
                      by_day: data.by_day,
                      monthly_mode: data.monthly_mode,
                      until: data.ends === 'until' ? data.until || null : null,
                      count: data.ends === 'count' ? Number(data.count) || null : null,
                  },
                  data.start_date,
                  t,
              )
            : '';

    return (
        <form onSubmit={submit} className="space-y-6">
            {inSeries && (
                <Card className="border-blue-200 dark:border-blue-900">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Repeat className="h-5 w-5" />
                            {t('Repeating event')}
                        </CardTitle>
                        <CardDescription>{t('This event is one of :count in a series. What do you want to change?', { count: series!.occurrences })}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        <label className="flex items-start gap-2">
                            <input type="radio" name="scope" className="mt-1" checked={data.scope === 'this'} onChange={() => setData('scope', 'this')} />
                            <span>
                                <span className="font-medium">{t('This event only')}</span>
                                <span className="block text-sm text-muted-foreground">{t('Later changes to the whole series will leave this event as it is.')}</span>
                            </span>
                        </label>
                        <label className="flex items-start gap-2">
                            <input type="radio" name="scope" className="mt-1" checked={data.scope === 'all'} onChange={() => setData('scope', 'all')} />
                            <span>
                                <span className="font-medium">{t('All events in the series')}</span>
                                <span className="block text-sm text-muted-foreground">
                                    {t('Moving this event by some days moves every event by the same days. Events edited on their own are not changed.')}
                                </span>
                            </span>
                        </label>
                        {series!.is_exception && (
                            <p className="text-sm text-amber-700 dark:text-amber-400">{t('This event was edited on its own, so series changes skip it.')}</p>
                        )}
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Type className="h-5 w-5" />
                        {t('Basic Information')}
                    </CardTitle>
                    <CardDescription>{t('General details about the event')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div>
                        <Label htmlFor="calendar_id">{t('Calendar')} *</Label>
                        <Select value={data.calendar_id} onValueChange={(value) => setData('calendar_id', value)}>
                            <SelectTrigger id="calendar_id" className={err('calendar_id') ? 'border-red-500' : ''}>
                                <SelectValue placeholder={t('Select a calendar...')} />
                            </SelectTrigger>
                            <SelectContent>
                                {calendars.map((calendar) => (
                                    <SelectItem key={calendar.id} value={calendar.id.toString()}>
                                        <div className="flex items-center gap-2">
                                            <CalendarIcon className="h-4 w-4" />
                                            {calendar.name}
                                        </div>
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {err('calendar_id') && <p className="mt-1 text-sm text-red-600">{err('calendar_id')}</p>}
                    </div>

                    <div>
                        <Label htmlFor="title">{t('Event Title')} *</Label>
                        <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} className={err('title') ? 'border-red-500' : ''} placeholder={t('Enter event title...')} />
                        {err('title') && <p className="mt-1 text-sm text-red-600">{err('title')}</p>}
                    </div>

                    <div>
                        <Label htmlFor="tagline">{t('Tagline')}</Label>
                        <Input id="tagline" value={data.tagline} onChange={(e) => setData('tagline', e.target.value)} placeholder={t('A short line shown under the title')} />
                        {err('tagline') && <p className="mt-1 text-sm text-red-600">{err('tagline')}</p>}
                    </div>

                    <div>
                        <Label htmlFor="description">{t('Description')}</Label>
                        <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} className={err('description') ? 'border-red-500' : ''} placeholder={t('Enter event description...')} rows={3} />
                        {err('description') && <p className="mt-1 text-sm text-red-600">{err('description')}</p>}
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Clock className="h-5 w-5" />
                        {t('Date and Time')}
                    </CardTitle>
                    <CardDescription>{t('When the event takes place, in the synagogue’s time zone')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex items-center space-x-2">
                        <Checkbox
                            id="all_day"
                            checked={data.all_day}
                            onCheckedChange={(checked) => {
                                setData((d) => ({ ...d, all_day: !!checked, ...(checked ? { start_time: '', end_time: '' } : {}) }));
                            }}
                        />
                        <Label htmlFor="all_day">{t('All Day Event')}</Label>
                    </div>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <Label htmlFor="start_date">{t('Start Date')} *</Label>
                            <Input id="start_date" type="date" value={data.start_date} onChange={(e) => setData('start_date', e.target.value)} className={err('start_date') ? 'border-red-500' : ''} />
                            {err('start_date') && <p className="mt-1 text-sm text-red-600">{err('start_date')}</p>}
                        </div>
                        {!data.all_day && (
                            <div>
                                <Label htmlFor="start_time">{t('Start Time')}</Label>
                                <Input id="start_time" type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} />
                                {err('start_time') && <p className="mt-1 text-sm text-red-600">{err('start_time')}</p>}
                            </div>
                        )}
                        <div>
                            <Label htmlFor="end_date">{t('End Date')}</Label>
                            <Input id="end_date" type="date" value={data.end_date} onChange={(e) => setData('end_date', e.target.value)} className={err('end_date') ? 'border-red-500' : ''} />
                            {err('end_date') && <p className="mt-1 text-sm text-red-600">{err('end_date')}</p>}
                        </div>
                        {!data.all_day && (
                            <div>
                                <Label htmlFor="end_time">{t('End Time')}</Label>
                                <Input id="end_time" type="time" value={data.end_time} onChange={(e) => setData('end_time', e.target.value)} />
                                {err('end_time') && <p className="mt-1 text-sm text-red-600">{err('end_time')}</p>}
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>

            {showRepeat && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Repeat className="h-5 w-5" />
                            {t('Repeat')}
                        </CardTitle>
                        <CardDescription>{t('Each repeat becomes its own event, with its own registrations.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="flex items-center space-x-2">
                            <Checkbox id="repeat" checked={data.repeat} disabled={editingSeries} onCheckedChange={(checked) => setData('repeat', !!checked)} />
                            <Label htmlFor="repeat">{t('This event repeats')}</Label>
                        </div>
                        {err('repeat') && <p className="text-sm text-red-600">{err('repeat')}</p>}

                        {data.repeat && (
                            <div className="space-y-4">
                                <div className="flex flex-wrap items-end gap-3">
                                    <div>
                                        <Label htmlFor="interval">{t('Every')}</Label>
                                        <Input id="interval" type="number" min={1} max={30} className="w-20" value={data.interval} onChange={(e) => setData('interval', e.target.value)} />
                                    </div>
                                    <div className="w-40">
                                        <Select value={data.frequency} onValueChange={(v) => setData('frequency', v as Frequency)}>
                                            <SelectTrigger aria-label={t('Repeat frequency')}>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="daily">{t('day(s)')}</SelectItem>
                                                <SelectItem value="weekly">{t('week(s)')}</SelectItem>
                                                <SelectItem value="monthly">{t('month(s)')}</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>
                                {(err('frequency') || err('interval')) && <p className="text-sm text-red-600">{err('frequency') ?? err('interval')}</p>}

                                {data.frequency === 'weekly' && (
                                    <div>
                                        <Label>{t('On')}</Label>
                                        <div className="mt-1 flex flex-wrap gap-2">
                                            {WEEKDAYS.map((d) => {
                                                const selected = data.by_day.includes(d.code) || (data.by_day.length === 0 && weekdayCode(data.start_date) === d.code);
                                                return (
                                                    <button
                                                        key={d.code}
                                                        type="button"
                                                        aria-pressed={selected}
                                                        onClick={() => toggleDay(d.code)}
                                                        className={`rounded-md border px-3 py-1 text-sm ${selected ? 'border-blue-600 bg-blue-600 text-white' : 'hover:border-blue-400'}`}
                                                    >
                                                        {t(d.label)}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {data.frequency === 'monthly' && (
                                    <div className="space-y-1">
                                        <label className="flex items-center gap-2 text-sm">
                                            <input type="radio" name="monthly_mode" checked={data.monthly_mode === 'day_of_month'} onChange={() => setData('monthly_mode', 'day_of_month')} />
                                            {t('On day :day of the month', { day: data.start_date ? Number(data.start_date.slice(8, 10)) : '—' })}
                                        </label>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input type="radio" name="monthly_mode" checked={data.monthly_mode === 'weekday'} onChange={() => setData('monthly_mode', 'weekday')} />
                                            {t('On the :position', { position: data.start_date ? weekdayPositionLabel(data.start_date, t) : '—' })}
                                        </label>
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <Label>{t('Ends')}</Label>
                                    <div className="flex flex-wrap items-center gap-2 text-sm">
                                        <input type="radio" id="ends_until" name="ends" checked={data.ends === 'until'} onChange={() => setData('ends', 'until')} />
                                        <label htmlFor="ends_until">{t('On')}</label>
                                        <Input type="date" className="w-44" aria-label={t('End repeat date')} value={data.until} onFocus={() => setData('ends', 'until')} onChange={(e) => setData('until', e.target.value)} />
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2 text-sm">
                                        <input type="radio" id="ends_count" name="ends" checked={data.ends === 'count'} onChange={() => setData('ends', 'count')} />
                                        <label htmlFor="ends_count">{t('After')}</label>
                                        <Input type="number" min={2} max={366} className="w-24" aria-label={t('Number of events')} value={data.count} onFocus={() => setData('ends', 'count')} onChange={(e) => setData('count', e.target.value)} />
                                        <span>{t('events')}</span>
                                    </div>
                                    {(err('until') || err('count') || err('ends')) && <p className="text-sm text-red-600">{err('until') ?? err('count') ?? err('ends')}</p>}
                                </div>

                                {rulePreview && <p className="text-sm text-muted-foreground">{rulePreview}</p>}
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <MapPin className="h-5 w-5" />
                        {t('Location')}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <Input id="location" aria-label={t('Location')} value={data.location} onChange={(e) => setData('location', e.target.value)} placeholder={t('Event location or address...')} />
                    {err('location') && <p className="mt-1 text-sm text-red-600">{err('location')}</p>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Globe className="h-5 w-5" />
                        {t('Visibility')}
                    </CardTitle>
                    <CardDescription>{t('The calendar’s own settings also apply: a private calendar is never shown outside the admin.')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                    <div className="flex items-center space-x-2">
                        <Checkbox id="public" checked={data.public} onCheckedChange={(checked) => setData('public', !!checked)} />
                        <Label htmlFor="public">{t('Show on the public and member calendars')}</Label>
                    </div>
                    <div className="flex items-center space-x-2">
                        <Checkbox id="members_only" checked={data.members_only} onCheckedChange={(checked) => setData('members_only', !!checked)} />
                        <Label htmlFor="members_only">{t('Members Only Event')}</Label>
                    </div>
                    <p className="text-sm text-muted-foreground">{t('Members only events require authentication to view')}</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Ticket className="h-5 w-5" />
                        {t('Registration')}
                    </CardTitle>
                    <CardDescription>{t('Members register from the member portal. Guests can register on the public event page when the event is public.')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex items-center space-x-2">
                        <Checkbox id="registration_required" checked={data.registration_required} onCheckedChange={(checked) => setData('registration_required', !!checked)} />
                        <Label htmlFor="registration_required">{t('Take registrations for this event')}</Label>
                    </div>

                    {data.registration_required && (
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {data.repeat ? (
                                <p className="text-sm text-muted-foreground md:col-span-2">{t('For repeating events, registration for each event stays open until it starts.')}</p>
                            ) : (
                                <>
                                    <div>
                                        <Label htmlFor="registration_starts">{t('Registration opens')}</Label>
                                        <Input id="registration_starts" type="datetime-local" value={data.registration_starts} onChange={(e) => setData('registration_starts', e.target.value)} />
                                    </div>
                                    <div>
                                        <Label htmlFor="registration_ends">{t('Registration closes')}</Label>
                                        <Input id="registration_ends" type="datetime-local" value={data.registration_ends} onChange={(e) => setData('registration_ends', e.target.value)} />
                                    </div>
                                </>
                            )}
                            <div>
                                <Label htmlFor="maxrsvp">{t('Capacity (people)')}</Label>
                                <Input id="maxrsvp" type="number" min={1} value={data.maxrsvp} onChange={(e) => setData('maxrsvp', e.target.value)} placeholder={t('No limit')} />
                                {err('maxrsvp') && <p className="mt-1 text-sm text-red-600">{err('maxrsvp')}</p>}
                            </div>
                            <div className="space-y-2">
                                <div className="flex items-center space-x-2">
                                    <Checkbox id="allow_guests" checked={data.allow_guests} onCheckedChange={(checked) => setData('allow_guests', !!checked)} />
                                    <Label htmlFor="allow_guests">{t('Members may bring guests')}</Label>
                                </div>
                                {data.allow_guests && (
                                    <Input id="max_guests" type="number" min={0} max={50} aria-label={t('Most guests per member')} value={data.max_guests} onChange={(e) => setData('max_guests', e.target.value)} placeholder={t('Most guests per member')} />
                                )}
                            </div>
                        </div>
                    )}
                    {data.registration_required && (
                        <Alert>
                            <AlertDescription>{t('Add ticket types after saving to charge for registration. Free events need no ticket types.')}</AlertDescription>
                        </Alert>
                    )}
                </CardContent>
            </Card>

            <div className="flex items-center justify-end space-x-4">
                <Button type="button" variant="outline" onClick={() => router.get('/admin/events')}>
                    {t('Cancel')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing ? t('Saving...') : submitLabel}
                </Button>
            </div>
        </form>
    );
}
