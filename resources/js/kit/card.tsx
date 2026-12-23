import type { ReactNode } from 'react';

export function Card({ title, action, children }: { title?: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-line bg-white p-4 sm:p-5">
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

interface RowProps {
    title: string;
    note?: ReactNode;
    start?: ReactNode;
    end?: ReactNode;
    /** Makes the whole line open something. Then "end" must not hold a button. */
    onOpen?: () => void;
}

/** One line in a list: a name, a short note, and a status or button. */
export function Row({ title, note, start, end, onOpen }: RowProps) {
    const words = (
        <>
            {start}
            <span className="min-w-0 grow">
                <span className="block font-semibold break-words">{title}</span>
                {note && <span className="block text-muted">{note}</span>}
            </span>
            {end}
        </>
    );

    return (
        <li className="border-b border-line last:border-0">
            {onOpen ? (
                <button type="button" onClick={onOpen} className="flex min-h-14 w-full items-center gap-3 rounded-lg py-2 text-left hover:bg-soft">
                    {words}
                </button>
            ) : (
                <div className="flex min-h-14 items-center gap-3 py-2">{words}</div>
            )}
        </li>
    );
}
