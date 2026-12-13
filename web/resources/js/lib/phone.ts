import { type RTCSession, UA, WebSocketInterface } from 'jssip';
import { sendJson } from '@/lib/http';

/**
 * Browser calling for the agent desktop (ADR-0041): registers with the SIP
 * edge over WebSocket using short-lived credentials from the web app, and
 * renews them before they expire. Audio only; no screen, camera or
 * keystroke capture (rulebook 00).
 */

export interface SipCredentials {
    username: string;
    password: string;
    identity: string;
    websocket_url: string;
    expires_at: string;
}

export type PhoneState = 'offline' | 'connecting' | 'registered' | 'failed';

export type CallState = 'idle' | 'ringing' | 'dialling' | 'connected';

export interface CallView {
    state: CallState;
    direction: 'inbound' | 'outbound' | null;
    /** Masked for display; the full number is never shown to agents. */
    party: string;
    muted: boolean;
    startedAt: number | null;
}

export const IDLE_CALL: CallView = { state: 'idle', direction: null, party: '', muted: false, startedAt: null };

/** Renew credentials this long before they expire. */
const RENEW_BEFORE_MS = 10 * 60 * 1000;

const E164 = /^\+[1-9][0-9]{1,14}$/;

export function isE164(value: string): boolean {
    return E164.test(value);
}

/** "+905321234567" → "+90 53* *** **67": enough to recognise, not to dial (rulebook 04). */
export function maskNumber(value: string): string {
    if (!isE164(value)) {
        return '';
    }
    const digits = value.slice(1);
    const visibleStart = Math.min(4, digits.length - 2);
    const masked = digits
        .split('')
        .map((d, i) => (i < visibleStart || i >= digits.length - 2 ? d : '*'))
        .join('');

    return `+${masked.slice(0, 2)} ${masked.slice(2)}`.trim();
}

export async function fetchCredentials(): Promise<SipCredentials | null> {
    const response = await sendJson('POST', '/telephony/sip-credentials');
    if (response.status !== 201) {
        return null;
    }

    return (await response.json()) as SipCredentials;
}

export interface PhoneEvents {
    onState: (state: PhoneState) => void;
    onCall: (call: CallView) => void;
}

export class Phone {
    private ua: UA | null = null;
    /** A UA replaced during a call; stopped when that call ends. */
    private retired: UA | null = null;
    private session: RTCSession | null = null;
    private renewTimer: number | null = null;
    private call: CallView = IDLE_CALL;
    private stopped = false;

    constructor(
        private readonly audio: HTMLAudioElement,
        private readonly events: PhoneEvents,
    ) {}

    async start(): Promise<void> {
        this.stopped = false;
        this.events.onState('connecting');
        const credentials = await fetchCredentials();
        if (credentials === null || this.stopped) {
            this.events.onState('failed');

            return;
        }
        this.connect(credentials);
    }

    stop(): void {
        this.stopped = true;
        if (this.renewTimer !== null) {
            window.clearTimeout(this.renewTimer);
            this.renewTimer = null;
        }
        this.session?.terminate();
        this.ua?.stop();
        this.ua = null;
        this.retired?.stop();
        this.retired = null;
        this.events.onState('offline');
    }

    dial(destination: string): boolean {
        if (this.ua === null || this.session !== null || !isE164(destination)) {
            return false;
        }
        const domain = this.ua.configuration.uri?.host ?? '';
        const session = this.ua.call(`sip:${destination}@${domain}`, {
            mediaConstraints: { audio: true, video: false },
        });
        this.track(session, 'outbound', maskNumber(destination));

        return true;
    }

    answer(): void {
        if (this.session !== null && this.call.state === 'ringing') {
            this.session.answer({ mediaConstraints: { audio: true, video: false } });
        }
    }

    hangup(): void {
        this.session?.terminate();
    }

    toggleMute(): void {
        if (this.session === null || this.call.state !== 'connected') {
            return;
        }
        if (this.call.muted) {
            this.session.unmute({ audio: true });
        } else {
            this.session.mute({ audio: true });
        }
        this.update({ muted: !this.call.muted });
    }

    sendDigit(digit: string): void {
        if (this.session !== null && this.call.state === 'connected' && /^[0-9*#]$/.test(digit)) {
            this.session.sendDTMF(digit);
        }
    }

    private connect(credentials: SipCredentials): void {
        const previous = this.ua;
        const ua = new UA({
            sockets: [new WebSocketInterface(credentials.websocket_url)],
            uri: credentials.identity,
            authorization_user: credentials.username,
            password: credentials.password,
            register: true,
            session_timers: false,
            user_agent: 'alotempo-desk',
        });
        ua.on('registered', () => {
            if (this.ua === ua) {
                this.events.onState('registered');
            }
        });
        ua.on('registrationFailed', () => {
            if (this.ua === ua) {
                this.events.onState('failed');
            }
        });
        ua.on('disconnected', () => {
            if (!this.stopped && this.ua === ua) {
                this.events.onState('connecting');
            }
        });
        ua.on('newRTCSession', (event) => {
            if (event.originator !== 'remote') {
                return;
            }
            if (this.session !== null) {
                // One call at a time: the platform never offers a second
                // call to a busy agent, so this only guards against races.
                event.session.terminate({ status_code: 486 });

                return;
            }
            const caller = event.session.remote_identity?.uri.user ?? '';
            this.track(event.session, 'inbound', maskNumber(caller));
        });
        this.ua = ua;
        ua.start();

        // Renew before expiry; the old registration ends when the new UA
        // registers, so calls keep coming in during the switch.
        const renewIn = Date.parse(credentials.expires_at) - Date.now() - RENEW_BEFORE_MS;
        this.renewTimer = window.setTimeout(() => void this.renew(), Math.max(renewIn, 60_000));
        if (previous !== null) {
            if (this.session === null) {
                previous.stop();
            } else {
                this.retired?.stop();
                this.retired = previous;
            }
        }
    }

    private async renew(): Promise<void> {
        const credentials = await fetchCredentials();
        if (this.stopped) {
            return;
        }
        if (credentials === null) {
            this.events.onState('failed');

            return;
        }
        this.connect(credentials);
    }

    private track(session: RTCSession, direction: 'inbound' | 'outbound', party: string): void {
        this.session = session;
        this.call = { state: direction === 'inbound' ? 'ringing' : 'dialling', direction, party, muted: false, startedAt: null };
        this.events.onCall(this.call);

        session.on('peerconnection', ({ peerconnection }) => {
            peerconnection.addEventListener('track', (track) => {
                this.audio.srcObject = track.streams[0] ?? new MediaStream([track.track]);
                void this.audio.play();
            });
        });
        session.on('confirmed', () => this.update({ state: 'connected', startedAt: Date.now() }));
        const finish = () => {
            this.session = null;
            this.audio.srcObject = null;
            this.retired?.stop();
            this.retired = null;
            this.call = IDLE_CALL;
            this.events.onCall(IDLE_CALL);
        };
        session.on('ended', finish);
        session.on('failed', finish);
    }

    private update(change: Partial<CallView>): void {
        this.call = { ...this.call, ...change };
        this.events.onCall(this.call);
    }
}
