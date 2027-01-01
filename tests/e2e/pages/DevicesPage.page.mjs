import { expect } from '@playwright/test';
import { AppShellPage } from './AppShell.page.mjs';
import { waitForSkeletonsHidden } from '../fixtures/a11y-theme.fixture.mjs';

export class DevicesPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('devices');
    }

    async openAddModal() {
        const addBtn = this.page
            .locator('[data-testid="btn-add-device"]')
            .or(this.page.getByRole('button', { name: /add device|register camera|new device/i }))
            .first();
        await expect(addBtn).toBeVisible({ timeout: 10_000 });
        await addBtn.click();
        await waitForSkeletonsHidden(this.page);
    }
}
