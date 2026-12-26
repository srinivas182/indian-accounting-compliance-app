import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button, Check, CodeField, FrontDoor, LinkButton } from '../../kit';

interface Props {
    sentTo: string;
    channel: string;
    canUseEmail: boolean;
    secondStep: boolean;
    resendIn: number;
    done?: string;
}

/** Counts down to zero, and starts again when the server gives a new number. */
function useCountdown(from: number, key: unknown) {
    const [left, setLeft] = useState(from);
    useEffect(() => {
        const end = Date.now() + from * 1000;
        const tick = () => setLeft(Math.max(0, Math.ceil((end - Date.now()) / 1000)));
        tick();
        const timer = setInterval(tick, 500);
        return () => clearInterval(timer);
    }, [from, key]);
    return left;
}

export default function EnterCode(props: Props) {
    const { sentTo, channel, canUseEmail, secondStep, resendIn, done } = props;
    const form = useForm({ code: '', remember: true });
    const left = useCountdown(resendIn, props);

    function check(event: FormEvent) {
        event.preventDefault();
        form.post('/sign-in/code', { onError: () => form.setData('code', '') });
    }

    function again(email: boolean) {
        form.clearErrors();
        router.post('/sign-in/resend', { email }, { onError: (errors) => form.setError('code', errors.code ?? 'Try again.') });
    }

    return (
        <FrontDoor>
            <Head title="Enter the code" />
            <h1 className="text-3xl font-bold">{secondStep ? 'One more check' : 'Enter the 6-digit code'}</h1>
            {secondStep && <p className="mt-1 text-lg">This is a new device. We sent a second code to keep your company safe.</p>}
            <p className="mt-1 text-lg text-muted">
                Sent to {sentTo}
                {channel === 'WhatsApp' && ' on WhatsApp'}.{' '}
                {!secondStep && (
                    <Link href="/" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                        Change
                    </Link>
                )}
            </p>
            <form onSubmit={check} noValidate className="mt-4 space-y-4">
                <CodeField label="6-digit code" value={form.data.code} onChange={(code) => form.setData('code', code)} error={form.errors.code} />
                <div>
                    <Check label="Keep me signed in" on={form.data.remember} onChange={(on) => form.setData('remember', on)} />
                    <p className="pl-9 text-muted">Open the app at least once in 90 days and you never need a new code. Do not use this on a shared phone.</p>
                </div>
                <Button type="submit" look="main" wide busy={form.processing} disabled={form.data.code.length < 6}>
                    Continue
                </Button>
            </form>
            <div className="mt-4 text-center text-muted">
                <p role="status">{done}</p>
                {left > 0 ? (
                    <p>No code? You can ask again in {left} seconds.</p>
                ) : (
                    <p>
                        No code? <LinkButton onClick={() => again(false)}>Send again</LinkButton>
                        {canUseEmail && (
                            <>
                                {' or '}
                                <LinkButton onClick={() => again(true)}>send by email</LinkButton>
                            </>
                        )}
                    </p>
                )}
            </div>
        </FrontDoor>
    );
}
