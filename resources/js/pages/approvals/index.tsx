import { Page, useCompany } from '../../app/page';
import { Card, Empty, Facts, LinkAsButton, Message } from '../../kit';
import { rupees } from '../../lib/money';
import { Comments } from '../expenses/comments';
import type { Comment, ExpenseFull } from '../expenses/types';
import { Decide } from './decide';

export default function Approvals({ waiting }: { waiting: (ExpenseFull & { comments: Comment[] })[] }) {
    const company = useCompany();

    return (
        <Page title="Approvals" note={waiting.length === 0 ? undefined : `${waiting.length} waiting for you`}>
            {waiting.length === 0 && <Empty title="Nothing is waiting for you">New ones come to you by WhatsApp or email too.</Empty>}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                {waiting.map((expense) => (
                    <Card key={expense.id} title={`${expense.addedBy} asks for ${rupees(expense.amountPaise ?? 0)}`}>
                        <div className="space-y-4">
                            <Facts
                                list={[
                                    ['Paid to', expense.payee],
                                    ['For', expense.category],
                                    ['Note', expense.purpose],
                                    ['Date', expense.spentOn],
                                    ['Paid with', expense.paidFrom],
                                    ['Bill', expense.hasBill ? 'Added' : (expense.noBillReason ?? 'Not added yet')],
                                ]}
                            />
                            {expense.warnings.map((warning) => (
                                <Message key={warning} look="bad" title="Check this first">
                                    {warning}
                                </Message>
                            ))}
                            {expense.cashWarning && <CashWarning />}
                            <Comments comments={expense.comments} />
                            <Decide url={company.url(`/expenses/${expense.id}/decide`)} amount={rupees(expense.amountPaise ?? 0)} />
                            <LinkAsButton href={company.url(`/expenses/${expense.id}`)}>{expense.hasBill ? 'See the bill' : 'See all details'}</LinkAsButton>
                        </div>
                    </Card>
                ))}
            </div>
        </Page>
    );
}

export function CashWarning() {
    return (
        <Message look="warn" title="More than ₹10,000 in cash to one person in a day">
            It may not count as an expense for tax. Pay by bank or UPI, or ask your CA.
        </Message>
    );
}
