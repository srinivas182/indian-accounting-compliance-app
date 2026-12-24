import { expect, test } from '@playwright/test';
import { isUsable, people, signIn, watchErrors } from './support/checks';

test('staff ask, the owner approves, and a voucher is made', async ({ browser }, info) => {
    const shop = `Test Shop ${info.project.name}`;
    const context = { viewport: info.project.use.viewport, reducedMotion: 'reduce' as const, hasTouch: info.project.use.hasTouch };

    const arjun = await (await browser.newContext(context)).newPage();
    const noErrors = watchErrors(arjun);
    await signIn(arjun, people.arjun);
    await arjun.waitForURL(/\/c\//);
    await isUsable(arjun, info);
    await arjun.getByRole('link', { name: 'No bill? Type it' }).click();
    await arjun.getByLabel('Say it in one line').fill(`2400 to ${shop} for printer repair`);
    await arjun.keyboard.press('Enter');
    await expect(arjun.getByLabel('Paid to')).toHaveValue(shop);
    await arjun.getByText('My own money').click();
    await arjun.getByText('There is no bill').click();
    await arjun.getByText('The bill is lost').click();
    await arjun.getByRole('button', { name: 'Save expense' }).click();
    await expect(arjun.getByText('Saved. The owner is asked to approve it.')).toBeVisible();
    await isUsable(arjun, info);

    const sunil = await (await browser.newContext(context)).newPage();
    await signIn(sunil, people.sunil);
    await sunil.waitForURL(/\/c\//);
    await sunil.goto(`${sunil.url()}/approvals`);
    const card = sunil.locator('section', { hasText: shop });
    await expect(card).toBeVisible();
    await isUsable(sunil, info);
    await card.getByRole('button', { name: 'Approve ₹2,400' }).click();
    await expect(sunil.getByText('Approved ₹2,400. Arjun is told.')).toBeVisible();

    await arjun.reload();
    await expect(arjun.getByRole('heading', { name: 'Voucher' })).toBeVisible();
    await isUsable(arjun, info);
    noErrors();
});
