import { useCompany } from '../../app/page';
import { Tabs } from '../../kit';

export function ProfitTabs({ current }: { current: 'profit' | 'review' }) {
    const company = useCompany();
    return (
        <Tabs
            label="Profit"
            current={current}
            tabs={[
                { value: 'profit', label: 'Profit', href: company.url('/profit') },
                { value: 'review', label: 'Monthly review', href: company.url('/profit/review') },
            ]}
        />
    );
}
