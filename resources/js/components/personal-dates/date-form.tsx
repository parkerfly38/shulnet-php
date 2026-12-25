import InputError from '@/components/input-error';
import { civilMonths, type DateType, type PersonalDate, TYPE_LABELS } from '@/components/personal-dates/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    /** The date to change, or null to add one. */
    date: PersonalDate | null;
    hebrewMonths: string[];
    onDone: () => void;
}

const selectClass = 'h-9 w-full rounded-md border border-input bg-background px-3 text-sm';

export default function DateForm({ date, hebrewMonths, onDone }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        type: date?.type ?? ('yahrzeit' as DateType),
        name: date?.name ?? '',
        hebrew_name: date?.hebrew_name ?? '',
        relationship: date?.relationship ?? '',
        notes: date?.notes ?? '',
        calendar: date?.calendar ?? 'gregorian',
        day: date ? String(date.day) : '',
        month: date?.month ?? '',
        year: date?.year ? String(date.year) : '',
    });

    const yahrzeit = data.type === 'yahrzeit';
    const hebrew = data.calendar === 'hebrew';
    const yearRequired = yahrzeit && !hebrew;
    // The office reviews yahrzeits, so an existing date can't become one or stop being one.
    const types = (Object.keys(TYPE_LABELS) as DateType[]).filter((type) => !date || (type === 'yahrzeit') === (date.type === 'yahrzeit'));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (!date) post('/member/my-dates', options);
        else put(`/member/my-dates/${yahrzeit ? 'yahrzeits' : 'events'}/${date.id}`, options);
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            {types.length > 1 && (
                <div className="space-y-1">
                    <Label htmlFor="type">{t('Type')}</Label>
                    <select id="type" className={selectClass} value={data.type} onChange={(e) => setData('type', e.target.value as DateType)}>
                        {types.map((type) => (
                            <option key={type} value={type}>
                                {t(TYPE_LABELS[type])}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <p className="text-sm text-muted-foreground">
                {yahrzeit
                    ? t('The office reviews yahrzeits before adding them to the synagogue list. Until then, only you see it on your calendar.')
                    : t('For family and friends. Only you can see this. Your own birthday and anniversary belong on your profile.')}
            </p>

            <div className="space-y-1">
                <Label htmlFor="name">{t('Name')} *</Label>
                <Input id="name" value={data.name} maxLength={255} required onChange={(e) => setData('name', e.target.value)} />
                <InputError message={errors.name} />
            </div>

            {yahrzeit && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1">
                        <Label htmlFor="relationship">{t('Relationship')} *</Label>
                        <Input id="relationship" value={data.relationship} maxLength={100} required placeholder={t('Such as Mother')} onChange={(e) => setData('relationship', e.target.value)} />
                        <InputError message={errors.relationship} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="hebrew_name">{t('Hebrew Name')}</Label>
                        <Input id="hebrew_name" dir="auto" value={data.hebrew_name} maxLength={255} onChange={(e) => setData('hebrew_name', e.target.value)} />
                        <InputError message={errors.hebrew_name} />
                    </div>
                </div>
            )}

            <fieldset className="space-y-2">
                <legend className="text-sm font-medium">{yahrzeit ? t('Date of Death') : t('Date')}</legend>
                <div className="flex gap-4 text-sm">
                    {(['gregorian', 'hebrew'] as const).map((calendar) => (
                        <label key={calendar} className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="calendar"
                                checked={data.calendar === calendar}
                                onChange={() => setData((current) => ({ ...current, calendar, day: '', month: '', year: '' }))}
                            />
                            {calendar === 'hebrew' ? t('Hebrew date') : t('Civil date')}
                        </label>
                    ))}
                </div>
                <div className="grid grid-cols-3 gap-2">
                    <div>
                        <Label htmlFor="month">{t('Month')} *</Label>
                        <select id="month" className={selectClass} value={data.month} required onChange={(e) => setData('month', e.target.value)}>
                            <option value="" />
                            {hebrew
                                ? hebrewMonths.map((month) => (
                                      <option key={month} value={month}>
                                          {t(month)}
                                      </option>
                                  ))
                                : civilMonths(locale).map((month, index) => (
                                      <option key={month} value={String(index + 1)}>
                                          {month}
                                      </option>
                                  ))}
                        </select>
                    </div>
                    <div>
                        <Label htmlFor="day">{t('Day')} *</Label>
                        <Input id="day" type="number" min={1} max={hebrew ? 30 : 31} value={data.day} required onChange={(e) => setData('day', e.target.value)} />
                    </div>
                    <div>
                        <Label htmlFor="year">
                            {t('Year')}
                            {yearRequired && ' *'}
                        </Label>
                        <Input
                            id="year"
                            type="number"
                            value={data.year}
                            required={yearRequired}
                            placeholder={yearRequired ? '' : t('Optional')}
                            onChange={(e) => setData('year', e.target.value)}
                        />
                    </div>
                </div>
                <InputError message={errors.month ?? errors.day ?? errors.year} />
                {yearRequired && <p className="text-xs text-muted-foreground">{t('If the death was after sunset, enter the Hebrew date instead.')}</p>}
            </fieldset>

            {yahrzeit && (
                <div className="space-y-1">
                    <Label htmlFor="notes">{t('Notes')}</Label>
                    <Textarea id="notes" value={data.notes} maxLength={1000} onChange={(e) => setData('notes', e.target.value)} />
                    <InputError message={errors.notes} />
                </div>
            )}

            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Cancel')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing ? t('Saving...') : t('Save')}
                </Button>
            </div>
        </form>
    );
}
