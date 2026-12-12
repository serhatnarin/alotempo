import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function ForgotPassword() {
    const t = useTranslator();
    const form = useForm({ email: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/forgot-password');
    };

    return (
        <AuthLayout title={t('Reset your password')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <p className="text-sm text-neutral-700">{t('Enter your email address and we will send you a link to choose a new password.')}</p>
                <Field
                    label={t('Email address')}
                    name="email"
                    type="email"
                    autoComplete="username"
                    autoFocus
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    error={form.errors.email}
                />
                <SubmitButton disabled={form.processing}>{t('Send reset link')}</SubmitButton>
                <p className="text-center text-sm">
                    <Link href="/login" className="text-neutral-700 underline underline-offset-4">
                        {t('Back to sign in')}
                    </Link>
                </p>
            </form>
        </AuthLayout>
    );
}
