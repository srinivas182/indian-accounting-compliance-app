import type { ReactNode } from 'react';

/** Names and values, such as "Paid to: City Computers". Empty ones are left out. */
export function Facts({ list }: { list: readonly (readonly [string, ReactNode])[] }) {
    return (
        <dl className="divide-y divide-line">
            {list
                .filter(([, value]) => value !== null && value !== undefined && value !== '')
                .map(([name, value]) => (
                    <div key={name} className="flex flex-wrap justify-between gap-x-6 py-2.5">
                        <dt className="text-muted">{name}</dt>
                        <dd className="font-semibold break-words">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}
