import { router } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Empty, LinkAsButton, Tag } from '../../kit';
import { MonthTabs } from '../months/tabs';

interface TaxDate {
    id: string;
    title: string;
    about: string;
    due: string;
    days: number;
    done: boolean;
}

const day = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' });

export default function TaxDates({ dates, hasGst }: { dates: TaxDate[]; hasGst: boolean }) {
    const company = useCompany();
    const parts = [
        { title: 'Late', list: dates.filter((date) => !date.done && date.days < 0) },
        { title: 'Next', list: dates.filter((date) => !date.done && date.days >= 0) },
        { title: 'Done', list: dates.filter((date) => date.done).reverse() },
    ].filter((part) => part.list.length > 0);

    return (
        <Page title="Tax dates" note="The usual last days. The government can move them, so confirm with your CA." action={company.may('manage_company') && <LinkAsButton href={company.url('/settings/taxes')}>Choose what applies</LinkAsButton>}>
            <MonthTabs current="tax-dates" />
            {parts.length === 0 && (
                <Empty title="No dates yet">{hasGst ? 'Nothing is due in the next two months.' : 'Tell us under Settings, Taxes what your company pays. Then the dates show here.'}</Empty>
            )}
            {parts.map((part) => (
                <Card key={part.title} title={part.title}>
                    <ul className="divide-y divide-line">
                        {part.list.map((date) => (
                            <li key={date.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="text-lg font-semibold">{date.title}</p>
                                    <p className="text-muted">
                                        {date.about}. Last day {day(date.due)}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3">
                                    {!date.done && (
                                        <Tag look={date.days < 0 ? 'bad' : date.days <= 5 ? 'warn' : 'quiet'}>
                                            {date.days < 0 ? `${-date.days} ${date.days === -1 ? 'day' : 'days'} late` : date.days === 0 ? 'Today' : date.days === 1 ? 'Tomorrow' : `In ${date.days} days`}
                                        </Tag>
                                    )}
                                    {!company.preview && (
                                        <Button onClick={() => router.post(company.url(date.done ? '/close/tax-dates/undo' : '/close/tax-dates/done'), { what: date.id }, { preserveScroll: true })}>
                                            {date.done ? 'Not done' : 'It is done'}
                                            <span className="sr-only">: {date.title}, {date.about}</span>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            ))}
        </Page>
    );
}
