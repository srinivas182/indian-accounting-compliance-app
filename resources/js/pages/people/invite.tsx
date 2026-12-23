import { Head, router } from '@inertiajs/react';
import { Button, FrontDoor, Message, Row, Tag } from '../../kit';

interface Props {
    by: string;
    company: string;
    role: string;
    can: { title: string; note: string; yes: boolean }[];
    sentTo: string;
    wrongPerson: boolean;
    signedIn: boolean;
}

export default function Invite({ by, company, role, can, sentTo, wrongPerson, signedIn }: Props) {
    return (
        <FrontDoor>
            <Head title={`Join ${company}`} />
            <h1 className="text-3xl font-bold">
                {by} invited you to {company}
            </h1>
            <p className="mt-1 text-lg">
                You will join as <strong>{role}</strong>.
            </p>
            <ul className="my-5 rounded-xl border border-line px-4">
                {can.map((line) => (
                    <Row key={line.title} title={line.title} note={line.note} end={<Tag look={line.yes ? 'good' : 'quiet'}>{line.yes ? 'Yes' : 'No'}</Tag>} />
                ))}
            </ul>
            {wrongPerson ? (
                <Message look="warn" title="This invite is for someone else" action={<Button onClick={() => router.post('/sign-out')}>Sign out</Button>}>
                    It was sent to {sentTo}. Sign out, then open the link again.
                </Message>
            ) : (
                <>
                    <Button look="main" wide onClick={() => router.post(window.location.pathname)}>
                        Join {company}
                    </Button>
                    {!signedIn && <p className="mt-3 text-center text-muted">We send a code to {sentTo} to check that it is you.</p>}
                </>
            )}
        </FrontDoor>
    );
}
