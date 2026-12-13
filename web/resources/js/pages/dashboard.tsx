import { usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

export default function Dashboard() {
    const t = useTranslator();
    const { auth } = usePage<SharedProps>().props;

    return (
        <AppLayout title={t('Dashboard')}>
            <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{t('Welcome, :name', { name: auth.user?.name ?? '' })}</h1>
        </AppLayout>
    );
}
