# Leave and payroll

Leave requests and approvals are kept separate from the payroll ledger. Payroll is a summary of gross amounts and leave balances. **Tax withholding, superannuation and Single Touch Payroll are not part of WorkflowCraft.**

The leave rules follow the Fair Work Ombudsman's guidance on [annual leave](https://www.fairwork.gov.au/leave/annual-leave) and [paid personal leave](https://www.fairwork.gov.au/leave/sick-and-carers-leave/paid-sick-and-carers-leave). Check them against your award or agreement. This software does not give legal or payroll advice.

## Requesting leave

There are two ways to request leave:

- On **Timesheets → My timesheet**, choose **Leave** instead of a job.
- On **Timesheets → Leave** (or **Leave** in the sidebar).

Pick a date, a type and the hours (0.01 to 24).

| Leave type | Paid | Accrues against |
| --- | --- | --- |
| Annual leave | Yes | Annual balance |
| Personal leave | Yes | Personal balance |
| Unpaid leave | No | Nothing |

A request stays **submitted** until an administrator reviews it. You can cancel your own request until it is reviewed. You cannot request leave on a date inside a locked payroll period.

## Reviewing leave

Only **administrators** review leave. They approve or decline each request on the **Leave** page. Approval records the staff member's base pay rate at that moment for paid leave, so later rate changes do not alter it. An administrator cannot review their own leave while another administrator exists.

The Leave page also shows each person's balances, from the leave ledger, and their recent ledger entries. Administrators see everyone's requests.

## Setting entitlements

Administrators open **Finance → Payroll** and set an entitlement per staff member:

| Field | Meaning |
| --- | --- |
| Effective from | The date the entitlement starts. Only one per person per date. A new row supersedes the earlier one from that date on, so history is preserved. |
| Ordinary hours per year | The person's annual ordinary-hours schedule. |
| Hours per leave day | Converts days to hours (for example 7.6). |
| Annual leave days | Days per year for a full year of qualifying service. |
| Personal leave days | Days per year for a full year of qualifying service. |

Accrual is **pro-rata against the person's own schedule**. For each day on which they have qualifying hours:

```
accrued hours = qualifying hours × (leave days × hours per leave day) ÷ ordinary hours per year
```

For example, someone entitled to 15 days a year on their schedule accrues 7.5 days after half a year of qualifying service on that schedule.

**Qualifying hours** are approved timesheet entries flagged *ordinary*, plus approved paid leave. Overtime and entries a reviewer unflagged do not accrue. Unpaid leave does not accrue.

## Payroll periods

Administrators create and lock periods under **Finance → Payroll**.

1. **Create** a period with a start and end date. The end date cannot be in the future and periods cannot overlap.
2. **Lock and post payroll**. Locking is refused while any time in the period is not approved, any leave in it is still submitted, or any staff member has qualifying hours without a leave entitlement effective on or before that date.
3. Locking, in one transaction:
   - Posts a **pro-rata accrual** ledger entry per leave type and a **usage** entry for approved paid leave.
   - Writes a line per person: worked hours, ordinary hours, paid-leave hours and **gross amount**.
   - Records who locked it and when.
4. **Export** the summary as CSV, PDF or Word. Exports are only available once a period is locked.

Gross amount is labour cost for worked time (hours × pay rate × pay multiplier) plus paid leave at the rate captured on approval. Combined work and leave on one day cannot exceed 24 hours.

### What locking protects

Once a period is locked, time and leave dated inside it cannot be added, edited, deleted, approved or reopened. This keeps payroll history stable. It also means **Reset imported data** is unavailable for an organisation with a locked period (see [WorkflowMax import](../admin/workflowmax-import.md#starting-again)).

## Adjusting a leave balance

On the Payroll page an administrator can post a manual **adjustment** to a person's annual or personal balance: a positive or negative number of hours and a required reason. Adjustments appear in the ledger and are never edited, so corrections are visible.

## Payroll and invoices are independent

A timesheet week can be invoiced and in a payroll period at once. To change an approved week, void the invoice that bills it and make sure its dates are not in a locked period, then reopen it.
