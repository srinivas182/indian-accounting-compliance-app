import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Choice, Empty, Field, Message, SidePanel, Tag } from '../../kit';
import { rupees } from '../../lib/money';

interface Bill {
    id: string;
    payee: string;
    category: string;
    billNumber: string | null;
    amountPaise: number;
    due: string | null;
    isGuess: boolean;
    lateDays: number;
    dueSoon: boolean;
    warnings: string[];
}

export default function ToPay({ bills }: { bills: Bill[] }) {
    const company = useCompany();
    const [paying, setPaying] = useState<Bill | null>(null);
    const total = bills.reduce((sum, bill) => sum + bill.amountPaise, 0);
    const parts = [
        { title: 'Late', list: bills.filter((bill) => bill.lateDays > 0) },
        { title: 'In the next 7 days', list: bills.filter((bill) => bill.lateDays === 0 && bill.dueSoon) },
        { title: 'Later', list: bills.filter((bill) => bill.lateDays === 0 && !bill.dueSoon) },
    ].filter((part) => part.list.length > 0);

    return (
        <Page title="To pay" note={bills.length > 0 ? `${rupees(total)} for ${bills.length} ${bills.length === 1 ? 'bill' : 'bills'}` : undefined}>
            {bills.length === 0 && <Empty title="No bills to pay">When you add a bill, choose &ldquo;Not paid yet&rdquo; and it waits here until it is due.</Empty>}
            {parts.map((part) => (
                <Card key={part.title} title={part.title}>
                    <ul className="divide-y divide-line">
                        {part.list.map((bill) => (
                            <li key={bill.id} className="py-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <Link href={company.url(`/expenses/${bill.id}`)} className="inline-flex min-h-11 items-center text-lg font-semibold underline-offset-4 hover:underline">
                                            {bill.payee}
                                        </Link>
                                        <p className="text-muted">
                                            {bill.category}
                                            {bill.due && `, ${bill.isGuess ? 'about' : 'by'} ${bill.due}`}
                                        </p>
                                    </div>
                                    <div className="flex w-full flex-wrap items-center justify-between gap-3 sm:w-auto">
                                        {bill.lateDays > 0 && (
                                            <Tag look="bad">
                                                {bill.lateDays} {bill.lateDays === 1 ? 'day' : 'days'} late
                                            </Tag>
                                        )}
                                        <span className="text-lg font-bold tabular-nums">{rupees(bill.amountPaise)}</span>
                                        {!company.preview && (
                                            <Button onClick={() => setPaying(bill)}>
                                                I paid it<span className="sr-only">: {bill.payee}</span>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                                {bill.warnings.map((warning) => (
                                    <div key={warning} className="mt-2">
                                        <Message look="bad" title="Check this before you pay">
                                            {warning}
                                        </Message>
                                    </div>
                                ))}
                            </li>
                        ))}
                    </ul>
                </Card>
            ))}
            {paying && <PaidPanel bill={paying} onClose={() => setPaying(null)} />}
        </Page>
    );
}

function PaidPanel({ bill, onClose }: { bill: Bill; onClose: () => void }) {
    const company = useCompany();
    const form = useForm<{ paid_how: string | null; reference: string }>({ paid_how: null, reference: '' });

    return (
        <SidePanel
            title={`Paid ${bill.payee}`}
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(company.url(`/to-pay/${bill.id}/paid`), { preserveScroll: true, onSuccess: onClose })}>
                    Save
                </Button>
            }
        >
            <div className="space-y-5">
                <p className="text-2xl font-bold tabular-nums">{rupees(bill.amountPaise)}</p>
                <Choice
                    label="How did you pay?"
                    options={[
                        { value: 'bank', label: 'Bank transfer' },
                        { value: 'upi', label: 'UPI' },
                        { value: 'card', label: 'Card' },
                        { value: 'cash', label: 'Cash' },
                    ]}
                    value={form.data.paid_how}
                    onChange={(value) => form.setData('paid_how', value)}
                    error={form.errors.paid_how}
                />
                <Field label="Payment reference" help="Helps to match it with the bank" value={form.data.reference} onChange={(event) => form.setData('reference', event.target.value)} error={form.errors.reference} />
            </div>
        </SidePanel>
    );
}
