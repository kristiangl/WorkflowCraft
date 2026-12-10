# Expenses

Expenses (also called costs) are disbursements on a job, tracked separately from labour. Open them from a job's **Expenses** tab.

## Submitting an expense

Anyone in the organisation can submit an expense on a job.

| Field | Notes |
| --- | --- |
| Date | Not in the future. Subject to the WIP lock date. |
| Description | Required. |
| Supplier | Optional. |
| Cost | What you paid. |
| Billable | Whether it can be charged to the client. |
| Charge-out amount | Optional. If left blank on a billable expense, WorkflowCraft charges the cost plus the organisation's **cost markup** percentage. A non-billable expense has a charge-out of zero. |
| Receipt | Optional PDF, JPG or PNG up to 10 MB, stored privately. Only the submitter and managers can download it. |

## Review

Managers and administrators approve an expense or return it with a note. A reviewer cannot review their own expense while another reviewer exists, unless self-review is turned on under **Settings → General → Reviews**.

| Status | Meaning |
| --- | --- |
| Submitted | Waiting for review |
| Approved | Eligible for billing if billable |
| Returned | Sent back with a note. The submitter edits the amounts and details and resubmits. Receipts cannot be replaced on resubmission. |

Staff see only their own expenses on a job. Managers see all of them.

## Billing

Approved, billable expenses that no invoice has billed yet are added to a time-and-materials invoice if their date is on or before the cutoff. Once billed, an expense is linked to its invoice and cannot be billed again. Voiding the invoice releases it.

Expenses imported from WorkflowMax that an invoice had already billed are linked to that invoice. Billable ones that were not billed wait for review here. See [WorkflowMax import](../admin/workflowmax-import.md).
