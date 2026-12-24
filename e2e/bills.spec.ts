import { expect, test } from '@playwright/test';
import { isUsable, startCompany, watchErrors } from './support/checks';

const bill = (name: string) => `tests/Fixtures/bills/${name}`;

test('sends a bill, checks what was read and saves it', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.getByLabel('Add a bill').setInputFiles(bill('city-computers.pdf'));
    await expect(page.getByRole('heading', { name: 'Check the bill' })).toBeVisible();
    await expect(page.getByLabel('Amount', { exact: true })).toHaveValue('2400');
    await expect(page.getByLabel('Paid to')).toHaveValue('City Computers');
    await isUsable(page, info);

    await page.getByLabel('What was it for?').selectOption({ label: 'Computer repair' });
    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByText('Complete')).toBeVisible();
    await isUsable(page, info);

    await page.goto(home);
    await page.getByLabel('Add a bill').setInputFiles([bill('city-computers.pdf'), bill('pantry-photo.jpg')]);
    await expect(page.getByRole('heading', { name: 'Bills to check' })).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('link', { name: /City Computers/ }).click();
    await page.getByLabel('What was it for?').selectOption({ label: 'Computer repair' });
    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByText('You may have this one already')).toBeVisible();
    await isUsable(page, info);
    noErrors();
});
