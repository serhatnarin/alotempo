import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

export default function Refused() {
    const t = useTranslator();

    return (
        <AuthLayout title={t('Platform console')}>
            <div className="space-y-4 text-sm text-neutral-700">
                <p>{t('This sign-in was not accepted. Your account may not have access to the platform console.')}</p>
                <a href="/saml/login" className="font-medium text-neutral-950 underline underline-offset-4">
                    {t('Try again')}
                </a>
            </div>
        </AuthLayout>
    );
}
