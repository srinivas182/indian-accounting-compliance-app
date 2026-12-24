import { router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Choice, Field, LinkButton, Loading, Message, Select } from '../../kit';
import { BillPicture } from './bill-picture';
import { WhyNoBill } from './why-no-bill';
import type { ExpenseForm as Values } from './types';

export interface FormProps {
    expense: Values;
    line: string;
    categories: { id: string; group: string; name: string }[];
    paidFrom: { value: string; label: string; help: string }[];
    payees: string[];
}

const ways = [
    { value: 'upi', label: 'UPI' },
    { value: 'card', label: 'Card' },
    { value: 'cash', label: 'Cash' },
    { value: 'bank', label: 'Bank transfer' },
];

export default function ExpenseForm(props: FormProps) {
    const company = useCompany();
    const { expense } = props;
    const reading = expense.bill?.reading === 'waiting';
    const { stop, start } = usePoll(1500, { only: ['expense'] }, { autoStart: false });

    useEffect(() => {
        if (reading) start();
        else stop();
        return stop;
    }, [reading, start, stop]);

    if (!expense.bill) {
        return (
            <Page title={expense.id ? 'Change expense' : 'Add an expense'} note={expense.id ? undefined : 'Type one line, or fill in the boxes.'}>
                {!expense.id && <OneLine key={`line-${props.line}`} line={props.line} />}
                <Card>
                    <ExpenseFields key={props.line} {...props} />
                </Card>
            </Page>
        );
    }

    return (
        <Page title={expense.isDraft ? 'Check the bill' : 'Change expense'} note={reading ? 'We are reading it. This takes a few seconds.' : expense.isDraft ? 'Is everything right? Then save it.' : undefined}>
            <div className="grid items-start gap-5 lg:grid-cols-[1fr_1.1fr]">
                <BillPicture url={company.url(`/expenses/${expense.id}/bill`)} bill={expense.bill} busy={reading} />
                <Card>
                    {reading ? (
                        <Loading lines={6} />
                    ) : (
                        <div className="space-y-5">
                            {expense.bill.reading === 'failed' && (
                                <Message look="warn" title="We could not read this bill">
                                    Type what it says. A sharper photo in good light helps next time.
                                </Message>
                            )}
                            {expense.bill.currency && (
                                <Message look="warn" title={`This bill is in ${expense.bill.currency}`}>
                                    Enter the rupees that left your bank or card.
                                </Message>
                            )}
                            {expense.bill.noGstin && (
                                <Message look="warn" title="Your GST number is not on this bill">
                                    You may lose the GST credit. Ask the shop for a bill with your company name and GST number.
                                </Message>
                            )}
                            <ExpenseFields key={`${expense.id}-${expense.bill.reading}`} {...props} />
                        </div>
                    )}
                </Card>
            </div>
        </Page>
    );
}

/** "5000 paid to Lakshmi Pantry by UPI" fills in the form. */
function OneLine({ line }: { line: string }) {
    const company = useCompany();
    const [text, setText] = useState(line);

    return (
        <form
            className="flex flex-wrap items-end gap-3 rounded-xl bg-soft p-4"
            onSubmit={(event) => {
                event.preventDefault();
                router.get(company.url('/expenses/new'), { line: text }, { replace: true });
            }}
        >
            <Field className="min-w-60 grow" label="Say it in one line" help="Such as: 5000 paid to Lakshmi Pantry by UPI" value={text} onChange={(event) => setText(event.target.value)} />
            <Button type="submit" className="mb-7" disabled={text.trim() === ''}>
                Fill in for me
            </Button>
        </form>
    );
}

