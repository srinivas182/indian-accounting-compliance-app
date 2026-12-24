import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('the owner sees the profit, asks why, and acts on a risk', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await isUsable(page, info);
    await page.goto(`${home}/expenses/new?line=5000 to Net World for internet by upi`);
    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByRole('heading', { name: 'Questions' })).toBeVisible();
    await page.goto(home);
    await expect(page.getByText('Estimated loss this year')).toBeVisible();
    await expect(page.getByText('Risks and actions')).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('link', { name: /^Internet/ }).click();
    await expect(page.getByText('These entries make this number.')).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Close' }).click();
    await expect(page.getByText('These entries make this number.')).toBeHidden();
    await isUsable(page, info);
    await page.getByRole('link', { name: 'Year', exact: true }).click();
    await expect(page.getByText('How we count')).toBeVisible();
    noErrors();
});
