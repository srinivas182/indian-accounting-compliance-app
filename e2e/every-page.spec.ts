import { test } from '@playwright/test';
import { isUsable, watchErrors } from './support/checks';

/** Pages anyone can open. Pages inside a company are checked in their own files. */
for (const path of ['/', '/design-kit']) {
    test(`${path} is usable by everyone`, async ({ page }, info) => {
        const noErrors = watchErrors(page);
        await page.goto(path);
        await isUsable(page, info);
        noErrors();
    });
}
