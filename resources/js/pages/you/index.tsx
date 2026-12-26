import { router, useForm } from '@inertiajs/react';
import { InstallHelp } from '../../app/install';
import { Page, useCompany } from '../../app/page';
import { Button, Card, CodeField, Field, LinkButton, Message, Row, Tag } from '../../kit';

interface Props {
    name: string;
    mobile: string | null;
    email: string | null;
    waiting: string | null;
    devices: { id: string; name: string; lastUsed: string; isThis: boolean }[];
}

export default function You({ name, mobile, email, waiting, devices }: Props) {
    const company = useCompany();
    const nameForm = useForm({ name });

    return (
        <Page title="You" note="Your name, contacts and devices. Only you see this page.">
            {(!mobile || !email) && (
                <Message title={`Add your ${mobile ? 'email' : 'mobile number'} too`}>If one stops working, you can still sign in with the other. On a new device we check both, which keeps your company safe.</Message>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Card title="Name">
                    <form
                        className="space-y-4"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            nameForm.put(company.url('/you'), { preserveScroll: true });
                        }}
                    >
                        <Field label="Your name" value={nameForm.data.name} onChange={(event) => nameForm.setData('name', event.target.value)} error={nameForm.errors.name} autoComplete="name" />
                        <Button type="submit" busy={nameForm.processing}>
                            Save name
                        </Button>
                    </form>
                </Card>
                <Card title="How you sign in">
                    <ul className="mb-4">
                        <Row title="Mobile number" note={mobile ?? 'Not added'} />
                        <Row title="Email" note={email ?? 'Not added'} />
                    </ul>
                    {waiting ? <ConfirmContact key={waiting} contact={waiting} /> : <AddContact />}
                </Card>
            </div>
            <InstallHelp />
            <Card title="Where you are signed in" action={devices.length > 1 && <Button onClick={() => router.delete(company.url('/you/devices'), { preserveScroll: true })}>Sign out everywhere else</Button>}>
                <ul>
                    {devices.map((device) => (
                        <Row
                            key={device.id}
                            title={device.name}
                            note={device.isThis ? 'Active now' : `Used ${device.lastUsed}`}
                            end={
                                device.isThis ? (
                                    <Tag look="good">This device</Tag>
                                ) : (
                                    <Button onClick={() => router.delete(company.url(`/you/devices/${device.id}`), { preserveScroll: true })}>
                                        Sign out<span className="sr-only"> {device.name}</span>
                                    </Button>
                                )
                            }
                        />
                    ))}
                </ul>
            </Card>
        </Page>
    );
}

function AddContact() {
    const company = useCompany();
    const form = useForm({ contact: '' });

    return (
        <form
            className="space-y-4"
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                form.post(company.url('/you/contact'), { preserveScroll: true });
            }}
        >
            <Field label="New mobile number or email" help="We send a code to check that it is yours." value={form.data.contact} onChange={(event) => form.setData('contact', event.target.value)} error={form.errors.contact} />
            <Button type="submit" busy={form.processing}>
                Send code
            </Button>
        </form>
    );
}

function ConfirmContact({ contact }: { contact: string }) {
    const company = useCompany();
    const form = useForm({ code: '' });

    return (
        <form
            className="space-y-4"
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                form.put(company.url('/you/contact'), { preserveScroll: true, onError: () => form.setData('code', '') });
            }}
        >
            <p>We sent a code to {contact}.</p>
            <CodeField label="6-digit code" value={form.data.code} onChange={(code) => form.setData('code', code)} error={form.errors.code} />
            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" look="main" busy={form.processing} disabled={form.data.code.length < 6}>
                    Save contact
                </Button>
                <LinkButton onClick={() => router.delete(company.url('/you/contact'), { preserveScroll: true })}>Use another one</LinkButton>
            </div>
        </form>
    );
}
