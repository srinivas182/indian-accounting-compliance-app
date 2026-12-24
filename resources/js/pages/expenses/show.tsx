import { router } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Facts, LinkAsButton, Message, Tag } from '../../kit';
import { rupees } from '../../lib/money';
import { AddBills } from './add-bills';
import { BillPicture } from './bill-picture';
import { lineStatus, type ExpenseFull } from './types';

export default function ShowExpense({ expense, canEdit }: { expense: ExpenseFull; canEdit: boolean }) {
    const company = useCompany();
    const status = lineStatus(expense);

    return (
        <Page
            title={expense.payee}
            note={expense.category}
            action={canEdit && !expense.cancelled && <LinkAsButton href={company.url(`/expenses/${expense.id}/edit`)}>Change</LinkAsButton>}
        >
            {expense.cancelled && (
                <Message
                    look="warn"
                    title="This expense is cancelled"
                    action={canEdit && <Button onClick={() => router.post(company.url(`/expenses/${expense.id}/restore`))}>Bring it back</Button>}
                >
                    It is not counted anywhere.
                </Message>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Card>
                    <div className="mb-2 flex flex-wrap items-center gap-3">
                        <p className="text-3xl font-bold tabular-nums">{rupees(expense.amountPaise ?? 0)}</p>
                        <Tag look={status.look}>{status.words}</Tag>
                    </div>
                    <Facts
                        list={[
                            ['Date', expense.spentOn],
                            ['Paid with', [expense.paidFrom, expense.paidHow].filter(Boolean).join(', ')],
                            ['Note', expense.purpose],
                            ['Bill number', expense.billNumber],
                            ['GST in the amount', expense.gstPaise === null ? null : rupees(expense.gstPaise)],
                            ['Payment reference', expense.reference],
                            ['No bill because', expense.noBillReason],
                            ['Added by', `${expense.addedBy}, ${expense.addedOn}`],
                        ]}
                    />
                </Card>
                {expense.bill ? (
                    <BillPicture url={company.url(`/expenses/${expense.id}/bill`)} bill={expense.bill} />
                ) : (
                    canEdit && (
                        <Message look="warn" title="The bill is missing" action={<AddBills to={`/expenses/${expense.id}/bill`} label="Add the bill" />}>
                            A photo or PDF is enough. Your CA needs it as proof.
                        </Message>
                    )
                )}
            </div>
            {canEdit && !expense.cancelled && (
                <Button look="danger" onClick={() => router.post(company.url(`/expenses/${expense.id}/cancel`))}>
                    Cancel this expense
                </Button>
            )}
        </Page>
    );
}
