/**
 * Money is kept in paise as whole numbers. Only the screen turns it into rupees.
 * ₹1,23,456.50 is 12345650.
 */
const whole = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 });

export function rupees(paise: number, options: { alwaysPaise?: boolean } = {}): string {
    if (!Number.isSafeInteger(paise)) throw new Error('Money must be a whole number of paise');

    const size = Math.abs(paise);
    const left = size % 100;
    const text = whole.format((size - left) / 100) + (left || options.alwaysPaise ? `.${String(left).padStart(2, '0')}` : '');

    return `${paise < 0 ? '−' : ''}₹${text}`;
}

/** Short form for large numbers on the dashboard: ₹30.1 lakh, ₹1.25 crore. */
export function shortRupees(paise: number): string {
    const size = Math.abs(paise) / 100;
    const sign = paise < 0 ? '−' : '';
    const trim = (value: number, digits: number) => String(Number(value.toFixed(digits)));

    // 99.95 lakh and above would round to "100 lakh", so it is shown in crore.
    if (size >= 9_995_000) return `${sign}₹${trim(size / 10_000_000, 2)} crore`;
    if (size >= 100_000) return `${sign}₹${trim(size / 100_000, 1)} lakh`;
    return rupees(Math.round(paise / 100) * 100);
}

const signs: Record<string, string> = { USD: '$', EUR: '€', GBP: '£', AUD: 'A$', CAD: 'C$', SGD: 'S$', AED: 'AED ' };

/** An amount in its own currency, from its smallest unit. */
export function money(minor: number, currency: string): string {
    if (currency === 'INR') return rupees(minor);
    const text = (Math.abs(minor) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return `${minor < 0 ? '−' : ''}${signs[currency] ?? `${currency} `}${text}`;
}

export const signOf = (currency: string): string => (currency === 'INR' ? '₹' : (signs[currency] ?? currency).trim());
