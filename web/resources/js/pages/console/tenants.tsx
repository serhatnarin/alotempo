import { useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Field } from '@/components/field';
import ConsoleLayout from '@/layouts/console-layout';
import { useTranslator } from '@/lib/i18n';

interface TenantRow {
    id: string;
    slug: string;
    name: string;
    status: string;
    default_locale: string;
    created_at: string;
    hosts: string[];
}

function LocaleSelect({ id, value, onChange }: { id: string; value: string; onChange: (value: string) => void }) {
    const t = useTranslator();

    return (
        <div className="space-y-1.5">
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {t('Language')}
            </label>
            <select
                id={id}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-neutral-950 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:outline-none"
            >
                <option value="en">English</option>
                <option value="tr">Türkçe</option>
            </select>
        </div>
    );
}

function CreateTenant() {
    const t = useTranslator();
    const form = useForm({ slug: '', name: '', host: '', locale: 'en' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/console/tenants', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl border border-neutral-200 bg-white p-6" noValidate>
            <h2 className="text-lg font-semibold text-neutral-950">{t('New call centre')}</h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('Name')} name="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                <Field
                    label={t('Short name')}
                    name="slug"
                    value={form.data.slug}
                    onChange={(e) => form.setData('slug', e.target.value.toLowerCase())}
                    error={form.errors.slug}
                    autoCapitalize="none"
                    spellCheck={false}
                />
                <Field
                    label={t('Sign-in address')}
                    name="host"
                    value={form.data.host}
                    onChange={(e) => form.setData('host', e.target.value.toLowerCase())}
                    error={form.errors.host}
                    autoCapitalize="none"
                    spellCheck={false}
                    placeholder="acme.alotempo.com"
                />
                <LocaleSelect id="locale" value={form.data.locale} onChange={(v) => form.setData('locale', v)} />
            </div>
            <button
                type="submit"
                disabled={form.processing}
                className="rounded-lg bg-neutral-950 px-4 py-2 text-sm font-medium text-white disabled:opacity-50 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                {t('Create call centre')}
            </button>
        </form>
    );
}

function InviteOwner({ tenant }: { tenant: TenantRow }) {
    const t = useTranslator();
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', email: '', locale: tenant.default_locale });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/console/tenants/${tenant.id}/owner-invitations`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('name', 'email');
                setOpen(false);
            },
        });
    };

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="rounded-lg px-3 py-1.5 text-sm font-medium text-neutral-900 ring-1 ring-neutral-300 hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:outline-none"
            >
                {t('Invite owner')}
            </button>
        );
    }

    return (
        <form onSubmit={submit} className="space-y-3" noValidate aria-label={t('Invite owner')}>
            <Field
                label={t('Name')}
                name={`owner-name-${tenant.id}`}
                value={form.data.name}
                onChange={(e) => form.setData('name', e.target.value)}
                error={form.errors.name}
            />
            <Field
                label={t('Email')}
                name={`owner-email-${tenant.id}`}
                type="email"
                value={form.data.email}
                onChange={(e) => form.setData('email', e.target.value)}
                error={form.errors.email}
            />
            <LocaleSelect id={`owner-locale-${tenant.id}`} value={form.data.locale} onChange={(v) => form.setData('locale', v)} />
            <div className="flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-lg bg-neutral-950 px-3 py-1.5 text-sm font-medium text-white disabled:opacity-50 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    {t('Send invitation')}
                </button>
                <button
                    type="button"
                    onClick={() => setOpen(false)}
                    className="rounded-lg px-3 py-1.5 text-sm font-medium text-neutral-900 hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:outline-none"
                >
                    {t('Cancel')}
                </button>
            </div>
        </form>
    );
}

export default function Tenants({ tenants }: { tenants: TenantRow[] }) {
    const t = useTranslator();

    return (
        <ConsoleLayout title={t('Call centres')}>
            <CreateTenant />
            <section className="overflow-hidden rounded-xl border border-neutral-200 bg-white">
                {tenants.length === 0 ? (
                    <p className="p-6 text-sm text-neutral-600">{t('No call centres yet.')}</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <thead className="bg-neutral-50 text-neutral-600">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">{t('Name')}</th>
                                <th scope="col" className="px-4 py-2 font-medium">{t('Sign-in address')}</th>
                                <th scope="col" className="px-4 py-2 font-medium">{t('Status')}</th>
                                <th scope="col" className="px-4 py-2 font-medium"><span className="sr-only">{t('Actions')}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {tenants.map((tenant) => (
                                <tr key={tenant.id} className="border-t border-neutral-200 align-top">
                                    <td className="px-4 py-3">
                                        <p className="font-medium text-neutral-950">{tenant.name}</p>
                                        <p className="text-neutral-600">{tenant.slug}</p>
                                    </td>
                                    <td className="px-4 py-3 text-neutral-800">{tenant.hosts.join(', ')}</td>
                                    <td className="px-4 py-3 text-neutral-800">{t(tenant.status === 'active' ? 'Active' : tenant.status === 'suspended' ? 'Suspended' : 'Leaving')}</td>
                                    <td className="px-4 py-3">{tenant.status === 'active' && <InviteOwner tenant={tenant} />}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </ConsoleLayout>
    );
}
