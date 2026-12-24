import { useId, type ComponentProps } from 'react';

interface Props extends Omit<ComponentProps<'select'>, 'id'> {
    label: string;
    options?: readonly { value: string; label: string }[];
    /** The same list, in named parts. */
    groups?: readonly { label: string; options: readonly { value: string; label: string }[] }[];
    help?: string;
    error?: string;
    /** Shown first, when nothing is chosen yet. */
    empty?: string;
}

/** The phone's own list. Use it for more than five choices. */
export function Select({ label, options = [], groups = [], help, error, empty, className = '', ...rest }: Props) {
    const id = useId();
    const note = error ?? help;

    return (
        <div className={className}>
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <select
                id={id}
                aria-invalid={error ? true : undefined}
                aria-describedby={note ? `${id}-note` : undefined}
                className={`mt-1 min-h-12 w-full rounded-[10px] border bg-white px-3 text-lg ${error ? 'border-2 border-bad' : 'border-edge'}`}
                {...rest}
            >
                {empty !== undefined && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
                {groups.map((group) => (
                    <optgroup key={group.label} label={group.label}>
                        {group.options.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </optgroup>
                ))}
            </select>
            {note && (
                <p id={`${id}-note`} className={`mt-1 ${error ? 'font-semibold text-bad' : 'text-muted'}`}>
                    {note}
                </p>
            )}
        </div>
    );
}
