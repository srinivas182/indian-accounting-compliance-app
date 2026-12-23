import { Page, useCompany } from '../app/page';
import { Card, LinkAsButton, LinkRow, Tag } from '../kit';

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
                    <h2 className="text-xl font-bold">Add an expense</h2>
                    <p className="mb-4">Type one line, such as &ldquo;350 for auto&rdquo;. We fill in the rest.</p>
                    <LinkAsButton href={company.url('/expenses/new')}>Add an expense</LinkAsButton>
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
