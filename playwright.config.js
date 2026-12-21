import { defineConfig } from '@playwright/test';
export default defineConfig({
    testDir: './tests/Browser',
    use: { channel: 'chrome', baseURL: 'http://127.0.0.1:8123' },
    webServer: { stderr:'ignore',
        command: 'php -d extension=pdo_pgsql tests/Browser/seed.php && php -d extension=pdo_pgsql -S 127.0.0.1:8123 -t public',
        url: 'http://127.0.0.1:8123',
        env: { APP_ENV: 'testing', APP_URL:'http://127.0.0.1:8123', MAIL_MAILER:'array', SESSION_DRIVER:'database', ISKO_BROWSER_TEST:'1' }
    }
});
