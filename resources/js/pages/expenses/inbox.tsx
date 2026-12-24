import { usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { Page, useCompany } from '../../app/page';
import { Card, Empty, LinkRow, Tag } from '../../kit';
import { rupees } from '../../lib/money';
import { AddBills } from './add-bills';
import type { ExpenseLine } from './types';

interface Draft extends ExpenseLine {
    file: string | null;
    reading: 'waiting' | 'done' | 'failed' | null;
}

export default function BillInbox({ drafts, isReading, address, whatsapp }: { drafts: Draft[]; isReading: boolean; address: string | null; whatsapp: string | null }) {
    const company = useCompany();
    const { start, stop } = usePoll(2000, { only: ['drafts', 'isReading'] }, { autoStart: false });

    useEffect(() => {
        if (isReading) start();
        else stop();
        return stop;
    }, [isReading, start, stop]);

    return (
        <Page title="Bills to check" note={drafts.length === 0 ? undefined : 'Open the first one. After you save it, the next one opens.'} action={<AddBills />}>
            {drafts.length === 0 ? (
                <Empty title="All bills are checked">Add a photo or a PDF. You can choose many at once.</Empty>
            ) : (
                <Card>
                    <ul>
                        {drafts.map((draft) => {
                            const ready = draft.amountPaise !== null && draft.spentOn !== null;
                            return (
                                <LinkRow
                                    key={draft.id}
                                    href={company.url(`/expenses/${draft.id}/edit`)}
                                    title={draft.reading === 'waiting' ? (draft.file ?? 'Bill') : draft.payee}
                                    note={draft.amountPaise === null ? draft.file : `${rupees(draft.amountPaise)}${draft.spentOn ? `, ${draft.spentOn}` : ''}`}
                                    end={<Tag look={draft.reading === 'waiting' ? 'quiet' : ready ? 'good' : 'warn'}>{draft.reading === 'waiting' ? 'Reading' : ready ? 'Check it' : 'Needs an answer'}</Tag>}
                                />
                            );
                        })}
                    </ul>
                </Card>
            )}
            {whatsapp && (
                <Card title="Send bills on WhatsApp">
                    <p>
                        Save <strong>{whatsapp}</strong> in your phone and send a photo of the bill. We know you by your mobile number.
                    </p>
                </Card>
            )}
            {address && (
                <Card title="Forward bills by email">
                    <p>
                        Send or forward software, hosting and online bills to <strong className="break-all">{address}</strong>. They show up here.
                    </p>
                </Card>
            )}
        </Page>
    );
}
