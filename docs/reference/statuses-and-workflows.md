# Statuses and workflows

A single page for every status in the app and how it changes.

## Job

**State** (set on the job): Active, On hold, Completed, Cancelled.

| State | Appears on overview and wallboard | Accepts new time |
| --- | :---: | :---: |
| Active | ✓ (if "show on dashboard") | ✓ |
| On hold | ✓ (if "show on dashboard") | ✓ |
| Completed | | |
| Cancelled | | |

**Status label** (set on a status update): In progress, Waiting on client, Site visit, Ready to invoice. The latest update is the job's current status.

**Billing type**: Time and materials (billed from approved time and expenses) or Fixed fee (billed by milestone).

## Timesheet week

```
draft ──submit──▶ submitted ──approve──▶ approved
                      │                      │
                      └──return──▶ returned ◀┘ reopen
                                      │
                                      └──edit, then submit──▶ submitted
```

| Status | Editable by owner | Notes |
| --- | :---: | --- |
| Draft | ✓ | Created when the first entry is saved |
| Submitted | | Reviewers can set multipliers and ordinary-hours flags |
| Approved | | Counts for payroll, invoicing and budgets |
| Returned | ✓ | Review note shown |

Reopening is blocked when an invoice bills any entry in the week or a locked payroll period covers any of its dates.

## Expense

| Status | Next |
| --- | --- |
| Submitted | Approved or Returned |
| Returned | Owner resubmits, back to Submitted |
| Approved | Billable and uninvoiced ones are eligible for invoices |

## Invoice

| Status | Shown as | Next |
| --- | --- | --- |
| Draft | Draft | Approved, Void |
| Approved | Unpaid | Paid (by payments or Mark paid), Void (if no payments) |
| Paid | Paid | Approved (remove a payment) |
| Void | Void | none |

## Leave request

| Status | Next |
| --- | --- |
| Submitted | Approved or Declined (administrator), or cancelled by the requester |
| Approved | Fixed. Pay rate recorded at approval |
| Declined | Fixed |

A request in a locked payroll period cannot be created or reviewed.

## Payroll period

| Status | Meaning |
| --- | --- |
| Open | Created, can be locked. Time in it can still change. |
| Locked | Accruals posted, lines written, dates frozen. Cannot be unlocked. |

## Leave ledger

Entries are append-only: **accrual** (posted at lock), **usage** (posted at lock, negative) and **adjustment** (manual, with a reason). A balance is the sum of its entries.

## Organisation membership

| Status | Meaning |
| --- | --- |
| Invited | Created for an existing account, not yet accepted |
| Active | Accepted, not suspended |
| Suspended | No access. History is kept. |

## Update (in-app)

download → extract → install → (first request) migrate and leave maintenance mode, or roll back. See [Updates and backups](../admin/updates-and-backups.md).
