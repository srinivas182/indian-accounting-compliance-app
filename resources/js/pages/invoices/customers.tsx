import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Empty, LinkAsButton, Row, SidePanel } from '../../kit';
import { CustomerForm, newCustomer, type CustomerValues } from './customer-form';
import type { Option } from './types';

interface Props {
    customers: (CustomerValues & { id: string; place: string })[];
    states: Option[];
    countries: Option[];
    currencies: string[];
}

export default function Customers({ customers, ...lists }: Props) {
    const company = useCompany();
    const mayMake = company.may('make_invoices') && !company.preview;
    const [open, setOpen] = useState<CustomerValues | null>(null);

    return (
        <Page
            title="Customers"
            action={
                <div className="flex flex-wrap gap-2">
                    <LinkAsButton href={company.url('/invoices')}>Invoices</LinkAsButton>
                    {mayMake && (
                        <Button look="main" onClick={() => setOpen(newCustomer)}>
                            Add customer
                        </Button>
                    )}
                </div>
            }
        >
            {customers.length === 0 ? (
                <Empty title="No customers yet">Add one here, or while you make an invoice.</Empty>
            ) : (
                <Card>
                    <ul>
                        {customers.map((customer) => (
                            <Row key={customer.id} title={customer.name} note={[customer.place, customer.gstin, customer.email].filter(Boolean).join(', ')} onOpen={mayMake ? () => setOpen(customer) : undefined} />
                        ))}
                    </ul>
                </Card>
            )}
            {open && (
                <SidePanel title={open.id ? open.name : 'Add customer'} open onClose={() => setOpen(null)}>
                    <CustomerForm customer={open} url={company.url('/invoices/customers')} {...lists} onDone={() => setOpen(null)} />
                </SidePanel>
            )}
        </Page>
    );
}
