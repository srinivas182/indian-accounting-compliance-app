import { Head } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="Start" />
            <main className="grid min-h-dvh grid-rows-[auto_1fr] md:grid-cols-[0.8fr_1fr] md:grid-rows-1">
                <section className="flex flex-col justify-between gap-10 bg-brand p-6 text-white md:p-12">
                    <p className="text-2xl font-extrabold">PakkaBill</p>
                    <div>
                        <h1 className="text-4xl leading-tight font-bold text-balance md:text-5xl">
                            Send your bills. We tell you what is missing.
                        </h1>
                        <p className="mt-4 text-lg">Your CA gets everything at month end.</p>
                    </div>
                    <p>Your bills and bank details stay private to your company.</p>
                </section>
                <section className="grid place-items-center p-6">
                    <div className="w-full max-w-sm">
                        <h2 className="text-3xl font-bold">We are getting ready</h2>
                        <p className="mt-2 text-lg text-muted">Sign in opens in the next step.</p>
                    </div>
                </section>
            </main>
        </>
    );
}
