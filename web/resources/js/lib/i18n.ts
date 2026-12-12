import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types';

/**
 * Translates an English source string with the server's lang/{locale}.json,
 * replacing :placeholders. Missing keys fall back to English, never to a key.
 */
export function useTranslator(): (key: string, replace?: Record<string, string>) => string {
    const { translations } = usePage<SharedProps>().props;

    return (key, replace = {}) =>
        Object.entries(replace).reduce(
            (text, [name, value]) => text.replaceAll(`:${name}`, value),
            translations[key] ?? key,
        );
}
