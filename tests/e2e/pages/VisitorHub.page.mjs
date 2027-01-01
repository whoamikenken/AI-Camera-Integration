import { expect } from '@playwright/test';
import { AppShellPage } from './AppShell.page.mjs';
import { waitForSkeletonsHidden } from '../fixtures/a11y-theme.fixture.mjs';

export class VisitorHubPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('visitors');
    }

    async openWatchlist() {
        await this.shell.selectSubTab(/watchlist/i);
    }

    async openCheckInWizard() {
        const btn = this.page
            .locator('[data-testid="btn-checkin-visitor"]')
            .or(this.page.getByRole('button', { name: /check.?in visitor|new visitor/i }))
            .first();
        await expect(btn).toBeVisible({ timeout: 10_000 });
        await btn.click();
        await waitForSkeletonsHidden(this.page);
    }
}
