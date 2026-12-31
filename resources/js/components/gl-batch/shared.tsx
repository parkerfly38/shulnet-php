import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatCurrency } from '@/lib/utils';
import { usePage } from '@inertiajs/react';

export interface Batch {
    id: number;
    number: string;
    start_date: string;
    end_date: string;
    total: number;
    count: number;
    made_by: string;
    status: 'open' | 'posted' | 'voided';
}

export interface AccountTotal {
    code: string;
    name: string;
    debit: number;
    credit: number;
}

export const METHOD_LABELS: Record<string, string> = {
    stripe: 'Stripe',
    authorize_net: 'Authorize.Net',
    paypal: 'PayPal',
    credit_card: 'Credit card',
    ach: 'Bank account (ACH)',
    online: 'Gifts on the giving page',
    check: 'Check',
    cash: 'Cash',
    wire_transfer: 'Wire Transfer',
    stock: 'Stock',
    other: 'Other',
    direct: 'No payment record',
};

const STATUS = {
    open: { label: 'Not entered yet', variant: 'secondary' },
    posted: { label: 'Entered', variant: 'default' },
    voided: { label: 'Voided', variant: 'outline' },
} as const;

export const cell = 'px-3 py-2 text-start align-top';
const amountCell = 'px-3 py-2 text-end tabular-nums';

export function useMoney() {
    const { currency } = usePage<{ currency?: string }>().props;
    return (amount: number) => formatCurrency(amount, currency);
}

export function BatchStatus({ status }: Readonly<{ status: Batch['status'] }>) {
    const { t } = useTranslation();
    return <Badge variant={STATUS[status].variant}>{t(STATUS[status].label)}</Badge>;
}

export function Problems({ messages }: Readonly<{ messages: string[] }>) {
    if (messages.length === 0) return null;

    return (
        <ul role="alert" className="space-y-1 rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300">
            {messages.map((message) => (
                <li key={message}>{message}</li>
            ))}
        </ul>
    );
}

/** What a batch does to each account. The two totals always match. */
export function AccountTotals({ accounts }: Readonly<{ accounts: AccountTotal[] }>) {
    const { t } = useTranslation();
    const money = useMoney();
    const sum = (side: 'debit' | 'credit') => money(accounts.reduce((total, account) => total + account[side], 0));

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50">
                    <tr>
                        <th scope="col" className={`${cell} font-medium`}>{t('Account')}</th>
                        <th scope="col" className={`${amountCell} font-medium`}>{t('Debit')}</th>
                        <th scope="col" className={`${amountCell} font-medium`}>{t('Credit')}</th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {accounts.map((account) => (
                        <tr key={account.code}>
                            <td className={cell}>
                                <bdi>{account.code ? `${account.code} - ${account.name}` : t('No account chosen')}</bdi>
                            </td>
                            <td className={amountCell}>{account.debit > 0 && money(account.debit)}</td>
                            <td className={amountCell}>{account.credit > 0 && money(account.credit)}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot className="border-t font-medium">
                    <tr>
                        <th scope="row" className={`${cell} font-medium`}>{t('Total')}</th>
                        <td className={amountCell}>{sum('debit')}</td>
                        <td className={amountCell}>{sum('credit')}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
