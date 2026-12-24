/** "1,234.50" typed by a person becomes 123450 paise. Null when it is not an amount. */
export function toPaise(typed: string): number | null {
    const clean = typed.replace(/[₹,\s]/g, '');
    if (!/^\d+(\.\d{0,2})?$/.test(clean)) return null;
    const [rupees = '0', part = ''] = clean.split('.');
    return Number(rupees) * 100 + Number(part.padEnd(2, '0'));
}

export function fromPaise(paise: number | null): string {
    return paise === null ? '' : paise % 100 === 0 ? String(paise / 100) : (paise / 100).toFixed(2);
}
