import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function SignedOut() {
    const t = useTranslator();

    return (
        <AuthLayout title={t('Platform console')}>
            <div className="space-y-4 text-sm text-neutral-700">
                <p>{t('You are signed out of the platform console.')}</p>
                <a
                    href="/saml/login"
                    className="inline-flex w-full justify-center rounded-lg bg-neutral-950 px-4 py-2 font-medium text-white focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    {t('Sign in with your company account')}
                </a>
            </div>
        </AuthLayout>
    );
}
