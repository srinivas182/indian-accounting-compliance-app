import { Head } from '@inertiajs/react';
import { Facts, FrontDoor } from '../../kit';
import { rupees } from '../../lib/money';
import type { ExpenseFull } from '../expenses/types';
import { Decide } from './decide';

/** Opened from WhatsApp or email. It shows everything needed to decide, without signing in. */
export default function ApprovalLink({ company, person, expense }: { company: string; person: string; expense: ExpenseFull }) {
    const amount = rupees(expense.amountPaise ?? 0);

    return (
        <FrontDoor>
            <Head title="Approve" />
            <p className="text-muted">
                {company}, for {person}
            </p>
            <h1 className="text-3xl font-bold">
                {expense.addedBy} asks for {amount}
            </h1>
            <div className="my-5">
                <Facts
                    list={[
                        ['Paid to', expense.payee],
                        ['For', expense.category],
                        ['Note', expense.purpose],
                        ['Date', expense.spentOn],
                        ['Paid with', expense.paidFrom],
                        ['Bill', expense.hasBill ? 'Added. Sign in to see it' : (expense.noBillReason ?? 'Not added yet')],
                    ]}
                />
            </div>
            <Decide url={window.location.pathname} amount={amount} />
        </FrontDoor>
    );
}
