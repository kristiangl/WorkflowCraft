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

First set the length of a full-time day under **Settings → General → Payroll and leave** (for example 7.6 or 7.5 hours). WorkflowCraft treats full-time as that day, Monday to Friday, 52 weeks a year.

Then administrators open **Finance → Payroll** and set an entitlement per staff member:

| Field | Meaning |
| --- | --- |
| Effective from | The date the entitlement starts. Only one per person per date. A new row supersedes the earlier one from that date on, so history is preserved. |
| Annual leave days | Full-time days per year, for example 20. |
| Personal leave days | Full-time days per year, for example 10. |

Enter the full-time figures for everyone, including part-timers. Accrual is **pro rata to the hours each person works**:

```
accrued hours = qualifying hours × (leave days × full-time hours per day) ÷ (full-time hours per day × 260)
```

So a full-timer on 20 days accrues 20 days over a year, and someone working three days a week accrues 12 days' worth of hours (four of their weeks) without needing their own figures.

Each entitlement keeps the full-time day it was saved with. Changing the setting applies to entitlements saved afterwards.

**Qualifying hours** are approved timesheet entries flagged *ordinary*, plus approved paid leave. Overtime and entries a reviewer unflagged do not accrue. Unpaid leave does not accrue.

## Pay details

Each staff member's tax and super details are set under **Finance → Payroll → Tax and super**:

| Field | Meaning |
| --- | --- |
| Australian resident for tax | Untick for foreign residents. Their tax isn't calculated, so you enter it on each pay run. |
| Claims the tax-free threshold | From their TFN declaration. Usually ticked for their main job only. |
| Extra tax per week | Added to the calculated tax each pay. Use it for HELP/STSL debts or an upward variation request. |
| Super rate | Leave blank to use the organisation rate (Settings → General → Payroll and leave, 12% by default). |
| Super fund, USI, member number | Printed on payslips and in the summary. |

## Pay runs

Administrators create and finalise pay runs under **Finance → Payroll**.

1. **Create** a period with a start date, end date and payment date. The form suggests the period after the last one. The end date can be up to a month ahead, so you can pay early. Periods can overlap (see below).
2. **Open** it to see the preview: each person's earnings, gross, the tax to withhold, super and leave accrued. Anything still waiting for approval is listed at the top and left out.
3. **Check the tax.** It is calculated from the ATO's Schedule 1 withholding formulas (2026–27 coefficients) for the pay's length, and can be changed before finalising. If the tax can't be calculated (a foreign resident, or a payment date with no coefficients loaded) you must enter it.
4. **Choose who to pay.** Everyone with approved, unpaid time is ticked. Untick anyone you're not paying yet; their time stays unpaid for a later run.
5. **Finalise.** In one transaction this posts leave accrual and usage, writes a payslip line per person and marks every included entry and leave day as paid.
6. **Export** the summary as CSV, PDF or Word, and open each payslip.

### What a pay run includes

A pay run pays approved time and leave dated up to its end date that no other run has paid, for the people ticked, from the first period's start (or the switch-over date, if later). Like invoices only picking up unbilled time, nothing is paid twice. So:

- Time approved late, or added for a date in an earlier period, is paid in the next run and shown as **back pay** on the payslip.
- Runs can cover the same dates. If one person is paid before another has entered their time, pay them in one run and the other in a second run for the same period.

### Reopening and deleting a run

**Reopen pay run** on a finalised run undoes it: its payslips and leave postings are removed and its time and leave become unpaid again. Correct what's needed and finalise it again. If a later run paid any of the same people, reopen that one first, because its leave balances were worked out on top of this one. Remember to correct anything already lodged through STP or paid to the bank.

**Delete pay run** removes a run that isn't finalised. Reopen a finalised run before deleting it.

Gross pay is worked time (hours × pay rate × multiplier) plus paid leave at the rate captured on approval. Combined work and leave on one day cannot exceed 24 hours. Net pay is gross less tax. Super is the super rate × ordinary time earnings (ordinary hours and paid leave, not overtime).

### The summary

The summary export has one row per person with ordinary, overtime and leave hours, gross, PAYG tax withheld, net, ordinary time earnings, super rate and amount, super fund, and annual and personal leave accrued, taken and balance. The header shows the organisation, ABN and payment date.

### Payslips

Staff see their own payslips under **Timesheets → Payslips**; administrators see everyone's. Each shows the employer's name, ABN and address, the pay period and payment date, base hourly rate, earnings lines, gross, tax, net, super (rate, earnings it was paid on and fund), leave accrued, taken and balance, and year-to-date totals for the financial year of the payment date. Payslips can be downloaded as PDF to send to staff.

### What finalising protects

Paid time and leave can't be edited or deleted until its run is reopened. An approved timesheet with paid entries can still be reopened to add missed time; the paid entries stay locked and the new ones are paid in the next run. **Reset imported data** is unavailable for an organisation with a finalised pay run (see [WorkflowMax import](../admin/workflowmax-import.md#starting-again)).

WorkflowCraft does not lodge Single Touch Payroll reports or pay super funds. Use the summary to enter the run in your STP-enabled payroll or accounting software.

## Adjusting a leave balance

On the Payroll page an administrator can post a manual **adjustment** to a person's annual or personal balance: a positive or negative number of hours and a required reason. Adjustments appear in the ledger and are never edited, so corrections are visible.

## Payroll and invoices are independent

A timesheet week can be invoiced and in a payroll period at once. To change an approved week, void the invoice that bills it, then reopen it. Entries already paid stay locked.
