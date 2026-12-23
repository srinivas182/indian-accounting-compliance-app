import type { ReactNode } from 'react';

const looks = {
    quiet: 'bg-[#eceef4] text-ink',
    good: 'bg-good-soft text-good',
    warn: 'bg-warn-soft text-warn',
    bad: 'bg-bad-soft text-bad',
    info: 'bg-brand-soft text-brand-dark',
} as const;

export type TagLook = keyof typeof looks;

/** The words say the status. Colour only helps. */
export function Tag({ look = 'quiet', children }: { look?: TagLook; children: ReactNode }) {
    return <span className={`inline-block rounded-[7px] px-2.5 py-0.5 text-[15px] font-semibold whitespace-nowrap ${looks[look]}`}>{children}</span>;
}
