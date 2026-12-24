import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('makes an invoice, sees it, makes it final and gets paid', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/settings/company`);
    await page.getByLabel('Address').fill('12 Test Road, Bengaluru');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();

    await page.goto(`${home}/invoices`);
    await isUsable(page, info);
    await page.getByRole('link', { name: 'New invoice' }).click();
    const panel = page.getByRole('dialog', { name: 'Add customer' });
    await panel.getByLabel('Customer name').fill('Bright Retail');
    await panel.getByLabel('State').selectOption({ label: 'Karnataka' });
    await panel.getByLabel('Address').fill('4 Park Street, Mysuru');
    await isUsable(page, info);
    await panel.getByRole('button', { name: 'Add customer' }).click();
    await expect(page.getByLabel('Customer', { exact: true })).toHaveValue(/.+/);

    await page.getByLabel('Description').fill('Website development');
    await page.getByLabel('Price for one').fill('50000');
    await expect(page.getByLabel('Service code (SAC)')).toHaveValue('998314');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'See it before you send' }).click();
    await expect(page.getByRole('heading', { name: 'Check the invoice' })).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Make it final' }).click();
    await expect(page.getByRole('heading', { name: /INV\// })).toBeVisible();

    await page.getByRole('button', { name: 'Money came' }).click();
    await isUsable(page, info);
    await page.getByRole('dialog', { name: 'Money came' }).getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Paid', { exact: true })).toBeVisible();
    await isUsable(page, info);
    noErrors();
});
