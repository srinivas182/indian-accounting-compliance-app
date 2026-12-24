import { useForm } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Facts, Message, Tag } from '../../kit';

interface Plan {
    code: string;
    name: string;
    forWhom: string;
    entries: number | null;
    price: string | null;
    isFree: boolean;
    month: string | null;
    year: string | null;
}

interface Props {
    now: { code: string; name: string; isTrial: boolean; until: string | null; state: 'good' | 'late' | 'ended'; used: number; entries: number | null };
    canPay: boolean;
    support: string | null;
    justPaid: boolean;
    plans: Plan[];
    payments: { id: string; on: string; amount: string; months: number; reference: string | null }[];
}

export default function Plans({ now, canPay, support, justPaid, plans, payments }: Props) {
    const company = useCompany();
    const form = useForm<{ plan: string; months: number }>({ plan: '', months: 1 });

    function pay(plan: string, months: number) {
        form.transform(() => ({ plan, months }));
        form.post(company.url('/plan/pay'), { preserveScroll: true });
    }

    return (
        <Page title="Plan" note="Your data is always yours. You can see and download it with any plan, and after a plan ends.">
            {justPaid && (
                <Message look="good" title="Thank you">
                    The new date shows here as soon as the payment is confirmed. This can take a minute.
                </Message>
            )}
            <Card title={now.isTrial ? 'You are trying everything' : `You have ${now.name}`} action={<Tag look={now.state === 'good' ? 'good' : now.state === 'late' ? 'warn' : 'bad'}>{now.state === 'good' ? 'Active' : now.state === 'late' ? 'Renew now' : 'Ended'}</Tag>}>
                <Facts
                    list={[
                        [now.state === 'good' ? 'Until' : 'Ended on', now.until ?? 'No end'],
                        ['Bills and expenses this month', now.entries === null ? String(now.used) : `${now.used} of ${now.entries}`],
                    ]}
                />
                {now.entries !== null && now.used > now.entries && <p className="mt-2">You use more than this plan holds. Nothing stops. Please choose a larger plan.</p>}
            </Card>
            <p role="alert" className="font-semibold text-bad empty:hidden">
                {form.errors.plan}
            </p>
            <div className="grid gap-4 md:grid-cols-3">
                {plans.map((plan) => (
                    <Card key={plan.code} title={plan.name} action={plan.code === now.code && !now.isTrial && <Tag look="info">Yours</Tag>}>
                        <p className="text-3xl font-bold">{plan.isFree ? 'Free' : (plan.price ?? 'Talk to us')}</p>
                        <p className="text-muted">{plan.price && !plan.isFree ? 'a month, and GST' : ' '}</p>
                        <p className="mt-3">{plan.forWhom}.</p>
                        <p className="mb-4">{plan.entries === null ? 'No limit on bills and expenses.' : `Up to ${plan.entries} bills and expenses a month.`}</p>
                        {!plan.isFree && plan.month && canPay && !company.preview && (
                            <div className="space-y-2">
                                <Button look="main" className="w-full" busy={form.processing} onClick={() => pay(plan.code, 12)}>
                                    Pay one year, {plan.year}
                                </Button>
                                <Button className="w-full" busy={form.processing} onClick={() => pay(plan.code, 1)}>
                                    Pay one month, {plan.month}
                                </Button>
                            </div>
                        )}
                        {!plan.isFree && (!plan.month || !canPay) && support && (
                            <a href={`mailto:${support}?subject=${encodeURIComponent(`Plan ${plan.name} for ${company.name}`)}`} className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                                Write to us<span className="sr-only"> about {plan.name}</span>
                            </a>
                        )}
                    </Card>
                ))}
            </div>
            {payments.length > 0 && (
                <Card title="Your payments">
                    <Facts list={payments.map((payment) => [`${payment.on}, ${payment.months} ${payment.months === 1 ? 'month' : 'months'}`, `${payment.amount}${payment.reference ? `, ${payment.reference}` : ''}`] as const)} />
                </Card>
            )}
        </Page>
    );
}
