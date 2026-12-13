import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function AcceptInvitation({ token, name, email }: { token: string; name: string; email: string }) {
    const t = useTranslator();
    const form = useForm({ name, password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/invitations/${token}`, { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title={t('Join your team')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Field label={t('Email address')} name="email" type="email" autoComplete="username" readOnly value={email} />
                <Field
                    label={t('Your name')}
                    name="name"
                    autoComplete="name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                />
                <Field
                    label={t('Choose a password')}
                    name="password"
                    type="password"
                    autoComplete="new-password"
                    autoFocus
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <Field
                    label={t('Confirm new password')}
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    error={form.errors.password_confirmation}
                />
                <p className="text-sm text-neutral-600">{t('Next you will set up two-factor authentication with an authenticator app.')}</p>
                <SubmitButton disabled={form.processing}>{t('Create my account')}</SubmitButton>
            </form>
        </AuthLayout>
    );
}
