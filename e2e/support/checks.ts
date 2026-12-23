import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, type TestInfo } from '@playwright/test';

/** The automatic part of the ten checks. Call it on every new screen. */
export async function isUsable(page: Page, info: TestInfo) {
    await page.getByRole('heading', { level: 1 }).waitFor();

    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
    expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`)).toEqual([]);

    const tooWide = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
    expect(tooWide, 'the page must not scroll sideways').toBe(false);

    if (info.project.name === 'phone') {
        const small = await page.evaluate(() =>
            [...document.querySelectorAll<HTMLElement>('button, a[href], label:has(input), input:not(.sr-only), select, textarea')]
                .filter((e) => e.offsetParent && !e.closest('.sr-only, label') && !e.classList.contains('sr-only'))
                .concat([...document.querySelectorAll<HTMLElement>('label:has(input)')])
                .filter((e) => e.getBoundingClientRect().height < 44)
                .map((e) => e.textContent?.trim() || e.getAttribute('aria-label')),
        );
        expect(small, 'everything to tap is at least 44 px high').toEqual([]);
    }
}

/** Collects errors the page writes. Ends the test if there are any. */
export function watchErrors(page: Page) {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (line) => line.type() === 'error' && errors.push(line.text()));
    return () => expect(errors).toEqual([]);
}

let next = 0;
/** A made-up number that no other test uses, so tests do not disturb each other. */
export function newMobile(info: TestInfo) {
    return `9${info.project.name === 'phone' ? 1 : 2}${String(info.workerIndex).padStart(2, '0')}${String(Date.now()).slice(-4)}${String(next++).padStart(2, '0')}`;
}

/** The code is fixed only in the browser tests. */
export async function signIn(page: Page, mobile: string) {
    await page.goto('/');
    await page.getByLabel('Mobile number').fill(mobile);
    await page.getByRole('button', { name: 'Send code' }).click();
    await page.getByLabel('6-digit code').fill('482916');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/sign-in'));
}
