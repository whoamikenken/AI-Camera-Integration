import { expect } from '@playwright/test';

export class LoginPage {
    constructor(page) {
        this.page = page;
        this.emailInput = page.locator('[data-testid="login-email"], #login-email, input[type="email"]').first();
        this.passwordInput = page.locator('[data-testid="login-password"], #login-password, input[type="password"]').first();
        this.submitButton = page.locator('[data-testid="login-submit"], button[type="submit"]').first();
        this.errorBanner = page.locator('[data-testid="login-error"], [role="alert"]').first();
    }

    async goto() {
        await this.page.goto('/', { waitUntil: 'domcontentloaded' });
        await expect(this.emailInput).toBeVisible({ timeout: 15_000 });
    }

    async login(email, password) {
        await this.emailInput.fill(email);
        await this.passwordInput.fill(password);
        const responsePromise = this.page.waitForResponse(
            (res) => res.request().method() === 'POST' && /\/api\/(?:v1\/)?auth\/login(?:\?|$)/.test(res.url()),
            { timeout: 20_000 }
        );
        await this.submitButton.click();
        return responsePromise;
    }
}
