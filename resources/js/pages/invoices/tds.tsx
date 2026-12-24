import { Page, useCompany } from '../../app/page';
import { Card, Empty, LinkAsButton, LinkRow } from '../../kit';
import { rupees } from '../../lib/money';

interface Props {
    year: string;
    starts: number;
    totalPaise: number;
    customers: { name: string; gstin: string | null; tdsPaise: number; list: { id: string; invoiceId: string; number: string; dated: string; tdsPaise: number }[] }[];
}

/** Tax that customers kept back and paid to the government in the company's name. */
export default function Tds({ year, starts, totalPaise, customers }: Props) {
    const company = useCompany();

    return (
        <Page
            title="TDS cut by customers"
            note={`${rupees(totalPaise)} in ${year}. Your CA claims it back against your tax.`}
            action={
                <LinkAsButton href={company.url(`/invoices/tds/download?year=${starts}`)} download>
                    Download
                </LinkAsButton>
            }
        >
            <nav aria-label="Year" className="flex flex-wrap gap-2">
                <LinkAsButton href={company.url(`/invoices/tds?year=${starts - 1}`)}>Year before</LinkAsButton>
                <LinkAsButton href={company.url(`/invoices/tds?year=${starts + 1}`)}>Year after</LinkAsButton>
            </nav>
            {customers.length === 0 && <Empty title={`No TDS in ${year}`}>When a customer pays less because of TDS, write it down with the payment. It shows here.</Empty>}
            {customers.map((customer) => (
                <Card key={customer.name} title={`${customer.name}, ${rupees(customer.tdsPaise)}`}>
                    <ul>
                        {customer.list.map((one) => (
                            <LinkRow key={one.id} href={company.url(`/invoices/${one.invoiceId}`)} title={one.number} note={one.dated} end={<span className="font-semibold tabular-nums">{rupees(one.tdsPaise)}</span>} />
                        ))}
                    </ul>
                </Card>
            ))}
        </Page>
    );
}
