import { Head, router } from '@inertiajs/react';
import { Avatar, Button, FrontDoor, Row, StepProgress, Tag } from '../../kit';
import { AddPerson } from '../people/add-person';
import type { PeopleProps } from '../people/types';

export default function SetupPeople({ companyId, invites, roles }: PeopleProps & { companyId: string }) {
    return (
        <FrontDoor>
            <Head title="Who works with you?" />
            <StepProgress step={3} of={3} />
            <h1 className="mt-4 text-3xl font-bold">Who works with you?</h1>
            <p className="mt-1 text-lg text-muted">You can skip this and add people later.</p>
            {invites.length > 0 && (
                <ul className="mt-4">
                    {invites.map((invite) => (
                        <Row key={invite.id} start={<Avatar name={invite.name} />} title={invite.name} note={`${roles.find((role) => role.value === invite.role)?.label}, ${invite.contact}`} end={<Tag look="good">Invited</Tag>} />
                    ))}
                </ul>
            )}
            <div className="my-5 rounded-xl bg-soft p-4">
                <AddPerson key={invites.length} url={`/c/${companyId}/people/invites`} roles={roles} main={false} />
            </div>
            <Button look="main" wide onClick={() => router.post(`/c/${companyId}/setup/people`)}>
                {invites.length > 0 ? 'Finish' : 'Skip for now'}
            </Button>
        </FrontDoor>
    );
}
