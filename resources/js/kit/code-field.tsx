import { useId } from 'react';

interface Props {
    label: string;
    value: string;
    onChange: (code: string) => void;
    error?: string;
    length?: number;
}

/**
 * The 6-digit sign-in code. It is one real text box, not six, so pasting,
 * phone autofill and screen readers all work.
 */
export function CodeField({ label, value, onChange, error, length = 6 }: Props) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <div className="relative mt-1 rounded-[10px] focus-within:outline-3 focus-within:outline-offset-4 focus-within:outline-focus">
                <input
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value.replace(/\D/g, '').slice(0, length))}
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    className="absolute inset-0 z-10 w-full cursor-text bg-transparent text-transparent caret-transparent outline-none selection:bg-transparent"
                />
                <div aria-hidden="true" className="flex gap-2">
                    {Array.from({ length }, (_, place) => (
                        <span
                            key={place}
                            className={`grid h-14 min-w-0 flex-1 place-items-center rounded-[10px] border text-2xl font-bold ${error ? 'border-bad bg-bad-soft' : place === value.length ? 'border-2 border-brand' : 'border-edge'}`}
                        >
                            {value[place]}
                        </span>
                    ))}
                </div>
            </div>
            <p id={`${id}-error`} role="alert" className="mt-1 font-semibold text-bad empty:hidden">
                {error}
            </p>
        </div>
    );
}
