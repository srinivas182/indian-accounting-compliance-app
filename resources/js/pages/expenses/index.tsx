import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Empty, Field, LinkAsButton, Message, Table, Tag, type Column } from '../../kit';
import { rupees } from '../../lib/money';
import { AddBills } from './add-bills';
import { lineStatus, type ExpenseLine } from './types';

interface Props {
    month: string;
    monthName: string;
    noProof: boolean;
    before: string;
    after: string | null;
    search: string;
    totalPaise: number;
    expenses: ExpenseLine[];
    drafts: number;
}

export default function Expenses({ monthName, noProof, before, after, search, totalPaise, expenses, drafts }: Props) {
    const company = useCompany();
    const [text, setText] = useState(search);
    const add = company.may('add_expenses') && (
        <div className="flex flex-wrap gap-2">
            <LinkAsButton href={company.url('/expenses/new')}>No bill? Type it</LinkAsButton>
            <AddBills />
        </div>
    );

    const columns: Column<ExpenseLine>[] = [
        {
            key: 'payee',
            title: 'Paid to',
            main: true,
            show: (row) => (
                <Link href={company.url(`/expenses/${row.id}`)} className="inline-flex min-h-11 items-center underline-offset-4 hover:underline">
                    {row.payee}
                </Link>
            ),
        },
        { key: 'date', title: 'Date', show: (row) => row.spentOn },
        { key: 'category', title: 'For', show: (row) => row.category },
        ...(company.may('see_all_expenses') ? [{ key: 'by', title: 'Added by', show: (row: ExpenseLine) => row.addedBy }] : []),
        { key: 'status', title: 'Status', show: (row) => <Tag look={lineStatus(row).look}>{lineStatus(row).words}</Tag> },
        { key: 'amount', title: 'Amount', number: true, show: (row) => rupees(row.amountPaise ?? 0) },
    ];

    return (
        <Page title="Money out" note={noProof ? `Without a bill or a reason, ${monthName}` : search ? `Results for “${search}”` : `${rupees(totalPaise)} in ${monthName}`} action={add}>
            {drafts > 0 && (
                <Message look="warn" title={drafts === 1 ? '1 bill is not finished' : `${drafts} bills are not finished`} action={<LinkAsButton href={company.url('/bills')}>Finish them</LinkAsButton>}>
                    A bill is counted after you check it.
                </Message>
            )}
            <div className="flex flex-wrap items-end justify-between gap-3">
                <nav aria-label="Month" className="flex gap-2">
                    <LinkAsButton href={company.url(`/expenses?month=${before}`)}>Month before</LinkAsButton>
                    {after && <LinkAsButton href={company.url(`/expenses?month=${after}`)}>Month after</LinkAsButton>}
                </nav>
                <form
                    role="search"
                    className="flex grow items-end gap-2 sm:grow-0"
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(company.url('/expenses'), text.trim() ? { search: text.trim() } : {});
                    }}
                >
                    <Field className="grow" label="Search all months" type="search" value={text} onChange={(event) => setText(event.target.value)} />
                    <Button type="submit" className="min-h-12">
                        Search
                    </Button>
                </form>
            </div>
            <Table
                title={`Money out in ${monthName}`}
                columns={columns}
                rows={expenses}
                rowKey={(row) => row.id}
                empty={
                    <Empty title={search ? 'Nothing found' : `Nothing in ${monthName} yet`} action={search ? <LinkAsButton href={company.url('/expenses')}>Show this month</LinkAsButton> : undefined}>
                        {search ? 'Try a shorter word, or the name of the shop.' : 'Add an expense, and it shows here.'}
                    </Empty>
                }
            />
        </Page>
    );
}
