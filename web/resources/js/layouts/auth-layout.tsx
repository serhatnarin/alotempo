import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types';

export default function AuthLayout({ title, children }: { title: string; children: ReactNode }) {
    const { tenant, status } = usePage<SharedProps>().props;

    return (
        <main className="flex min-h-svh items-center justify-center bg-neutral-50 px-4">
            <Head title={title} />
            <div className="w-full max-w-sm space-y-6">
                <div className="flex flex-col items-center gap-3 text-center">
                    <img src="/alotempo-mark.svg" alt="" className="h-12 w-auto" />
                    {tenant !== null && <p className="text-sm text-neutral-600">{tenant.name}</p>}
                    <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{title}</h1>
                </div>
                {status !== null && (
                    <p role="status" className="rounded-lg bg-neutral-100 px-3 py-2 text-sm text-neutral-800">
                        {status}
                    </p>
                )}
                <div className="rounded-2xl border border-neutral-200 bg-white p-6 shadow-sm">{children}</div>
            </div>
        </main>
    );
}
