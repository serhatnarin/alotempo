export type Locale = 'en' | 'tr';

export interface AuthUser {
    id: string;
    name: string;
    email: string;
    locale: Locale;
    two_factor_enabled: boolean;
    permissions: string[];
}

export interface SharedProps {
    [key: string]: unknown;
    locale: Locale;
    translations: Record<string, string>;
    tenant: { name: string } | null;
    auth: { user: AuthUser | null };
    staff: { name: string | null } | null;
    status: string | null;
    errors: Record<string, string>;
}
