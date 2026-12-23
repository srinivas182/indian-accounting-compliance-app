import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Choice, Field } from '../../kit';
import type { RoleOption, RoleValue } from './types';

/** Name, number and role. Used in setup and on the People page. */
export function AddPerson({ url, roles, onDone, main = true }: { url: string; roles: RoleOption[]; onDone?: () => void; main?: boolean }) {
    const form = useForm<{ name: string; contact: string; role: RoleValue | null }>({ name: '', contact: '', role: null });

    function send(event: FormEvent) {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onDone?.();
            },
        });
    }

    return (
        <form onSubmit={send} noValidate className="space-y-4">
            <Field label="Name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} autoComplete="off" />
            <Field label="Mobile number or email" value={form.data.contact} onChange={(event) => form.setData('contact', event.target.value)} error={form.errors.contact} autoComplete="off" />
            <Choice label="What do they do?" options={roles} value={form.data.role} onChange={(role) => form.setData('role', role)} />
            {form.errors.role && (
                <p role="alert" className="font-semibold text-bad">
                    {form.errors.role}
                </p>
            )}
            <Button type="submit" look={main ? 'main' : 'plain'} wide busy={form.processing}>
                Send invite
            </Button>
        </form>
    );
}
