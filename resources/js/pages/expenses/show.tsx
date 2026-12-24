import { router } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Facts, LinkAsButton, Message, Tag } from '../../kit';
import { rupees } from '../../lib/money';
import { statusWords, type ExpenseFull } from './types';

export default function ShowExpense({ expense, canEdit }: { expense: ExpenseFull; canEdit: boolean }) {
    const company = useCompany();
    const status = statusWords[expense.status];

    return (
        <Page
            title={expense.payee}
            note={expense.category}
            action={canEdit && !expense.cancelled && <LinkAsButton href={company.url(`/expenses/${expense.id}/edit`)}>Change</LinkAsButton>}
        >
            {expense.cancelled && (
                <Message look="warn" title="This expense is cancelled" action={canEdit && <Button onClick={() => router.post(company.url(`/expenses/${expense.id}/restore`))}>Bring it back</Button>}>
                    It is not counted anywhere.
                </Message>
            )}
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
            {canEdit && !expense.cancelled && (
                <Button look="danger" onClick={() => router.post(company.url(`/expenses/${expense.id}/cancel`))}>
                    Cancel this expense
                </Button>
            )}
        </Page>
    );
}
