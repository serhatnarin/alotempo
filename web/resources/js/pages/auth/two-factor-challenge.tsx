import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function TwoFactorChallenge() {
    const t = useTranslator();
    const [useRecovery, setUseRecovery] = useState(false);
    const form = useForm({ code: '', recovery_code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => (useRecovery ? { recovery_code: data.recovery_code } : { code: data.code }));
        form.post('/two-factor-challenge');
    };

    return (
        <AuthLayout title={t('Two-factor authentication')}>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <p className="text-sm text-neutral-700">
                    {useRecovery ? t('Enter one of your recovery codes.') : t('Enter the 6-digit code from your authenticator app.')}
                </p>
                {useRecovery ? (
                    <Field
                        label={t('Recovery code')}
                        name="recovery_code"
                        autoComplete="one-time-code"
                        autoFocus
                        value={form.data.recovery_code}
                        onChange={(e) => form.setData('recovery_code', e.target.value)}
                        error={form.errors.recovery_code}
                    />
                ) : (
                    <Field
                        label={t('Authentication code')}
                        name="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        error={form.errors.code}
                    />
                )}
                <SubmitButton disabled={form.processing}>{t('Continue')}</SubmitButton>
                <button
                    type="button"
                    onClick={() => setUseRecovery(!useRecovery)}
                    className="w-full text-center text-sm text-neutral-700 underline underline-offset-4"
                >
                    {useRecovery ? t('Use an authentication code') : t('Use a recovery code')}
                </button>
            </form>
        </AuthLayout>
    );
}
