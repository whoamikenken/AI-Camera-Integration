import { AppShellPage } from './AppShell.page.mjs';

export class LeaveHubPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('leave');
    }

    async openRequests() {
        await this.shell.selectSubTab(/leave requests|requests|approval/i);
    }

    async openOvertime() {
        await this.shell.selectSubTab(/overtime/i);
    }
}
