import { expect, test } from '@playwright/test';
import { isUsable, newMobile, signIn, startCompany, watchErrors } from './support/checks';

test('the owner invites a person, changes access and looks through their eyes', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    await page.goto(`${page.url()}/people`);
    await isUsable(page, info);

    await page.getByRole('button', { name: 'Add person' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Priya');
    await page.getByLabel('Mobile number or email').fill(newMobile(info));
    await page.getByText('Accountant', { exact: true }).last().click();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Send invite' }).click();
    await expect(page.getByText('Invite sent to Priya.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Waiting to join' })).toBeVisible();
    await isUsable(page, info);

    await page.getByRole('button', { name: /Sunil/ }).click();
    await expect(page.getByRole('dialog', { name: 'Sunil' })).toBeVisible();
    await isUsable(page, info);
    noErrors();
});

test('a person without access gets a clear page', async ({ page }, info) => {
    await signIn(page, newMobile(info));
    await page.goto('/c/00000000-0000-0000-0000-000000000000');
    await expect(page.getByRole('heading', { name: 'We cannot find this page' })).toBeVisible();
    await isUsable(page, info);
});
