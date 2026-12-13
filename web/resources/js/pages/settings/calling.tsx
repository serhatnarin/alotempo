import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';

interface Queue {
    id: string;
    name: string;
    ring_timeout_seconds: number;
    max_wait_seconds: number;
    member_ids: string[];
}

interface Agent {
    id: string;
    name: string;
}

interface PhoneNumber {
    id: string;
    e164: string;
    inbound_queue_id: string | null;
    is_default_caller_id: boolean;
}

interface Prefix {
    id: string;
    prefix: string;
}

interface Props {
    queues: Queue[];
    agents: Agent[];
    numbers: PhoneNumber[];
    prefixes: Prefix[];
}

const input = 'block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm text-neutral-950 aria-invalid:border-red-700';
const primary = 'rounded-lg bg-neutral-950 px-4 py-2 text-sm font-medium text-white disabled:opacity-50';
const secondary = 'rounded-lg border border-neutral-300 px-4 py-2 text-sm text-neutral-800 disabled:opacity-50';

function FieldError({ id, message }: { id: string; message: string | undefined }) {
    return message === undefined ? null : (
        <p id={id} className="mt-1 text-sm text-red-700">
            {message}
        </p>
    );
}

function QueueSettings({
    form,
    prefix,
}: {
    form: ReturnType<typeof useForm<{ name: string; ring_timeout_seconds: number; max_wait_seconds: number }>>;
    prefix: string;
}) {
    const t = useTranslator();

    return (
        <div className="grid gap-4 sm:grid-cols-3">
            <div>
                <label htmlFor={`${prefix}-name`} className="text-sm font-medium text-neutral-800">
                    {t('Queue name')}
                </label>
                <input
                    id={`${prefix}-name`}
                    className={`mt-1 ${input}`}
                    value={form.data.name}
                    maxLength={80}
                    required
                    aria-invalid={form.errors.name !== undefined}
                    aria-describedby={`${prefix}-name-error`}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <FieldError id={`${prefix}-name-error`} message={form.errors.name} />
            </div>
            <div>
                <label htmlFor={`${prefix}-ring`} className="text-sm font-medium text-neutral-800">
                    {t('Ring each agent for (seconds)')}
                </label>
                <input
                    id={`${prefix}-ring`}
                    type="number"
                    min={5}
                    max={120}
                    className={`mt-1 ${input}`}
                    value={form.data.ring_timeout_seconds}
                    aria-invalid={form.errors.ring_timeout_seconds !== undefined}
                    aria-describedby={`${prefix}-ring-error`}
                    onChange={(e) => form.setData('ring_timeout_seconds', Number(e.target.value))}
                />
                <FieldError id={`${prefix}-ring-error`} message={form.errors.ring_timeout_seconds} />
            </div>
            <div>
                <label htmlFor={`${prefix}-wait`} className="text-sm font-medium text-neutral-800">
                    {t('Longest wait (seconds)')}
                </label>
                <input
                    id={`${prefix}-wait`}
                    type="number"
                    min={10}
                    max={3600}
                    className={`mt-1 ${input}`}
                    value={form.data.max_wait_seconds}
                    aria-invalid={form.errors.max_wait_seconds !== undefined}
                    aria-describedby={`${prefix}-wait-error`}
                    onChange={(e) => form.setData('max_wait_seconds', Number(e.target.value))}
                />
                <FieldError id={`${prefix}-wait-error`} message={form.errors.max_wait_seconds} />
            </div>
        </div>
    );
}

