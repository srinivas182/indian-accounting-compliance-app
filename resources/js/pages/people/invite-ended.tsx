import { Head, Link } from '@inertiajs/react';
import { FrontDoor, Message } from '../../kit';

export default function InviteEnded({ by }: { by: string | null }) {
    return (
        <FrontDoor>
            <Head title="Invite" />
            <h1 className="mb-4 text-3xl font-bold">This invite does not work</h1>
            <Message look="warn" title={by ? `Ask ${by} for a new one` : 'Ask the owner for a new one'}>
                An invite works for 7 days, and only once. {by ?? 'The owner'} can press &ldquo;Send again&rdquo; on the People page.
            </Message>
            <p className="mt-4 text-center">
                <Link href="/home" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                    Already joined? Open the app
                </Link>
            </p>
        </FrontDoor>
    );
}
