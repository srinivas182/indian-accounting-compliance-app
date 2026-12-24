import type { TagLook } from '../../kit';

export interface BankLineView {
    id: string;
    dated: string;
    title: string;
    words: string;
    amountPaise: number | null;
    state: 'open' | 'done';
    status: 'matched' | 'sorted' | 'maybe' | 'invoice_missing' | 'bill_missing' | 'what_is_it';
    what: string | null;
    account: string;
}

export const lineWords: Record<BankLineView['status'], { look: TagLook; words: string }> = {
    matched: { look: 'good', words: 'Matched' },
    sorted: { look: 'good', words: 'Sorted' },
    maybe: { look: 'info', words: 'Is this right?' },
    invoice_missing: { look: 'warn', words: 'Invoice missing' },
    bill_missing: { look: 'warn', words: 'Bill missing' },
    what_is_it: { look: 'warn', words: 'What is it?' },
};
