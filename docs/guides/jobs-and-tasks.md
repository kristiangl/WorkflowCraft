# Jobs and tasks

## The job list and overview

- **Overview** shows live jobs: those marked "show on dashboard" whose state is Active or On hold. Four counters sit above the list: Active jobs, Waiting on client, Ready to invoice and Over budget.
- **Jobs** lists every job in every state. Both pages search by job name, number, location or client, and the overview filters by current status.
- Click a job's status to see its history and, if you are signed in, post an update.

## Creating and editing a job

Managers and administrators use **Jobs → New job** (or **Edit job** on a job page).

| Field | Notes |
| --- | --- |
| Job number | Required unless automatic numbering is on (see [Settings](../admin/settings.md#numbering)). Unique within the organisation. |
| Name, location, description | Free text. |
| Client | Type a name. A matching client (case-insensitive) is reused, otherwise a new client is created. |
| Contact | Optional. Must belong to the job's client, or it is cleared. |
| Manager | Any active member of the organisation. |
| Client order number, category | Free text. They print on invoices and appear in reports. |
| Start and due dates | The due date cannot be before the start date. |
| Billing type | **Time and materials** or **Fixed fee**. This decides which invoice workflow is offered. |
| State | Active, On hold, Completed or Cancelled. |
| Hours budget | Budget hours, plus budget amount. |
| Starting hours | Hours already used before timesheets, so existing budgets carry over. |
| Count timesheets from | Date from which approved timesheet hours add to starting hours. |
| Show on dashboard | Whether the job appears on the overview and wallboard. |

### How the hours budget is counted

```
hours used = starting hours + approved timesheet hours on or after "count timesheets from"
```

- If "count timesheets from" is empty, only the starting hours count. Timesheet hours are ignored.
- To count a job entirely from timesheets, set starting hours to zero and pick a date.
- Enter only hours from before that date in starting hours, otherwise they are counted twice.
- A job is **over budget** when hours used exceed the hours budget.

## Status updates

Any active member can post a dated note on a job, optionally with one of four status labels:

- In progress
- Waiting on client
- Site visit
- Ready to invoice

The latest update is the job's current status on the overview and wallboard. Updates are kept as a history.

## Tasks

### The task catalogue

Managers and administrators maintain reusable kinds of work in **Settings → Task catalogue**.

- Each task has a unique name, a default charge-out rate, a billable flag and an active flag.
- Archive a task (make it inactive) to remove it from the assignment picker. Existing assignments stay visible.

### Adding tasks to a job

On the job page open **Job tasks** and add an assignment. Each one can have:

- A **label**, which separates repeated uses of the same task on one job (for example "Stage 1" and "Stage 2").
- An **hours estimate**.
- An **override charge-out rate**.
- A **billable** override and a **complete** flag.

Staff see assignments and estimates. Charge-out rates are visible to managers and administrators only.

### How the charge-out rate is chosen

1. A job task uses its override rate if one is set, including a deliberate zero.
2. Otherwise it uses the catalogue task's default rate.
3. A non-billable task has an effective rate of zero.

Rates shown on a job are current configuration. Timesheet entries store the rates that applied when they were created, so later changes do not rewrite history.

### Completing a task

Mark an assignment complete once the work is done. Staff cannot start new time on a completed assignment or on a job that is not Active or On hold.

## Job pages

| Tab | Who sees it | What it shows |
| --- | --- | --- |
| Information | Everyone | Details, status history, job tasks, custom fields and imported details |
| Time | Managers, administrators | Timesheet and imported time with date, task, staff, source, billable and note filters, sortable and hideable columns, totals and CSV export (up to 50,000 rows) |
| Financials | Managers, administrators | Estimated, actual, charged-out, invoiced and ready-to-bill amounts per task and for costs, with budget use, payments and outstanding balances |
| Expenses | Everyone (staff see their own) | The job's costs. See [Expenses](expenses.md) |

**Create invoice** appears in the job header for managers and administrators. See [Invoicing](invoicing.md).
