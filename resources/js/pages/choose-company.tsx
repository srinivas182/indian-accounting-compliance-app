import { Head, Link } from '@inertiajs/react';
import { Empty, FrontDoor } from '../kit';

export default function ChooseCompany({ companies }: { companies: { id: string; name: string }[] }) {
    return (
        <FrontDoor>
            <Head title="Your companies" />
            <h1 className="mb-4 text-3xl font-bold">{companies.length ? 'Which company?' : 'You are signed in'}</h1>
            {companies.length === 0 && <Empty title="No company yet">Company setup opens in the next step.</Empty>}
            <ul className="space-y-2">
                {companies.map((company) => (
                    <li key={company.id}>
                        <Link href={`/c/${company.id}`} className="flex min-h-14 items-center rounded-[10px] border border-edge px-4 text-lg font-semibold hover:bg-soft">
                            {company.name}
                        </Link>
                    </li>
                ))}
            </ul>
        </FrontDoor>
    );
}
