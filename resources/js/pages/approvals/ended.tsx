import { Head } from '@inertiajs/react';
import { FrontDoor, LinkAsButton } from '../../kit';

export default function ApprovalEnded({ companyId, done }: { companyId: string; done?: string }) {
    return (
        <FrontDoor>
            <Head title="Approval" />
            <h1 className="text-3xl font-bold">{done ?? 'This link has ended'}</h1>
            <p className="mt-1 mb-6 text-lg text-muted">{done ? 'You can close this page.' : 'It was decided already, or the link is older than 3 days.'}</p>
            <LinkAsButton href={`/c/${companyId}/approvals`}>Open approvals</LinkAsButton>
        </FrontDoor>
    );
}
