import { useId } from 'react';

interface Option<T extends string> {
    value: T;
    label: string;
    help?: string;
}

interface Props<T extends string> {
    label: string;
    options: readonly Option<T>[];
    value: T | null;
    onChange: (value: T) => void;
    error?: string;
}

/** Large buttons to pick one thing. Better than a list that opens, for up to five choices. */
export function Choice<T extends string>({ label, options, value, onChange, error }: Props<T>) {
    const name = useId();

    return (
        <fieldset>
            <legend className="font-medium">{label}</legend>
            <div className="mt-1 flex flex-wrap gap-2">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex min-h-12 grow cursor-pointer flex-col justify-center rounded-[10px] border border-edge bg-white px-4 py-2 has-checked:border-brand has-checked:bg-brand-soft has-checked:shadow-[inset_0_0_0_1px_var(--color-brand)] has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus"
                    >
                        <input type="radio" name={name} checked={value === option.value} onChange={() => onChange(option.value)} className="sr-only" />
                        <span className="font-semibold">{option.label}</span>
                        {option.help && <span className="text-muted">{option.help}</span>}
                    </label>
                ))}
            </div>
            {error && (
                <p role="alert" className="mt-1 font-semibold text-bad">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
