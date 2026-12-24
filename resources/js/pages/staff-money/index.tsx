import { Page, useCompany } from '../../app/page';
import { Card, LinkRow } from '../../kit';
import { rupees } from '../../lib/money';

interface Person {
    id: string;
    name: string;
    role: string;
    left: boolean;
    duePaise: number;
}

export default function StaffMoney({ people }: { people: Person[] }) {
    const company = useCompany();
    const total = people.reduce((sum, person) => sum + Math.max(0, person.duePaise), 0);

    return (
        <Page title="Staff money" note={total > 0 ? `You owe ${rupees(total)} in all` : 'You owe nobody now'}>
            <Card>
                <ul>
                    {people.map((person) => (
                        <LinkRow
                            key={person.id}
                            href={company.url(`/staff-money/${person.id}`)}
                            title={person.name}
                            note={person.left ? 'Has left' : person.role}
                            end={
                                <span className="text-right">
                                    {person.duePaise === 0 ? (
                                        <span className="text-muted">Nothing open</span>
                                    ) : (
                                        <>
                                            <span className="block font-semibold tabular-nums">{rupees(Math.abs(person.duePaise))}</span>
                                            <span className="text-muted">{person.duePaise > 0 ? 'to pay back' : 'held in advance'}</span>
                                        </>
                                    )}
                                </span>
                            }
                        />
                    ))}
                </ul>
            </Card>
        </Page>
    );
}
