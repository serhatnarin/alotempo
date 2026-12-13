import { type FormEvent, useCallback, useEffect, useRef, useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { sendJson } from '@/lib/http';
import { useTranslator } from '@/lib/i18n';
import { type CallView, IDLE_CALL, isE164, Phone, type PhoneState } from '@/lib/phone';

type AgentStatus = 'available' | 'break' | 'offline';

const STATUS_LABELS: Record<AgentStatus, string> = {
    available: 'Available',
    break: 'On a break',
    offline: 'Offline',
};

const PHONE_LABELS: Record<PhoneState, string> = {
    offline: 'Phone off',
    connecting: 'Connecting…',
    registered: 'Phone ready',
    failed: 'Phone unavailable',
};

const CALL_LABELS: Record<CallView['state'], string> = {
    idle: 'No call',
    ringing: 'Incoming call',
    dialling: 'Calling…',
    connected: 'On a call',
};

interface LastCall {
    id: string;
    direction: 'inbound' | 'outbound';
    party: string | null;
    ended_at: string;
    note: string | null;
}

/** Wrap-up note for the agent's last call (ADR-0044). */
function WrapUp({ call }: { call: LastCall }) {
    const t = useTranslator();
    const [body, setBody] = useState(call.note ?? '');
    const [saved, setSaved] = useState(call.note !== null);
    const [error, setError] = useState<string | null>(null);

    const save = async (event: FormEvent) => {
        event.preventDefault();
        const response = await sendJson('PUT', `/calls/${call.id}/note`, { body });
        if (response.ok) {
            setSaved(true);
            setError(null);
        } else {
            setError(t('The note could not be saved. Try again.'));
        }
    };

    return (
        <section aria-labelledby="wrap-up-heading" className="mt-6 rounded-xl border border-neutral-200 bg-white p-6">
            <h2 id="wrap-up-heading" className="text-sm font-medium text-neutral-500">
                {t('Notes for your last call')}
            </h2>
            <p className="mt-1 text-sm text-neutral-700">
                {call.direction === 'inbound' ? t('Incoming') : t('Outgoing')}
                {call.party !== null && <span className="ml-2 font-mono">{call.party}</span>}
            </p>
            <form onSubmit={(event) => void save(event)} className="mt-3">
                <label htmlFor="wrap-up" className="sr-only">
                    {t('Notes')}
                </label>
                <textarea
                    id="wrap-up"
                    rows={4}
                    maxLength={4000}
                    value={body}
                    onChange={(event) => {
                        setBody(event.target.value);
                        setSaved(false);
                    }}
                    className="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
                />
                {error !== null && (
                    <p role="alert" className="mt-1 text-sm text-red-700">
                        {error}
                    </p>
                )}
                <div className="mt-2 flex items-center gap-3">
                    <button type="submit" disabled={body.trim() === '' || saved} className="rounded-lg bg-neutral-950 px-4 py-2 text-sm font-medium text-white disabled:opacity-40">
                        {t('Save notes')}
                    </button>
                    {saved && (
                        <span role="status" className="text-sm text-emerald-800">
                            {t('Saved')}
                        </span>
                    )}
                </div>
            </form>
        </section>
    );
}

const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'];

function elapsed(since: number | null, now: number): string {
    if (since === null) {
        return '';
    }
    const seconds = Math.max(0, Math.floor((now - since) / 1000));
    const minutes = Math.floor(seconds / 60);

    return `${String(minutes).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
}

/**
 * Agent desk (ADR-0041, ADR-0042): availability, browser phone, dialpad.
 * Agents can only be available while their phone is registered, so the
 * platform never offers a call to an agent who cannot hear it.
 */
export default function Desk({ status: initialStatus, callingAvailable }: { status: AgentStatus; callingAvailable: boolean }) {
    const t = useTranslator();
    const audio = useRef<HTMLAudioElement>(null);
    const phone = useRef<Phone | null>(null);
    const statusRef = useRef<AgentStatus>(initialStatus);
    const [status, setStatus] = useState<AgentStatus>(initialStatus);
    const [phoneState, setPhoneState] = useState<PhoneState>('offline');
    const [call, setCall] = useState<CallView>(IDLE_CALL);
    const [number, setNumber] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [now, setNow] = useState(() => Date.now());
    const [lastCall, setLastCall] = useState<LastCall | null>(null);

    const loadLastCall = useCallback(async (): Promise<void> => {
        const response = await sendJson('GET', '/telephony/last-call');
        if (response.ok) {
            const body = (await response.json()) as { call: LastCall | null };
            setLastCall(body.call);
        }
    }, []);

    useEffect(() => {
        void loadLastCall();
    }, [loadLastCall]);

    // When a call ends, its record closes within moments; offer its note.
    useEffect(() => {
        if (call.state !== 'idle') {
            return;
        }
        const timer = window.setTimeout(() => void loadLastCall(), 1500);

        return () => window.clearTimeout(timer);
    }, [call.state, loadLastCall]);

    const changeStatus = useCallback(
        async (next: AgentStatus, keepalive = false): Promise<void> => {
            const response = await sendJson('PUT', '/telephony/agent-status', { status: next }, { keepalive });
            if (!response.ok) {
                setError(t('Your status could not be changed. Try again.'));

                return;
            }
            const body = (await response.json()) as { status: AgentStatus };
            statusRef.current = body.status;
            setStatus(body.status);
            setError(null);
        },
        [t],
    );

    useEffect(() => {
        if (!callingAvailable || audio.current === null) {
            return;
        }
        const instance = new Phone(audio.current, {
            onState: (state) => {
                setPhoneState(state);
                // A phone that cannot ring must not be offered calls.
                if (state !== 'registered' && statusRef.current === 'available') {
                    void changeStatus('offline');
                }
            },
            onCall: setCall,
        });
        phone.current = instance;
        void instance.start();

        const leave = () => {
            if (statusRef.current === 'available') {
                void changeStatus('offline', true);
            }
        };
        window.addEventListener('pagehide', leave);

        return () => {
            window.removeEventListener('pagehide', leave);
            leave();
            instance.stop();
            phone.current = null;
        };
    }, [callingAvailable, changeStatus]);

    useEffect(() => {
        if (call.state !== 'connected') {
            return;
        }
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, [call.state]);

    const press = (key: string) => {
        if (call.state === 'connected') {
            phone.current?.sendDigit(key);

            return;
        }
        setNumber((value) => (value.length < 16 ? value + key : value));
    };

    const dial = () => {
        const destination = number.replace(/[\s()-]/g, '');
        if (!isE164(destination)) {
            setError(t('Enter the number in international format, starting with +.'));

            return;
        }
        setError(null);
        if (phone.current?.dial(destination) === true) {
            setNumber('');
        }
    };

    const canDial = phoneState === 'registered' && call.state === 'idle';

    return (
        <AppLayout title={t('Desk')}>
            <audio ref={audio} autoPlay hidden />
            <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">{t('Desk')}</h1>

            {!callingAvailable && (
                <p role="status" className="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {t('Browser calling is not available yet.')}
                </p>
            )}
            {error !== null && (
                <p role="alert" className="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                    {error}
                </p>
            )}

            <div className="mt-8 grid gap-6 md:grid-cols-2">
                <section aria-labelledby="status-heading" className="rounded-xl border border-neutral-200 bg-white p-6">
                    <h2 id="status-heading" className="text-sm font-medium text-neutral-500">
                        {t('Your status')}
                    </h2>
                    <div role="radiogroup" aria-labelledby="status-heading" className="mt-4 flex gap-2">
                        {(Object.keys(STATUS_LABELS) as AgentStatus[]).map((value) => {
                            const blocked = value === 'available' && phoneState !== 'registered';

                            return (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={status === value}
                                    disabled={blocked}
                                    onClick={() => void changeStatus(value)}
                                    className="rounded-lg border border-neutral-300 px-4 py-2 text-sm text-neutral-800 aria-checked:border-neutral-950 aria-checked:bg-neutral-950 aria-checked:text-white disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    {t(STATUS_LABELS[value])}
                                </button>
                            );
                        })}
                    </div>
                    <p className="mt-4 text-sm text-neutral-600" aria-live="polite">
                        {t(PHONE_LABELS[phoneState])}
                    </p>
                    {phoneState !== 'registered' && callingAvailable && (
                        <p className="mt-1 text-xs text-neutral-500">{t('You can be available once your phone is ready.')}</p>
                    )}
                </section>

                <section aria-labelledby="call-heading" className="rounded-xl border border-neutral-200 bg-white p-6">
                    <h2 id="call-heading" className="text-sm font-medium text-neutral-500">
                        {t('Current call')}
                    </h2>
                    <div aria-live="assertive" className="mt-4">
                        <p className="text-lg font-medium text-neutral-950">{t(CALL_LABELS[call.state])}</p>
                        {call.party !== '' && <p className="mt-1 font-mono text-sm text-neutral-700">{call.party}</p>}
                        {call.state === 'connected' && <p className="mt-1 font-mono text-sm text-neutral-500">{elapsed(call.startedAt, now)}</p>}
                    </div>
                    <div className="mt-4 flex gap-2">
                        {call.state === 'ringing' && (
                            <button type="button" onClick={() => phone.current?.answer()} className="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white">
                                {t('Answer')}
                            </button>
                        )}
                        {call.state === 'connected' && (
                            <button
                                type="button"
                                aria-pressed={call.muted}
                                onClick={() => phone.current?.toggleMute()}
                                className="rounded-lg border border-neutral-300 px-4 py-2 text-sm text-neutral-800 aria-pressed:bg-neutral-200"
                            >
                                {call.muted ? t('Unmute') : t('Mute')}
                            </button>
                        )}
                        {call.state !== 'idle' && (
                            <button type="button" onClick={() => phone.current?.hangup()} className="rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white">
                                {call.state === 'ringing' ? t('Decline') : t('Hang up')}
                            </button>
                        )}
                    </div>

                    <form
                        className="mt-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            dial();
                        }}
                    >
                        <label htmlFor="number" className="text-sm font-medium text-neutral-700">
                            {t('Number to call')}
                        </label>
                        <input
                            id="number"
                            type="tel"
                            inputMode="tel"
                            autoComplete="off"
                            value={number}
                            onChange={(event) => setNumber(event.target.value)}
                            placeholder="+90…"
                            disabled={call.state !== 'idle'}
                            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 font-mono text-sm"
                        />
                        <div className="mt-3 grid grid-cols-3 gap-2" aria-label={t('Dialpad')} role="group">
                            {KEYS.map((key) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => press(key)}
                                    className="rounded-lg border border-neutral-200 py-2 font-mono text-base text-neutral-900 hover:bg-neutral-50"
                                >
                                    {key}
                                </button>
                            ))}
                        </div>
                        <button
                            type="submit"
                            disabled={!canDial}
                            className="mt-3 w-full rounded-lg bg-neutral-950 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {t('Call')}
                        </button>
                    </form>
                </section>
            </div>

            {lastCall !== null && call.state === 'idle' && <WrapUp key={lastCall.id} call={lastCall} />}
        </AppLayout>
    );
}
