import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const t = useTranslator();
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title={t('Choose a new password')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Field label={t('Email address')} name="email" type="email" autoComplete="username" readOnly value={form.data.email} error={form.errors.email} />
                <Field
                    label={t('New password')}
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
                <SubmitButton disabled={form.processing}>{t('Save password')}</SubmitButton>
            </form>
        </AuthLayout>
    );
}
