import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import { Link } from '@inertiajs/react';
import { HandCoins, Receipt } from 'lucide-react';

export interface FinancialHistory {
    balance: number;
    invoices: {
        id: number;
        invoice_number: string;
        invoice_date: string | null;
        description: string;
        total: number;
        amount_paid: number;
        balance: number;
        status: string;
    }[];
    pledges: {
        id: number;
        campaign_id: number;
        campaign: string | null;
        pledged_on: string | null;
        amount: number;
        paid: number;
        balance: number;
        status: string;
    }[];
}

const money = (value: number) => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(value);

const statusLabel = (status: string) => status.charAt(0).toUpperCase() + status.slice(1);

const statusClass: Record<string, string> = {
    paid: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
    fulfilled: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
    partial: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
    overdue: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
};

/** A member's invoices and pledges, with what is paid and still owed. */
export function FinancialHistoryCard({ history }: Readonly<{ history: FinancialHistory }>) {
    const { t } = useTranslation();

    return (
        <div className="mt-6 rounded-lg border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-black">
            <div className="mb-4 flex items-center justify-between">
                <h2 className="flex items-center text-lg font-medium text-gray-900 dark:text-gray-100">
                    <Receipt className="me-2 h-5 w-5" />
                    {t('Billing History')}
                </h2>
                <span className="text-sm text-gray-600 dark:text-gray-400">
                    {t('Balance due')}: <span className="font-semibold text-gray-900 dark:text-gray-100">{money(history.balance)}</span>
                </span>
            </div>

            {history.invoices.length === 0 ? (
                <p className="text-sm text-gray-500 dark:text-gray-400">{t('No invoices yet.')}</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 text-start text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th className="py-2 pe-4 text-start font-medium">{t('Invoice')}</th>
                                <th className="py-2 pe-4 text-start font-medium">{t('Date')}</th>
                                <th className="py-2 pe-4 text-start font-medium">{t('Description')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Total')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Paid')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Balance')}</th>
                                <th className="py-2 text-start font-medium">{t('Status')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {history.invoices.map((invoice) => (
                                <tr key={invoice.id} className="border-b border-gray-100 dark:border-gray-800">
                                    <td className="py-2 pe-4">
                                        <Link href={`/admin/invoices/${invoice.id}`} className="text-blue-600 hover:underline dark:text-blue-400">
                                            {invoice.invoice_number}
                                        </Link>
                                    </td>
                                    <td className="py-2 pe-4 whitespace-nowrap">{invoice.invoice_date}</td>
                                    <td className="py-2 pe-4">{invoice.description}</td>
                                    <td className="py-2 pe-4 text-end">{money(invoice.total)}</td>
                                    <td className="py-2 pe-4 text-end">{money(invoice.amount_paid)}</td>
                                    <td className="py-2 pe-4 text-end">{money(invoice.balance)}</td>
                                    <td className="py-2">
                                        <Badge variant="secondary" className={statusClass[invoice.status]}>
                                            {t(statusLabel(invoice.status))}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <h3 className="mt-6 mb-3 flex items-center text-base font-medium text-gray-900 dark:text-gray-100">
                <HandCoins className="me-2 h-4 w-4" />
                {t('Pledges')}
            </h3>
            {history.pledges.length === 0 ? (
                <p className="text-sm text-gray-500 dark:text-gray-400">{t('No pledges yet.')}</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th className="py-2 pe-4 text-start font-medium">{t('Campaign')}</th>
                                <th className="py-2 pe-4 text-start font-medium">{t('Date')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Pledged')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Paid')}</th>
                                <th className="py-2 pe-4 text-end font-medium">{t('Balance')}</th>
                                <th className="py-2 text-start font-medium">{t('Status')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {history.pledges.map((pledge) => (
                                <tr key={pledge.id} className="border-b border-gray-100 dark:border-gray-800">
                                    <td className="py-2 pe-4">
                                        <Link href={`/admin/fundraising/${pledge.campaign_id}`} className="text-blue-600 hover:underline dark:text-blue-400">
                                            {pledge.campaign}
                                        </Link>
                                    </td>
                                    <td className="py-2 pe-4 whitespace-nowrap">{pledge.pledged_on}</td>
                                    <td className="py-2 pe-4 text-end">{money(pledge.amount)}</td>
                                    <td className="py-2 pe-4 text-end">{money(pledge.paid)}</td>
                                    <td className="py-2 pe-4 text-end">{money(pledge.balance)}</td>
                                    <td className="py-2">
                                        <Badge variant="secondary" className={statusClass[pledge.status]}>
                                            {t(statusLabel(pledge.status))}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
