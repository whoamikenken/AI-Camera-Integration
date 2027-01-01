import { AppShellPage } from './AppShell.page.mjs';

export class ReportsPayrollPage {
    constructor(page) {
        this.page = page;
        this.shell = new AppShellPage(page);
    }

    async gotoReports() {
        await this.shell.gotoTab('reports');
    }

    async gotoPayroll() {
        await this.shell.gotoTab('payroll');
    }

    async openPayrollTab(nameOrRegex) {
        await this.shell.selectSubTab(nameOrRegex);
    }
}
