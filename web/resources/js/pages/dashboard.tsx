import { Head, router, usePage } from '@inertiajs/react';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

export default function Dashboard() {
    const t = useTranslator();
    const { auth, tenant } = usePage<SharedProps>().props;

    return (
        <main className="min-h-svh bg-neutral-50">
            <Head title={t('Dashboard')} />
            <header className="flex items-center justify-between border-b border-neutral-200 bg-white px-6 py-3">
                <div className="flex items-center gap-3">
                    <img src="/alotempo-mark.svg" alt="" className="h-7 w-auto" />
                    <span className="text-sm font-medium text-neutral-800">{tenant?.name}</span>
                </div>
                <button type="button" onClick={() => router.post('/logout')} className="text-sm text-neutral-700 underline underline-offset-4">
                    {t('Sign out')}
                </button>
            </header>
            <section className="mx-auto max-w-5xl px-6 py-10">
                <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{t('Welcome, :name', { name: auth.user?.name ?? '' })}</h1>
            </section>
        </main>
    );
}
