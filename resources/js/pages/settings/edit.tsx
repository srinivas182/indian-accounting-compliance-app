import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Field, LinkAsButton, Select, Switch } from '../../kit';

type Value = string | number | boolean | null;

interface SettingField {
    key: string;
    label: string;
    kind: 'text' | 'money' | 'number' | 'switch' | 'list' | 'date' | 'long';
    help?: string;
    options?: { value: string; label: string }[];
}

interface Props {
    page: string;
    title: string;
    note: string;
    fields: SettingField[];
    values: Record<string, Value>;
}

const toScreen = (field: SettingField, value: Value | undefined): string | boolean => {
    if (field.kind === 'switch') return Boolean(value);
    if (field.kind === 'money') return typeof value === 'number' ? String(value / 100) : '';
    return value === null || value === undefined ? '' : String(value);
};

const toServer = (field: SettingField, value: string | boolean | undefined): Value => {
    if (typeof value !== 'string') return Boolean(value);
    if (value.trim() === '') return null;
    if (field.kind === 'money') return Math.round(Number(value.replaceAll(',', '')) * 100);
    if (field.kind === 'number') return Number(value);
    return value.trim();
};

export default function EditSettings({ page, title, note, fields, values }: Props) {
    const company = useCompany();
    const form = useForm<Record<string, string | boolean>>(Object.fromEntries(fields.map((field) => [field.key, toScreen(field, values[field.key])])));
    form.transform((data) => Object.fromEntries(fields.map((field) => [field.key, toServer(field, data[field.key])])) as never);

    function save(event: FormEvent) {
        event.preventDefault();
        form.put(company.url(`/settings/${page}`), { preserveScroll: true });
    }

    return (
        <Page title={title} note={note} action={<LinkAsButton href={company.url('/settings')}>All settings</LinkAsButton>}>
            <Card>
                <form onSubmit={save} noValidate className="max-w-xl space-y-5">
                    {fields.map((field) => {
                        const value = form.data[field.key];
                        const error = form.errors[field.key];
                        const text = typeof value === 'string' ? value : '';

                        if (field.kind === 'switch') {
                            return <Switch key={field.key} label={field.label} help={field.help} on={Boolean(value)} onChange={(on) => form.setData(field.key, on)} />;
                        }
                        if (field.kind === 'list') {
                            return <Select key={field.key} label={field.label} help={field.help} empty="Choose" options={field.options ?? []} value={text} error={error} onChange={(event) => form.setData(field.key, event.target.value)} />;
                        }
                        return (
                            <Field
                                key={field.key}
                                label={field.label}
                                help={field.help}
                                error={error}
                                before={field.kind === 'money' ? '₹' : undefined}
                                type={field.kind === 'date' ? 'date' : 'text'}
                                inputMode={field.kind === 'money' ? 'decimal' : field.kind === 'number' ? 'numeric' : undefined}
                                value={text}
                                onChange={(event) => form.setData(field.key, field.key === 'pan' ? event.target.value.toUpperCase() : event.target.value)}
                            />
                        );
                    })}
                    <Button type="submit" look="main" busy={form.processing}>
                        Save
                    </Button>
                </form>
            </Card>
        </Page>
    );
}