export function ExpenseFields({ expense, categories, paidFrom, payees }: FormProps) {
    const company = useCompany();
    const form = useForm({
        payee: expense.payee,
        amount_paise: expense.amountPaise,
        gst_paise: expense.gstPaise,
        spent_on: expense.spentOn,
        category_id: expense.categoryId ?? '',
        paid_from: expense.paidFrom,
        paid_how: expense.paidHow,
        purpose: expense.purpose,
        bill_number: expense.billNumber,
        reference: expense.reference,
        no_bill_reason: expense.noBillReason,
        due_on: expense.dueOn,
        is_different: false,
    });
    const duplicate = (form.errors as Record<string, string | undefined>).duplicate;
    const { data, setData, errors } = form;
    const [noBill, setNoBill] = useState(expense.noBillReason !== '');
    const groups = [...new Set(categories.map((category) => category.group))];

    function save(event: FormEvent) {
        event.preventDefault();
        send();
    }

    function send(isDifferent = false) {
        form.transform((values) => ({ ...values, is_different: isDifferent, no_bill_reason: noBill ? values.no_bill_reason || 'The shop gave no bill' : '' }));
        if (expense.id) form.put(company.url(`/expenses/${expense.id}`));
        else form.post(company.url('/expenses'));
    }

    return (
        <form onSubmit={save} noValidate className="max-w-2xl space-y-5">
            {expense.warnings.map((warning) => (
                <Message key={warning} look="bad" title="Check this before you pay">
                    {warning}
                </Message>
            ))}
            <div className="grid gap-5 sm:grid-cols-2">
                <AmountField label="Amount" paise={data.amount_paise} onPaise={(paise) => setData('amount_paise', paise)} error={errors.amount_paise} />
                <Field label="Date" type="date" value={data.spent_on} onChange={(event) => setData('spent_on', event.target.value)} error={errors.spent_on} />
            </div>
            <Field label="Paid to" help={errors.payee ? undefined : 'The shop, provider or person'} list="payees" value={data.payee} onChange={(event) => setData('payee', event.target.value)} error={errors.payee} autoComplete="off" />
            <datalist id="payees">
                {payees.map((name) => (
                    <option key={name} value={name} />
                ))}
            </datalist>
            <Select label="What was it for?" empty="Choose" groups={groups.map((group) => ({ label: group, options: categories.filter((one) => one.group === group).map((one) => ({ value: one.id, label: one.name })) }))} value={data.category_id} onChange={(event) => setData('category_id', event.target.value)} error={errors.category_id} />
            <Choice label="How was it paid?" options={paidFrom} value={data.paid_from} onChange={(value) => setData('paid_from', value)} error={errors.paid_from} />
            {data.paid_from !== null && data.paid_from !== 'not_paid' && data.paid_from !== 'advance' && <Choice label="By" options={ways} value={data.paid_how} onChange={(value) => setData('paid_how', value)} />}
            {data.paid_from === 'not_paid' && <Field label="Pay by" help="We remind you before this day" type="date" value={data.due_on} onChange={(event) => setData('due_on', event.target.value)} error={errors.due_on} />}
            <Field label="Note" help="Why it was needed, or who you met" value={data.purpose} onChange={(event) => setData('purpose', event.target.value)} error={errors.purpose} />
            {!expense.bill && (
                <Choice
                    label="Do you have the bill?"
                    options={[
                        { value: 'later', label: 'I will add it', help: 'We remind you' },
                        { value: 'none', label: 'There is no bill', help: 'We make a voucher' },
                    ]}
                    value={noBill ? 'none' : 'later'}
                    onChange={(value) => {
                        setNoBill(value === 'none');
                        if (value === 'later') setData('no_bill_reason', '');
                    }}
                />
            )}
            {!expense.bill && noBill && <WhyNoBill value={data.no_bill_reason} onChange={(value) => setData('no_bill_reason', value)} error={errors.no_bill_reason} />}
            <details className="rounded-xl border border-line px-4">
                <summary className="flex min-h-12 cursor-pointer items-center font-semibold">More details</summary>
                <div className="grid gap-5 pt-1 pb-4 sm:grid-cols-2">
                    <Field label="Bill number" value={data.bill_number} onChange={(event) => setData('bill_number', event.target.value)} error={errors.bill_number} />
                    <AmountField label="GST in the amount" paise={data.gst_paise} onPaise={(paise) => setData('gst_paise', paise)} error={errors.gst_paise} />
                    <Field label="Payment reference" help="UPI or bank number" value={data.reference} onChange={(event) => setData('reference', event.target.value)} error={errors.reference} />
                </div>
            </details>
            {duplicate && (
                <Message look="warn" title="You may have this one already" action={<Button onClick={() => send(true)}>It is a different one. Save it</Button>}>
                    {duplicate}
                </Message>
            )}
            <Button type="submit" look="main" wide busy={form.processing}>
                Save expense
            </Button>
            {expense.isDraft && (
                <p className="text-center">
                    <LinkButton onClick={() => router.post(company.url(`/expenses/${expense.id}/cancel`))}>This is not a bill. Remove it</LinkButton>
                </p>
            )}
        </form>
    );
}
