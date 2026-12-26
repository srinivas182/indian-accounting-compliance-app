import type { ComponentProps } from 'react';

const looks = {
    main: 'border-brand bg-brand text-white hover:bg-brand-dark',
    plain: 'border-edge bg-white text-ink hover:border-brand hover:bg-soft hover:text-brand-dark',
    danger: 'border-bad/40 bg-white text-bad hover:bg-bad-soft',
} as const;

interface Props extends ComponentProps<'button'> {
    look?: keyof typeof looks;
    wide?: boolean;
    /** Shows that work is going on and stops a second press. */
    busy?: boolean;
}

/** Use one "main" button on each screen. */
export function Button({ look = 'plain', wide = false, busy = false, className = '', children, disabled, type = 'button', ...rest }: Props) {
    return (
        <button
            type={type}
            disabled={disabled || busy}
            aria-busy={busy || undefined}
            className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-4 font-semibold transition-colors disabled:cursor-not-allowed disabled:border-edge disabled:bg-line disabled:text-muted ${looks[look]} ${wide ? 'min-h-13 w-full text-lg' : ''} ${className}`}
            {...rest}
        >
            {busy && <span aria-hidden="true" className="size-4 animate-spin rounded-full border-2 border-current border-r-transparent" />}
            {children}
        </button>
    );
}
