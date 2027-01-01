import { expect } from '@playwright/test';
import { waitForSkeletonsHidden } from '../fixtures/a11y-theme.fixture.mjs';

export const ALL_NAV_TABS = [
    'live',
    'strangers',
    'alerts',
    'devices',
    'selfservice',
    'attendance',
    'leave',
    'employees',
    'schedules',
    'visitors',
    'personnel',
    'logs',
    'reports',
    'payroll',
    'sync',
    'settings',
];

export class AppShellPage {
    constructor(page) {
        this.page = page;
        this.sidebar = page.locator('#sidebar-nav');
        this.mobileMenuToggle = page.locator('[data-testid="mobile-menu-toggle"], button[aria-controls="sidebar-nav"]').first();
        this.themeSwitcher = page.getByTestId('theme-switcher');
    }

    async gotoTab(tabId) {
        await this.page.goto(`/#${tabId}`, { waitUntil: 'domcontentloaded' });
        await expect(this.sidebar).toBeVisible({ timeout: 15_000 });
        await waitForSkeletonsHidden(this.page);
    }

    async clickNavTab(tabId) {
        const byTestId = this.page.getByTestId(`nav-tab-${tabId}`);
        if ((await byTestId.count()) > 0 && (await byTestId.first().isVisible())) {
            await byTestId.first().click();
        } else {
            await this.page.goto(`/#${tabId}`, { waitUntil: 'domcontentloaded' });
        }
        await waitForSkeletonsHidden(this.page);
    }

    async selectSubTab(nameOrRegex) {
        const tab = this.page.getByRole('tab', { name: nameOrRegex }).first();
        await expect(tab).toBeVisible({ timeout: 10_000 });
        await tab.click();
        await waitForSkeletonsHidden(this.page);
    }
}
