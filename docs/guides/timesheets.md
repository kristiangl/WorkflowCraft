# Timesheets

Time is logged on a timesheet that covers a Monday-to-Sunday week, or a fortnight if an administrator has chosen fortnightly timesheets. Each entry is against a job task, so billing and budgets follow automatically.

## Logging time

1. Open **Timesheets → My timesheet**. Use the previous and next buttons to move between weeks (or fortnights).
2. In the entry form, start typing a job number or part of the job's name in **Job** and pick it from the list (arrow keys and Enter work too), then choose one of that job's **tasks**. Type "leave" to request leave instead.
3. Enter the date, hours and an optional note, then save. The date doesn't have to be in the timesheet on screen: the entry goes on the timesheet that covers its date, and you stay where you are with a note of the date it was saved for. Changing an existing entry's date moves it the same way.
4. When the timesheet is complete, check the daily totals and choose **Submit week for review** (or **Submit fortnight for review**).

The **Time entries** list is grouped under a heading for each day, with that day's total hours.

Rules enforced when you save:

- The date can be later in the week, unless an administrator has turned off **Allow time entries on future dates** (**Settings → General → Time**). Then it can't be after today, in the organisation's timezone.
- Hours are 0.01 to 24 per entry, and total time on one day cannot exceed 24.
- The job must be Active or On hold, and the task not marked complete. You can still edit an existing entry on a job that has since closed, as long as you keep the same task.
- If the organisation rounds time (**Settings → General → Time**), hours are rounded **up** to the chosen unit: 5, 6, 10, 15, 20 or 30 minutes.
- Dates on or before the organisation's WIP lock date, or inside a locked payroll period, cannot be added, changed or deleted.
- A timesheet needs at least one entry before it can be submitted.
- An entry can't be added to, or moved into, a timesheet that has been submitted or approved. Choose another date, or ask a reviewer to return or reopen it.

## Weekly or fortnightly

An administrator chooses the period under **Settings → General → Time**: **Weekly, Monday to Sunday** (the default) or **Fortnightly**, with **Fortnights start on** set to any Monday that begins a fortnight, such as the start of a pay period.

Each timesheet keeps the dates it was started with. Changing the setting only affects timesheets started afterwards, and a new fortnight that would overlap an existing weekly timesheet is shortened to the week that's free, so nothing is split or doubled up.

You can log **leave** from the same form. See [Leave and payroll](leave-and-payroll.md#requesting-leave).

If you keep your time in a calendar, link it under **My account → Calendar** and add events from the timesheet with a click. See [Adding time from your calendar](calendar-time.md).

## What an entry stores

When you create an entry (or change its job task), WorkflowCraft captures:

- Your **pay rate** (your base pay rate in this organisation).
- The task's **charge-out rate** and whether it is billable.

Editing hours, date or notes keeps those rates. Later changes to your pay rate or the catalogue do not change existing entries. Reviewers can adjust a **pay multiplier** (see below).

## Week states

| State | Meaning | Who can edit entries |
| --- | --- | --- |
| Draft | Started, not submitted | The owner |
| Submitted | Waiting for review | Nobody |
| Approved | Reviewed and locked | Nobody, unless a reviewer reopens it |
| Returned | Sent back with a note | The owner |

Submitting clears any earlier review note. A returned week is edited and submitted again.

## Reviewing time

Managers and administrators open **Timesheets → Review queue**. Filter by Submitted, Approved or Returned, and open a week.

On a submitted week a reviewer can:

- Choose **Approve week**.
- Choose **Return for changes**, with a required note.
- Set per entry: a **pay multiplier** (0.01 to 9.99, for example 1.5 for overtime), whether the multiplier also applies to **charge-out**, and whether the entry is **ordinary hours** for leave accrual. These only change while the week is submitted.

On an approved week a reviewer can use **Reopen week** to return it to the owner. Reopening is blocked if an invoice bills any of its entries (void the invoice first) or any entry falls in a locked payroll period.

### Reviewing your own time

A reviewer cannot approve their own week while another administrator or manager exists. If you are the only reviewer, you can approve your own. An administrator can let everyone who reviews approve their own work under **Settings → General → Reviews**. Once you've submitted, your timesheet then shows **Review and approve →**.

## What approval unlocks

- **Payroll** includes approved time (and approved leave).
- **Invoices** bill approved, billable, uninvoiced time up to a cutoff date.
- The **hours budget** counts approved hours from the job's "count timesheets from" date.

## Time from before WorkflowCraft

Time brought in from WorkflowMax from before the organisation's [switch-over date](../admin/workflowmax-import.md#switch-over-date) shows on the weekly timesheet of the person it belongs to, with their other time, and counts towards the day's hours and the 24-hour limit. It can't be edited or removed, isn't part of the week's review, and does not flow into invoices or payroll. A week holding only this time shows no status badge. Imported time on or after the switch-over date is moved onto timesheets as ordinary entries you can edit and submit. Managers can tell it apart in a job's Time tab and in reports, where its source is "Imported". See [WorkflowMax import](../admin/workflowmax-import.md).
