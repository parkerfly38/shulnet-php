import { useTranslation } from '@/hooks/use-translation';
import React from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm, Link } from '@inertiajs/react';
import { BreadcrumbItem } from '@/types';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'School Management', href: '/admin/school' },
    { title: 'Parents', href: '/admin/school/parents' },
    { title: 'Create', href: '/admin/school/parents/create' },
];

export default function ParentsCreate() {
    const { t } = useTranslation();
    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        date_of_birth: '',
        address: '',
        picture_url: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/api/admin/parents');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Create Parent')} />
            <div className="p-4">
                <h1 className="text-2xl font-bold mb-4">{t('Create Parent')}</h1>
                <form onSubmit={submit} className="space-y-3 bg-white dark:bg-black p-4 rounded border">
                    <div className="flex gap-2">
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('First Name')}</label>
                            <input value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.first_name} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Last Name')}</label>
                            <input value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.last_name} />
                        </div>
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Email')}</label>
                        <input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} className="w-full rounded border p-2" />
                        <InputError message={form.errors.email} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Phone')}</label>
                        <input type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} className="w-full rounded border p-2" />
                        <InputError message={form.errors.phone} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Date of Birth')}</label>
                        <input type="date" value={form.data.date_of_birth} onChange={(e) => form.setData('date_of_birth', e.target.value)} className="w-full rounded border p-2" />
                        <InputError message={form.errors.date_of_birth} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Address')}</label>
                        <textarea value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} className="w-full rounded border p-2" rows={3} />
                        <InputError message={form.errors.address} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Picture URL')}</label>
                        <input value={form.data.picture_url} onChange={(e) => form.setData('picture_url', e.target.value)} className="w-full rounded border p-2" />
                        <InputError message={form.errors.picture_url} />
                    </div>
                    <div className="flex gap-2 justify-end">
                        <Link href="/admin/school/parents">
                            <Button type="button" variant="outline">{t('Cancel')}</Button>
                        </Link>
                        <Button type="submit" disabled={form.processing}>{t('Create Parent')}</Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
