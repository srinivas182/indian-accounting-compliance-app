import { Head } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { Button, Card, Choice, CodeField, Empty, Field, Loading, Message, Row, Shell, SidePanel, StepProgress, Switch, Table, Tag, Toast, type Column, type MenuItem } from '../kit';
import { rupees, shortRupees } from '../lib/money';

const menu: MenuItem[] = [
    { label: 'Home', href: '#home', icon: 'home' },
    { label: 'Money out', href: '#out', icon: 'out', count: 2 },
    { label: 'Money in', href: '#in', icon: 'in' },
    { label: 'Bank and cards', href: '#bank', icon: 'bank' },
    { label: 'Close month', href: '#close', icon: 'box' },
    { label: 'People', href: '#people', icon: 'people' },
    { label: 'Settings', href: '#settings', icon: 'settings' },
];

interface Expense {
    id: string;
    to: string;
    group: string;
    status: 'Complete' | 'Bill missing' | 'Needs approval';
    paise: number;
}

const expenses: Expense[] = [
    { id: '1', to: 'City Computers', group: 'Repairs', status: 'Needs approval', paise: 240_000 },
    { id: '2', to: 'Raju Auto', group: 'Travel', status: 'Complete', paise: 35_000 },
    { id: '3', to: 'Rohan Das, developer', group: 'Freelancers', status: 'Bill missing', paise: 6_000_000 },
];

const looks = { Complete: 'good', 'Bill missing': 'warn', 'Needs approval': 'info' } as const;

const columns: Column<Expense>[] = [
    { key: 'to', title: 'Paid to', main: true, show: (row) => row.to },
    { key: 'group', title: 'Group', show: (row) => row.group },
    { key: 'status', title: 'Status', show: (row) => <Tag look={looks[row.status]}>{row.status}</Tag> },
    { key: 'amount', title: 'Amount', number: true, show: (row) => rupees(row.paise) },
];

type PaidBy = 'mine' | 'company' | 'advance';

export default function DesignKit() {
    const [code, setCode] = useState('4829');
    const [paidBy, setPaidBy] = useState<PaidBy | null>('mine');
    const [profit, setProfit] = useState(false);
    const [approve, setApprove] = useState(true);
    const [panel, setPanel] = useState(false);
    const [toast, setToast] = useState<string | null>(null);
    const hideToast = useCallback(() => setToast(null), []);

    return (
        <>
            <Head title="Design kit" />
            <Shell company="Sample IT Services" person="Sunil" personRole="Owner" menu={menu} current="#home">
                <div className="mx-auto max-w-6xl space-y-5">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h1 className="text-3xl font-bold">Design kit</h1>
                            <p className="text-muted">Every screen is made from these parts. Sample data only.</p>
                        </div>
                        <Button look="main" onClick={() => setPanel(true)}>
                            Open side panel
                        </Button>
                    </div>

                    <div className="grid gap-5 lg:grid-cols-3">
                        <Card title="Buttons">
                            <div className="flex flex-wrap gap-2">
                                <Button look="main">Approve</Button>
                                <Button onClick={() => setToast('Match confirmed')}>Confirm match</Button>
                                <Button look="danger">Remove</Button>
                                <Button look="main" busy>
                                    Saving
                                </Button>
                                <Button disabled>Not ready</Button>
                            </div>
                        </Card>
                        <Card title="Status">
                            <div className="flex flex-wrap gap-2">
                                <Tag look="good">Complete</Tag>
                                <Tag look="info">Needs approval</Tag>
                                <Tag look="warn">Bill missing</Tag>
                                <Tag look="bad">38 days late</Tag>
                                <Tag>Not started</Tag>
                            </div>
                        </Card>
                        <Card title="Money">
                            <p className="text-3xl font-bold">{shortRupees(301_000_000)}</p>
                            <p className="mt-1 text-lg tabular-nums">
                                {rupees(175_503_000)} and {rupees(-37_250)}
                            </p>
                        </Card>
                    </div>

                    <div className="grid gap-5 lg:grid-cols-2">
                        <Card title="Forms">
                            <div className="space-y-4">
                                <StepProgress step={2} of={3} />
                                <Field label="Mobile number" before="+91" inputMode="tel" autoComplete="tel-national" defaultValue="98000 00010" />
                                <Field label="GST number" defaultValue="00ABCDE1234F1Z8" error="Check the last character. It does not fit the rest." />
                                <CodeField label="6-digit code" value={code} onChange={setCode} />
                            </div>
                        </Card>
                        <Card title="Choices">
                            <div className="space-y-4">
                                <Choice
                                    label="How was it paid?"
                                    value={paidBy}
                                    onChange={setPaidBy}
                                    options={[
                                        { value: 'mine', label: 'My own money' },
                                        { value: 'company', label: 'Company card or UPI' },
                                        { value: 'advance', label: 'Cash the company gave me' },
                                    ]}
                                />
                                <div>
                                    <Switch label="See profit" help="Off until you allow it" on={profit} onChange={setProfit} />
                                    <Switch label="Approve up to ₹5,000" help="When you do not reply in a day" on={approve} onChange={setApprove} />
                                </div>
                                <Loading />
                            </div>
                        </Card>
                    </div>

                    <Table title="Money out" columns={columns} rows={expenses} rowKey={(row) => row.id} empty={null} />

                    <div className="grid gap-5 lg:grid-cols-2">
                        <Message look="warn" title="We cannot look it up right now" action={<Button>Continue by typing</Button>}>
                            Type your company name. We will check it later.
                        </Message>
                        <Message look="offline" title="You are offline">
                            What you typed is safe. We will save it when you are back.
                        </Message>
                        <Message look="bad" title="This invite has expired" action={<Button>Ask for a new one</Button>}>
                            Invites last 7 days.
                        </Message>
                        <Empty title="No bills yet" action={<Button>Add your first bill</Button>}>
                            Take a photo or choose a PDF. We read it for you.
                        </Empty>
                    </div>
                </div>

                <SidePanel title="City Computers" open={panel} onClose={() => setPanel(false)} footer={<><Button look="main" onClick={() => { setPanel(false); setToast('Approved'); }}>Approve</Button><Button>Reject</Button></>}>
                    <p className="text-3xl font-bold">{rupees(240_000)}</p>
                    <div className="mt-1">
                        <Tag look="info">Needs approval</Tag>
                    </div>
                    <ul className="mt-4">
                        <Row title="Printer repair" note="Bill 882, 22 December" />
                        <Row title="Sent by Arjun" note="On WhatsApp, 10:38 am" />
                        <Row title="Not a duplicate" note="Usual amount" end={<Tag look="good">Checked</Tag>} />
                    </ul>
                </SidePanel>
                <Toast text={toast} onUndo={hideToast} onDone={hideToast} />
            </Shell>
        </>
    );
}
