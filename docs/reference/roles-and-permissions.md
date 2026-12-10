# Roles and permissions

Every member of an organisation has one role: **administrator**, **manager** or **staff**. The role belongs to the membership, so someone can be a manager in one organisation and staff in another. A suspended membership has no access.

Permissions are checked on the server for every request, not only hidden in the menus. This table reflects those checks.

## Matrix

| Area | Action | Staff | Manager | Admin |
| --- | --- | :---: | :---: | :---: |
| Overview and jobs | View the overview, job list and a job's Information tab | ✓ | ✓ | ✓ |
| | Post a job status update | ✓ | ✓ | ✓ |
| | Create and edit jobs | | ✓ | ✓ |
| | View a job's Time and Financials tabs | | ✓ | ✓ |
| Tasks | Maintain the task catalogue, attach tasks to jobs, set rates | | ✓ | ✓ |
| | See charge-out rates | | ✓ | ✓ |
| Clients | View, create and edit clients, contacts and addresses | | ✓ | ✓ |
| Timesheets | Log, edit and submit own time | ✓ | ✓ | ✓ |
| | See own imported time on their timesheet | ✓ | ✓ | ✓ |
| | Review queue: approve, return, reopen, set multipliers | | ✓ | ✓ |
| | Approve own week | only if no other reviewer, or self-review is on | only if no other reviewer, or self-review is on | only if no other reviewer, or self-review is on |
| Expenses | Submit an expense on any job | ✓ | ✓ | ✓ |
| | See expenses on a job | own only | all | all |
| | Download a receipt | own only | all | all |
| | Approve or return expenses | | ✓ | ✓ |
| Invoicing | View, create, approve, pay, void and export invoices | | ✓ | ✓ |
| Leave | Request and cancel own leave | ✓ | ✓ | ✓ |
| | View own leave and balances | ✓ | ✓ | ✓ |
| | View everyone's leave requests | | | ✓ |
| | Approve or decline leave | | | ✓ |
| Payroll | Periods, entitlements, balance adjustments, exports | | | ✓ |
| Reports | Run and export a report shared with you | if shared | if shared | ✓ |
| | Create, edit, delete and share reports | | | ✓ |
| Settings | General settings, templates, layout builder | | | ✓ |
| | Team: add people, roles, pay rates, suspend, invite | | | ✓ |
| | WorkflowMax import and reset | | | ✓ |
| | Create a new organisation | | | ✓ |
| Installation | Updates, "Keep me signed in" length, LibreOffice path | | | main organisation only |
| Account | Own profile, security, organisation switching | ✓ | ✓ | ✓ |

## Self-review rules

Reviewing your own submission is blocked while someone else could do it:

| Item | Blocked when |
| --- | --- |
| Timesheet week | Another administrator or manager exists in the organisation |
| Expense | Another administrator or manager exists |
| Leave request | Another administrator exists (only administrators review leave) |

In a one-person team the owner can approve their own work so nothing gets stuck. A small team that doesn't want to review each other's work can turn the rule off under **Settings → General → Reviews**: then managers and administrators approve their own timesheets and expenses, and administrators their own leave.

## Administrators cannot lock themselves out

An administrator cannot change their own role, suspend themselves or cancel their own membership. Another administrator has to do it.

## Data separation between organisations

Every client, job, invoice, timesheet, report, template and setting is scoped to the organisation. A user in two organisations sees only the current one's data, and the scope is applied automatically to every query. See [Architecture](../development/architecture.md#multiple-organisations).

## Sensitive data

- **Pay rates** are visible to administrators on the team page and Payroll. They are copied onto the person's own entries.
- **Charge-out rates** are visible to managers and administrators.
- **Receipts** are stored in private storage and served only to the submitter and managers.
- **TFNs** are never imported.
- **Reports** show whatever fields the administrator chose, so share them deliberately.
