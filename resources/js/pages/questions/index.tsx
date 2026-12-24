import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Empty, SidePanel, Tabs } from '../../kit';
import { AskForm, QuestionThread, type Person, type QuestionView } from './here';

export default function Questions({ show, questions, people }: { show: 'open' | 'closed'; questions: QuestionView[]; people: Person[] }) {
    const company = useCompany();
    const [asking, setAsking] = useState(false);
    const mine = questions.filter((question) => question.forMe).length;

    return (
        <Page
            title="Questions"
            note={show === 'closed' ? 'Closed questions stay here.' : mine > 0 ? `${mine} ${mine === 1 ? 'waits' : 'wait'} for you` : 'None waits for you'}
            action={
                people.length > 0 && (
                    <Button look="main" onClick={() => setAsking(true)}>
                        Ask a question
                    </Button>
                )
            }
        >
            <Tabs
                label="Questions"
                current={show}
                tabs={[
                    { value: 'open', label: 'Open', href: company.url('/questions') },
                    { value: 'closed', label: 'Closed', href: company.url('/questions?show=closed') },
                ]}
            />
            {questions.length === 0 && (
                <Empty title={show === 'open' ? 'No open questions' : 'No closed questions yet'}>To ask about one payment, bill or invoice, open it and press &ldquo;Ask a question&rdquo;.</Empty>
            )}
            {questions.map((question) => (
                <Card key={question.id}>
                    <QuestionThread question={question} linked />
                </Card>
            ))}
            {asking && (
                <SidePanel title="Ask a question" open onClose={() => setAsking(false)}>
                    <AskForm people={people} onDone={() => setAsking(false)} />
                </SidePanel>
            )}
        </Page>
    );
}
