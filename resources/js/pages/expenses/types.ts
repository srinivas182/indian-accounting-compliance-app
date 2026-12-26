import type { TagLook } from '../../kit';

export interface ExpenseLine {
    id: string;
    payee: string;
    category: string;
    spentOn: string | null;
    amountPaise: number | null;
    status: 'draft' | 'waiting' | 'approved' | 'rejected';
    addedBy: string;
    hasBill: boolean;
    hasVoucher: boolean;
}

export interface ExpenseFull extends ExpenseLine {
    gstPaise: number | null;
    purpose: string | null;
    paidFrom: string | null;
    paidHow: string | null;
    reference: string | null;
    billNumber: string | null;
    noBillReason: string | null;
    bill: { name: string; mime: string } | null;
    voucher: { id: string; number: string; madeOn: string } | null;
    decidedOn: string | null;
    decisionNote: string | null;
    cashWarning: boolean;
    warnings: string[];
    dueOn: string | null;
    isOwnMoney: boolean;
    addedOn: string;
    cancelled: boolean;
}

export interface Comment {
    id: string;
    by: string;
    body: string;
    when: string;
}

export interface ExpenseForm {
    id: string | null;
    payee: string;
    amountPaise: number | null;
    spentOn: string;
    categoryId: string | null;
    purpose: string;
    paidHow: string | null;
    paidFrom: string | null;
    gstPaise: number | null;
    billNumber: string;
    reference: string;
    noBillReason: string;
    dueOn: string;
    warnings: string[];
    isDraft: boolean;
    bill: { name: string; mime: string; reading: 'waiting' | 'done' | 'failed'; currency: string | null; noGstin: boolean } | null;
}

/** What the owner most needs to know about one line. */
export function lineStatus(line: Pick<ExpenseLine, 'status' | 'hasBill' | 'hasVoucher'>): { look: TagLook; words: string } {
    return line.status === 'approved' && !line.hasBill && !line.hasVoucher ? { look: 'warn', words: 'Bill missing' } : statusWords[line.status];
}

export const statusWords: Record<ExpenseLine['status'], { look: TagLook; words: string }> = {
    draft: { look: 'warn', words: 'Not finished' },
    waiting: { look: 'info', words: 'Needs approval' },
    approved: { look: 'good', words: 'Complete' },
    rejected: { look: 'bad', words: 'Not approved' },
};
