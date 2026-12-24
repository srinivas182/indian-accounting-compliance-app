import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Field, LinkButton, Select, SidePanel } from '../../kit';
import { money } from '../../lib/money';
import { CustomerForm, newCustomer } from './customer-form';
import type { Option } from './types';

interface Line {
    description: string;
    sac: string;
    quantity: string;
    rate: number | null;
    gst: string;
}

interface Props {
    customers: { id: string; name: string; currency: string; country: string }[];
    services: Option[];
    states: Option[];
    countries: Option[];
    currencies: string[];
    against: string | null;
    invoice: { id: string | null; kind: string; customerId: string; dated: string; dueOn: string; rate: string; notes: string; poNumber: string; reason: string; lines: Line[] };
}

const emptyLine: Line = { description: '', sac: '', quantity: '1', rate: null, gst: '1800' };
const rates = [
    { value: '1800', label: '18%' },
    { value: '500', label: '5%' },
    { value: '4000', label: '40%' },
    { value: '0', label: '0%' },
];

export default function InvoiceForm({ customers, services, states, countries, currencies, against, invoice }: Props) {
    const company = useCompany();
    const [adding, setAdding] = useState(customers.length === 0);
    const form = useForm({
        customer_id: invoice.customerId,
        dated: invoice.dated,
        due_on: invoice.dueOn,
        inr_rate: invoice.rate,
        notes: invoice.notes,
        po_number: invoice.poNumber,
        reason: invoice.reason,
        lines: invoice.lines.length > 0 ? invoice.lines : [emptyLine],
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const customer = customers.find((one) => one.id === data.customer_id);
    const currency = customer?.currency ?? 'INR';
    const isNote = invoice.kind !== 'invoice';
    const sum = data.lines.reduce((total, line) => total + Math.round((line.rate ?? 0) * (Number(line.quantity) || 0)), 0);
    const title = invoice.kind === 'credit_note' ? 'Credit note' : invoice.kind === 'debit_note' ? 'Debit note' : invoice.id ? 'Change draft' : 'New invoice';

    function change(place: number, part: Partial<Line>) {
        setData('lines', data.lines.map((line, index) => (index === place ? { ...line, ...part } : line)));
    }

    /** Suggests a code from the words. It never replaces one that is there. */
    async function suggest(place: number) {
        const line = data.lines[place];
        if (!line || line.sac || line.description.trim() === '') return;
        try {
            const answer = await fetch(company.url(`/invoices/suggest-code?for=${encodeURIComponent(line.description)}`), { headers: { Accept: 'application/json' } });
            const { sac } = (await answer.json()) as { sac: string | null };
            if (sac) setData((now) => ({ ...now, lines: now.lines.map((one, index) => (index === place && !one.sac ? { ...one, sac } : one)) }));
        } catch {
            // No suggestion. The person can still choose a code.
        }
    }

    function save(event: FormEvent) {
        event.preventDefault();
        if (invoice.id) form.put(company.url(`/invoices/${invoice.id}`));
        else form.post(company.url('/invoices'));
    }

    return (
        <Page title={title} note={against ? `Against invoice ${against}. Change the lines to the amount you want to ${invoice.kind === 'credit_note' ? 'take off' : 'add'}.` : 'You see the finished invoice before it gets a number.'}>
            <form onSubmit={save} noValidate className="space-y-5">
                <Card>
                    <div className="grid gap-5 sm:grid-cols-2">
                        {!isNote && (
                            <div className="sm:col-span-2">
                                <Select label="Customer" empty="Choose" options={customers.map((one) => ({ value: one.id, label: one.name }))} value={data.customer_id} onChange={(event) => setData('customer_id', event.target.value)} error={errors.customer_id} />
                                <LinkButton onClick={() => setAdding(true)}>Add a new customer</LinkButton>
                            </div>
                        )}
                        <Field label="Date" type="date" value={data.dated} onChange={(event) => setData('dated', event.target.value)} error={errors.dated} />
                        {isNote ? (
                            <Field label="Reason" value={data.reason} onChange={(event) => setData('reason', event.target.value)} error={errors.reason} />
                        ) : (
                            <Field label="Pay by" type="date" value={data.due_on} onChange={(event) => setData('due_on', event.target.value)} error={errors.due_on} />
                        )}
                        {!isNote && currency !== 'INR' && (
                            <Field label={`Rupees for 1 ${currency}`} help="The rate of the invoice date. Your CA can say which source to use." inputMode="decimal" before="₹" value={data.inr_rate} onChange={(event) => setData('inr_rate', event.target.value)} error={errors.inr_rate} />
                        )}
                    </div>
                </Card>
                {data.lines.map((line, place) => (
                    <Card
                        key={place}
                        title={data.lines.length > 1 ? `Item ${place + 1}` : 'What you did'}
                        action={
                            data.lines.length > 1 && (
                                <LinkButton
                                    onClick={() =>
                                        setData(
                                            'lines',
                                            data.lines.filter((_, index) => index !== place),
                                        )
                                    }
                                >
                                    Remove<span className="sr-only"> item {place + 1}</span>
                                </LinkButton>
                            )
                        }
                    >
                        <div className="grid gap-5 sm:grid-cols-6">
                            <Field className="sm:col-span-6" label="Description" value={line.description} onChange={(event) => change(place, { description: event.target.value })} onBlur={() => void suggest(place)} error={errors[`lines.${place}.description`]} />
                            <Field className="sm:col-span-1" label="How many" inputMode="decimal" value={line.quantity} onChange={(event) => change(place, { quantity: event.target.value })} error={errors[`lines.${place}.quantity`]} />
                            <div className="sm:col-span-2">
                                <AmountField label="Price for one" sign={currency} paise={line.rate} onPaise={(rate) => change(place, { rate })} error={errors[`lines.${place}.rate`]} />
                            </div>
                            <Select className="sm:col-span-1" label="GST" options={rates} value={line.gst} onChange={(event) => change(place, { gst: event.target.value })} error={errors[`lines.${place}.gst`]} />
                            <Field className="sm:col-span-2" label="Service code (SAC)" list="services" inputMode="numeric" help={services.find((one) => one.value === line.sac)?.label ?? 'We suggest one from your words'} value={line.sac} onChange={(event) => change(place, { sac: event.target.value.replace(/\D/g, '') })} error={errors[`lines.${place}.sac`]} />
                        </div>
                    </Card>
                ))}
                <datalist id="services">
                    {services.map((service) => (
                        <option key={service.value} value={service.value}>
                            {service.label}
                        </option>
                    ))}
                </datalist>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button onClick={() => setData('lines', [...data.lines, emptyLine])}>Add another item</Button>
                    <p className="text-lg">
                        Before tax: <strong className="tabular-nums">{money(sum, currency)}</strong>
                    </p>
                </div>
                {!isNote && (
                    <Card>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label="Their order number, if any" value={data.po_number} onChange={(event) => setData('po_number', event.target.value)} error={errors.po_number} />
                            <Field label="Note on the invoice" value={data.notes} onChange={(event) => setData('notes', event.target.value)} error={errors.notes} />
                        </div>
                    </Card>
                )}
                <Button type="submit" look="main" wide busy={form.processing}>
                    See it before you send
                </Button>
            </form>
            <SidePanel title="Add customer" open={adding} onClose={() => setAdding(false)}>
                <CustomerForm customer={newCustomer} url={company.url('/invoices/customers')} states={states} countries={countries} currencies={currencies} forInvoice onDone={(props) => {
                        setAdding(false);
                        // Choose the new customer, and keep the lines that were typed.
                        setData('customer_id', (props as unknown as Props).invoice.customerId);
                    }} />
            </SidePanel>
        </Page>
    );
}
