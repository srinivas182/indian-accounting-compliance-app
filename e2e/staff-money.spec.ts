import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('pays back own money, and shows the slip', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/expenses/new?line=${encodeURIComponent('350 to Raju Auto by upi')}`);
    await page.getByText('My own money').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByRole('heading', { name: 'Raju Auto' })).toBeVisible();

    await page.goto(`${home}/staff-money`);
    await isUsable(page, info);
    await page.getByRole('link', { name: /Sunil Owner/ }).click();
    await expect(page.getByText('The company owes you', { exact: true })).toBeVisible();
    await isUsable(page, info);

    await page.getByRole('button', { name: 'Pay back ₹350' }).click();
    const panel = page.getByRole('dialog', { name: 'Pay back Sunil' });
    await panel.getByText('UPI', { exact: true }).click();
    await isUsable(page, info);
    await panel.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText(/Slip PB\/.* is ready/)).toBeVisible();
    await expect(page.getByText('Nothing is open')).toBeVisible();
    await isUsable(page, info);
    noErrors();
});
