import { useId, type ComponentProps } from 'react';

interface Props extends Omit<ComponentProps<'input'>, 'id'> {
    label: string;
    help?: string;
    error?: string;
    before?: string;
}

/** A text box with its label, help and error joined for screen readers. */
export function Field({ label, help, error, before, className = '', ...rest }: Props) {
    const id = useId();
    const note = error ?? help;

    return (
        <div className={className}>
            <label htmlFor={id} className="font-medium">
                {label}
            </label>
            <div className={`mt-1 flex min-h-12 items-center rounded-[10px] border bg-white focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-focus ${error ? 'border-2 border-bad' : 'border-edge'}`}>
                {before && <span className="pl-3 font-semibold text-muted">{before}</span>}
                <input
                    id={id}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={note ? `${id}-note` : undefined}
                    className="min-h-12 w-full min-w-0 bg-transparent px-3 text-lg outline-none"
                    {...rest}
                />
            </div>
            {note && (
                <p id={`${id}-note`} className={`mt-1 ${error ? 'font-semibold text-bad' : 'text-muted'}`}>
                    {note}
                </p>
            )}
        </div>
    );
}
