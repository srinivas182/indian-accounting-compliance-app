import type { TagLook } from '../../kit';

export interface ExpenseLine {
    id: string;
    payee: string;
    category: string;
    spentOn: string | null;
    amountPaise: number | null;
    status: 'draft' | 'waiting' | 'approved' | 'rejected';
    addedBy: string;
}

export interface ExpenseFull extends ExpenseLine {
    gstPaise: number | null;
    purpose: string | null;
    paidFrom: string | null;
    paidHow: string | null;
    reference: string | null;
    billNumber: string | null;
    noBillReason: string | null;
    addedOn: string;
    cancelled: boolean;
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
}

export const statusWords: Record<ExpenseLine['status'], { look: TagLook; words: string }> = {
    draft: { look: 'warn', words: 'Not finished' },
    waiting: { look: 'info', words: 'Needs approval' },
    approved: { look: 'good', words: 'Saved' },
    rejected: { look: 'bad', words: 'Not approved' },
};
