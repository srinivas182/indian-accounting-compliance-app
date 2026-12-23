import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

/** A line in a list that opens another page. */
export function LinkRow({ href, title, note, end }: { href: string; title: string; note?: ReactNode; end?: ReactNode }) {
    return (
        <li className="border-b border-line last:border-0">
            <Link href={href} className="flex min-h-14 items-center gap-3 rounded-lg py-2 hover:bg-soft">
                <span className="min-w-0 grow">
                    <span className="block font-semibold break-words">{title}</span>
                    {note && <span className="block text-muted">{note}</span>}
                </span>
                {end}
                <svg viewBox="0 0 24 24" aria-hidden="true" className="size-5 shrink-0 text-muted" fill="none" stroke="currentColor" strokeWidth="2">
                    <path d="M9 5l7 7-7 7" />
                </svg>
            </Link>
        </li>
    );
}

/** A link that looks like a button, for moving to a page or downloading a file. */
export function LinkAsButton({ href, look = 'plain', download = false, children }: { href: string; look?: 'main' | 'plain'; download?: boolean; children: ReactNode }) {
    const style = `inline-flex min-h-11 items-center justify-center rounded-[10px] border px-4 font-semibold ${look === 'main' ? 'border-brand bg-brand text-white hover:bg-brand-dark' : 'border-edge bg-white text-ink hover:bg-soft'}`;
    return download ? (
        <a href={href} download className={style}>
            {children}
        </a>
    ) : (
        <Link href={href} className={style}>
            {children}
        </Link>
    );
}
