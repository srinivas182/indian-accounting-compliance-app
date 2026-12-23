import { Page, useCompany } from '../app/page';
import { Card, LinkRow, Message, Tag } from '../kit';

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
            <Message title="Bills open in the next version of this app">You will add a bill with a photo or a PDF. Until then you can finish the set-up.</Message>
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
