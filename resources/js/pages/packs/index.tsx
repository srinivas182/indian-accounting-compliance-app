import { useForm, usePage, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, LinkAsButton, Select, Tag } from '../../kit';
import { MonthTabs } from '../months/tabs';

interface Pack {
    id: string;
    title: string;
    state: 'waiting' | 'ready' | 'failed';
    by: string;
    on: string;
    size: string | null;
    files: number | null;
    complete: boolean;
}

export default function Packs({ months, mayTakeAll, packs }: { months: { value: string; label: string; closed: boolean }[]; mayTakeAll: boolean; packs: Pack[] }) {
    const company = useCompany();
    const asked = new URLSearchParams(usePage().url.split('?')[1]).get('month');
    const form = useForm<{ month: string; all: boolean }>({ month: months.find((one) => one.value === asked)?.value ?? months[0]?.value ?? '', all: false });
    const isMaking = packs.some((pack) => pack.state === 'waiting');
    const { start, stop } = usePoll(3000, { only: ['packs'] }, { autoStart: false });

    useEffect(() => {
        if (isMaking) start();
        else stop();
        return stop;
    }, [isMaking, start, stop]);

    const chosen = months.find((one) => one.value === form.data.month);

    function make(all: boolean) {
        form.transform((data) => (all ? { all: true } : { month: data.month }));
        form.post(company.url('/close/packs'), { preserveScroll: true });
    }

    return (
        <Page title="Packs" note="Everything your CA needs for a month, in one ZIP with an Excel index.">
            <MonthTabs current="packs" />
            {!company.preview && (
                <Card title="Make a pack">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="min-w-60">
                            <Select label="Month" options={months.map(({ value, label }) => ({ value, label }))} value={form.data.month} onChange={(event) => form.setData('month', event.target.value)} error={form.errors.month} />
                        </div>
                        <Button look="main" className="min-h-12" busy={form.processing} onClick={() => make(false)}>
                            Make the pack
                        </Button>
                    </div>
                    {chosen && !chosen.closed && <p className="mt-3 text-muted">{chosen.label} is not closed yet, so the pack is marked INCOMPLETE.</p>}
                </Card>
            )}
            {packs.length > 0 && (
                <Card title="Ready to download">
                    <ul className="divide-y divide-line">
                        {packs.map((pack) => (
                            <li key={pack.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="flex flex-wrap items-center gap-2">
                                        <strong className="text-lg">{pack.title}</strong>
                                        {!pack.complete && <Tag look="warn">Incomplete</Tag>}
                                    </p>
                                    <p className="text-muted">
                                        {pack.by}, {pack.on}
                                        {pack.size && `, ${pack.files} files, ${pack.size}`}
                                    </p>
                                </div>
                                {pack.state === 'ready' ? (
                                    <LinkAsButton href={company.url(`/close/packs/${pack.id}`)} download>
                                        Download
                                    </LinkAsButton>
                                ) : (
                                    <Tag look={pack.state === 'failed' ? 'bad' : 'quiet'}>{pack.state === 'failed' ? 'Did not work. Make it again' : 'Making it'}</Tag>
                                )}
                            </li>
                        ))}
                    </ul>
                    <p className="mt-3 text-muted">A pack stays here for 30 days. You can make it again at any time.</p>
                </Card>
            )}
            {mayTakeAll && !company.preview && (
                <Card title="All your data">
                    <p className="mb-3">Your data is yours. Take everything with you: every entry, bill, invoice, voucher and statement since you started.</p>
                    <Button busy={form.processing} onClick={() => make(true)}>
                        Make a ZIP of everything
                    </Button>
                </Card>
            )}
        </Page>
    );
}
