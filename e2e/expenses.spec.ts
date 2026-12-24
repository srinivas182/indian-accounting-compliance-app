import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('adds an expense from one line, finds it and cancels it', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.getByRole('link', { name: 'No bill? Type it' }).click();
    await page.getByLabel('Say it in one line').fill('5000 paid to Lakshmi Pantry by UPI');
    await page.keyboard.press('Enter');
    await expect(page.getByLabel('Paid to')).toHaveValue('Lakshmi Pantry');
    await expect(page.getByLabel('Amount', { exact: true })).toHaveValue('5000');
    await isUsable(page, info);

    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByRole('heading', { name: 'Lakshmi Pantry' })).toBeVisible();
    await isUsable(page, info);

    await page.goto(`${home}/expenses`);
    await expect(page.getByText('₹5,000 in')).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('link', { name: 'Lakshmi Pantry' }).click();
    await page.getByRole('button', { name: 'Cancel this expense' }).click();
    await expect(page.getByText('Expense cancelled.')).toBeVisible();
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('The expense is back.')).toBeVisible();

    await page.goto(`${home}/settings/categories`);
    await isUsable(page, info);
    noErrors();
});
