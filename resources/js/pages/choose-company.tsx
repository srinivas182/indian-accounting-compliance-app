import { Head, Link } from '@inertiajs/react';
import { FrontDoor, Tag } from '../kit';

interface Company {
    id: string;
    name: string;
    role: string;
    waiting: number;
    first: string | null;
    closedTo: string | null;
}

export default function ChooseCompany({ companies }: { companies: Company[] }) {
    return (
        <FrontDoor>
            <Head title="Your companies" />
            <h1 className="mb-1 text-3xl font-bold">Your companies</h1>
            <p className="mb-4 text-muted">The one with the most work comes first.</p>
            <ul className="space-y-3">
                {companies.map((company) => (
                    <li key={company.id}>
                        <Link href={`/c/${company.id}`} className="block rounded-xl border border-edge p-4 hover:bg-soft">
                            <span className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-lg font-bold">{company.name}</span>
                                <Tag look={company.waiting > 0 ? 'warn' : 'good'}>{company.waiting > 0 ? `${company.waiting} waiting` : 'All done'}</Tag>
                            </span>
                            <span className="block">{company.first ?? 'Nothing waits for you.'}</span>
                            <span className="block text-muted">
                                {company.role}. {company.closedTo ? `Closed up to ${company.closedTo}` : 'No month closed yet'}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
            <Link href="/start" className="mt-4 inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                Add another company
            </Link>
        </FrontDoor>
    );
}
