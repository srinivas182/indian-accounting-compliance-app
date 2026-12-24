import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Empty, Facts, Field, SidePanel, Tag } from '../../kit';
import { rupees } from '../../lib/money';

interface Sheet {
    id: string;
    month: string;
    people: number;
    totalPaise: number;
    paidPaise: number;
    rows: { name: string; paise: number }[];
}

export default function Salaries({ thisMonth, sheets }: { thisMonth: string; sheets: Sheet[] }) {
    const company = useCompany();
    const [adding, setAdding] = useState(false);
    const mayAdd = company.may('pay_people') && !company.preview;

    return (
        <Page
            title="Salaries"
            note="Only you and people you allowed can see this page."
            action={
                mayAdd && (
                    <Button look="main" onClick={() => setAdding(true)}>
                        Add salary sheet
                    </Button>
                )
            }
        >
            {sheets.length === 0 && <Empty title="No salary sheet yet">Add the Excel sheet you use to pay salaries. We compare its total with your bank.</Empty>}
            {sheets.map((sheet) => {
                const differs = sheet.totalPaise - sheet.paidPaise;
                return (
                    <Card key={sheet.id} title={sheet.month} action={<Tag look={differs === 0 ? 'good' : 'warn'}>{differs === 0 ? 'Same as the bank' : sheet.paidPaise === 0 ? 'Not in the bank yet' : `${rupees(Math.abs(differs))} different`}</Tag>}>
                        <Facts
                            list={[
                                ['People', String(sheet.people)],
                                ['Salary sheet', rupees(sheet.totalPaise)],
                                ['Paid from the bank', rupees(sheet.paidPaise)],
                            ]}
                        />
                        <details>
                            <summary className="flex min-h-11 cursor-pointer items-center font-semibold">See each person</summary>
                            <Facts list={sheet.rows.map((row) => [row.name, rupees(row.paise)] as const)} />
                        </details>
                        <a href={company.url(`/salaries/${sheet.id}/file`)} download className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                            Download the sheet<span className="sr-only"> of {sheet.month}</span>
                        </a>
                    </Card>
                );
            })}
            {adding && <AddSheet thisMonth={thisMonth} onClose={() => setAdding(false)} />}
        </Page>
    );
}

function AddSheet({ thisMonth, onClose }: { thisMonth: string; onClose: () => void }) {
    const company = useCompany();
    const form = useForm<{ month: string; file: File | null }>({ month: thisMonth, file: null });

    return (
        <SidePanel
            title="Add salary sheet"
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} disabled={!form.data.file} onClick={() => form.post(company.url('/salaries'), { forceFormData: true, onSuccess: onClose })}>
                    Add
                </Button>
            }
        >
            <div className="space-y-5">
                <Field label="Salaries for" type="month" value={form.data.month} max={thisMonth} onChange={(event) => form.setData('month', event.target.value)} error={form.errors.month} />
                <div>
                    <label className="inline-flex min-h-12 cursor-pointer items-center rounded-[10px] border border-edge px-4 font-semibold hover:bg-soft has-focus-visible:outline-3 has-focus-visible:outline-focus">
                        <input type="file" accept=".xls,.xlsx,.csv" className="sr-only" onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)} />
                        {form.data.file ? form.data.file.name : 'Choose the Excel sheet'}
                    </label>
                    <p className="mt-1 text-muted">It needs a column with names and one with &ldquo;Net pay&rdquo;.</p>
                    <p role="alert" className="font-semibold text-bad empty:hidden">
                        {form.errors.file}
                    </p>
                </div>
            </div>
        </SidePanel>
    );
}
