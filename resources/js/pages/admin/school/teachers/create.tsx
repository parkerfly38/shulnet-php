import { useTranslation } from '@/hooks/use-translation';
import React from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm, Link } from '@inertiajs/react';
import { BreadcrumbItem } from '@/types';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'School Management', href: '/admin/school' },
    { title: 'Teachers', href: '/admin/school/teachers' },
    { title: 'Create', href: '/admin/school/teachers/create' },
];

export default function TeachersCreate() {
    const { t } = useTranslation();
    const form = useForm({
        title: '',
        first_name: '',
        middle_name: '',
        last_name: '',
        email: '',
        phone: '',
        address: '',
        position_title: '',
        emploee_code: '',
        qualifications: '',
        start_date: '',
        end_date: '',
        picture_url: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/api/admin/teachers');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Create Teacher')} />
            <div className="p-4">
                <h1 className="text-2xl font-bold mb-4">{t('Create Teacher')}</h1>
                <form onSubmit={submit} className="space-y-3 bg-white dark:bg-black p-4 rounded border">
                    <div className="flex gap-2">
                        <div className="w-24">
                            <label className="block text-sm font-medium">{t('Title')}</label>
                            <input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className="w-full rounded border p-2" placeholder={t('Mr./Ms./Dr.')} />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('First Name')}</label>
                            <input value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.first_name} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Middle Name')}</label>
                            <input value={form.data.middle_name} onChange={(e) => form.setData('middle_name', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.middle_name} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Last Name')}</label>
                            <input value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.last_name} />
                        </div>
                    </div>
                    <div className="flex gap-2">
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Email')}</label>
                            <input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Phone')}</label>
                            <input type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.phone} />
                        </div>
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Address')}</label>
                        <textarea value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} className="w-full rounded border p-2" rows={2} />
                        <InputError message={form.errors.address} />
                    </div>
                    <div className="flex gap-2">
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Position Title')}</label>
                            <input value={form.data.position_title} onChange={(e) => form.setData('position_title', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.position_title} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Employee Code')}</label>
                            <input value={form.data.emploee_code} onChange={(e) => form.setData('emploee_code', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.emploee_code} />
                        </div>
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Qualifications')}</label>
                        <textarea value={form.data.qualifications} onChange={(e) => form.setData('qualifications', e.target.value)} className="w-full rounded border p-2" rows={3} />
                        <InputError message={form.errors.qualifications} />
                    </div>
                    <div className="flex gap-2">
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('Start Date')}</label>
                            <input type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.start_date} />
                        </div>
                        <div className="flex-1">
                            <label className="block text-sm font-medium">{t('End Date')}</label>
                            <input type="date" value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} className="w-full rounded border p-2" />
                            <InputError message={form.errors.end_date} />
                        </div>
                    </div>
                    <div>
                        <label className="block text-sm font-medium">{t('Picture URL')}</label>
                        <input value={form.data.picture_url} onChange={(e) => form.setData('picture_url', e.target.value)} className="w-full rounded border p-2" />
                        <InputError message={form.errors.picture_url} />
                    </div>
                    <div className="flex gap-2 justify-end">
                        <Link href="/admin/school/teachers">
                            <Button type="button" variant="outline">{t('Cancel')}</Button>
                        </Link>
                        <Button type="submit" disabled={form.processing}>{t('Create Teacher')}</Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
