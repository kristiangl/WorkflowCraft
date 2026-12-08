# FAQ

## General

**Is WorkflowCraft free?**
Yes. It is open source under the [MIT License](../../LICENSE). You host it yourself.

**Does it replace my accounting software?**
No. It produces invoices and tracks payments, but it does not sync to Xero, MYOB or QuickBooks. Export what you need as CSV.

**Does it do tax, super or STP?**
No. Payroll output is gross amounts and leave balances. Do the withholding, super and Single Touch Payroll in your payroll software.

**Can it email invoices?**
Not yet. Download the PDF or Word file and send it from your own email.

**Can I run it for more than one business?**
Yes. One installation can hold several organisations with their own clients, jobs, invoices and settings. A person can belong to several and switch between them.

## Time and billing

**Why isn't my time on the invoice?**
Time is billed only when its week is approved, the entry is billable, it has not been invoiced, and its date is on or before the cutoff. Check the week's status in the Review queue.

**Can I change an invoice line's amount?**
Not on the invoice. Lines come from approved time and expenses at the rates captured when they were logged. You can switch a line's GST between 0% and 10% on a draft. To change what is included, void the draft and recreate it.

**How do I fix an approved timesheet that has been invoiced?**
Void the invoice, which releases the time, then reopen the week, correct it, and approve and invoice again. If the week falls in a locked payroll period it cannot be reopened.

**What happens to a voided invoice's number?**
It stays used. Numbers are never reused, so the sequence has no silent gaps.

**What does "Marked paid" do?**
It records a payment for the remaining balance with that reference, so the balance and the payments always agree. Remove the payment to reopen the invoice.

**Why was my time rounded?**
The organisation rounds time entries up to a set unit (for example 6 minutes). It applies as you save an entry.

**Why can't I add time for last month?**
An administrator set the WIP lock date on or after that date, or a locked payroll period covers it.

## Leave and payroll

**Why won't payroll lock?**
Usually unapproved time, leave still waiting for review, or a person with no leave entitlement covering the dates they worked. The error message names which.

**Who approves leave?**
Administrators only. Managers review time and expenses.

**Why does unpaid leave not accrue?**
Accrual is based on qualifying hours, which are ordinary worked hours and paid leave.

**Is payroll legally compliant?**
WorkflowCraft follows the structure of the National Employment Standards for annual and personal leave accrual, but it does not know your award, agreement or contract. Check the rules that apply to your staff.

## Sign-in and security

**Can I make everyone use two-step sign-in?**
Yes. Turn on the requirement in **Settings → General → Security**.

**I lost my authenticator and recovery codes.**
There is no reset for this in the app, and `workflow:password` changes the password only, so a confirmed authenticator is still asked for. As a last resort, whoever runs the server can clear that user's `two_factor_*` columns in the database. Take a backup first. If you have a passkey, sign in with that instead.

**Do passkeys work on any browser?**
They need a browser with native WebAuthn JSON support and an HTTPS site. Otherwise use a password with an authenticator app.

## Data and hosting

**Where is my data?**
In the database (SQLite file by default) and in `storage/app/private/` for receipts, Word templates and logos. Back up both.

**Can I move from SQLite to MySQL?**
There is no built-in converter. Plan the choice at installation. In-app updates are for SQLite. MySQL and MariaDB installs use the command-line updaters.

**Can I host it on shared hosting?**
Yes. The release ZIP is designed for Apache and PHP shared hosting, with the application kept outside the web root.

**Is anything sent to third parties?**
The updater contacts GitHub to check for and download releases. Nothing else leaves the server unless you configure mail.

## WorkflowMax

**Can I import more than once?**
Yes. Re-importing only adds what is missing and never overwrites changes you made.

**Why is imported time not on new invoices?**
Imported time is history. Only time logged on WorkflowCraft timesheets can be billed or paid.

**Can I use my WorkflowMax invoice template?**
Yes. Upload the Word file under **Settings → Document templates**. See [Template merge fields](template-fields.md).
