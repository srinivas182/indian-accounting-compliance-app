import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

/** Add every new page here. It must pass on a phone and on a computer. */
const pages = ['/', '/design-kit'];

for (const path of pages) {
    test(`${path} is usable by everyone`, async ({ page }, info) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('console', (line) => line.type() === 'error' && errors.push(line.text()));

        await page.goto(path);
        await page.getByRole('heading', { level: 1 }).waitFor();

        const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`)).toEqual([]);

        const tooWide = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
        expect(tooWide, 'the page must not scroll sideways').toBe(false);

        if (info.project.name === 'phone') {
            const small = await page.evaluate(() =>
                [...document.querySelectorAll<HTMLElement>('button, a[href], label:has(input), input:not(.sr-only)')]
                    .filter((e) => e.offsetParent && !e.closest('.sr-only') && !e.classList.contains('sr-only'))
                    .filter((e) => e.getBoundingClientRect().height < 44)
                    .map((e) => e.textContent?.trim() || e.getAttribute('aria-label')),
            );
            expect(small, 'everything to tap is at least 44 px high').toEqual([]);
        }

        expect(errors).toEqual([]);
    });
}
