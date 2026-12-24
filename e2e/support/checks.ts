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
                .filter((e) => !e.closest('.sr-only') && !(e.tagName === 'INPUT' && e.closest('label')))
                .filter((e) => e.getClientRects().length > 0)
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

/** Signs in a new owner and makes a ready company. Ends on its home page. */
export async function startCompany(page: Page, info: TestInfo, name = 'Sample IT Services') {
    await signIn(page, newMobile(info));
    await page.getByRole('button', { name: 'I have no GST number' }).click();
    await page.getByLabel('Company name').fill(name);
    await page.getByLabel('State').selectOption({ label: 'Karnataka' });
    await page.getByLabel('Your name').fill('Sunil');
    await page.getByRole('button', { name: 'Yes, this is my company' }).click();
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Skip for now' }).click();
    await page.waitForURL(/\/c\/[0-9a-f-]+$/);
}

/** People in the ready-made sample company. See DatabaseSeeder. */
export const people = { sunil: '9800000010', priya: '9800000011', arjun: '9800000012', lakshmi: '9800000013' };
