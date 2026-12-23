import { Head } from '@inertiajs/react';

interface Props {
    company: { id: string; name: string };
}

export default function CompanyHome({ company }: Props) {
    return (
        <>
            <Head title={company.name} />
            <main className="mx-auto max-w-3xl p-6">
                <h1 className="text-3xl font-bold">{company.name}</h1>
                <p className="mt-2 text-lg text-muted">Your company is ready. The first screens arrive in Sprint 1.</p>
            </main>
        </>
    );
}
