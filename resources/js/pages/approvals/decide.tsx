import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Field } from '../../kit';

type Answer = 'yes' | 'no' | 'ask';

/** Approve is one tap. Reject and Ask need a few words, so the person knows why. */
export function Decide({ url, amount, onDone }: { url: string; amount: string; onDone?: () => void }) {
    const [open, setOpen] = useState<'no' | 'ask' | null>(null);
    const form = useForm<{ answer: Answer; note: string }>({ answer: 'yes', note: '' });

    function send(answer: Answer) {
        form.transform((data) => ({ ...data, answer }));
        form.post(url, { preserveScroll: true, onSuccess: onDone });
    }

    if (open === null) {
        return (
            <div className="space-y-2">
                <div className="flex flex-wrap gap-2">
                    <Button look="main" busy={form.processing} onClick={() => send('yes')}>
                        Approve {amount}
                    </Button>
                    <Button onClick={() => setOpen('ask')}>Ask</Button>
                    <Button look="danger" onClick={() => setOpen('no')}>
                        Reject
                    </Button>
                </div>
                <p role="alert" className="font-semibold text-bad empty:hidden">
                    {form.errors.note}
                </p>
            </div>
        );
    }

    return (
        <form
            noValidate
            className="space-y-3"
            onSubmit={(event) => {
                event.preventDefault();
                send(open);
            }}
        >
            <Field label={open === 'ask' ? 'Your question' : 'Why not?'} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} />
            <div className="flex flex-wrap gap-2">
                <Button type="submit" look={open === 'ask' ? 'main' : 'danger'} busy={form.processing}>
                    {open === 'ask' ? 'Send question' : `Reject ${amount}`}
                </Button>
                <Button onClick={() => setOpen(null)}>Back</Button>
            </div>
        </form>
    );
}
