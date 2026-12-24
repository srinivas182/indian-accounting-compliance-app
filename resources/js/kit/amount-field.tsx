import { useState, type ComponentProps } from 'react';
import { fromPaise, toPaise } from '../lib/amount';
import { Field } from './field';

interface Props extends Omit<ComponentProps<typeof Field>, 'value' | 'onChange' | 'before'> {
    paise: number | null;
    onPaise: (paise: number | null) => void;
}

/** A person types rupees. The form keeps whole paise. */
export function AmountField({ paise, onPaise, ...rest }: Props) {
    const [typed, setTyped] = useState(fromPaise(paise));

    return (
        <Field
            {...rest}
            before="₹"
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
