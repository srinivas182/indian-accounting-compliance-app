import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Facts, LinkAsButton, Message, Row, Select } from '../../kit';
import { rupees } from '../../lib/money';

interface Props {
    statement: { id: string; account: string; file: string };
    readable: boolean;
    isCard: boolean;
    problems: string[];
    balances: boolean | null;
    summary: { from: string; to: string; lines: number; inPaise: number; outPaise: number; openingPaise: number | null; closingPaise: number | null } | null;
    first: { dated: string; words: string; amountPaise: number }[];
    sample: string[][];
}

export default function CheckStatement({ statement, readable, isCard, problems, balances, summary, first, sample }: Props) {
    const company = useCompany();
    const url = company.url(`/bank/statements/${statement.id}`);
    const add = useForm<{ closing_paise: number | null; anyway: boolean }>({ closing_paise: null, anyway: false });
    const differs = add.errors.closing_paise;

    function save(anyway: boolean) {
        // What is owed on a card is money the company does not have.
        add.transform((data) => ({ closing_paise: data.closing_paise === null ? null : isCard ? -data.closing_paise : data.closing_paise, anyway }));
        add.post(`${url}/add`);
    }

    return (
        <Page title={readable ? 'Is this right?' : 'We need your help with this file'} note={`${statement.account}, ${statement.file}`} action={<LinkAsButton href={company.url('/bank')}>Back</LinkAsButton>}>
            {problems.length > 0 && (
                <Message look={readable ? 'warn' : 'info'} title={readable ? 'Look at this first' : 'We could not read it alone'}>
                    <ul className="space-y-1">
                        {problems.map((problem) => (
                            <li key={problem}>{problem}</li>
                        ))}
                    </ul>
                </Message>
            )}
            {summary && (
                <>
                    {balances && problems.length === 0 && (
                        <Message look="good" title="It adds up exactly">
                            Every balance in the file fits the line before it.
                        </Message>
                    )}
                    <div className="grid items-start gap-5 lg:grid-cols-2">
                        <Card title={`${summary.lines} lines`}>
                            <Facts
                                list={[
                                    ['From', summary.from],
                                    ['To', summary.to],
                                    ['Money in', rupees(summary.inPaise)],
                                    ['Money out', rupees(summary.outPaise)],
                                    ['Balance at the start', summary.openingPaise === null ? null : rupees(summary.openingPaise)],
                                    ['Balance at the end', summary.closingPaise === null ? null : rupees(summary.closingPaise)],
                                ]}
                            />
                        </Card>
                        <Card title="The first lines">
                            <ul>
                                {first.map((line, place) => (
                                    <Row key={place} title={line.words} note={line.dated} end={<span className="font-semibold whitespace-nowrap tabular-nums">{rupees(line.amountPaise)}</span>} />
                                ))}
                            </ul>
                        </Card>
                    </div>
                    {balances === null && (
                        <div className="max-w-md">
                            <AmountField label={isCard ? 'Total due on the statement' : 'Balance at the end'} help="The file has no balance. With this number we can check that no line is missing." paise={add.data.closing_paise} onPaise={(paise) => add.setData('closing_paise', paise)} error={differs} />
                        </div>
                    )}
                    <div className="flex flex-wrap gap-3">
                        <Button look="main" busy={add.processing} onClick={() => save(Boolean(differs))}>
                            {problems.length > 0 || differs ? 'Add it anyway' : `Yes, add ${summary.lines} lines`}
                        </Button>
                        <Button onClick={() => router.get(company.url('/bank'))}>No, choose another file</Button>
                    </div>
                </>
            )}
            {!readable && sample.length > 0 && <Columns url={url} sample={sample} />}
        </Page>
    );
}

const wanted = [
    ['date', 'Date'],
    ['words', 'Details'],
    ['out', 'Money out'],
    ['in', 'Money in'],
    ['amount', 'Amount, if there is only one column'],
    ['sign', 'Dr or Cr, if there is such a column'],
    ['balance', 'Balance'],
] as const;

function Columns({ url, sample }: { url: string; sample: string[][] }) {
    const form = useForm<Record<string, string>>(Object.fromEntries(wanted.map(([key]) => [key, ''])));
    const count = Math.max(...sample.map((row) => row.length));
    const options = Array.from({ length: count }, (_, place) => ({ value: String(place), label: `${place + 1}: ${sample.map((row) => row[place]).find((cell) => cell) ?? 'empty'}`.slice(0, 50) }));

    function save(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => Object.fromEntries(Object.entries(data).map(([key, value]) => [key, value === '' ? null : Number(value)])) as never);
        form.post(`${url}/columns`);
    }

    return (
        <>
            <Card title="The first rows of your file">
                {/* A keyboard must be able to scroll the wide table. */}
                {/* eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex */}
                <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="The first rows of your file">
                    <table className="border-collapse">
                        <tbody>
                            {sample.map((row, line) => (
                                <tr key={line}>
                                    {row.map((cell, place) => (
                                        <td key={place} className="max-w-56 truncate border border-line px-3 py-1.5">
                                            {cell}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
            <Card title="Which column is which?">
                <form onSubmit={save} noValidate className="space-y-5">
                    <div className="grid gap-5 sm:grid-cols-2">
                        {wanted.map(([key, label]) => (
                            <Select key={key} label={label} empty="Not in the file" options={options} value={form.data[key] ?? ''} onChange={(event) => form.setData(key, event.target.value)} error={form.errors[key]} />
                        ))}
                    </div>
                    <Button type="submit" look="main" busy={form.processing}>
                        Read it again
                    </Button>
                </form>
            </Card>
        </>
    );
}
