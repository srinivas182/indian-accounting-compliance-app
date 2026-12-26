import type { ReactNode } from 'react';
import { Icon } from './icon';

/** The page before a company is open: sign in, setup and invites. */
export function FrontDoor({ children }: { children: ReactNode }) {
    return (
        <div className="grid min-h-dvh grid-rows-[auto_1fr] md:grid-cols-[0.8fr_1fr] md:grid-rows-1">
            <aside className="flex flex-col justify-between bg-night px-5 py-4 text-white md:p-12">
                <p className="text-xl font-extrabold md:text-2xl">PakkaBill</p>
                <div className="hidden md:block">
                    <p className="text-5xl leading-tight font-bold text-balance">Send your bills. We tell you what is missing.</p>
                    <PaperBill />
                    <p className="mt-6 text-lg">Your CA gets everything at month end.</p>
                </div>
                <p className="hidden md:block">Your bills and bank details stay private to your company.</p>
            </aside>
            <main className="grid items-start justify-items-center px-5 py-8 md:items-center md:p-10">
                <div className="w-full max-w-md">{children}</div>
            </main>
        </div>
    );
}

/** What the app does, in one picture: a bill comes in, and everything about it is checked. */
function PaperBill() {
    return (
        <div aria-hidden="true" className="torn mt-8 max-w-80 -rotate-2 bg-white p-5 text-ink">
            <p className="flex justify-between text-lg font-bold">
                <span>City Computers</span>
                <span className="tabular-nums">₹2,400</span>
            </p>
            {['Bill is here', 'Matched with the bank', 'Ready for your CA'].map((line) => (
                <p key={line} className="mt-2 flex items-center gap-2.5">
                    <span className="grid size-6 place-items-center rounded-full bg-marigold">
                        <Icon name="check" className="size-4" />
                    </span>
                    {line}
                </p>
            ))}
        </div>
    );
}
