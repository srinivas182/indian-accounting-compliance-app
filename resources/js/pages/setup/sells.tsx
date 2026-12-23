import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Choice, FrontDoor, Message, StepProgress } from '../../kit';

export default function Sells({ company }: { company: { id: string; name: string } }) {
    const form = useForm<{ sells: 'services' | 'products' }>({ sells: 'services' });

    function save(event: FormEvent) {
        event.preventDefault();
        form.post(`/c/${company.id}/setup/sells`);
    }

    return (
        <FrontDoor>
            <Head title="What do you sell?" />
            <StepProgress step={2} of={3} />
            <form onSubmit={save} className="mt-4 space-y-4">
                <div>
                    <h1 className="text-3xl font-bold">What do you sell?</h1>
                    <p className="mt-1 text-lg text-muted">So we show only what you need.</p>
                </div>
                <Choice
                    label="We sell"
                    options={[
                        { value: 'services', label: 'Services', help: 'IT, design, consulting' },
                        { value: 'products', label: 'Products', help: 'Coming in the next version' },
                    ]}
                    value={form.data.sells}
                    onChange={(sells) => form.setData('sells', sells)}
                />
                {form.data.sells === 'products' && <Message title="Products are not ready yet">Choose Services to continue. Bills, bank and the CA pack work for you today.</Message>}
                <Button type="submit" look="main" wide busy={form.processing} disabled={form.data.sells !== 'services'}>
                    Continue
                </Button>
            </form>
        </FrontDoor>
    );
}
