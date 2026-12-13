import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

/** Signed-in shell: tenant name, navigation by permission, sign-out. */
export default function AppLayout({ title, children }: { title: string; children: ReactNode }) {
    const t = useTranslator();
    const { auth, tenant, status } = usePage<SharedProps>().props;
    const can = (permission: string) => auth.user?.permissions.includes(permission) ?? false;

    return (
        <div className="min-h-svh bg-neutral-50">
            <Head title={title} />
            <header className="flex items-center justify-between border-b border-neutral-200 bg-white px-6 py-3">
                <div className="flex items-center gap-3">
                    <img src="/alotempo-mark.svg" alt="" className="h-7 w-auto" />
                    <span className="text-sm font-medium text-neutral-800">{tenant?.name}</span>
                    <nav aria-label={t('Main')} className="ml-6 flex gap-4 text-sm">
                        <Link href="/dashboard" className="text-neutral-700 hover:text-neutral-950">
                            {t('Dashboard')}
                        </Link>
                        {(can('calls.monitor') || can('reports.view') || can('calls.handle')) && (
                            <Link href="/calls" className="text-neutral-700 hover:text-neutral-950">
                                {t('Calls')}
                            </Link>
                        )}
                        {can('calls.handle') && (
                            <Link href="/desk" className="text-neutral-700 hover:text-neutral-950">
                                {t('Desk')}
                            </Link>
                        )}
                        {can('users.view') && (
                            <Link href="/settings/users" className="text-neutral-700 hover:text-neutral-950">
                                {t('People')}
                            </Link>
                        )}
                        {can('routing.manage') && (
                            <Link href="/settings/calling" className="text-neutral-700 hover:text-neutral-950">
                                {t('Calling')}
                            </Link>
                        )}
                    </nav>
                </div>
                <button type="button" onClick={() => router.post('/logout')} className="text-sm text-neutral-700 underline underline-offset-4">
                    {t('Sign out')}
                </button>
            </header>
            <main className="mx-auto max-w-5xl px-6 py-10">
                {status !== null && (
                    <p role="status" className="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        {status}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
