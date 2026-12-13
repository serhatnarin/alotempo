import { Head, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

/** Platform console shell (ADR-0048): SellTickets staff only, on its own host. */
export default function ConsoleLayout({ title, children }: { title: string; children: ReactNode }) {
    const t = useTranslator();
    const { staff, status } = usePage<SharedProps>().props;

    return (
        <div className="min-h-svh bg-neutral-50">
            <Head title={`${title} · ${t('Platform console')}`} />
            <header className="border-b border-neutral-200 bg-white">
                <div className="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
                    <div className="flex items-center gap-3">
                        <img src="/alotempo-mark.svg" alt="" className="h-8 w-auto" />
                        <span className="text-sm font-semibold text-neutral-950">{t('Platform console')}</span>
                    </div>
                    {staff !== null && (
                        <div className="flex items-center gap-4 text-sm text-neutral-700">
                            {staff.name !== null && <span>{staff.name}</span>}
                            <button
                                type="button"
                                onClick={() => router.post('/console/sign-out')}
                                className="rounded-lg px-3 py-1.5 font-medium text-neutral-900 hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:outline-none"
                            >
                                {t('Sign out')}
                            </button>
                        </div>
                    )}
                </div>
            </header>
            <main className="mx-auto max-w-5xl space-y-6 px-4 py-8">
                <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{title}</h1>
                {status !== null && (
                    <p role="status" className="rounded-lg bg-neutral-100 px-3 py-2 text-sm text-neutral-800">
                        {status}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
