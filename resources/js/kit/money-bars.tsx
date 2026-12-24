import { useState } from 'react';
import { rupees, shortRupees } from '../lib/money';

interface Month {
    month: string;
    name: string;
    income: number;
    cost: number;
}

/** A round number at or above the largest bar: 1, 2, 2.5 or 5 with zeros. */
export function roundTop(paise: number): number {
    if (paise <= 0) return 100_00;
    const size = 10 ** Math.floor(Math.log10(paise));
    return ([1, 2, 2.5, 5, 10].find((step) => step * size >= paise) ?? 10) * size;
}

/** Income and costs beside each other for each month. Point at a month, or tab to it, to read its numbers. */
export function MoneyBars({ months }: { months: readonly Month[] }) {
    const [open, setOpen] = useState<string | null>(null);
    const top = roundTop(Math.max(...months.flatMap((m) => [m.income, m.cost])));
    const height = (paise: number) => `${Math.max(0, (paise / top) * 100)}%`;
    const shown = months.find((m) => m.month === open) ?? months[months.length - 1];

    return (
        <figure>
            <figcaption className="mb-3 flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
                <span className="flex gap-4">
                    <span className="flex items-center gap-2">
                        <span aria-hidden="true" className="size-3 rounded-[3px] bg-brand" />
                        Invoiced
                    </span>
                    <span className="flex items-center gap-2">
                        <span aria-hidden="true" className="size-3 rounded-[3px] bg-[#d97706]" />
                        Costs
                    </span>
                </span>
                {shown && (
                    <span className="tabular-nums" aria-live="polite">
                        <strong>{shown.name}</strong>: {rupees(Math.round(shown.income / 100) * 100)} invoiced, {rupees(Math.round(shown.cost / 100) * 100)} costs
                    </span>
                )}
            </figcaption>
            <div className="relative h-48">
                {[1, 0.5, 0].map((part) => (
                    <div key={part} aria-hidden="true" className="absolute inset-x-0 border-t border-line" style={{ bottom: `${part * 100}%` }}>
                        <span className="absolute -top-0 left-0 text-sm text-muted">{part > 0 && shortRupees(top * part)}</span>
                    </div>
                ))}
                <ul className="absolute inset-0 flex pl-16">
                    {months.map((m) => (
                        <li key={m.month} className="h-full grow basis-0">
                            <button
                                type="button"
                                onMouseEnter={() => setOpen(m.month)}
                                onFocus={() => setOpen(m.month)}
                                onClick={() => setOpen(m.month)}
                                className={`flex h-full w-full items-end justify-center gap-0.5 rounded-t-lg ${shown?.month === m.month ? 'bg-soft' : ''}`}
                            >
                                <span className="sr-only">
                                    {m.name}: {rupees(m.income)} invoiced, {rupees(m.cost)} costs
                                </span>
                                <span aria-hidden="true" className="w-1/4 max-w-6 rounded-t-[4px] bg-brand" style={{ height: height(m.income) }} />
                                <span aria-hidden="true" className="w-1/4 max-w-6 rounded-t-[4px] bg-[#d97706]" style={{ height: height(m.cost) }} />
                            </button>
                        </li>
                    ))}
                </ul>
            </div>
            <div aria-hidden="true" className="flex pt-1.5 pl-16 text-center text-muted">
                {months.map((m) => (
                    <span key={m.month} className="grow basis-0">
                        {m.name}
                    </span>
                ))}
            </div>
        </figure>
    );
}
