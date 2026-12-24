import { expect, test } from '@playwright/test';
import { isUsable, signIn, startCompany, watchErrors } from './support/checks';

test('the owner sees the plan, and splits a bill', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/plan`);
    await expect(page.getByText('You are trying everything')).toBeVisible();
    await isUsable(page, info);
    await page.goto(`${home}/expenses/new?line=900 to Big Bazaar for pantry`);
    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await page.getByRole('button', { name: 'Split this bill' }).click();
    await page.getByLabel('For').nth(0).selectOption({ label: 'Pantry and groceries' });
    await page.getByLabel('Amount').nth(0).fill('600');
    await page.getByLabel('For').nth(1).selectOption({ label: 'Stationery' });
    await page.getByLabel('Amount').nth(1).fill('300');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Save the parts' }).click();
    await expect(page.getByText('Other parts of this bill')).toBeVisible();
    noErrors();
});

test('our team changes a plan on the HQ page', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    // A number of its own, so the sign-in limit of the sample people is not used up.
    await signIn(page, '9800000030');
    await page.goto('/hq');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Sample IT Services' }).first().click();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Change plan' }).click();
    await expect(page.getByLabel('New plan')).toBeHidden();
    noErrors();
});
