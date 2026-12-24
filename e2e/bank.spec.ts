import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

test('adds a statement, checks it, and answers one by one', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/bank`);
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Add an account' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Current account');
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await page.getByLabel('Add statement of Current account').setInputFiles('tests/Fixtures/statements/hdfc-style.csv');
    await expect(page.getByText('It adds up exactly')).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Yes, add 11 lines' }).click();
    await expect(page.getByText(/11 lines added/)).toBeVisible();
    await isUsable(page, info);

    await page.getByRole('link', { name: 'Go one by one' }).click();
    await expect(page.getByText('What was it for?').first()).toBeVisible();
    await isUsable(page, info);
    await page.getByText('There is no bill').click();
    await page.getByText('Auto, taxi or parking').click();
    await page.getByRole('button', { name: 'Save and go on' }).click();
    await expect(page.getByText('Matched. The voucher is made.')).toBeVisible();
    await isUsable(page, info);
    noErrors();
});

test('asks for the columns when the layout is new', async ({ page }, info) => {
    await startCompany(page, info);
    await page.goto(`${page.url()}/bank`);
    await page.getByRole('button', { name: 'Add an account' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Other bank');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await page.getByLabel('Add statement of Other bank').setInputFiles({ name: 'x.csv', mimeType: 'text/csv', buffer: Buffer.from('Tag,Was,Raus,Rein\n01/12/2026,Alpha,100.00,\n02/12/2026,Beta,,70.00\n') });
    await expect(page.getByRole('heading', { name: 'We need your help with this file' })).toBeVisible();
    await isUsable(page, info);
    for (const [label, place] of [
        ['Date', 0],
        ['Details', 1],
        ['Money out', 2],
        ['Money in', 3],
    ] as const) {
        await page.getByLabel(label, { exact: true }).selectOption(String(place));
    }
    await page.getByRole('button', { name: 'Read it again' }).click();
    await expect(page.getByRole('button', { name: 'Yes, add 2 lines' })).toBeVisible();
});
