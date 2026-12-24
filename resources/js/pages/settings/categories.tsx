import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Field, Row, Select, SidePanel, Switch, Tag } from '../../kit';

interface Category {
    id: string;
    group: string;
    name: string;
    hidden: boolean;
    kind: string;
}

export default function Categories({ categories }: { categories: Category[] }) {
    const [open, setOpen] = useState<Category | 'new' | null>(null);
    const groups = [...new Set(categories.map((category) => category.group))];

    return (
        <Page
            title="Categories"
            note="Rename or hide any of them. Old entries stay as they are."
            action={
                <Button look="main" onClick={() => setOpen('new')}>
                    Add a category
                </Button>
            }
        >
            <div className="grid items-start gap-5 lg:grid-cols-2">
                {groups.map((group) => (
                    <Card key={group} title={group}>
                        <ul>
                            {categories
                                .filter((category) => category.group === group)
                                .map((category) => (
                                    <Row key={category.id} title={category.name} end={category.hidden ? <Tag>Hidden</Tag> : undefined} onOpen={() => setOpen(category)} />
                                ))}
                        </ul>
                    </Card>
                ))}
            </div>
            {open === 'new' && <NewCategory groups={groups} onClose={() => setOpen(null)} />}
            {open && open !== 'new' && <ChangeCategory key={open.id} category={open} onClose={() => setOpen(null)} />}
        </Page>
    );
}

function NewCategory({ groups, onClose }: { groups: string[]; onClose: () => void }) {
    const company = useCompany();
    const form = useForm({ name: '', group: groups[0] ?? '' });

    return (
        <SidePanel
            title="Add a category"
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(company.url('/settings/categories'), { preserveScroll: true, onSuccess: onClose })}>
                    Add
                </Button>
            }
        >
            <div className="space-y-5">
                <Field label="Name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <Select label="Group" options={groups.map((group) => ({ value: group, label: group }))} value={form.data.group} onChange={(event) => form.setData('group', event.target.value)} />
            </div>
        </SidePanel>
    );
}

function ChangeCategory({ category, onClose }: { category: Category; onClose: () => void }) {
    const company = useCompany();
    const form = useForm({ name: category.name, hidden: category.hidden });

    return (
        <SidePanel
            title={category.name}
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.put(company.url(`/settings/categories/${category.id}`), { preserveScroll: true, onSuccess: onClose })}>
                    Save
                </Button>
            }
        >
            <div className="space-y-5">
                <Field label="Name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <Switch label="Hide it" help="It is not offered for new entries" on={form.data.hidden} onChange={(hidden) => form.setData('hidden', hidden)} />
            </div>
        </SidePanel>
    );
}
