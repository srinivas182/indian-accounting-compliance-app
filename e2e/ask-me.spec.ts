import { expect, test } from '@playwright/test';
import { isUsable, people, signIn, startCompany, watchErrors } from './support/checks';

test('types a payment, sends its bill, undoes it, and asks a question', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await startCompany(page, info);
    await page.getByRole('button', { name: 'Ask me' }).click();
    await expect(page.getByText('Hello Sunil')).toBeVisible();
    await isUsable(page, info);
    const field = page.getByLabel('Your question or payment');
    await field.fill('350 to Raju for auto');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await page.getByRole('button', { name: 'My own money' }).click();
    await expect(page.getByText(/Saved: ₹350 to Raju/)).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'There is no bill' }).click();
    await expect(page.getByText(/Voucher V\/.* is made in the name of Raju/)).toBeVisible();
    await field.fill('how much did we spend this month?');
    await field.press('Enter');
    await expect(page.getByText(/The company spent ₹350 this month/)).toBeVisible();
    await page.getByLabel('Upload bills').setInputFiles('tests/Fixtures/bills/city-computers.pdf');
    await expect(page.getByText(/I read: ₹2,400/)).toBeVisible({ timeout: 20_000 });
    await isUsable(page, info);
    await field.fill('wrong');
    await field.press('Enter');
    await expect(page.getByText(/Undone/)).toBeVisible();
    await page.getByRole('link', { name: 'See each expense' }).click();
    await expect(page.getByRole('heading', { name: 'Money out' })).toBeVisible();
    await page.getByRole('button', { name: 'Ask me' }).click();
    await expect(page.getByText(/Undone/)).toBeVisible();
    noErrors();
});

test('gives advice before a payment, takes several bills, and hears words', async ({ page }, info) => {
    const noErrors = watchErrors(page);
    await page.addInitScript(() => {
        class Fake {
            onresult?: (event: unknown) => void;
            onend?: () => void;
            start() {
                setTimeout(() => this.onresult?.({ results: [[{ transcript: 'i need to pay 12000 to Kishore for stationery he cannot give bill' }]] }), 100);
            }
            stop() {
                this.onend?.();
            }
            abort() {}
        }
        Object.assign(window, { SpeechRecognition: Fake, webkitSpeechRecognition: Fake });
    });
    await startCompany(page, info);
    await page.getByRole('button', { name: 'Ask me' }).click();
    await expect(page.getByText('Hello Sunil')).toBeVisible();
    await page.getByRole('button', { name: 'Speak' }).click();
    await expect(page.getByLabel('Your question or payment')).toHaveValue(/12000 to Kishore/);
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByText(/Do not split it into two bills/)).toBeVisible();
    await isUsable(page, info);
    await page.getByRole('button', { name: 'Paid by UPI' }).click();
    await page.getByRole('button', { name: 'My own money' }).click();
    await expect(page.getByText(/is made for the full amount/)).toBeVisible();
    const bill = 'tests/Fixtures/bills/city-computers.pdf';
    await page.getByLabel('Upload bills').setInputFiles([bill, bill]);
    await expect(page.getByText('I have 2 bills')).toBeVisible({ timeout: 30_000 });
    await page.getByRole('link', { name: 'Check the bills' }).click();
    await page.waitForURL(/\/bills$/);
    noErrors();
});

test('brings an approval to the owner, who decides in the chat', async ({ browser }, info) => {
    const viewport = info.project.use.viewport ?? undefined;
    const name = `Kiran ${info.project.name}`;
    const staff = await (await browser.newContext({ viewport, reducedMotion: 'reduce' })).newPage();
    await signIn(staff, people.arjun);
    await staff.getByRole('button', { name: 'Ask me' }).click();
    const field = staff.getByLabel('Your question or payment');
    await field.fill(`paid 14000 to ${name} for hotel stay by UPI`);
    await field.press('Enter');
    await staff.getByRole('button', { name: 'My own money' }).click();
    await expect(staff.getByText(/Sent for approval/)).toBeVisible();

    const owner = await (await browser.newContext({ viewport, reducedMotion: 'reduce' })).newPage();
    await signIn(owner, people.sunil);
    await owner.getByRole('button', { name: /Ask me.*for you/ }).click();
    const card = owner.getByRole('listitem').filter({ hasText: name });
    await isUsable(owner, info);
    await card.getByRole('button', { name: 'Approve' }).click();
    await expect(owner.getByText(new RegExp(`Approved: ₹14,000 to ${name}`))).toBeVisible();
    await expect(card).toHaveCount(0);
});
