import type { ReactNode } from 'react';

/** The page before a company is open: sign in, setup and invites. */
export function FrontDoor({ children }: { children: ReactNode }) {
    return (
        <div className="grid min-h-dvh grid-rows-[auto_1fr] md:grid-cols-[0.8fr_1fr] md:grid-rows-1">
            <aside className="flex flex-col justify-between bg-brand px-5 py-4 text-white md:p-12">
                <p className="text-xl font-extrabold md:text-2xl">PakkaBill</p>
                <div className="hidden md:block">
                    <p className="text-5xl leading-tight font-bold text-balance">Send your bills. We tell you what is missing.</p>
                    <p className="mt-4 text-lg">Your CA gets everything at month end.</p>
                </div>
                <p className="hidden md:block">Your bills and bank details stay private to your company.</p>
            </aside>
            <main className="grid items-start justify-items-center px-5 py-8 md:items-center md:p-10">
                <div className="w-full max-w-md">{children}</div>
            </main>
        </div>
    );
}
