import { expect, test } from '@playwright/test';
import { isUsable, people, signIn, startCompany, watchErrors } from './support/checks';

test('a month is checked, packed and its tax dates are seen', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    const home = page.url();
    await page.goto(`${home}/close`);
    await expect(page.getByRole('heading', { name: 'What is left' })).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: /^Close / }).click();
    await expect(page.getByText(/is closed$/).first()).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Open it again' }).click();
    await page.getByLabel('Why?').fill('A bill came late');
    await page.getByRole('button', { name: 'Open it', exact: true }).click();
    await expect(page.getByText(/is open again/)).toBeVisible();
    await page.getByRole('link', { name: 'Get the pack' }).click();
    await page.getByRole('button', { name: 'Make the pack' }).click();
    await expect(page.getByRole('link', { name: 'Download' })).toBeVisible();
    await isUsable(page, info);
    await page.goto(`${home}/settings/taxes`);
    await isUsable(page, info);
    await page.goto(`${home}/close/tax-dates`);
    await isUsable(page, info);
    noErrors();
});

test('the CA asks about an entry and the accountant answers', async ({ browser, page }, info) => {
    const noErrors = watchErrors(page);
    await signIn(page, people.sunil);
    const home = page.url();
    const shop = `Shop ${info.project.name}`;
    await page.goto(`${home}/expenses/new?line=700 to ${shop} for stationery`);
    await page.getByText('Company card or UPI').click();
    await page.getByRole('button', { name: 'Save expense' }).click();
    await expect(page.getByRole('heading', { name: 'Questions' })).toBeVisible();
    const entry = page.url();

    const ca = await (await browser.newContext(page.viewportSize() ? { viewport: page.viewportSize() } : {})).newPage();
    await signIn(ca, people.lakshmi);
    await ca.goto(entry);
    await ca.getByRole('button', { name: 'Ask a question' }).click();
    await ca.getByLabel('Your question').fill('What was bought?');
    await isUsable(ca, info);
    await ca.getByRole('button', { name: 'Send', exact: true }).first().click();
    await expect(ca.getByText('Sent to Priya.')).toBeVisible();

    const priya = await (await browser.newContext(page.viewportSize() ? { viewport: page.viewportSize() } : {})).newPage();
    await signIn(priya, people.priya);
    await priya.goto(`${home}/questions`);
    await isUsable(priya, info);
    const card = priya.locator('article', { hasText: shop });
    await card.getByLabel('Answer').fill('Paper and pens');
    await card.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(priya.getByText('Sent.')).toBeVisible();

    await ca.goto(`${home}/questions`);
    await ca.locator('article', { hasText: shop }).getByRole('button', { name: 'Close it' }).click();
    await expect(ca.getByText('Closed.')).toBeVisible();
    noErrors();
});