function QueueCard({ queue, agents }: { queue: Queue; agents: Agent[] }) {
    const t = useTranslator();
    const form = useForm({ name: queue.name, ring_timeout_seconds: queue.ring_timeout_seconds, max_wait_seconds: queue.max_wait_seconds });
    const [members, setMembers] = useState(queue.member_ids);
    const [membersError, setMembersError] = useState<string | undefined>();
    const membersChanged = members.slice().sort().join() !== queue.member_ids.join();

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/settings/queues/${queue.id}`, { preserveScroll: true });
    };

    const saveMembers = () =>
        router.put(
            `/settings/queues/${queue.id}/members`,
            { user_ids: members },
            {
                preserveScroll: true,
                onError: (errors) => setMembersError(Object.values(errors)[0]),
                onSuccess: () => setMembersError(undefined),
            },
        );

    const remove = () => {
        if (window.confirm(t('Delete the queue :name? Numbers that ring it stop taking calls until you choose another queue.', { name: queue.name }))) {
            router.delete(`/settings/queues/${queue.id}`, { preserveScroll: true });
        }
    };

    return (
        <li className="rounded-xl border border-neutral-200 bg-white p-6">
            <form onSubmit={save}>
                <QueueSettings form={form} prefix={`queue-${queue.id}`} />
                <div className="mt-4 flex gap-2">
                    <button type="submit" className={primary} disabled={form.processing || !form.isDirty}>
                        {t('Save')}
                    </button>
                    <button type="button" className={secondary} onClick={remove}>
                        {t('Delete')}
                    </button>
                </div>
            </form>
            <fieldset className="mt-6">
                <legend className="text-sm font-medium text-neutral-800">{t('Agents in this queue')}</legend>
                {agents.length === 0 ? (
                    <p className="mt-2 text-sm text-neutral-600">{t('Nobody here handles calls yet. Give people the Agent role first.')}</p>
                ) : (
                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                        {agents.map((agent) => (
                            <label key={agent.id} className="flex items-center gap-2 text-sm text-neutral-800">
                                <input
                                    type="checkbox"
                                    className="size-4 rounded border-neutral-400"
                                    checked={members.includes(agent.id)}
                                    onChange={(e) => setMembers(e.target.checked ? [...members, agent.id] : members.filter((id) => id !== agent.id))}
                                />
                                {agent.name}
                            </label>
                        ))}
                    </div>
                )}
                <FieldError id={`queue-${queue.id}-members-error`} message={membersError} />
                <button type="button" className={`mt-3 ${secondary}`} disabled={!membersChanged} onClick={saveMembers}>
                    {t('Save agents')}
                </button>
            </fieldset>
        </li>
    );
}

function NumberRow({ number, queues }: { number: PhoneNumber; queues: Queue[] }) {
    const t = useTranslator();
    const form = useForm({ inbound_queue_id: number.inbound_queue_id, is_default_caller_id: number.is_default_caller_id });

    return (
        <tr className="border-t border-neutral-200">
            <td className="py-3 pr-4 font-mono text-sm text-neutral-900">{number.e164}</td>
            <td className="py-3 pr-4">
                <label className="sr-only" htmlFor={`number-${number.id}-queue`}>
                    {t('Rings queue')}
                </label>
                <select
                    id={`number-${number.id}-queue`}
                    className={input}
                    value={form.data.inbound_queue_id ?? ''}
                    onChange={(e) => form.setData('inbound_queue_id', e.target.value === '' ? null : e.target.value)}
                >
                    <option value="">{t('No queue (calls are refused)')}</option>
                    {queues.map((queue) => (
                        <option key={queue.id} value={queue.id}>
                            {queue.name}
                        </option>
                    ))}
                </select>
                <FieldError id={`number-${number.id}-error`} message={form.errors.inbound_queue_id} />
            </td>
            <td className="py-3 pr-4">
                <label className="flex items-center gap-2 text-sm text-neutral-800">
                    <input
                        type="checkbox"
                        className="size-4 rounded border-neutral-400"
                        checked={form.data.is_default_caller_id}
                        onChange={(e) => form.setData('is_default_caller_id', e.target.checked)}
                    />
                    {t('Default caller ID')}
                </label>
            </td>
            <td className="py-3 text-right">
                <button
                    type="button"
                    className={secondary}
                    disabled={form.processing || !form.isDirty}
                    onClick={() => form.put(`/settings/numbers/${number.id}`, { preserveScroll: true })}
                >
                    {t('Save')}
                </button>
            </td>
        </tr>
    );
}

export default function Calling({ queues, agents, numbers, prefixes }: Props) {
    const t = useTranslator();
    const newQueue = useForm({ name: '', ring_timeout_seconds: 20, max_wait_seconds: 300 });
    const newPrefix = useForm({ prefix: '' });

    const createQueue = (event: FormEvent) => {
        event.preventDefault();
        newQueue.post('/settings/queues', { preserveScroll: true, onSuccess: () => newQueue.reset() });
    };

    const addPrefix = (event: FormEvent) => {
        event.preventDefault();
        newPrefix.post('/settings/dial-prefixes', { preserveScroll: true, onSuccess: () => newPrefix.reset() });
    };

    return (
        <AppLayout title={t('Calling')}>
            <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{t('Calling')}</h1>

            <section aria-labelledby="queues-heading" className="mt-10">
                <h2 id="queues-heading" className="text-lg font-semibold text-neutral-950">
                    {t('Queues')}
                </h2>
                <p className="mt-1 text-sm text-neutral-600">{t('Callers wait in a queue until one of its available agents is free; the agent who has waited longest rings first.')}</p>
                <ul className="mt-4 space-y-4">
                    {queues.map((queue) => (
                        <QueueCard key={queue.id} queue={queue} agents={agents} />
                    ))}
                </ul>
                <form onSubmit={createQueue} className="mt-4 rounded-xl border border-dashed border-neutral-300 p-6">
                    <h3 className="mb-4 text-sm font-medium text-neutral-800">{t('New queue')}</h3>
                    <QueueSettings form={newQueue} prefix="new-queue" />
                    <button type="submit" className={`mt-4 ${primary}`} disabled={newQueue.processing}>
                        {t('Create queue')}
                    </button>
                </form>
            </section>

            <section aria-labelledby="numbers-heading" className="mt-12">
                <h2 id="numbers-heading" className="text-lg font-semibold text-neutral-950">
                    {t('Phone numbers')}
                </h2>
                {numbers.length === 0 ? (
                    <p className="mt-2 text-sm text-neutral-600">{t('Your call centre has no phone numbers yet. We add them for you once they are ready.')}</p>
                ) : (
                    <table className="mt-4 w-full text-left">
                        <thead>
                            <tr className="text-sm text-neutral-500">
                                <th scope="col" className="pb-2 font-medium">
                                    {t('Number')}
                                </th>
                                <th scope="col" className="pb-2 font-medium">
                                    {t('Rings queue')}
                                </th>
                                <th scope="col" className="pb-2 font-medium">
                                    {t('Outbound')}
                                </th>
                                <th scope="col" className="pb-2">
                                    <span className="sr-only">{t('Actions')}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {numbers.map((number) => (
                                <NumberRow key={number.id} number={number} queues={queues} />
                            ))}
                        </tbody>
                    </table>
                )}
            </section>

            <section aria-labelledby="prefixes-heading" className="mt-12">
                <h2 id="prefixes-heading" className="text-lg font-semibold text-neutral-950">
                    {t('Allowed destinations')}
                </h2>
                <p className="mt-1 text-sm text-neutral-600">
                    {t('Agents can only call numbers that start with one of these codes. With none, outbound calls are off. This protects you from toll fraud.')}
                </p>
                {prefixes.length > 0 && (
                    <ul className="mt-4 flex flex-wrap gap-2">
                        {prefixes.map((prefix) => (
                            <li key={prefix.id} className="flex items-center gap-2 rounded-full border border-neutral-300 bg-white py-1 pr-1 pl-3 font-mono text-sm">
                                {prefix.prefix}
                                <button
                                    type="button"
                                    aria-label={t('Remove :prefix', { prefix: prefix.prefix })}
                                    className="rounded-full px-2 text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900"
                                    onClick={() => router.delete(`/settings/dial-prefixes/${prefix.id}`, { preserveScroll: true })}
                                >
                                    ×
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <form onSubmit={addPrefix} className="mt-4 flex items-start gap-2">
                    <div>
                        <label htmlFor="prefix" className="sr-only">
                            {t('Country or area code')}
                        </label>
                        <input
                            id="prefix"
                            className={`font-mono ${input}`}
                            placeholder="+90"
                            maxLength={8}
                            value={newPrefix.data.prefix}
                            aria-invalid={newPrefix.errors.prefix !== undefined}
                            aria-describedby="prefix-error"
                            onChange={(e) => newPrefix.setData('prefix', e.target.value)}
                        />
                        <FieldError id="prefix-error" message={newPrefix.errors.prefix} />
                    </div>
                    <button type="submit" className={primary} disabled={newPrefix.processing}>
                        {t('Allow')}
                    </button>
                </form>
            </section>
        </AppLayout>
    );
}
