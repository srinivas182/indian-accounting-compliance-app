import { useCompany } from '../../app/page';
import { Tabs } from '../../kit';

/** The three parts of the month end. */
export function MonthTabs({ current }: { current: 'close' | 'packs' | 'tax-dates' }) {
    const company = useCompany();
    return (
        <Tabs
            label="Month end"
            current={current}
            tabs={[
                ...(company.may('pay_people') || company.may('close_month') ? [{ value: 'close', label: 'Close the month', href: company.url('/close') }] : []),
                { value: 'tax-dates', label: 'Tax dates', href: company.url('/close/tax-dates') },
                ...(company.may('download_pack') ? [{ value: 'packs', label: 'Packs', href: company.url('/close/packs') }] : []),
            ]}
        />
    );
}
