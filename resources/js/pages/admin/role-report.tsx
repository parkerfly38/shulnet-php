import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Check, Download, Printer } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Role Report', href: '/admin/role-report' },
];

interface StaffUser {
    id: number;
    name: string;
    email: string;
    roles: string[];
    role_labels: string[];
    permissions: string[];
    two_factor_enabled: boolean;
    last_login_at: string | null;
    inactive: boolean;
    is_default_admin: boolean;
    flags: string[];
}

interface Props {
    generatedAt: string;
    inactiveAfterDays: number;
    summary: { staff: number; admins: number; without_two_factor: number; inactive: number };
    roles: { value: string; label: string; permissions: string[]; holders: { id: number; name: string; email: string }[] }[];
    permissions: { value: string; label: string; description: string }[];
    users: StaffUser[];
}

function Stat({ label, value, warn }: { label: string; value: number; warn?: boolean }) {
    return (
        <Card>
            <CardContent className="p-4">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p className={`text-3xl font-semibold tabular-nums ${warn && value > 0 ? 'text-amber-600 dark:text-amber-400' : ''}`}>{value}</p>
            </CardContent>
        </Card>
    );
}

const formatDate = (value: string) => new Date(value).toLocaleDateString(undefined, { dateStyle: 'medium' });

export default function RoleReport({ generatedAt, inactiveAfterDays, summary, roles, permissions, users }: Readonly<Props>) {
    const { t } = useTranslation();
    const permissionLabel = Object.fromEntries(permissions.map((p) => [p.value, p.label]));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Role Report')} />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Role Report')}</h1>
                        <p className="text-muted-foreground">
                            {t('Who holds each staff role and what it can reach. Review it when officers or staff change, and at least once a year.')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {t('Generated')} {new Date(generatedAt).toLocaleString()}
                        </p>
                    </div>
                    <div className="flex gap-2 print:hidden">
                        <Button variant="outline" onClick={() => window.print()}>
                            <Printer className="me-2 h-4 w-4" />
                            {t('Print')}
                        </Button>
                        <Button asChild>
                            <a href="/admin/role-report/export">
                                <Download className="me-2 h-4 w-4" />
                                {t('Export CSV')}
                            </a>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
                    <Stat label={t('Staff accounts')} value={summary.staff} />
                    <Stat label={t('Administrators')} value={summary.admins} />
                    <Stat label={t('Without two-factor')} value={summary.without_two_factor} warn />
                    <Stat label={t('Inactive or never signed in')} value={summary.inactive} warn />
                </div>

                <section>
                    <h2 className="mb-3 text-lg font-semibold">{t('Staff accounts')}</h2>
                    <div className="overflow-x-auto rounded-lg border bg-white dark:border-gray-700 dark:bg-black">
                        <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-800">
                                <tr className="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-300">
                                    <th className="px-3 py-3 text-start">{t('Name')}</th>
                                    <th className="px-3 py-3 text-start">{t('Roles')}</th>
                                    <th className="px-3 py-3 text-start">{t('Two-factor')}</th>
                                    <th className="px-3 py-3 text-start">{t('Last sign-in')}</th>
                                    <th className="px-3 py-3 text-start">{t('Needs attention')}</th>
                                    <th className="px-3 py-3 text-start print:hidden">{t('Activity')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {users.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-3 py-8 text-center text-muted-foreground">{t('No staff accounts yet.')}</td>
                                    </tr>
                                )}
                                {users.map((user) => (
                                    <tr key={user.id}>
                                        <td className="px-3 py-2">
                                            <div className="font-medium">{user.name}</div>
                                            <div className="text-xs text-muted-foreground">{user.email}</div>
                                        </td>
                                        <td className="px-3 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {user.role_labels.map((label) => (
                                                    <Badge key={label} variant="outline">{t(label)}</Badge>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2">{user.two_factor_enabled ? t('On') : t('Off')}</td>
                                        <td className="px-3 py-2 whitespace-nowrap">{user.last_login_at ? formatDate(user.last_login_at) : t('Never')}</td>
                                        <td className="px-3 py-2">
                                            {user.flags.length === 0 ? (
                                                <span className="text-muted-foreground">—</span>
                                            ) : (
                                                <div className="flex flex-wrap gap-1">
                                                    {user.flags.map((flag) => (
                                                        <span key={flag} className="inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-0.5 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                                            <AlertTriangle className="h-3 w-3" aria-hidden />
                                                            {t(flag)}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 print:hidden">
                                            <Link className="text-sm underline" href={`/admin/audit-log?user_id=${user.id}`}>{t('View')}</Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {t('Inactive means no sign-in in the last :days days.').replace(':days', String(inactiveAfterDays))}
                    </p>
                </section>

                <section>
                    <h2 className="mb-3 text-lg font-semibold">{t('Who holds each role')}</h2>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {roles.map((role) => (
                            <Card key={role.value}>
                                <CardHeader className="pb-2">
                                    <CardTitle className="flex items-center justify-between text-base">
                                        {t(role.label)}
                                        <span className="text-sm font-normal text-muted-foreground tabular-nums">{role.holders.length}</span>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {role.holders.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">{t('Nobody')}</p>
                                    ) : (
                                        <ul className="space-y-1 text-sm">
                                            {role.holders.map((h) => (
                                                <li key={h.id}>{h.name} <span className="text-muted-foreground">· {h.email}</span></li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                </section>

                <section>
                    <h2 className="mb-3 text-lg font-semibold">{t('What each role can reach')}</h2>
                    <div className="overflow-x-auto rounded-lg border bg-white dark:border-gray-700 dark:bg-black">
                        <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th className="px-3 py-3 text-start text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-300">{t('Area')}</th>
                                    {roles.map((role) => (
                                        <th key={role.value} className="px-3 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-300">{t(role.label)}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {permissions.map((permission) => (
                                    <tr key={permission.value}>
                                        <td className="px-3 py-2">
                                            <div className="font-medium">{t(permissionLabel[permission.value])}</div>
                                            <div className="text-xs text-muted-foreground">{t(permission.description)}</div>
                                        </td>
                                        {roles.map((role) => (
                                            <td key={role.value} className="px-3 py-2 text-center">
                                                {role.permissions.includes(permission.value) ? (
                                                    <Check className="mx-auto h-4 w-4" aria-label={t('Yes')} />
                                                ) : (
                                                    <span className="sr-only">{t('No')}</span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
