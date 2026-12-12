import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function Login({ canResetPassword }: { canResetPassword: boolean }) {
    const t = useTranslator();
    const form = useForm({ email: '', password: '', remember: false });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout title={t('Sign in')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Field
                    label={t('Email address')}
                    name="email"
                    type="email"
                    autoComplete="username"
                    required
                    autoFocus
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    error={form.errors.email}
                />
                <Field
                    label={t('Password')}
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    required
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <label className="flex items-center gap-2 text-sm text-neutral-700">
                    <input
                        type="checkbox"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                        className="size-4 rounded border-neutral-300"
                    />
                    {t('Keep me signed in on this device')}
                </label>
                <SubmitButton disabled={form.processing}>{t('Sign in')}</SubmitButton>
                {canResetPassword && (
                    <p className="text-center text-sm">
                        <Link href="/forgot-password" className="text-neutral-700 underline underline-offset-4">
                            {t('Forgot your password?')}
                        </Link>
                    </p>
                )}
            </form>
        </AuthLayout>
    );
}
