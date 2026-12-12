import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function ConfirmPassword() {
    const t = useTranslator();
    const form = useForm({ password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/user/confirm-password', { onFinish: () => form.reset() });
    };

    return (
        <AuthLayout title={t('Confirm your password')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <p className="text-sm text-neutral-700">{t('This is a secure area. Please confirm your password to continue.')}</p>
                <Field
                    label={t('Password')}
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    autoFocus
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <SubmitButton disabled={form.processing}>{t('Confirm')}</SubmitButton>
            </form>
        </AuthLayout>
    );
}
