import { expect, test } from '@playwright/test';
import { isUsable, newMobile, signIn, watchErrors } from './support/checks';

/** Adds the right last character, so each test can use its own number. */
export function gstin(first14: string) {
    const letters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const sum = [...first14].reduce((total, letter, place) => {
        const product = letters.indexOf(letter) * (place % 2 ? 2 : 1);
        return total + Math.floor(product / 36) + (product % 36);
    }, 0);
    return first14 + letters[(36 - (sum % 36)) % 36];
}

test('an owner goes from nothing to a ready company', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await signIn(page, newMobile(info));
    await isUsable(page, info);

    const number = gstin(`29ABCDE${String(Date.now()).slice(-4)}${info.project.name === 'phone' ? 'P' : 'C'}1Z`);
    await page.getByLabel('GST number').fill(number);
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByText('Karnataka')).toBeVisible();
    await isUsable(page, info);

    await page.getByLabel('Company name').fill('Sample IT Services');
    await page.getByLabel('Your name').fill('Sunil');
    await page.getByRole('button', { name: 'Yes, this is my company' }).click();
    await expect(page.getByRole('heading', { name: 'What do you sell?' })).toBeVisible();
    await isUsable(page, info);

    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByRole('heading', { name: 'Who works with you?' })).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Skip for now' }).click();
    await expect(page.getByRole('heading', { name: 'Welcome, Sunil' })).toBeVisible();
    await isUsable(page, info);
    noErrors();
});

test('works without a GST number', async ({ page }, info) => {
    await signIn(page, newMobile(info));
    await page.getByRole('button', { name: 'I have no GST number' }).click();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Yes, this is my company' }).click();
    await expect(page.getByText('Choose the state.')).toBeVisible();
    await expect(page.getByText('Enter the company name.')).toBeVisible();
});
