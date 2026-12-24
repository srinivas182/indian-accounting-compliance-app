import { Page, useCompany } from '../../app/page';
import { Card, LinkRow } from '../../kit';

export default function Settings({ pages }: { pages: { key: string; title: string; note: string }[] }) {
    const company = useCompany();

    return (
        <Page title="Settings">
            <Card>
                <ul>
                    {pages.map((page) => (
                        <LinkRow key={page.key} href={company.url(`/settings/${page.key}`)} title={page.title} note={page.note} />
                    ))}
                    <LinkRow href={company.url('/settings/categories')} title="Categories" note="What your money goes to" />
                    <LinkRow href={company.url('/people')} title="People" note="Who can open your company" />
                    <LinkRow href={company.url('/settings/history')} title="History" note="Who changed what, and when" />
                    <LinkRow href={company.url('/plan')} title="Plan" note="What you use, and payments" />
                    <LinkRow href="/start" title="Add another company" note="With its own bills, bank and people" />
                    <LinkRow href={company.url('/you')} title="You" note="Your name, contacts and devices" />
                </ul>
            </Card>
        </Page>
    );
}
