import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('the owner changes a setting, undoes it and reads the history', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();

    await page.goto(`${home}/settings`);
    await isUsable(page, info);
    await page.getByRole('link', { name: /Approvals What/ }).click();
    await page.getByLabel('Ask me above').fill('2500');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('Changed back.')).toBeVisible();
    await page.goto(`${home}/settings/approvals`);
    await expect(page.getByLabel('Ask me above')).toHaveValue('1000');

    await page.goto(`${home}/settings/history`);
    await expect(page.getByText('Sunil changed Ask me above: ₹2,500')).toBeVisible();
    await isUsable(page, info);

    await page.goto(`${home}/you`);
    await expect(page.getByText('This device')).toBeVisible();
    await isUsable(page, info);
    noErrors();
});
