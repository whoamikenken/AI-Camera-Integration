import { AppShellPage } from './AppShell.page.mjs';

export class ScheduleHubPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async goto() {
        await this.shell.gotoTab('schedules');
    }

    async openShifts() {
        await this.shell.selectSubTab(/shifts/i);
    }

    async openAssignments() {
        await this.shell.selectSubTab(/assignments/i);
    }

    async openHolidays() {
        await this.shell.selectSubTab(/holidays/i);
    }
}
