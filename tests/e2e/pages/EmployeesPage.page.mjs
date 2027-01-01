import { expect } from '@playwright/test';
import { AppShellPage } from './AppShell.page.mjs';
import { waitForSkeletonsHidden } from '../fixtures/a11y-theme.fixture.mjs';

export class EmployeesPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('employees');
    }

    async openAddModal() {
        const addBtn = this.page
            .locator('[data-testid="btn-add-employee"]')
            .or(this.page.getByRole('button', { name: /add employee|new employee/i }))
            .first();
        await expect(addBtn).toBeVisible({ timeout: 10_000 });
        await addBtn.click();
        await waitForSkeletonsHidden(this.page);
    }
}
