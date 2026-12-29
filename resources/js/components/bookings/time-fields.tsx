import Field from '@/components/bookings/field';
import { type BookingTimes } from '@/components/bookings/types';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';

interface Props {
    value: BookingTimes;
    onChange: (times: BookingTimes) => void;
    errors: Partial<Record<keyof BookingTimes, string>>;
}

/** When a booking starts and ends. */
export default function TimeFields({ value, onChange, errors }: Readonly<Props>) {
    const { t } = useTranslation();

    // Most bookings end the day they start, so the end follows until it is set.
    const setStart = (start: string) => onChange({ starts_at: start, ends_at: !value.ends_at || value.ends_at < start ? start : value.ends_at });

    return (
        <div className="grid gap-4">
            <Field id="starts_at" label={t('Starts')} error={errors.starts_at}>
                <Input id="starts_at" type="datetime-local" required value={value.starts_at} onChange={(e) => setStart(e.target.value)} />
            </Field>
            <Field id="ends_at" label={t('Ends')} error={errors.ends_at}>
                <Input id="ends_at" type="datetime-local" required min={value.starts_at || undefined} value={value.ends_at} onChange={(e) => onChange({ ...value, ends_at: e.target.value })} />
            </Field>
        </div>
    );
}
