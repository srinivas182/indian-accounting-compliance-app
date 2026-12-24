import { Link } from '@inertiajs/react';
import { Page, useCompany } from '../app/page';
import { Card, LinkRow, Tag } from '../kit';
import { AddBills } from './expenses/add-bills';

interface Step {
    title: string;
    note: string;
    done: boolean;
    path: string | null;
}

export default function CompanyHome({ setup }: { setup: Step[] | null }) {
    const company = useCompany();
    const next = setup?.find((step) => !step.done);

    return (
        <Page title={`Welcome, ${company.person}`} note={setup ? 'Your company is ready. Do one thing next.' : company.name}>
            {company.may('add_expenses') && (
                <section className="rounded-xl bg-brand p-5 text-white">
                    <h2 className="text-xl font-bold">Add a bill</h2>
                    <p className="mb-4">Take a photo or choose a PDF. We read it for you.</p>
                    <div className="flex flex-wrap gap-2">
                        <AddBills look="plain" />
                        <Link href={company.url('/expenses/new')} className="inline-flex min-h-11 items-center px-2 font-semibold underline underline-offset-4">
                            No bill? Type it
                        </Link>
                    </div>
                </section>
            )}
            {setup && (
                <Card title="Set up" action={<p className="font-semibold">{setup.filter((step) => step.done).length + ' of ' + setup.length + ' done'}</p>}>
                    <ul>
                        {setup.map((step) => (
                            <LinkRow
                                key={step.title}
                                href={company.url(step.path ?? '')}
                                title={step.title}
                                note={step.note}
                                end={<Tag look={step.done ? 'good' : step === next ? 'info' : 'quiet'}>{step.done ? 'Done' : step === next ? 'Next' : 'Later'}</Tag>}
                            />
                        ))}
                    </ul>
                </Card>
            )}
        </Page>
    );
}
