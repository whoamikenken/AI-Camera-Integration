import { AppShellPage } from './AppShell.page.mjs';

export class SettingsHubPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('settings');
    }

    async openTab(nameOrRegex) {
        await this.shell.selectSubTab(nameOrRegex);
    }
}
