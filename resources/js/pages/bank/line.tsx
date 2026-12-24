import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Check, Choice, Field, LinkAsButton, LinkButton, Message, Select, Tag } from '../../kit';
import { rupees } from '../../lib/money';
import { WhyNoBill } from '../expenses/why-no-bill';
import { QuestionsHere, type EntryQuestions } from '../questions/here';
import { lineWords, type BankLineView } from './types';

interface Thing {
    title: string;
    note: string;
    href: string | null;
}

interface Category {
    id: string;
    group: string;
    name: string;
    kind: string;
    code: string | null;
}

interface Props {
    line: BankLineView & { isIn: boolean; reference: string | null; party: string; categoryId: string | null; means: string | null };
    maybe: (Thing & { why: string; tdsPaise: number }) | null;
    matched: Thing[];
    left: number;
    bills: { id: string; title: string; note: string; paise: number }[];
    invoices: { id: string; title: string; left: number; leftWords: string; currency: string }[];
    refunds: { id: string; title: string; note: string; paise: number }[];
    questions: EntryQuestions;
    staff: { value: string; label: string }[];
    categories: Category[];
    means: { value: string; label: string }[];
}

type Way = 'cash' | 'bill' | 'bills' | 'other' | 'invoice' | 'refund';

export default function BankLine(props: Props) {
    const { line, maybe, matched, left } = props;
    const company = useCompany();
    const url = company.url(`/bank/lines/${line.id}`);
    const mayMatch = company.may('match_bank') && !company.preview;
    const error = usePage<{ errors: Record<string, string> }>().props.errors.line;
    const amount = line.amountPaise ?? 0;
    const state = lineWords[line.status];
    const isMatched = matched.length > 0;

    return (
        <Page title={`${rupees(Math.abs(amount))} ${line.isIn ? 'came in' : 'went out'}`} note={`${line.dated}, ${line.account}`} action={<LinkAsButton href={company.url('/bank')}>{left > 0 ? `All ${left} lines` : 'Back'}</LinkAsButton>}>
            <Card>
                <div className="flex flex-wrap items-center gap-3">
                    <p className="text-xl font-bold">{line.title}</p>
                    <Tag look={state.look}>{state.words}</Tag>
                    {line.what && <Tag>{line.what}</Tag>}
                </div>
                <p className="mt-1 break-words text-muted">{line.words}</p>
            </Card>
            {error && <Message look="bad" title={error} />}
            {isMatched && (
                <Card title="Matched with" action={mayMatch && <Button onClick={() => router.post(`${url}/undo`)}>Undo the match</Button>}>
                    <Things list={matched} />
                </Card>
            )}
            {!isMatched && maybe && mayMatch && (
                <section className="rounded-xl bg-brand-soft p-5">
                    <h2 className="text-xl font-bold">{line.isIn ? 'Is it for this?' : 'Did it pay this?'}</h2>
                    <div className="my-3">
                        <Things list={[maybe]} />
                        <p>{maybe.why}</p>
                        {maybe.tdsPaise > 0 && <p>TDS cut: {rupees(maybe.tdsPaise)}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button look="main" onClick={() => router.post(`${url}/yes`)}>
                            Yes
                        </Button>
                        <Button onClick={() => router.post(`${url}/no`)}>No</Button>
                    </div>
                </section>
            )}
            <QuestionsHere {...props.questions} />
            {!isMatched && !maybe && mayMatch && <Answers key={line.id} {...props} url={url} />}
        </Page>
    );
}

function Things({ list }: { list: Thing[] }) {
    return (
        <ul>
            {list.map((thing) => (
                <li key={thing.title} className="py-1">
                    {thing.href ? (
                        <Link href={thing.href} className="inline-flex min-h-11 items-center text-lg font-semibold underline underline-offset-4">
                            {thing.title}
                        </Link>
                    ) : (
                        <span className="text-lg font-semibold">{thing.title}</span>
                    )}
                    <span className="block text-muted">{thing.note}</span>
                </li>
            ))}
        </ul>
    );
}

function Answers(props: Props & { url: string }) {
    const { line, bills, invoices, refunds } = props;
    const company = useCompany();
    const [way, setWay] = useState<Way | null>(line.isIn ? null : line.categoryId || bills.length === 0 ? 'bill' : null);

    const ways: { value: Way; label: string; help: string }[] = line.isIn
        ? [
              ...(invoices.length > 0 ? [{ value: 'invoice' as const, label: 'A customer paid an invoice', help: 'Choose which one' }] : []),
              ...(refunds.length > 0 ? [{ value: 'refund' as const, label: 'A refund', help: 'Something we paid came back' }] : []),
              { value: 'other', label: 'Something else', help: 'Loan, own money, interest' },
          ]
        : [
              { value: 'bill', label: 'A business cost', help: 'Add its bill or make a voucher' },
              ...(bills.length > 0 ? [{ value: 'bills' as const, label: 'Bills I already added', help: 'One or several' }] : []),
              { value: 'cash', label: 'Cash for the office', help: 'Someone holds it' },
              { value: 'other', label: 'Not a cost', help: 'Own transfer, tax, loan' },
          ];

    return (
        <Card title={line.isIn ? 'What was this money?' : 'What was it for?'}>
            <div className="space-y-6">
                <Choice label="Choose one" options={ways} value={way} onChange={setWay} />
                {way === 'bill' && <CostForm {...props} />}
                {way === 'bills' && <ChooseBills {...props} />}
                {way === 'cash' && <CashForm {...props} />}
                {way === 'invoice' && <ChooseInvoice {...props} />}
                {way === 'refund' && <ChooseRefund {...props} />}
                {way === 'other' && <OtherForm {...props} />}
                {line.isIn && (
                    <p>
                        A sale without an invoice?{' '}
                        <Link href={company.url('/invoices/new')} className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                            Make the invoice
                        </Link>
                        . We match it by itself.
                    </p>
                )}
            </div>
        </Card>
    );
}

function CategorySelect({ categories, value, onChange, error, only }: { categories: Category[]; value: string; onChange: (id: string) => void; error?: string; only: (category: Category) => boolean }) {
    const list = categories.filter(only);
    const groups = [...new Set(list.map((category) => category.group))];
    return <Select label="What was it for?" empty="Choose" groups={groups.map((group) => ({ label: group, options: list.filter((one) => one.group === group).map((one) => ({ value: one.id, label: one.name })) }))} value={value} onChange={(event) => onChange(event.target.value)} error={error} />;
}

function CostForm({ line, categories, url }: Props & { url: string }) {
    const [proof, setProof] = useState<'file' | 'none' | 'later' | 'not_needed'>('file');
    const form = useForm<{ payee: string; category_id: string; no_bill_reason: string; file: File | null; means: string }>({ payee: line.party, category_id: line.categoryId ?? '', no_bill_reason: '', file: null, means: 'cost' });
    const { data, setData, errors } = form;

    function save() {
        if (proof === 'not_needed') {
            form.transform((now) => ({ ...now, no_bill: true }));
            form.post(`${url}/explain`);
            return;
        }
        form.transform((now) => ({ ...now, file: proof === 'file' ? now.file : null, no_bill_reason: proof === 'none' ? now.no_bill_reason || 'The shop gave no bill' : '' }));
        form.post(`${url}/expense`, { forceFormData: true });
    }

    return (
        <div className="max-w-2xl space-y-5">
            <Field label="Paid to" value={data.payee} onChange={(event) => setData('payee', event.target.value)} error={errors.payee} autoComplete="off" />
            <CategorySelect categories={categories} value={data.category_id} onChange={(id) => setData('category_id', id)} error={errors.category_id} only={(category) => category.kind !== 'transfer'} />
            <Choice
                label="Do you have the bill?"
                options={[
                    { value: 'file', label: 'Yes, add it now' },
                    { value: 'later', label: 'Later' },
                    { value: 'none', label: 'There is no bill', help: 'We make a voucher' },
                    { value: 'not_needed', label: 'It needs none', help: 'Such as bank charges or salary' },
                ]}
                value={proof}
                onChange={setProof}
            />
            {proof === 'file' && (
                <div>
                    <label className="inline-flex min-h-12 cursor-pointer items-center rounded-[10px] border border-edge px-4 font-semibold hover:bg-soft has-focus-visible:outline-3 has-focus-visible:outline-focus">
                        <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" className="sr-only" onChange={(event) => setData('file', event.target.files?.[0] ?? null)} />
                        {data.file ? data.file.name : 'Choose a photo or PDF'}
                    </label>
                    <p role="alert" className="mt-1 font-semibold text-bad empty:hidden">
                        {errors.file}
                    </p>
                </div>
            )}
            {proof === 'none' && <WhyNoBill value={data.no_bill_reason} onChange={(value) => setData('no_bill_reason', value)} error={errors.no_bill_reason} />}
            <Button look="main" wide busy={form.processing} disabled={proof === 'file' && !data.file} onClick={save}>
                Save and go on
            </Button>
        </div>
    );
}

function ChooseBills({ line, bills, url }: Props & { url: string }) {
    const [chosen, setChosen] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const sum = bills.filter((bill) => chosen.includes(bill.id)).reduce((total, bill) => total + bill.paise, 0);
    const paid = Math.abs(line.amountPaise ?? 0);

    return (
        <div className="max-w-2xl">
            <ul className="divide-y divide-line">
                {bills.map((bill) => (
                    <li key={bill.id} className="flex items-center justify-between gap-3 py-1">
                        <Check label={`${bill.title}, ${bill.note}`} on={chosen.includes(bill.id)} onChange={(on) => setChosen(on ? [...chosen, bill.id] : chosen.filter((id) => id !== bill.id))} />
                        <span className="font-semibold whitespace-nowrap tabular-nums">{rupees(bill.paise)}</span>
                    </li>
                ))}
            </ul>
            <p role="status" className="my-3">
                Chosen {rupees(sum)} of {rupees(paid)}.{sum !== paid && sum > 0 && ` ${rupees(Math.abs(paid - sum))} ${sum < paid ? 'is still open' : 'too much'}.`}
            </p>
            <Button look="main" wide busy={busy} disabled={sum !== paid} onClick={() => router.post(`${url}/link`, { type: 'Expense', ids: chosen }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                Match these
            </Button>
        </div>
    );
}

function CashForm({ staff, url }: Props & { url: string }) {
    const [id, setId] = useState('');
    return (
        <div className="max-w-2xl space-y-5">
            <Select label="Who holds the cash?" empty="Choose" options={staff} value={id} onChange={(event) => setId(event.target.value)} />
            <p className="text-muted">It is written as cash in advance. Each thing they buy with it is taken off.</p>
            <Button look="main" wide disabled={!id} onClick={() => router.post(`${url}/link`, { type: 'Cash', ids: [id] })}>
                Save and go on
            </Button>
        </div>
    );
}

function ChooseInvoice({ line, invoices, url }: Props & { url: string }) {
    const came = line.amountPaise ?? 0;
    const [id, setId] = useState('');
    const invoice = invoices.find((one) => one.id === id);
    const missing = invoice?.currency === 'INR' ? Math.max(0, invoice.left - came) : 0;
    const [tds, setTds] = useState<number | null>(null);

    return (
        <div className="max-w-2xl space-y-5">
            <Select label="Which invoice?" empty="Choose" options={invoices.map((one) => ({ value: one.id, label: `${one.title}, ${one.leftWords} to come` }))} value={id} onChange={(event) => setId(event.target.value)} />
            {missing > 0 && <AmountField label="TDS the customer cut, if any" help={`${rupees(missing)} is missing. If it is not TDS, leave this empty and it stays open.`} paise={tds} onPaise={setTds} />}
            {invoice && invoice.currency !== 'INR' && <p className="text-muted">The difference is written as exchange gain or loss. You can split off bank charges on the invoice page.</p>}
            <Button look="main" wide disabled={!invoice} onClick={() => router.post(`${url}/link`, { type: 'Invoice', ids: [id], tds_paise: tds })}>
                Match with this invoice
            </Button>
        </div>
    );
}

function ChooseRefund({ refunds, url }: Props & { url: string }) {
    const [id, setId] = useState('');
    return (
        <div className="max-w-2xl space-y-5">
            <Select label="Which payment came back?" empty="Choose" options={refunds.map((one) => ({ value: one.id, label: `${one.title}, ${rupees(one.paise)}, ${one.note}` }))} value={id} onChange={(event) => setId(event.target.value)} />
            <p className="text-muted">A full refund cancels the payment. A part refund makes the cost smaller. It is never counted as a sale.</p>
            <Button look="main" wide disabled={!id} onClick={() => router.post(`${url}/link`, { type: 'Refund', ids: [id] })}>
                It is a refund of this
            </Button>
        </div>
    );
}

function OtherForm({ line, means, categories, url }: Props & { url: string }) {
    const form = useForm<{ means: string | null; category_id: string | null }>({ means: null, category_id: null });
    const taxes = categories.filter((category) => ['gst', 'tds'].includes(category.code ?? ''));
    const options = [...means.filter((one) => one.value !== 'sale' && one.value !== 'refund').map((one) => ({ ...one, category: null as string | null })), ...(line.isIn ? [] : taxes.map((tax) => ({ value: `tax:${tax.id}`, label: `${tax.name} payment`, category: tax.id })))];
    const [chosen, setChosen] = useState<string | null>(null);

    function save() {
        const option = options.find((one) => one.value === chosen);
        if (!option) return;
        form.transform(() => ({ means: option.category ? 'tax' : option.value, category_id: option.category }));
        form.post(`${url}/explain`);
    }

    return (
        <div className="max-w-2xl space-y-5">
            <Choice label="What is it?" options={options} value={chosen} onChange={setChosen} error={form.errors.means} />
            <Button look="main" wide busy={form.processing} disabled={!chosen} onClick={save}>
                Save and go on
            </Button>
            <p className="text-center text-muted">
                We remember it for {line.party || 'lines like this'}. <LinkButton onClick={() => setChosen(null)}>Clear</LinkButton>
            </p>
        </div>
    );
}
