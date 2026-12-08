# Invoicing

Managers and administrators open **Finance → Invoices**. Staff do not see invoices.

## Invoice lifecycle

```
draft ──approve──▶ approved (shown as "Unpaid") ──balance reaches zero──▶ paid
  │                      │   ▲                                              │
  │                      │   └──────────── remove a payment ────────────────┘
  └──────── void ────────┴──── void (no payments) ──▶ void
```

| Status | What it means |
| --- | --- |
| Draft | Created and editable. Source time and expenses are reserved by this invoice. |
| Approved | Issued. Shown as **Unpaid** until paid. Records who approved it and when. |
| Paid | The balance has reached zero. |
| Void | Cancelled. It keeps its number, and its time and expenses return to unbilled. |

## Creating an invoice

Which workflow you get depends on the job's billing type.

### Time and materials

1. On the job, choose **Create invoice**.
2. Pick a **cutoff date** (default today). The preview shows how many approved time entries and expenses are eligible.
3. Set the invoice date, due date and GST rate (0% or 10%), then choose **Create draft invoice**.

Eligible means: billable, not yet invoiced, dated on or before the cutoff, and either in an **approved** timesheet week or an **approved** expense. Entries on drafts, submitted or returned weeks are not billed. Each source entry becomes one invoice line, using the rates captured when it was logged (including any pay-multiplier-on-charge-out).

If nothing is eligible, no invoice is created.

### Fixed fee (milestones)

Enter a milestone description and an amount. One line is created. Time on a fixed-fee job is tracked but not billed by the actual-cost workflow.

### Month-end batch

On **Invoices**, choose a month and tick the time-and-materials jobs to bill, then choose **Create draft invoices**. WorkflowCraft creates one draft per job, using the last day of the month as the cutoff, so older unbilled work is included. Jobs with nothing eligible are skipped. You can select up to 100 jobs at once.

### Safe to repeat

Creating a draft carries a unique request key, so double-clicking or refreshing does not make two invoices. A source entry can be billed by only one invoice at a time. If another request billed it first you are told to preview the cutoff again.

## Editing a draft

- Change the **GST rate** per line between 0% and 10%.
- Review lines before approving. To change which time or expenses are included, void the draft and create a new one with a different cutoff.

## Approving, paying and voiding

| Action | Rules |
| --- | --- |
| Approve invoice | Draft only. If **Settings → General → Invoicing** names a job state for invoiced jobs, the job moves to that state. |
| Mark paid in full | Approved only. Records a payment for the remaining balance with the reference "Marked paid". |
| Record payment | Approved only. Date (not in the future), amount and reference. A payment larger than the balance is refused. A payment that clears the balance makes the invoice paid. |
| Remove payment | On approved or paid invoices. A paid invoice returns to approved. Use this to undo a mistaken payment. |
| Void | Draft or approved only. Remove any payments first. |

Creating, approving, voiding and changing GST respect the **period lock date**: invoices dated on or before it cannot be changed this way. Payments can still be recorded.

## Numbering and totals

- Each organisation has its own gap-free sequence. The visible number is the prefix, zero-padding and counter set in **Settings → General → Numbering**, for example `INV-000042`. The prefix can contain `{FY}`, `{YYYY}` or `{YY}`.
- Numbers already used are skipped, so importing WorkflowMax invoices never collides.
- GST is 10% of the lines marked 10%, rounded to the nearest cent. A document that includes GST is titled **Tax invoice**, otherwise **Invoice**.
- Amounts on lines are ex GST. Totals show subtotal, GST, total, payments received and balance due.

## Time descriptions

**Settings → General → Invoicing → Timesheet notes on invoices** controls how time lines read:

| Setting | Line text |
| --- | --- |
| None | Task · date · hours |
| Task | Task – the entry's note, when it has one |
| Detail | Task · date · hours · staff name – note |

## Preview and export

- **Preview** (the in-browser view on each invoice) opens the invoice as a web page laid out like the PDF, so you can check it without a PDF viewer.
- **Export** downloads CSV, PDF or Word. PDFs and Word files are client-ready: they show the organisation's ABN and address, the client's postal address and contact, the job and order reference, payments received, balance due and your payment instructions.
- Which layout PDFs use (standard, designed in the app, or an uploaded Word template) is chosen in **Settings → General → Invoice PDFs**. See [Document templates and invoice layouts](document-templates.md).

## Invoices on the job and client pages

A job's **Financials** tab and a client's page both list their invoices with payments and outstanding balances. Filtering **Invoices** by *Unpaid* shows the total outstanding at the top.
