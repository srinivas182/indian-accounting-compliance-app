import { expect, test } from '@playwright/test';
import { isUsable, newMobile, signIn } from './support/checks';

test('signs in with a mobile number and a code', async ({ page }, info) => {
    await page.goto('/');
    await page.getByLabel('Mobile number').fill(newMobile(info));
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Enter the 6-digit code' })).toBeVisible();
    await isUsable(page, info);

    await page.getByLabel('6-digit code').fill('111111');
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByRole('alert')).toHaveText('That code did not match. 4 tries left.');

    await page.getByLabel('6-digit code').fill('482916');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.waitForURL('**/start');
    await isUsable(page, info);
});

test('says what is wrong with a number, and offers email', async ({ page }, info) => {
    await page.goto('/');
    await page.getByLabel('Mobile number').fill('12345');
    await page.getByRole('button', { name: 'Send code' }).click();
    await expect(page.getByText('Check the mobile number. It should have 10 digits.')).toBeVisible();

    await page.getByRole('button', { name: 'Use email instead' }).click();
    await page.getByLabel('Email').fill(`s${newMobile(info)}@example.com`);
    await page.getByRole('button', { name: 'Send code' }).click();
    await expect(page.getByText('Sent to s•••@example.com')).toBeVisible();
});

test('a remembered device stays signed in after the browser is closed', async ({ page, context }, info) => {
    await signIn(page, newMobile(info));
    const cookies = await context.cookies();
    await context.clearCookies();
    await context.addCookies(cookies.filter((cookie) => cookie.name === 'device'));
    await page.goto('/home');
    await expect(page).toHaveURL(/start/);
});
