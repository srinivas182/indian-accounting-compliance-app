import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('the monthly review explains the score and an idea can be put away', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    const now = new Date();
    for (const back of [1, 2, 3]) {
        const day = new Date(Date.UTC(now.getFullYear(), now.getMonth() - back, 5)).toISOString().slice(0, 10);
        await page.goto(`${home}/expenses/new?line=9000 to Ravi Kumar for freelancer`);
        await page.getByText('Company card or UPI').click();
        await page.getByLabel('Date', { exact: true }).fill(day);
        await page.getByRole('button', { name: 'Save expense' }).click();
        await expect(page.getByRole('heading', { name: 'Notes' })).toBeVisible();
    }
    await page.goto(`${home}/profit/review`);
    await expect(page.getByRole('heading', { name: 'Financial IQ' })).toBeVisible();
    await expect(page.getByText('Should you cut TDS?', { exact: true })).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: /Not for me.*cut TDS/ }).click();
    await expect(page.getByText('We do not show it again.')).toBeVisible();
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('Should you cut TDS?', { exact: true })).toBeVisible();
    noErrors();
});
