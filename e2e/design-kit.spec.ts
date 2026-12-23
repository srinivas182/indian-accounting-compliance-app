import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

test.beforeEach(({ page }) => page.goto('/design-kit').then(() => undefined));

test('the side panel works with only a keyboard', async ({ page }) => {
    const opener = page.getByRole('button', { name: 'Open side panel' });
    await opener.focus();
    await page.keyboard.press('Enter');
    const panel = page.getByRole('dialog', { name: 'City Computers' });
    await expect(panel).toBeVisible();

    const { violations } = await new AxeBuilder({ page }).include('dialog[open]').analyze();
    expect(violations.map((v) => v.id)).toEqual([]);

    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
    await expect(opener).toBeFocused();
});

test('the panel can be opened again after Escape', async ({ page }) => {
    const opener = page.getByRole('button', { name: 'Open side panel' });
    for (let turn = 0; turn < 2; turn++) {
        await opener.click();
        await expect(page.getByRole('dialog', { name: 'City Computers' })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog', { name: 'City Computers' })).toBeHidden();
    }
});

test('the menu button opens the menu on a phone and folds it on a computer', async ({ page }, info) => {
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'Open menu' }).click();
        await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeVisible();
        await page.getByRole('button', { name: 'Close menu' }).click();
        await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeHidden();
    } else {
        const menu = page.getByRole('navigation', { name: 'Main menu' });
        const wide = (await menu.boundingBox())?.width ?? 0;
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        expect((await menu.boundingBox())?.width ?? 0).toBeLessThan(wide / 2);
        await expect(menu.getByRole('link', { name: 'Home' })).toBeVisible();
    }
});

test('a finished action can be undone', async ({ page }) => {
    await page.getByRole('button', { name: 'Confirm match' }).click();
    await expect(page.getByText('Match confirmed')).toBeVisible();
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('Match confirmed')).toBeHidden();
});
