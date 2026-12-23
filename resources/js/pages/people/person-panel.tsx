import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useCompany } from '../../app/page';
import { Button, Choice, Field, Message, SidePanel, Switch } from '../../kit';
import type { Person, RoleOption } from './types';

const names: Record<string, { label: string; help: string }> = {
    see_profit: { label: 'See profit', help: 'Off until you allow it' },
    see_salaries: { label: 'See salaries', help: 'Off until you allow it' },
    download_pack: { label: 'Download the monthly pack', help: 'Off until you allow it' },
};

export function PersonPanel({ person, roles, onClose }: { person: Person; roles: RoleOption[]; onClose: () => void }) {
    const company = useCompany();
    const [sure, setSure] = useState(false);
    const form = useForm({ role: person.role, allowed: person.allowed, limit: String(person.approveLimitPaise / 100), person: '' });
    const role = roles.find((option) => option.value === form.data.role);
    form.transform((data) => ({ role: data.role, allowed: data.allowed, approve_limit_paise: Math.round(Number(data.limit || 0) * 100) }));

    function allow(ability: string, on: boolean) {
        form.setData('allowed', on ? [...form.data.allowed, ability] : form.data.allowed.filter((one) => one !== ability));
    }

    return (
        <SidePanel
            title={person.name}
            open
            onClose={onClose}
            footer={
                <>
                    <Button look="main" busy={form.processing} onClick={() => form.put(company.url(`/people/${person.id}`), { preserveScroll: true, onSuccess: onClose })}>
                        Save
                    </Button>
                    {!person.isYou && <Button onClick={() => router.post(company.url(`/people/${person.id}/preview`))}>See it as {person.name}</Button>}
                </>
            }
        >
            <div className="space-y-5">
                <p className="text-muted">
                    {person.contact}. Joined {person.joined}.
                </p>
                {form.errors.person && <Message look="bad" title={form.errors.person} />}
                <Choice label="Role" options={roles} value={form.data.role} onChange={(value) => form.setData('role', value)} />
                {role && role.canBeAllowed.length > 0 && (
                    <div>
                        {role.canBeAllowed.map((ability) => (
                            <Switch key={ability} label={names[ability]?.label ?? ability} help={names[ability]?.help} on={form.data.allowed.includes(ability)} onChange={(on) => allow(ability, on)} />
                        ))}
                    </div>
                )}
                {form.data.role === 'accountant' && (
                    <Field
                        label="Can approve up to"
                        before="₹"
                        inputMode="numeric"
                        help="When you do not reply in a day. 0 means never."
                        value={form.data.limit}
                        onChange={(event) => form.setData('limit', event.target.value.replace(/[^\d]/g, ''))}
                        error={form.errors.limit}
                    />
                )}
                {!person.isYou &&
                    (sure ? (
                        <Message
                            look="warn"
                            title={`Remove ${person.name}?`}
                            action={
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        look="danger"
                                        onClick={() => router.delete(company.url(`/people/${person.id}`), { preserveScroll: true, onSuccess: onClose, onError: (errors) => form.setError('person', errors.person ?? 'Try again.') })}
                                    >
                                        Yes, remove
                                    </Button>
                                    <Button onClick={() => setSure(false)}>Keep</Button>
                                </div>
                            }
                        >
                            Access ends at once. Everything they entered stays.
                        </Message>
                    ) : (
                        <Button look="danger" onClick={() => setSure(true)}>
                            Remove from {company.name}
                        </Button>
                    ))}
            </div>
        </SidePanel>
    );
}
