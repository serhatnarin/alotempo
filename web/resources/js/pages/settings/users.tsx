import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Field } from '@/components/field';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

interface Person {
    id: string;
    name: string;
    email: string;
    roles: string[];
    two_factor_enabled: boolean;
}

interface Invitation {
    id: string;
    name: string;
    email: string;
    roles: string[];
    expires_at: string;
    expired: boolean;
}

interface Props {
    users: Person[];
    invitations: Invitation[];
    grantableRoles: string[];
}

const ROLE_LABELS: Record<string, string> = {
    owner: 'Owner',
    admin: 'Administrator',
    supervisor: 'Supervisor',
    qa: 'Quality analyst',
    agent: 'Agent',
    billing: 'Billing',
    read_only: 'Read-only',
};

function RolePicker({ name, options, value, onChange }: { name: string; options: string[]; value: string[]; onChange: (roles: string[]) => void }) {
    const t = useTranslator();

    return (
        <fieldset className="flex flex-wrap gap-x-4 gap-y-2">
            <legend className="sr-only">{t('Roles')}</legend>
            {options.map((role) => (
                <label key={role} className="flex items-center gap-2 text-sm text-neutral-800">
                    <input
                        type="checkbox"
                        name={`${name}[]`}
                        value={role}
                        checked={value.includes(role)}
                        onChange={(e) => onChange(e.target.checked ? [...value, role] : value.filter((r) => r !== role))}
                        className="size-4 rounded border-neutral-400"
                    />
                    {t(ROLE_LABELS[role] ?? role)}
                </label>
            ))}
        </fieldset>
    );
}

function PersonRow({ person, options, canAssign }: { person: Person; options: string[]; canAssign: boolean }) {
    const t = useTranslator();
    const [roles, setRoles] = useState(person.roles);
    const [error, setError] = useState<string | undefined>();
    const changed = roles.slice().sort().join() !== person.roles.slice().sort().join();
    // Roles the viewer cannot grant stay visible but fixed.
    const editable = Array.from(new Set([...options, ...person.roles]));

    const save = () =>
        router.put(
            `/settings/users/${person.id}/roles`,
            { roles },
            { preserveScroll: true, onError: (errors) => setError(errors.roles), onSuccess: () => setError(undefined) },
        );

    return (
        <tr className="border-t border-neutral-200 align-top">
            <td className="py-3 pr-4">
                <div className="font-medium text-neutral-950">{person.name}</div>
                <div className="text-sm text-neutral-600">{person.email}</div>
                {!person.two_factor_enabled && <div className="text-xs text-amber-800">{t('Two-factor setup pending')}</div>}
            </td>
            <td className="py-3">
                {canAssign ? (
                    <div className="space-y-2">
                        <RolePicker name={`roles-${person.id}`} options={editable} value={roles} onChange={setRoles} />
                        {error !== undefined && <p className="text-sm text-red-700">{error}</p>}
                        {changed && (
                            <button type="button" onClick={save} className="rounded-lg bg-neutral-950 px-3 py-1.5 text-sm font-semibold text-white">
                                {t('Save roles')}
                            </button>
                        )}
                    </div>
                ) : (
                    <span className="text-sm text-neutral-800">{person.roles.map((r) => t(ROLE_LABELS[r] ?? r)).join(', ')}</span>
                )}
            </td>
        </tr>
    );
}

function InviteForm({ options }: { options: string[] }) {
    const t = useTranslator();
    const { locale } = usePage<SharedProps>().props;
    const form = useForm({ name: '', email: '', locale: locale as string, roles: ['agent'] as string[] });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/settings/invitations', { preserveScroll: true, onSuccess: () => form.reset('name', 'email') });
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl border border-neutral-200 bg-white p-6" noValidate>
            <h2 className="text-lg font-semibold text-neutral-950">{t('Invite someone')}</h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('Name')} name="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                <Field
                    label={t('Email address')}
                    name="email"
                    type="email"
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    error={form.errors.email}
                />
            </div>
            <div className="space-y-1.5">
                <label htmlFor="locale" className="block text-sm font-medium text-neutral-800">
                    {t('Language of the invitation')}
                </label>
                <select
                    id="locale"
                    value={form.data.locale}
                    onChange={(e) => form.setData('locale', e.target.value)}
                    className="rounded-lg border border-neutral-300 px-3 py-2"
                >
                    <option value="en">English</option>
                    <option value="tr">Türkçe</option>
                </select>
            </div>
            <div className="space-y-1.5">
                <span className="block text-sm font-medium text-neutral-800">{t('Roles')}</span>
                <RolePicker name="roles" options={options} value={form.data.roles} onChange={(roles) => form.setData('roles', roles)} />
                {form.errors.roles !== undefined && <p className="text-sm text-red-700">{form.errors.roles}</p>}
            </div>
            <button
                type="submit"
                disabled={form.processing}
                className="rounded-lg bg-neutral-950 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
            >
                {t('Send invitation')}
            </button>
        </form>
    );
}

export default function Users({ users, invitations, grantableRoles }: Props) {
    const t = useTranslator();
    const { auth } = usePage<SharedProps>().props;
    const can = (permission: string) => auth.user?.permissions.includes(permission) ?? false;

    return (
        <AppLayout title={t('People')}>
            <h1 className="mb-6 text-2xl font-semibold tracking-tight text-neutral-950">{t('People')}</h1>
            <div className="space-y-10">
                <table className="w-full text-left">
                    <thead>
                        <tr className="text-sm text-neutral-600">
                            <th scope="col" className="pb-2 font-medium">
                                {t('Name')}
                            </th>
                            <th scope="col" className="pb-2 font-medium">
                                {t('Roles')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {users.map((person) => (
                            <PersonRow key={person.id} person={person} options={grantableRoles} canAssign={can('roles.assign')} />
                        ))}
                    </tbody>
                </table>

                {can('users.manage') && (
                    <>
                        {invitations.length > 0 && (
                            <section>
                                <h2 className="mb-3 text-lg font-semibold text-neutral-950">{t('Open invitations')}</h2>
                                <ul className="divide-y divide-neutral-200 rounded-xl border border-neutral-200 bg-white">
                                    {invitations.map((invitation) => (
                                        <li key={invitation.id} className="flex items-center justify-between px-4 py-3">
                                            <div>
                                                <div className="font-medium text-neutral-950">{invitation.name}</div>
                                                <div className="text-sm text-neutral-600">
                                                    {invitation.email} · {invitation.roles.map((r) => t(ROLE_LABELS[r] ?? r)).join(', ')}
                                                    {invitation.expired && ` · ${t('Expired')}`}
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => router.delete(`/settings/invitations/${invitation.id}`, { preserveScroll: true })}
                                                className="text-sm text-neutral-700 underline underline-offset-4"
                                            >
                                                {t('Withdraw')}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        <InviteForm options={grantableRoles} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
