import { useState, type ComponentProps } from 'react';
import { fromPaise, toPaise } from '../lib/amount';
import { signOf } from '../lib/money';
import { Field } from './field';

interface Props extends Omit<ComponentProps<typeof Field>, 'value' | 'onChange' | 'before'> {
    paise: number | null;
    onPaise: (paise: number | null) => void;
    /** The currency code. Rupees when left out. */
    sign?: string;
}

/** A person types rupees. The form keeps whole paise. */
export function AmountField({ paise, onPaise, sign = 'INR', ...rest }: Props) {
    const [typed, setTyped] = useState(fromPaise(paise));

    return (
        <Field
            {...rest}
            before={signOf(sign)}
            inputMode="decimal"
            autoComplete="off"
            value={typed}
            onChange={(event) => {
                setTyped(event.target.value);
                onPaise(toPaise(event.target.value));
            }}
        />
    );
}
