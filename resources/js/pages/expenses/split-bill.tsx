import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { AmountField, Button, Card, Select } from '../../kit';
import { rupees } from '../../lib/money';

interface Part {
    amount_paise: number | null;
    category_id: string;
}

const empty: Part = { amount_paise: null, category_id: '' };

/** One bill for several things. The rest of the amount is filled in by itself. */
export function SplitBill({ url, totalPaise, categories }: { url: string; totalPaise: number; categories: { id: string; group: string; name: string }[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ parts: Part[] }>({ parts: [empty, empty] });
    const left = totalPaise - form.data.parts.reduce((sum, part) => sum + (part.amount_paise ?? 0), 0);
    const errors = form.errors as Record<string, string | undefined>;
    const change = (at: number, value: Partial<Part>) =>
        form.setData(
            'parts',
            form.data.parts.map((part, n) => (n === at ? { ...part, ...value } : part)),
        );
    const groups = [...new Set(categories.map((category) => category.group))].map((group) => ({ label: group, options: categories.filter((category) => category.group === group).map(({ id, name }) => ({ value: id, label: name })) }));

    if (!open) return <Button onClick={() => setOpen(true)}>Split this bill</Button>;

    return (
        <Card title="Split this bill">
            <form
                noValidate
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(url, { preserveScroll: true, onSuccess: () => setOpen(false) });
                }}
            >
                {form.data.parts.map((part, n) => (
                    <fieldset key={n} className="grid gap-3 sm:grid-cols-2">
                        <legend className="mb-1 font-semibold">Part {n + 1}</legend>
                        <Select label="For" empty="Choose" groups={groups} value={part.category_id} onChange={(event) => change(n, { category_id: event.target.value })} error={errors[`parts.${n}.category_id`]} />
                        <AmountField label="Amount" paise={part.amount_paise} onPaise={(paise) => change(n, { amount_paise: paise })} error={errors[`parts.${n}.amount_paise`]} />
                    </fieldset>
                ))}
                <p aria-live="polite" className={left === 0 ? 'text-good' : ''}>
                    {left === 0 ? 'The parts fit the bill.' : left > 0 ? `${rupees(left)} left of ${rupees(totalPaise)}` : `${rupees(-left)} too much`}
                </p>
                <p role="alert" className="font-semibold text-bad empty:hidden">
                    {errors.parts}
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" look="main" busy={form.processing} disabled={left !== 0}>
                        Save the parts
                    </Button>
                    {form.data.parts.length < 10 && <Button onClick={() => form.setData('parts', [...form.data.parts, { ...empty, amount_paise: left > 0 ? left : null }])}>Add a part</Button>}
                    <Button onClick={() => setOpen(false)}>Cancel</Button>
                </div>
            </form>
        </Card>
    );
}
