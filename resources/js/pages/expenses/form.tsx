import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Choice, Field, Select } from '../../kit';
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
    return (
        <Page title={props.expense.id ? 'Change expense' : 'Add an expense'} note={props.expense.id ? undefined : 'Type one line, or fill in the boxes.'}>
            {!props.expense.id && <OneLine key={`line-${props.line}`} line={props.line} />}
            <Card>
                <ExpenseFields key={props.line} {...props} />
            </Card>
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
    });
    const { data, setData, errors } = form;
    const groups = [...new Set(categories.map((category) => category.group))];

    function save(event: FormEvent) {
        event.preventDefault();
        if (expense.id) form.put(company.url(`/expenses/${expense.id}`));
        else form.post(company.url('/expenses'));
    }

    return (
        <form onSubmit={save} noValidate className="max-w-2xl space-y-5">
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
            <Field label="Note" help="Why it was needed, or who you met" value={data.purpose} onChange={(event) => setData('purpose', event.target.value)} error={errors.purpose} />
            <details className="rounded-xl border border-line px-4">
                <summary className="flex min-h-12 cursor-pointer items-center font-semibold">More details</summary>
                <div className="grid gap-5 pt-1 pb-4 sm:grid-cols-2">
                    <Field label="Bill number" value={data.bill_number} onChange={(event) => setData('bill_number', event.target.value)} error={errors.bill_number} />
                    <AmountField label="GST in the amount" paise={data.gst_paise} onPaise={(paise) => setData('gst_paise', paise)} error={errors.gst_paise} />
                    <Field label="Payment reference" help="UPI or bank number" value={data.reference} onChange={(event) => setData('reference', event.target.value)} error={errors.reference} />
                    <Field label="Why there is no bill" value={data.no_bill_reason} onChange={(event) => setData('no_bill_reason', event.target.value)} error={errors.no_bill_reason} />
                </div>
            </details>
            <Button type="submit" look="main" wide busy={form.processing}>
                Save expense
            </Button>
        </form>
    );
}
