import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Avatar, Button, Card, Row, SidePanel, Tag } from '../../kit';
import { AddPerson } from './add-person';
import { PersonPanel } from './person-panel';
import type { PeopleProps } from './types';

export default function People({ people, invites, roles }: PeopleProps) {
    const company = useCompany();
    const [adding, setAdding] = useState(false);
    const [openId, setOpenId] = useState<string | null>(null);
    const open = people.find((person) => person.id === openId);
    const role = (value: string) => roles.find((option) => option.value === value);
    const waiting = invites.length === 0 ? '' : `, ${invites.length} waiting to join`;

    return (
        <Page
            title="People"
            note={`${people.length} ${people.length === 1 ? 'person' : 'people'}${waiting}`}
            action={
                <Button look="main" onClick={() => setAdding(true)}>
                    Add person
                </Button>
            }
        >
            <Card>
                <ul>
                    {people.map((person) => (
                        <Row
                            key={person.id}
                            start={<Avatar name={person.name} />}
                            title={person.name}
                            note={`${role(person.role)?.label}. ${role(person.role)?.help}`}
                            end={<Tag look={person.isYou ? 'info' : 'good'}>{person.isYou ? 'You' : 'Joined'}</Tag>}
                            onOpen={() => setOpenId(person.id)}
                        />
                    ))}
                </ul>
            </Card>
            {invites.length > 0 && (
                <Card title="Waiting to join">
                    <ul>
                        {invites.map((invite) => (
                            <Row
                                key={invite.id}
                                title={invite.name}
                                note={`${role(invite.role)?.label}, ${invite.contact}${invite.expired ? '. The invite is too old.' : ''}`}
                                end={
                                    <span className="flex flex-wrap justify-end gap-2">
                                        <Button onClick={() => router.post(company.url(`/people/invites/${invite.id}/again`), {}, { preserveScroll: true })}>
                                            Send again<span className="sr-only"> to {invite.name}</span>
                                        </Button>
                                        <Button look="danger" onClick={() => router.delete(company.url(`/people/invites/${invite.id}`), { preserveScroll: true })}>
                                            Cancel<span className="sr-only"> the invite to {invite.name}</span>
                                        </Button>
                                    </span>
                                }
                            />
                        ))}
                    </ul>
                </Card>
            )}
            <Card title="What each role means">
                <p>Staff send bills. Accountants run the books. The CA checks. Only owners see everything, unless you allow more.</p>
            </Card>
            <SidePanel title="Add person" open={adding} onClose={() => setAdding(false)}>
                <AddPerson url={company.url('/people/invites')} roles={roles} onDone={() => setAdding(false)} />
            </SidePanel>
            {open && <PersonPanel key={open.id} person={open} roles={roles} onClose={() => setOpenId(null)} />}
        </Page>
    );
}
