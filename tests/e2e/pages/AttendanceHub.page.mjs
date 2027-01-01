import { AppShellPage } from './AppShell.page.mjs';

export class AttendanceHubPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('attendance');
    }

    async openRoster() {
        await this.shell.selectSubTab(/daily roster|roster/i);
    }
}
