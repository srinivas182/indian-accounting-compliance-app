import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Field, FrontDoor, LinkButton } from '../../kit';

export default function SignIn({ emailFirst }: { emailFirst: boolean }) {
    const [byEmail, setByEmail] = useState(emailFirst);
    const form = useForm({ contact: '' });

    function send(event: FormEvent) {
        event.preventDefault();
        form.post('/sign-in');
    }

    function change() {
        setByEmail(!byEmail);
        form.setData('contact', '');
        form.clearErrors();
    }

    return (
        <FrontDoor>
            <Head title="Sign in" />
            <h1 className="text-3xl font-bold">Sign in or start free</h1>
            <p className="mt-1 text-lg text-muted">Use your {byEmail ? 'email' : 'mobile number'}. No password.</p>
            <form onSubmit={send} noValidate className="mt-6 space-y-4">
                <Field
                    key={byEmail ? 'email' : 'mobile'}
                    label={byEmail ? 'Email' : 'Mobile number'}
                    before={byEmail || form.data.contact.startsWith('+') ? undefined : '+91'}
                    type={byEmail ? 'email' : 'tel'}
                    inputMode={byEmail ? 'email' : 'tel'}
                    autoComplete={byEmail ? 'email' : 'tel'}
                    value={form.data.contact}
                    onChange={(event) => form.setData('contact', event.target.value)}
                    error={form.errors.contact}
                />
                <Button type="submit" look="main" wide busy={form.processing}>
                    Send code
                </Button>
            </form>
            {/* Without WhatsApp there is no way to send a code to a number. */}
            {!emailFirst && <p className="mt-4 text-center text-muted">
                {byEmail ? 'Prefer WhatsApp? ' : 'Prefer email? '}
                <LinkButton onClick={change}>Use {byEmail ? 'mobile number' : 'email'} instead</LinkButton>
            </p>}
        </FrontDoor>
    );
}
