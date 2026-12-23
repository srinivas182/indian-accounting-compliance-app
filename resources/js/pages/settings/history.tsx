import { router } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Avatar, Button, Card, Empty, LinkAsButton, Row, Tabs } from '../../kit';

interface Entry {
    id: string;
    who: string;
    text: string;
    before: string | null;
    day: string;
    time: string;
    canUndo: boolean;
}

interface Props {
    show: string;
    entries: Entry[];
    older: string | null;
    newer: string | null;
}

export default function History({ show, entries, older, newer }: Props) {
    const company = useCompany();
    const days = new Map<string, Entry[]>();
    for (const entry of entries) days.set(entry.day, [...(days.get(entry.day) ?? []), entry]);

    return (
        <Page
            title="History"
            note="Who changed what, and when. Nobody can edit or delete it."
            action={
                <LinkAsButton href={company.url('/settings/history/download')} download>
                    Download
                </LinkAsButton>
            }
        >
            <Tabs
                label="Part of the history"
                current={show}
                tabs={[
                    { value: 'everything', label: 'Everything', href: company.url('/settings/history') },
                    ...['people', 'settings', 'sign-ins'].map((value) => ({ value, label: value.charAt(0).toUpperCase() + value.slice(1), href: company.url(`/settings/history?show=${value}`) })),
                ]}
            />
            {entries.length === 0 && <Empty title="Nothing here yet">Changes show here as soon as they happen.</Empty>}
            {[...days].map(([day, list]) => (
                <Card key={day} title={day}>
                    <ul>
                        {list.map((entry) => (
                            <Row
                                key={entry.id}
                                start={<Avatar name={entry.who} />}
                                title={`${entry.who} ${entry.text}`}
                                note={
                                    <>
                                        {entry.before && <span className="block">Before: {entry.before}</span>}
                                        {entry.time}
                                    </>
                                }
                                end={
                                    entry.canUndo ? (
                                        <Button onClick={() => router.post(company.url(`/settings/undo/${entry.id}`), {}, { preserveScroll: true })}>
                                            Undo<span className="sr-only"> {entry.text}</span>
                                        </Button>
                                    ) : undefined
                                }
                            />
                        ))}
                    </ul>
                </Card>
            ))}
            <div className="flex gap-2">
                {newer && <LinkAsButton href={newer}>Newer</LinkAsButton>}
                {older && <LinkAsButton href={older}>Older</LinkAsButton>}
            </div>
        </Page>
    );
}
