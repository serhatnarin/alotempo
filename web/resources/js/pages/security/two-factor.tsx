import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Field, SubmitButton } from '@/components/field';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';
import { sendJson } from '@/lib/http';

type Step = 'start' | 'password' | 'scan' | 'codes';

/**
 * Mandatory two-factor setup (rulebook 03): every user confirms an
 * authenticator app and stores recovery codes before reaching the app.
 */
export default function TwoFactorSetup() {
    const t = useTranslator();
    const [step, setStep] = useState<Step>('start');
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [qrSvg, setQrSvg] = useState('');
    const [secret, setSecret] = useState('');
    const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);

    const enable = async () => {
        setBusy(true);
        setError(undefined);
        const response = await sendJson('POST', '/user/two-factor-authentication');
        if (response.status === 423) {
            setStep('password');
        } else if (response.ok) {
            const [qr, key] = await Promise.all([sendJson('GET', '/user/two-factor-qr-code'), sendJson('GET', '/user/two-factor-secret-key')]);
            setQrSvg(((await qr.json()) as { svg: string }).svg);
            setSecret(((await key.json()) as { secretKey: string }).secretKey);
            setStep('scan');
        } else {
            setError(t('Something went wrong. Please try again.'));
        }
        setBusy(false);
    };

    const confirmPassword = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        const response = await sendJson('POST', '/user/confirm-password', { password });
        setPassword('');
        setBusy(false);
        if (response.ok) {
            await enable();
        } else {
            setError(t('The password is incorrect.'));
        }
    };

    const confirmCode = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setError(undefined);
        const response = await sendJson('POST', '/user/confirmed-two-factor-authentication', { code });
        if (response.ok) {
            const codes = await sendJson('GET', '/user/two-factor-recovery-codes');
            setRecoveryCodes((await codes.json()) as string[]);
            setStep('codes');
        } else {
            setError(t('The code is not valid. Check the time on your phone and try again.'));
        }
        setBusy(false);
    };

    return (
        <AuthLayout title={t('Protect your account')}>
            {step === 'start' && (
                <div className="space-y-4">
                    <p className="text-sm text-neutral-700">
                        {t('Two-factor authentication is required. You will need an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.')}
                    </p>
                    {error !== undefined && <p className="text-sm text-red-700">{error}</p>}
                    <button
                        type="button"
                        onClick={() => void enable()}
                        disabled={busy}
                        className="w-full rounded-lg bg-neutral-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-800 disabled:opacity-60"
                    >
                        {t('Set up two-factor authentication')}
                    </button>
                </div>
            )}
            {step === 'password' && (
                <form onSubmit={(e) => void confirmPassword(e)} className="space-y-4" noValidate>
                    <p className="text-sm text-neutral-700">{t('This is a secure area. Please confirm your password to continue.')}</p>
                    <Field
                        label={t('Password')}
                        name="password"
                        type="password"
                        autoComplete="current-password"
                        autoFocus
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        error={error}
                    />
                    <SubmitButton disabled={busy}>{t('Confirm')}</SubmitButton>
                </form>
            )}
            {step === 'scan' && (
                <form onSubmit={(e) => void confirmCode(e)} className="space-y-4" noValidate>
                    <p className="text-sm text-neutral-700">{t('Scan this QR code with your authenticator app, then enter the 6-digit code it shows.')}</p>
                    <div className="mx-auto w-48" role="img" aria-label={t('QR code for your authenticator app')} dangerouslySetInnerHTML={{ __html: qrSvg }} />
                    <p className="text-center text-xs break-all text-neutral-600">
                        {t('Or enter this key manually:')} <code className="font-mono">{secret}</code>
                    </p>
                    <Field
                        label={t('Authentication code')}
                        name="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={code}
                        onChange={(e) => setCode(e.target.value)}
                        error={error}
                    />
                    <SubmitButton disabled={busy}>{t('Confirm')}</SubmitButton>
                </form>
            )}
            {step === 'codes' && (
                <div className="space-y-4">
                    <p className="text-sm text-neutral-700">
                        {t('Store these recovery codes somewhere safe. Each one signs you in once if you lose your phone.')}
                    </p>
                    <ul className="grid grid-cols-2 gap-2 rounded-lg bg-neutral-100 p-3 font-mono text-sm">
                        {recoveryCodes.map((recoveryCode) => (
                            <li key={recoveryCode}>{recoveryCode}</li>
                        ))}
                    </ul>
                    <button
                        type="button"
                        onClick={() => router.visit('/dashboard')}
                        className="w-full rounded-lg bg-neutral-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-800"
                    >
                        {t('I have stored my recovery codes')}
                    </button>
                </div>
            )}
        </AuthLayout>
    );
}
