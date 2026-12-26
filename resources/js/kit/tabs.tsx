import { Link } from '@inertiajs/react';

interface Props {
    label: string;
    tabs: readonly { value: string; label: string; href: string }[];
    current: string;
}

/** Shows a part of the same list. Each one has its own address, so Back works. */
export function Tabs({ label, tabs, current }: Props) {
    return (
        <nav aria-label={label}>
            <ul className="flex w-fit max-w-full flex-wrap gap-1 rounded-2xl bg-white p-1">
                {tabs.map((tab) => (
                    <li key={tab.value}>
                        <Link
                            href={tab.href}
                            preserveScroll
                            aria-current={tab.value === current ? 'page' : undefined}
                            className="inline-flex min-h-11 items-center rounded-xl px-4 font-semibold text-muted hover:bg-soft aria-[current=page]:bg-night aria-[current=page]:text-white"
                        >
                            {tab.label}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
