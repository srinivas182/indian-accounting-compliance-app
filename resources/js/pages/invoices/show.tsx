import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Facts, Field, LinkAsButton, LinkRow, Message, Row, SidePanel, Tag } from '../../kit';
import { money, rupees } from '../../lib/money';
import { QuestionsHere, type EntryQuestions } from '../questions/here';
import { PaperView, type Paper } from './paper';
import { stateWords, type InvoiceLineView } from './types';

interface Invoice extends InvoiceLineView {
    explain: string | null;
    customerEmail: string | null;
    left: number;
    sentAt: string | null;
    reminders: number;
    againstId: string | null;
    inrRateMicros: number;
    publicUrl: string | null;
}

interface Props {
    invoice: Invoice;
    paper: Paper;
    problems: string[];
    canMake: boolean;
    today: string;
    receipts: { id: string; dated: string; receivedPaise: number; tdsPaise: number; chargesPaise: number; exchangePaise: number; settles: string; reference: string | null; cancelled: boolean; hasFira: boolean }[];
    noteList: InvoiceLineView[];
    questions: EntryQuestions;
}

type Panel = 'send' | 'receive' | 'note' | null;

export default function ShowInvoice({ invoice, paper, problems, canMake, today, receipts, noteList, questions }: Props) {
    const company = useCompany();
    const url = company.url(`/invoices/${invoice.id}`);
    const [panel, setPanel] = useState<Panel>(null);
    const state = stateWords(invoice);
    const isDraft = invoice.state === 'draft';
    const mayChange = canMake && !company.preview;
    const final = useForm({ invoice: '' });
    const close = () => setPanel(null);

    return (
        <Page
            title={invoice.number ?? 'Check the invoice'}
            note={invoice.customer}
            action={
                <a href={`${url}/pdf`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center rounded-[10px] border border-edge px-4 font-semibold hover:bg-soft">
                    Open PDF<span className="sr-only"> in a new tab</span>
                </a>
            }
        >
            {isDraft && problems.length > 0 && (
                <Message look="warn" title="Put this right first" action={problems[0]?.includes('Settings') ? <LinkAsButton href={company.url('/settings/company')}>Open settings</LinkAsButton> : undefined}>
                    <ul className="list-disc space-y-1 pl-5">
                        {problems.map((problem) => (
                            <li key={problem}>{problem}</li>
                        ))}
                    </ul>
                </Message>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-[1.5fr_1fr]">
                <PaperView paper={paper} />
                <div className="space-y-5">
                    <Card>
                        <div className="mb-3 flex flex-wrap items-center gap-3">
                            <Tag look={state.look}>{state.words}</Tag>
                            {invoice.left > 0 && invoice.state !== 'not_sent' && <p className="font-semibold">{money(invoice.left, invoice.currency)} to come</p>}
                        </div>
                        <p className="mb-4 text-muted">{invoice.explain}</p>
                        {mayChange && isDraft && (
                            <div className="space-y-2">
                                <Button look="main" wide busy={final.processing} disabled={problems.length > 0} onClick={() => final.post(`${url}/final`, { preserveScroll: true })}>
                                    Make it final
                                </Button>
                                <p role="alert" className="font-semibold text-bad empty:hidden">
                                    {final.errors.invoice}
                                </p>
                                <p className="text-muted">It gets its number, and cannot be changed after that.</p>
                                <div className="flex flex-wrap gap-2">
                                    <LinkAsButton href={`${url}/edit`}>Change</LinkAsButton>
                                    <Button look="danger" onClick={() => router.delete(url)}>
                                        Throw away
                                    </Button>
                                </div>
                            </div>
                        )}
                        {mayChange && !isDraft && (
                            <div className="flex flex-wrap gap-2">
                                <Button look={invoice.sentAt ? 'plain' : 'main'} onClick={() => setPanel('send')}>
                                    {invoice.sentAt ? 'Send again' : 'Send to customer'}
                                </Button>
                                {invoice.left > 0 && (
                                    <Button look={invoice.sentAt ? 'main' : 'plain'} onClick={() => setPanel('receive')}>
                                        Money came
                                    </Button>
                                )}
                                {invoice.kind === 'invoice' && <Button onClick={() => setPanel('note')}>Correct it</Button>}
                            </div>
                        )}
                        <Facts
                            list={[
                                ['Sent', invoice.sentAt],
                                ['Reminders sent', invoice.reminders > 0 ? String(invoice.reminders) : null],
                            ]}
                        />
                    </Card>
                    {receipts.length > 0 && (
                        <Card title="Money that came">
                            <ul>
                                {receipts.map((receipt) => (
                                    <Row
                                        key={receipt.id}
                                        title={rupees(receipt.receivedPaise)}
                                        note={[
                                            receipt.dated,
                                            receipt.tdsPaise > 0 && `TDS ${rupees(receipt.tdsPaise)}`,
                                            receipt.chargesPaise > 0 && `charges ${rupees(receipt.chargesPaise)}`,
                                            receipt.exchangePaise !== 0 && `exchange ${receipt.exchangePaise > 0 ? 'gain' : 'loss'} ${rupees(Math.abs(receipt.exchangePaise))}`,
                                            receipt.reference,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                        end={
                                            receipt.cancelled ? (
                                                <Tag look="bad">Removed</Tag>
                                            ) : mayChange ? (
                                                <Button look="danger" onClick={() => router.post(company.url(`/invoices/receipts/${receipt.id}/cancel`), {}, { preserveScroll: true })}>
                                                    Remove<span className="sr-only"> the payment of {receipt.dated}</span>
                                                </Button>
                                            ) : undefined
                                        }
                                    />
                                ))}
                            </ul>
                            {invoice.currency !== 'INR' && receipts.filter((receipt) => !receipt.cancelled).map((receipt) => <ForeignDetails key={receipt.id} receipt={receipt} mayChange={mayChange} />)}
                        </Card>
                    )}
                    <QuestionsHere {...questions} />
                    {(noteList.length > 0 || invoice.againstId) && (
                        <Card title="Linked papers">
                            <ul>
                                {invoice.againstId && <LinkRow href={company.url(`/invoices/${invoice.againstId}`)} title="The invoice it corrects" />}
                                {noteList.map((note) => (
                                    <LinkRow key={note.id} href={company.url(`/invoices/${note.id}`)} title={note.number ?? 'Draft note'} note={`${stateWords(note).words}, ${note.total}`} />
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </div>
            {panel === 'send' && <SendPanel url={url} invoice={invoice} onClose={close} />}
            {panel === 'receive' && <ReceivePanel url={url} invoice={invoice} today={today} onClose={close} />}
            {panel === 'note' && <NotePanel url={url} onClose={close} />}
        </Page>
    );
}

/** Bank charges and the bank's certificate (FIRA) for money from abroad. */
function ForeignDetails({ receipt, mayChange }: { receipt: Props['receipts'][number]; mayChange: boolean }) {
    const company = useCompany();
    const base = company.url(`/invoices/receipts/${receipt.id}`);
    const charges = useForm<{ charges_paise: number | null }>({ charges_paise: receipt.chargesPaise || null });
    const file = useForm<{ file: File | null }>({ file: null });

    return (
        <div className="mt-3 space-y-4 border-t border-line pt-4">
            <p className="font-semibold">Payment of {receipt.dated}</p>
            {receipt.hasFira ? (
                <a href={`${base}/fira`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                    See the bank certificate (FIRA)<span className="sr-only"> in a new tab</span>
                </a>
            ) : (
                <Message look="warn" title="The bank certificate is missing">
                    Ask your bank for the FIRA or FIRC. Your CA needs it to show that this is an export.
                </Message>
            )}
            {mayChange && (
                <>
                    <label className="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-edge px-4 font-semibold hover:bg-soft has-focus-visible:outline-3 has-focus-visible:outline-focus">
                        <input
                            type="file"
                            accept="image/jpeg,image/png,application/pdf"
                            className="sr-only"
                            onChange={(event) => {
                                const chosen = event.target.files?.[0];
                                if (!chosen) return;
                                file.transform(() => ({ file: chosen }));
                                file.post(`${base}/fira`, { forceFormData: true, preserveScroll: true });
                            }}
                        />
                        {file.processing ? 'Sending' : receipt.hasFira ? 'Change the certificate' : 'Add the certificate'}
                    </label>
                    <p role="alert" className="font-semibold text-bad empty:hidden">
                        {file.errors.file}
                    </p>
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            charges.post(`${base}/charges`, { preserveScroll: true });
                        }}
                    >
                        <AmountField label="Bank charges in it" paise={charges.data.charges_paise} onPaise={(paise) => charges.setData('charges_paise', paise)} error={charges.errors.charges_paise} />
                        <Button type="submit" className="min-h-12">
                            Save
                        </Button>
                    </form>
                </>
            )}
        </div>
    );
}

function SendPanel({ url, invoice, onClose }: { url: string; invoice: Invoice; onClose: () => void }) {
    const form = useForm({ email: invoice.customerEmail ?? '' });

    return (
        <SidePanel
            title="Send to customer"
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(`${url}/send`, { preserveScroll: true, onSuccess: onClose })}>
                    Send by email
                </Button>
            }
        >
            <div className="space-y-5">
                <Field label="Customer's email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} help="They get the PDF and a link." />
                {invoice.publicUrl && (
                    <div>
                        <p className="font-semibold">Or send this link yourself</p>
                        <p className="my-1 rounded-lg bg-soft p-3 break-all">{invoice.publicUrl}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={() => void navigator.clipboard?.writeText(invoice.publicUrl ?? '')}>Copy link</Button>
                            {!invoice.sentAt && <Button onClick={() => router.post(`${url}/sent`, {}, { preserveScroll: true, onSuccess: onClose })}>I sent it myself</Button>}
                        </div>
                    </div>
                )}
            </div>
        </SidePanel>
    );
}

function ReceivePanel({ url, invoice, today, onClose }: { url: string; invoice: Invoice; today: string; onClose: () => void }) {
    const isForeign = invoice.currency !== 'INR';
    const form = useForm<{ dated: string; received_paise: number | null; tds_paise: number | null; charges_paise: number | null; settles: number | null; reference: string }>({
        dated: today,
        received_paise: isForeign ? null : invoice.left,
        tds_paise: null,
        charges_paise: null,
        settles: isForeign ? invoice.left : null,
        reference: '',
    });
    const { data, setData, errors } = form;

    return (
        <SidePanel
            title="Money came"
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(`${url}/receive`, { preserveScroll: true, onSuccess: onClose })}>
                    Save
                </Button>
            }
        >
            <div className="space-y-5">
                {isForeign && <AmountField label={`Paid by the customer, in ${invoice.currency}`} sign={invoice.currency} paise={data.settles} onPaise={(paise) => setData('settles', paise)} error={errors.settles} />}
                <AmountField label="Rupees that reached your bank" paise={data.received_paise} onPaise={(paise) => setData('received_paise', paise)} error={errors.received_paise} />
                {!isForeign && <AmountField label="TDS the customer cut, if any" help="Your CA claims it back for you" paise={data.tds_paise} onPaise={(paise) => setData('tds_paise', paise)} error={errors.tds_paise} />}
                <AmountField label="Bank or gateway charges, if any" paise={data.charges_paise} onPaise={(paise) => setData('charges_paise', paise)} error={errors.charges_paise} />
                <Field label="Date" type="date" value={data.dated} onChange={(event) => setData('dated', event.target.value)} error={errors.dated} />
                <Field label="Reference" value={data.reference} onChange={(event) => setData('reference', event.target.value)} error={errors.reference} />
                {isForeign && <p className="text-muted">The rest is written as exchange gain or loss.</p>}
            </div>
        </SidePanel>
    );
}

function NotePanel({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm<{ kind: 'credit_note' | 'debit_note'; reason: string }>({ kind: 'credit_note', reason: '' });

    function start(kind: 'credit_note' | 'debit_note') {
        form.transform((data) => ({ ...data, kind }));
        form.post(`${url}/note`);
    }

    return (
        <SidePanel title="Correct this invoice" open onClose={onClose}>
            <div className="space-y-5">
                <p>A final invoice stays as it is. You correct it with a second paper.</p>
                <Field label="Why?" help="Printed on the note" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                <div className="space-y-2">
                    <Button wide busy={form.processing} onClick={() => start('credit_note')}>
                        Take an amount off
                    </Button>
                    <Button wide busy={form.processing} onClick={() => start('debit_note')}>
                        Add an amount
                    </Button>
                </div>
            </div>
        </SidePanel>
    );
}
