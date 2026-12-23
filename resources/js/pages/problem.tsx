import { Head, Link } from '@inertiajs/react';
import { FrontDoor } from '../kit';

const words: Record<number, { title: string; note: string }> = {
    403: { title: 'This page is not shared with you', note: 'You can ask the owner of the company for access.' },
    404: { title: 'We cannot find this page', note: 'The link may be old, or typed wrongly.' },
    429: { title: 'Too many tries', note: 'Wait one minute, then try again.' },
    500: { title: 'Something went wrong on our side', note: 'What you saved is safe. We have written the problem down. Please try again.' },
    503: { title: 'We are updating the app', note: 'It takes a few minutes. Your data is safe.' },
};

export default function Problem({ status }: { status: number }) {
    const { title, note } = words[status] ?? { title: 'Something went wrong', note: 'Please try again.' };

    return (
        <FrontDoor>
            <Head title={title} />
            <h1 className="text-3xl font-bold">{title}</h1>
            <p className="mt-1 mb-6 text-lg text-muted">{note}</p>
            <Link href="/home" className="inline-flex min-h-13 w-full items-center justify-center rounded-[10px] bg-brand px-4 text-lg font-semibold text-white hover:bg-brand-dark">
                Go to home
            </Link>
        </FrontDoor>
    );
}
