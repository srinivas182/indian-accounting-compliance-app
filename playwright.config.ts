import { defineConfig } from '@playwright/test';

const port = 8124;

/** Opens the real pages in a browser, on a small phone and on a computer. */
export default defineConfig({
    testDir: 'e2e',
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined },
        screenshot: 'only-on-failure',
        contextOptions: { reducedMotion: 'reduce' },
    },
    projects: [
        { name: 'phone', use: { viewport: { width: 360, height: 740 }, hasTouch: true } },
        { name: 'computer', use: { viewport: { width: 1366, height: 820 } } },
    ],
    webServer: {
        command: `php artisan cache:clear && php artisan migrate:fresh --database=owner --force --seed && exec php artisan serve --port=${port}`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
        env: {
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'array',
            DB_DATABASE: 'accounts_browser',
            SIGN_IN_TEST_CODE: '482916',
            HQ_PEOPLE: '+919800000030',
            SIGN_IN_CODES_PER_NETWORK: '10000',
            SIGN_IN_CODES_PER_CONTACT: '100',
        },
    },
});
