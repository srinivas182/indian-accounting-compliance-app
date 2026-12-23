import { Page, useCompany } from '../app/page';
import { Card } from '../kit';

export default function CompanyHome() {
    const company = useCompany();

    return (
        <Page title={`Welcome, ${company.person}`} note="Your company is ready.">
            <Card title="Bills open soon">
                <p>You can already add the people you work with.</p>
            </Card>
        </Page>
    );
}
