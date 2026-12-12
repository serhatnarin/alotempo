import type { InputHTMLAttributes } from 'react';

interface FieldProps extends InputHTMLAttributes<HTMLInputElement> {
    label: string;
    name: string;
    error?: string;
}

export function Field({ label, name, error, ...input }: FieldProps) {
    const errorId = `${name}-error`;

    return (
        <div className="space-y-1.5">
            <label htmlFor={name} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            <input
                id={name}
                name={name}
                aria-invalid={error !== undefined}
                aria-describedby={error === undefined ? undefined : errorId}
                className="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-neutral-950 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 aria-invalid:border-red-700"
                {...input}
            />
            {error !== undefined && (
                <p id={errorId} className="text-sm text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}

export function SubmitButton({ children, disabled }: { children: string; disabled?: boolean }) {
    return (
        <button
            type="submit"
            disabled={disabled}
            className="w-full rounded-lg bg-neutral-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-800 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60"
        >
            {children}
        </button>
    );
}
