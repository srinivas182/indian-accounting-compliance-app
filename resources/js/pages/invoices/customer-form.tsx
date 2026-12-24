import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Check, Field, Select } from '../../kit';
import type { Option } from './types';

export interface CustomerValues {
    id: string | null;
    name: string;
    email: string;
    mobile: string;
    gstin: string;
    country: string;
    stateCode: string;
    address: string;
    isSez: boolean;
    currency: string;
}

export const newCustomer: CustomerValues = { id: null, name: '', email: '', mobile: '', gstin: '', country: 'IN', stateCode: '', address: '', isSez: false, currency: 'INR' };

interface Props {
    customer: CustomerValues;
    url: string;
    states: Option[];
    countries: Option[];
    currencies: string[];
    forInvoice?: boolean;
    /** Gets what the server sent back. */
    onDone?: (props: Record<string, unknown>) => void;
}

export function CustomerForm({ customer, url, states, countries, currencies, forInvoice = false, onDone }: Props) {
    const { data, setData, errors, ...form } = useForm({
        name: customer.name,
        email: customer.email,
        mobile: customer.mobile,
        gstin: customer.gstin,
        country: customer.country,
        state_code: customer.stateCode,
        address: customer.address,
        is_sez: customer.isSez,
        currency: customer.currency,
        for_invoice: forInvoice,
    });
    const isIndian = data.country === 'IN';

    function save(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: (page: { props: Record<string, unknown> }) => onDone?.(page.props) };
        if (customer.id) form.put(`${url}/${customer.id}`, options);
        else form.post(url, options);
    }

    return (
        <form onSubmit={save} noValidate className="space-y-5">
            <Field label="Customer name" help="As on their papers" value={data.name} onChange={(event) => setData('name', event.target.value)} error={errors.name} autoComplete="off" />
            <Select
                label="Country"
                options={countries}
                value={data.country}
                onChange={(event) => {
                    const country = event.target.value;
                    setData((now) => ({ ...now, country, currency: country === 'IN' ? 'INR' : now.currency === 'INR' ? 'USD' : now.currency }));
                }}
                error={errors.country}
            />
            {isIndian && (
                <>
                    <Field label="GST number, if they have one" value={data.gstin} onChange={(event) => setData('gstin', event.target.value.toUpperCase())} error={errors.gstin} autoComplete="off" />
                    {data.gstin.trim() === '' && <Select label="State" empty="Choose a state" options={states} value={data.state_code} onChange={(event) => setData('state_code', event.target.value)} error={errors.state_code} />}
                </>
            )}
            <Field label="Address" value={data.address} onChange={(event) => setData('address', event.target.value)} error={errors.address} autoComplete="off" />
            <Field label="Email, to send invoices" type="email" value={data.email} onChange={(event) => setData('email', event.target.value)} error={errors.email} autoComplete="off" />
            {!isIndian && <Select label="They pay in" options={currencies.map((code) => ({ value: code, label: code }))} value={data.currency} onChange={(event) => setData('currency', event.target.value)} error={errors.currency} />}
            {isIndian && <Check label="They are in a special economic zone (SEZ)" on={data.is_sez} onChange={(on) => setData('is_sez', on)} />}
            <Button type="submit" look="main" wide busy={form.processing}>
                {customer.id ? 'Save' : 'Add customer'}
            </Button>
        </form>
    );
}
