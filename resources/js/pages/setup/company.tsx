import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Check, Field, FrontDoor, LinkButton, Select, StepProgress } from '../../kit';

interface Found {
    gstin: string;
    pan: string;
    state: string;
    name: string;
    address: string;
    composition: boolean;
    matched: boolean;
}

interface Props {
    found: Found | null;
    needsName: boolean;
    states: { value: string; label: string }[];
}

export default function CompanySetup({ found, needsName, states }: Props) {
    const [noGst, setNoGst] = useState(false);

    return (
        <FrontDoor>
            <Head title="Your company" />
            <StepProgress step={1} of={3} />
            {found || noGst ? (
                <Details key={found?.gstin ?? 'none'} found={found} needsName={needsName} states={states} onBack={() => (found ? router.post('/start/clear') : setNoGst(false))} />
            ) : (
                <GstNumber onNone={() => setNoGst(true)} />
            )}
        </FrontDoor>
    );
}

function GstNumber({ onNone }: { onNone: () => void }) {
    const form = useForm({ gstin: '' });

    function check(event: FormEvent) {
        event.preventDefault();
        form.post('/start/gst');
    }

    return (
        <form onSubmit={check} noValidate className="mt-4 space-y-4">
            <div>
                <h1 className="text-3xl font-bold">What is your GST number?</h1>
                <p className="mt-1 text-lg text-muted">We read your state and PAN from it.</p>
            </div>
            <Field
                label="GST number"
                value={form.data.gstin}
                onChange={(event) => form.setData('gstin', event.target.value.toUpperCase())}
                error={form.errors.gstin}
                autoCapitalize="characters"
                autoComplete="off"
                spellCheck={false}
                maxLength={20}
            />
            <Button type="submit" look="main" wide busy={form.processing}>
                Continue
            </Button>
            <p className="text-center">
                <LinkButton onClick={onNone}>I have no GST number</LinkButton>
            </p>
        </form>
    );
}

function Details({ found, needsName, states, onBack }: { found: Found | null; needsName: boolean; states: Props['states']; onBack: () => void }) {
    const form = useForm({
        gstin: found?.gstin ?? '',
        name: found?.name ?? '',
        address: found?.address ?? '',
        composition: found?.composition ?? false,
        state_code: '',
        pan: '',
        your_name: '',
    });

    function save(event: FormEvent) {
        event.preventDefault();
        form.post('/start');
    }

    return (
        <form onSubmit={save} noValidate className="mt-4 space-y-4">
            <h1 className="text-3xl font-bold">{found?.matched ? 'We found your company' : 'About your company'}</h1>
            {found && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-1 rounded-xl bg-good-soft p-4">
                    <dt className="text-muted">GST number</dt>
                    <dd className="font-semibold">{found.gstin}</dd>
                    <dt className="text-muted">State</dt>
                    <dd className="font-semibold">{found.state}</dd>
                    <dt className="text-muted">PAN</dt>
                    <dd className="font-semibold">{found.pan}</dd>
                </dl>
            )}
            {form.errors.gstin && (
                <p role="alert" className="font-semibold text-bad">
                    {form.errors.gstin}
                </p>
            )}
            <Field label="Company name" help="As on your GST or PAN papers" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} autoComplete="organization" />
            {!found && (
                <>
                    <Select label="State" empty="Choose a state" options={states} value={form.data.state_code} onChange={(event) => form.setData('state_code', event.target.value)} error={form.errors.state_code} />
                    <Field label="PAN, if you have it" value={form.data.pan} onChange={(event) => form.setData('pan', event.target.value.toUpperCase())} error={form.errors.pan} autoComplete="off" />
                </>
            )}
            <Field label="Address, if you want it on invoices" value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} error={form.errors.address} autoComplete="street-address" />
            {found && <Check label="We are in the composition scheme" on={form.data.composition} onChange={(on) => form.setData('composition', on)} />}
            {needsName && <Field label="Your name" value={form.data.your_name} onChange={(event) => form.setData('your_name', event.target.value)} error={form.errors.your_name} autoComplete="name" />}
            <Button type="submit" look="main" wide busy={form.processing}>
                Yes, this is my company
            </Button>
            <p className="text-center">
                <LinkButton onClick={onBack}>{found ? 'Use another GST number' : 'I have a GST number'}</LinkButton>
            </p>
        </form>
    );
}
