import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('a bill to pay waits in the list and is paid with one panel', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/to-pay`);
    await expect(page.getByText('No bills to pay')).toBeVisible();
    await isUsable(page, info);
    await page.goto(`${home}/expenses/new?line=5000 to Net World for internet`);
    await page.getByText('Not paid yet').click();
    await page.getByLabel('Pay by').fill('2030-01-10');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByRole('heading', { name: /Net World/ })).toBeVisible();
    await page.goto(`${home}/to-pay`);
    await isUsable(page, info);
    await page.getByRole('button', { name: /I paid it/ }).click();
    await page.getByText('Bank transfer').click();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Marked as paid')).toBeVisible();
    await expect(page.getByText('No bills to pay')).toBeVisible();
    noErrors();
});

test('a salary sheet is compared with the bank', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    await page.goto(`${page.url()}/salaries`);
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Add salary sheet' }).click();
    await page.getByLabel('Choose the Excel sheet').setInputFiles({ name: 'salary.csv', mimeType: 'text/csv', buffer: Buffer.from('Name,Net Pay\nAsha,52500\nRavi,38000\n') });
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText('Not in the bank yet')).toBeVisible();
    await page.getByText('See each person').click();
    await expect(page.getByText('Asha')).toBeVisible();
    await isUsable(page, info);
    noErrors();
});

test('the TDS page opens and a card statement can be checked with its total', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/invoices/tds`);
    await isUsable(page, info);
    await page.goto(`${home}/bank`);
    await page.getByRole('button', { name: 'Add an account' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Company card');
    await page.getByText('Credit card', { exact: true }).click();
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await page.getByLabel('Add statement of Company card').setInputFiles({ name: 'card.csv', mimeType: 'text/csv', buffer: Buffer.from('Date,Description,Debit,Credit\n01/12/2026,HOTEL LAKE VIEW,2000,\n') });
    await page.getByLabel('Total due on the statement').fill('2000');
    await isUsable(page, info);
    await page.getByRole('button', { name: /Yes, add 1 line/ }).click();
    await expect(page.getByText(/1 line added/)).toBeVisible();
    await page.getByRole('link', { name: 'Go one by one' }).click();
    await page.getByText('Cash for the office').click();
    await isUsable(page, info);
    noErrors();
});
