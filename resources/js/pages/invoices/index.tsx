import { Link } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Empty, LinkAsButton, Table, Tag, type Column } from '../../kit';
import { rupees } from '../../lib/money';
import { stateWords, type InvoiceLineView } from './types';

export default function Invoices({ invoices, openPaise, latePaise }: { invoices: InvoiceLineView[]; openPaise: number; latePaise: number }) {
    const company = useCompany();
    const mayMake = company.may('make_invoices');

    const columns: Column<InvoiceLineView>[] = [
        {
            key: 'customer',
            title: 'Customer',
            main: true,
            show: (row) => (
                <Link href={company.url(`/invoices/${row.id}`)} className="inline-flex min-h-11 items-center underline-offset-4 hover:underline">
                    {row.customer}
                </Link>
            ),
        },
        { key: 'number', title: 'Number', show: (row) => row.number ?? 'No number yet' },
        { key: 'dated', title: 'Date', show: (row) => row.dated },
        { key: 'due', title: 'Pay by', show: (row) => row.due ?? '' },
        { key: 'state', title: 'Status', show: (row) => <Tag look={stateWords(row).look}>{stateWords(row).words}</Tag> },
        { key: 'total', title: 'Amount', number: true, show: (row) => `${row.kind === 'credit_note' ? '−' : ''}${row.total}` },
    ];

    return (
        <Page
            title="Money in"
            note={openPaise > 0 ? `${rupees(openPaise)} to come${latePaise > 0 ? `, ${rupees(latePaise)} is late` : ''}` : 'Your invoices and customers'}
            action={
                <div className="flex flex-wrap gap-2">
                    <LinkAsButton href={company.url('/invoices/customers')}>Customers</LinkAsButton>
                    <LinkAsButton href={company.url('/invoices/tds')}>TDS</LinkAsButton>
                    {mayMake && (
                        <LinkAsButton look="main" href={company.url('/invoices/new')}>
                            New invoice
                        </LinkAsButton>
                    )}
                </div>
            }
        >
            <Table title="Invoices" columns={columns} rows={invoices} rowKey={(row) => row.id} empty={<Empty title="No invoices yet">Choose a customer, say what you did, and we work out the GST.</Empty>} />
        </Page>
    );
}
