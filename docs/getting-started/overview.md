# Overview and concepts

WorkflowCraft follows the path of billable work from job setup to payment:

1. A manager creates a **job** for a **client** and adds **tasks** from the task catalogue.
2. Staff log hours against those tasks on a weekly **timesheet** and submit it. Anyone can add job **expenses** with a receipt.
3. A reviewer approves or returns the time and expenses.
4. A manager bills approved time and expenses on an **invoice**, then records **payments**.
5. An administrator locks a **payroll period**, which posts leave accruals and produces a gross-pay summary.
6. **Reports** and the **wallboard** show where everything stands.

## Core concepts

| Concept | What it is |
| --- | --- |
| Installation | One WorkflowCraft site and database. It can hold several organisations. |
| Organisation | A workspace with its own clients, jobs, invoices, settings and numbering. The first one created is the installation's main organisation. |
| Membership | A person's place in an organisation. The role (administrator, manager or staff) and base pay rate belong to the membership, so one account can hold different roles in different organisations. |
| Client | A business you work for, with contacts and addresses. |
| Job | A piece of work for a client. It is either time and materials or fixed fee, and it can have an hours budget. |
| Task (catalogue) | A reusable kind of work, such as "Design", with a default charge-out rate and a billable flag. |
| Job task (assignment) | A catalogue task attached to a job, with an optional label, hours estimate and rate override. Time is logged against job tasks. |
| Timesheet week | One person's Monday to Sunday week of entries. It moves through draft, submitted, approved or returned. |
| Expense (cost) | A disbursement on a job, with cost, optional charge-out amount, supplier and receipt. |
| Invoice | A bill for a job, numbered from the organisation's own sequence. |
| Payroll period | A date range an administrator locks to post leave accruals and snapshot gross pay. |
| Report | A saved definition of fields, conditions, sorting and grouping over one data type. |

## What is not included

- Tax withholding, superannuation and Single Touch Payroll. Payroll output is gross amounts and leave balances only.
- Leads, quotes and purchase orders.
- Email delivery of invoices or reports. Download a PDF, Word file or CSV and send it yourself.
- A public API.

The [roadmap in the README](../../README.md#roadmap) and the feature map at the end of it list what is planned.

## Technology

PHP 8.2+, Laravel 12, Livewire 3 with Alpine, Blade views and one static stylesheet. There is no Node build step. SQLite is the default database, and MySQL or MariaDB are supported for Git-based installs. See [Architecture](../development/architecture.md).
