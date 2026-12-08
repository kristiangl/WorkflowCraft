# WorkflowCraft knowledge base

WorkflowCraft is a self-hosted operations workspace for service businesses: jobs, time, expenses, invoicing, leave and payroll summaries, and reporting. This knowledge base covers how to install it, run it, and use each part of it.

The pages describe the current behaviour of the code in this repository. If a page and the app disagree, the app is right and the page needs fixing (see [CONTRIBUTING.md](../CONTRIBUTING.md)).

## Where to start

| You are | Start with |
| --- | --- |
| Setting up a new installation | [Installation](getting-started/installation.md), then [First launch](getting-started/first-launch.md) |
| Moving from WorkflowMax | [WorkflowMax import](admin/workflowmax-import.md) |
| A staff member logging time | [Timesheets](guides/timesheets.md), [Adding time from your calendar](guides/calendar-time.md), [Expenses](guides/expenses.md), [Leave and payroll](guides/leave-and-payroll.md) |
| A manager running jobs and billing | [Jobs and tasks](guides/jobs-and-tasks.md), [Invoicing](guides/invoicing.md) |
| An administrator | [Team and organisations](admin/team-and-organisations.md), [Settings](admin/settings.md), [Updates and backups](admin/updates-and-backups.md) |
| A developer | [Architecture](development/architecture.md), [Testing](development/testing.md), [Releasing](development/releasing.md) |
| Stuck on something | [Troubleshooting](admin/troubleshooting.md), [FAQ](reference/faq.md) |

## Contents

### Getting started

- [Overview and concepts](getting-started/overview.md)
- [Installation](getting-started/installation.md)
- [First launch](getting-started/first-launch.md)

### User guides

- [Jobs and tasks](guides/jobs-and-tasks.md)
- [Clients](guides/clients.md)
- [Timesheets](guides/timesheets.md)
- [Adding time from your calendar](guides/calendar-time.md)
- [Expenses](guides/expenses.md)
- [Invoicing](guides/invoicing.md)
- [Leave and payroll](guides/leave-and-payroll.md)
- [Reports](guides/reports.md)
- [Document templates and invoice layouts](guides/document-templates.md)
- [Office wallboard](guides/wallboard.md)
- [Your account and sign-in security](guides/account-and-security.md)

### Administration

- [Team and organisations](admin/team-and-organisations.md)
- [Settings reference](admin/settings.md)
- [WorkflowMax import](admin/workflowmax-import.md)
- [Updates and backups](admin/updates-and-backups.md)
- [Troubleshooting](admin/troubleshooting.md)

### Reference

- [Roles and permissions](reference/roles-and-permissions.md)
- [Statuses and workflows](reference/statuses-and-workflows.md)
- [Template merge fields](reference/template-fields.md)
- [Configuration and environment variables](reference/configuration.md)
- [Command-line tools](reference/command-line.md)
- [Glossary](reference/glossary.md)
- [FAQ](reference/faq.md)

### Development

- [Architecture](development/architecture.md)
- [Testing](development/testing.md)
- [Releasing](development/releasing.md)

## Conventions used in these pages

- Menu paths use an arrow, for example **Settings → General → Office wallboard**.
- Money is in Australian dollars. GST is 10% and is set per invoice line.
- Dates are shown in the organisation's timezone (default `Australia/Perth`). That timezone also decides what "today" means.
- "Administrator", "manager" and "staff" are the three roles. See [Roles and permissions](reference/roles-and-permissions.md).
