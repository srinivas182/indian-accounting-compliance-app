import type { TagLook } from '../../kit';

export interface InvoiceLineView {
    id: string;
    kind: 'invoice' | 'credit_note' | 'debit_note';
    number: string | null;
    customer: string;
    dated: string;
    due: string | null;
    total: string;
    currency: string;
    leftPaise: number;
    lateDays: number;
    state: 'draft' | 'note' | 'paid' | 'late' | 'part' | 'not_sent' | 'sent';
}

export interface Option {
    value: string;
    label: string;
}

export function stateWords(invoice: Pick<InvoiceLineView, 'state' | 'lateDays' | 'kind'>): { look: TagLook; words: string } {
    switch (invoice.state) {
        case 'draft':
            return { look: 'warn', words: 'Draft' };
        case 'note':
            return { look: 'quiet', words: invoice.kind === 'credit_note' ? 'Credit note' : 'Debit note' };
        case 'paid':
            return { look: 'good', words: 'Paid' };
        case 'late':
            return { look: 'bad', words: `${invoice.lateDays} ${invoice.lateDays === 1 ? 'day' : 'days'} late` };
        case 'part':
            return { look: 'info', words: 'Part paid' };
        case 'not_sent':
            return { look: 'warn', words: 'Not sent yet' };
        case 'sent':
            return { look: 'info', words: 'Sent' };
    }
}
