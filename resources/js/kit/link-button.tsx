import type { ComponentProps } from 'react';

/** A quiet action written as a link, such as "Use email instead". */
export function LinkButton({ className = '', type = 'button', ...rest }: ComponentProps<'button'>) {
    return (
        <button
            type={type}
            className={`inline-flex min-h-11 items-center rounded-md px-1 font-semibold text-brand-dark underline underline-offset-4 disabled:text-muted disabled:no-underline ${className}`}
            {...rest}
        />
    );
}
