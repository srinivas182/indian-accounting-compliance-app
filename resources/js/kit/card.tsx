import type { ReactNode } from 'react';

export function Card({ title, action, children }: { title?: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-line bg-white p-5">
            {(title || action) && (
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                    {title && <h2 className="text-lg font-bold">{title}</h2>}
                    {action}
                </div>
            )}
            {children}
        </section>
    );
}

/** One line in a list: a name, a short note, and a status or button. */
export function Row({ title, note, end }: { title: string; note?: string; end?: ReactNode }) {
    return (
        <li className="flex min-h-14 items-center gap-3 border-b border-line py-2 last:border-0">
            <div className="min-w-0 grow">
                <p className="font-semibold">{title}</p>
                {note && <p className="text-muted">{note}</p>}
            </div>
            {end}
        </li>
    );
}
