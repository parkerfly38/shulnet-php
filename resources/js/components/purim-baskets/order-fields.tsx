import PeoplePicker from '@/components/purim-baskets/people-picker';
import { basketTotal, type Campaign, type OrderDraft, type Person } from '@/components/purim-baskets/types';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { formatCurrency } from '@/lib/utils';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

interface Props {
    campaign: Pick<Campaign, 'price' | 'all_price'>;
    /** Everyone who can be picked by name, without the sender. */
    people: Person[];
    /** How many "send to everyone" reaches. */
    everyone: number;
    value: OrderDraft;
    onChange: (changes: Partial<OrderDraft>) => void;
    errors: Partial<Record<string, string>>;
}

/** One sender's order: who gets a basket, returning others' baskets, and the name on the cards. */
export default function OrderFields({ campaign, people, everyone, value, onChange, errors }: Readonly<Props>) {
    const { t } = useTranslation();
    const { currency } = usePage<SharedData>().props;
    const money = (amount: number | string) => formatCurrency(amount, currency);
    const count = value.send_to_all ? everyone : value.recipient_ids.length;

    return (
        <div className="space-y-6">
            <fieldset className="space-y-3">
                <legend className="mb-2 font-medium">{t('Who gets a basket?')}</legend>
                {([
                    [false, t('Only the people chosen here'), t(':price each', { price: money(campaign.price) })],
                    [true, t('Everyone (:count people)', { count: everyone }), money(basketTotal(campaign, everyone))],
                ] as const).map(([all, label, price]) => (
                    <label key={String(all)} className="flex items-center gap-2 text-sm">
                        <input type="radio" name="send_to_all" checked={value.send_to_all === all} onChange={() => onChange({ send_to_all: all })} />
                        <span className="flex-1">{label}</span>
                        <span className="tabular-nums text-muted-foreground">{price}</span>
                    </label>
                ))}
                {!value.send_to_all && (
                    <PeoplePicker people={people} value={value.recipient_ids} onChange={(recipient_ids) => onChange({ recipient_ids })} label={t('Recipients')} />
                )}
                {errors.recipient_ids && <p className="text-sm text-red-600">{errors.recipient_ids}</p>}
            </fieldset>

            <label className="flex items-start gap-2 text-sm">
                <Checkbox className="mt-0.5" checked={value.reciprocate} onCheckedChange={(on) => onChange({ reciprocate: on === true })} />
                <span>
                    <span className="block font-medium">{t('Send one back to anyone who sends one')}</span>
                    <span className="block text-muted-foreground">
                        {campaign.all_price === null
                            ? t('Added when ordering ends, at :price each, for people not already chosen.', { price: money(campaign.price) })
                            : t('Added when ordering ends, at :price each, for people not already chosen. The whole order never costs more than :limit.', { price: money(campaign.price), limit: money(campaign.all_price) })}
                    </span>
                </span>
            </label>

            <div className="space-y-1">
                <Label htmlFor="card_name">{t('Name on the cards')}</Label>
                <Input id="card_name" required maxLength={60} value={value.card_name} onChange={(e) => onChange({ card_name: e.target.value })} />
                <p className="text-xs text-muted-foreground">{t('For example, The Cohen Family')}</p>
                {errors.card_name && <p className="text-sm text-red-600">{errors.card_name}</p>}
            </div>

            <div>
                <p className="flex justify-between font-semibold">
                    <span>{t('Total')}</span>
                    <span className="tabular-nums">{money(basketTotal(campaign, count))}</span>
                </p>
                {value.reciprocate && !value.send_to_all && <p className="text-sm text-muted-foreground">{t('Plus any baskets sent back.')}</p>}
            </div>
        </div>
    );
}
