import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { AmountField, Button, Card, Facts, Field, Select, SidePanel, Table, Tag, type Column } from '../../kit';
import { rupees } from '../../lib/money';

interface Company {
    id: string;
    name: string;
    since: string;
    owner: string | null;
    contact: string;
    people: number;
    entries: number;
    lastUsed: string | null;
    plan: { code: string; name: string; isTrial: boolean; until: string | null; state: 'good' | 'late' | 'ended'; used: number };
}

interface Plan {
    code: string;
    name: string;
    pricePaise: number | null;
    entries: number | null;
}

/** For our own team. Counts only, never a customer's money or files. */
export default function Hq({ companies, plans, work, enforced }: { companies: Company[]; plans: Plan[]; work: { waiting: number; failed: number }; enforced: boolean }) {
    const [open, setOpen] = useState<Company | null>(null);
    const [plan, setPlan] = useState<Plan | null>(null);

    const columns: Column<Company>[] = [
        {
            key: 'name',
            title: 'Company',
            main: true,
            show: (row) => (
                <button type="button" onClick={() => setOpen(row)} className="min-h-11 text-left font-semibold underline-offset-4 hover:underline">
                    {row.name}
                </button>
            ),
        },
        { key: 'since', title: 'Since', show: (row) => row.since },
        { key: 'plan', title: 'Plan', show: (row) => <Tag look={row.plan.state === 'good' ? (row.plan.isTrial ? 'info' : 'good') : row.plan.state === 'late' ? 'warn' : 'bad'}>{row.plan.isTrial ? 'Trial' : row.plan.name}</Tag> },
        { key: 'until', title: 'Until', show: (row) => row.plan.until ?? 'No end' },
        { key: 'people', title: 'People', show: (row) => row.people, number: true },
        { key: 'entries', title: 'Entries, 30 days', show: (row) => row.entries, number: true },
        { key: 'last', title: 'Last used', show: (row) => row.lastUsed ?? 'Never' },
    ];

    return (
        <div className="mx-auto max-w-6xl space-y-5 p-4 sm:p-6">
            <Head title="HQ" />
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-3xl font-bold">HQ</h1>
                    <p className="text-muted">
                        {companies.length} {companies.length === 1 ? 'company' : 'companies'}. {enforced ? 'Plans are on.' : 'Plans are off, so nobody is stopped.'}
                    </p>
                </div>
                <Link href="/home" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                    Back to my company
                </Link>
            </header>
            <main className="space-y-5">
                <Table title="Companies" columns={columns} rows={companies} rowKey={(row) => row.id} empty={null} />
                <div className="grid items-start gap-5 md:grid-cols-2">
                    <Card title="Plans and prices">
                        <ul className="divide-y divide-line">
                            {plans.map((one) => (
                                <li key={one.code} className="flex items-center justify-between gap-3 py-2">
                                    <span>
                                        <strong>{one.name}</strong>
                                        <span className="block text-muted">
                                            {one.pricePaise === null ? 'No price yet' : `${rupees(one.pricePaise)} a month, before GST`}. {one.entries === null ? 'No limit' : `${one.entries} entries`}
                                        </span>
                                    </span>
                                    <Button onClick={() => setPlan(one)}>
                                        Change<span className="sr-only"> {one.name}</span>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                    <Card title="Background work">
                        <Facts
                            list={[
                                ['Waiting', String(work.waiting)],
                                ['Failed', String(work.failed)],
                            ]}
                        />
                        <div className="mt-3">
                            <a href="/hq/queues" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                                Open the queues
                            </a>
                        </div>
                    </Card>
                </div>
            </main>
            {open && <CompanyPanel key={open.id} company={open} plans={plans} onClose={() => setOpen(null)} />}
            {plan && <PricePanel plan={plan} onClose={() => setPlan(null)} />}
        </div>
    );
}

function CompanyPanel({ company, plans, onClose }: { company: Company; plans: Plan[]; onClose: () => void }) {
    const options = plans.map((one) => ({ value: one.code, label: one.name }));
    const change = useForm({ plan: company.plan.code, until: '' });
    const payment = useForm<{ plan: string; months: string; amount_paise: number | null; reference: string }>({ plan: company.plan.code, months: '12', amount_paise: null, reference: '' });

    return (
        <SidePanel title={company.name} open onClose={onClose}>
            <div className="space-y-8">
                <Facts
                    list={[
                        ['Owner', company.owner],
                        ['Contact', company.contact],
                        ['Plan', `${company.plan.isTrial ? 'Trial' : company.plan.name}, ${company.plan.until ? `until ${company.plan.until}` : 'no end'}`],
                    ]}
                />
                <form
                    noValidate
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        payment.post(`/hq/companies/${company.id}/payment`, { onSuccess: onClose });
                    }}
                >
                    <h3 className="text-lg font-bold">Add a payment by bank transfer</h3>
                    <Select label="Plan" options={options} value={payment.data.plan} onChange={(event) => payment.setData('plan', event.target.value)} error={payment.errors.plan} />
                    <Field label="Months" inputMode="numeric" value={payment.data.months} onChange={(event) => payment.setData('months', event.target.value)} error={payment.errors.months} />
                    <AmountField label="Amount that came" paise={payment.data.amount_paise} onPaise={(paise) => payment.setData('amount_paise', paise)} error={payment.errors.amount_paise} />
                    <Field label="Bank reference" value={payment.data.reference} onChange={(event) => payment.setData('reference', event.target.value)} error={payment.errors.reference} />
                    <Button type="submit" look="main" busy={payment.processing}>
                        Add payment
                    </Button>
                </form>
                <form
                    noValidate
                    className="space-y-4 border-t border-line pt-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        change.post(`/hq/companies/${company.id}/plan`, { onSuccess: onClose });
                    }}
                >
                    <h3 className="text-lg font-bold">Change the plan without a payment</h3>
                    <Select label="New plan" options={options} value={change.data.plan} onChange={(event) => change.setData('plan', event.target.value)} error={change.errors.plan} />
                    <Field label="Last day" help="Leave it empty for no end" type="date" value={change.data.until} onChange={(event) => change.setData('until', event.target.value)} error={change.errors.until} />
                    <Button type="submit" busy={change.processing}>
                        Change plan
                    </Button>
                    <p className="text-muted">The owner sees this in their history.</p>
                </form>
            </div>
        </SidePanel>
    );
}

function PricePanel({ plan, onClose }: { plan: Plan; onClose: () => void }) {
    const form = useForm<{ price_paise: number | null; entries: string }>({ price_paise: plan.pricePaise, entries: plan.entries === null ? '' : String(plan.entries) });

    return (
        <SidePanel title={plan.name} open onClose={onClose}>
            <form
                noValidate
                className="space-y-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`/hq/plans/${plan.code}`, { onSuccess: onClose });
                }}
            >
                <AmountField label="Price for a month, before GST" help="Empty shows “Talk to us”" paise={form.data.price_paise} onPaise={(paise) => form.setData('price_paise', paise)} error={form.errors.price_paise} />
                <Field label="Bills and expenses a month" help="Leave it empty for no limit" inputMode="numeric" value={form.data.entries} onChange={(event) => form.setData('entries', event.target.value)} error={form.errors.entries} />
                <Button type="submit" look="main" busy={form.processing}>
                    Save
                </Button>
            </form>
        </SidePanel>
    );
}
