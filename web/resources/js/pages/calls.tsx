import { Link, usePage, usePoll } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import type { SharedProps } from '@/types';

interface AgentNow {
    id: string;
    name: string;
    status: 'available' | 'break' | 'offline';
    on_call: boolean;
    since: string;
}

interface Call {
    id: string;
    direction: 'inbound' | 'outbound';
    from: string | null;
    to: string | null;
    queue: string | null;
    agent: string | null;
    started_at: string;
    answered: boolean;
    talk_seconds: number | null;
    in_progress: boolean;
    has_note: boolean;
    note: string | null;
}

interface PageLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    agents: AgentNow[] | null;
    calls: { data: Call[]; links: PageLink[]; current_page: number; last_page: number };
    scope: 'tenant' | 'own';
}

const STATUS_LABELS: Record<string, string> = {
    available: 'Available',
    break: 'On a break',
    offline: 'Offline',
};

function duration(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    return `${String(minutes).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
}

/** Live agent view for supervisors and the call history (ADR-0042). */
export default function Calls({ agents, calls, scope }: Props) {
    const t = useTranslator();
    const { locale } = usePage<SharedProps>().props;
    // Supervisors watch the floor live; the history refreshes with it.
    usePoll(agents === null ? 60_000 : 5_000, { only: ['agents', 'calls'] });
    const time = new Intl.DateTimeFormat(locale, { dateStyle: 'short', timeStyle: 'short' });

    return (
        <AppLayout title={t('Calls')}>
            <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{t('Calls')}</h1>

            {agents !== null && (
                <section aria-labelledby="agents-heading" className="mt-8">
                    <h2 id="agents-heading" className="text-lg font-semibold text-neutral-950">
                        {t('Agents now')}
                    </h2>
                    {agents.length === 0 ? (
                        <p className="mt-2 text-sm text-neutral-600">{t('No agent has opened the desk yet.')}</p>
                    ) : (
                        <ul className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {agents.map((agent) => (
                                <li key={agent.id} className="rounded-xl border border-neutral-200 bg-white px-4 py-3">
                                    <p className="font-medium text-neutral-950">{agent.name}</p>
                                    <p className="mt-1 text-sm text-neutral-600">
                                        {agent.on_call ? t('On a call') : t(STATUS_LABELS[agent.status] ?? agent.status)}
                                        {' · '}
                                        <time dateTime={agent.since}>{time.format(new Date(agent.since))}</time>
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            <section aria-labelledby="history-heading" className="mt-10">
                <h2 id="history-heading" className="text-lg font-semibold text-neutral-950">
                    {scope === 'own' ? t('Your recent calls') : t('Recent calls')}
                </h2>
                {calls.data.length === 0 ? (
                    <p className="mt-2 text-sm text-neutral-600">{t('No calls yet.')}</p>
                ) : (
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-neutral-500">
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('Time')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('Direction')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('From')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('To')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('Queue')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('Agent')}
                                    </th>
                                    <th scope="col" className="pb-2 font-medium">
                                        {t('Result')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {calls.data.map((call) => [
                                    <tr key={call.id} className="border-t border-neutral-200">
                                        <td className="py-2 pr-4 whitespace-nowrap">
                                            <time dateTime={call.started_at}>{time.format(new Date(call.started_at))}</time>
                                        </td>
                                        <td className="py-2 pr-4">{call.direction === 'inbound' ? t('Incoming') : t('Outgoing')}</td>
                                        <td className="py-2 pr-4 font-mono whitespace-nowrap">{call.from ?? '—'}</td>
                                        <td className="py-2 pr-4 font-mono whitespace-nowrap">{call.to ?? '—'}</td>
                                        <td className="py-2 pr-4">{call.queue ?? '—'}</td>
                                        <td className="py-2 pr-4">{call.agent ?? '—'}</td>
                                        <td className="py-2 whitespace-nowrap">
                                            {call.in_progress
                                                ? t('In progress')
                                                : call.answered
                                                  ? `${t('Answered')} · ${duration(call.talk_seconds ?? 0)}`
                                                  : t('Not answered')}
                                            {call.has_note && call.note === null && <span className="ml-2 text-neutral-500">· {t('Has notes')}</span>}
                                        </td>
                                    </tr>,
                                    call.note !== null && (
                                        <tr key={`${call.id}-note`}>
                                            <td />
                                            <td colSpan={6} className="pb-3 text-sm whitespace-pre-line text-neutral-700">
                                                <span className="font-medium text-neutral-500">{t('Notes')}: </span>
                                                {call.note}
                                            </td>
                                        </tr>
                                    ),
                                ])}
                            </tbody>
                        </table>
                    </div>
                )}
                {calls.last_page > 1 && (
                    <nav aria-label={t('Pages')} className="mt-4 flex gap-2 text-sm">
                        {calls.links.map((link, index) =>
                            link.url === null ? null : (
                                <Link
                                    key={`${index}-${link.label}`}
                                    href={link.url}
                                    preserveScroll
                                    aria-current={link.active ? 'page' : undefined}
                                    className="rounded-lg border border-neutral-300 px-3 py-1 aria-[current=page]:bg-neutral-950 aria-[current=page]:text-white"
                                >
                                    {index === 0 ? t('Previous') : index === calls.links.length - 1 ? t('Next') : link.label}
                                </Link>
                            ),
                        )}
                    </nav>
                )}
            </section>
        </AppLayout>
    );
}
