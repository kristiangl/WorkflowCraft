# WorkflowMax import

WorkflowCraft can import an organisation export from WorkflowMax by BlueRock. Open **Settings → Import** (administrators only).

## What you need

An organisation-export ZIP from WorkflowMax. The upload limit is 20 MiB, and your host must allow uploads of that size. The ZIP is read from a temporary upload and is never extracted into the application directories.

The export must contain at least clients, job statuses, jobs, tasks and job tasks. Other files are used when present.

## What is imported

- **Clients** with contact details, ABN, ACN, addresses, contacts and other client fields. TFNs are deliberately left out.
- **Jobs** with descriptions, categories, client contacts, order numbers, start, due and completed dates, managers, budgets, phases, team members and job notes.
- **The task catalogue**, job tasks with estimates, rates, billability and completion, and staff allocations.
- **Custom fields** and their client and job values.
- **Invoices** with their original WorkflowMax numbers, task and cost lines (including credits), GST exactly as issued, draft, unpaid, paid and cancelled states, and every payment.
- **Job costs.** Costs an invoice billed are linked to that invoice so they are never billed again. Billable costs no invoice billed wait for review on the job's Expenses tab.
- **Historical time**, matched to members by email.

Skipped because WorkflowCraft has no equivalent: lead stages and accounting-export settings.

## Step by step

1. **Choose the ZIP** and run the preview.
2. **Read the preview.** It runs the whole import and rolls it back, so its counts and warnings are exactly what the import will do.
3. **Match staff.** The preview lists every WorkflowMax staff member, matched to a member by email where possible. For each person choose:
   - **Assign to member**, to link them to an existing member.
   - **Create staff member**, to make a new account from their WorkflowMax name, email and base rate. They set a password with *Forgot password*. People WorkflowMax lists as no longer working are created with access suspended.
   - **Don't import**, to skip them and their time.

   Use the filter and search, or select many people and apply one action to all of them. If an email already belongs to an account in another organisation it is not duplicated. Invite that account from the team page, then assign it.
4. **Run the import.**

Your staff choices are saved and reused by later imports and by the separate historical time import.

## Importing again

Run the import again with the same or a newer export and it adds only what is missing. Records already in WorkflowCraft, including those from earlier core-only imports, are matched by WorkflowMax ID, client name, job number or task name. Only missing records and empty fields are filled, so changes you made in WorkflowCraft are kept.

## Connecting with the WorkflowMax API

The API connection lets WorkflowCraft read your WorkflowMax account directly, including which time has been invoiced. Set it up once under **Settings → Import → WorkflowMax API connection**:

1. In the WorkflowMax Developer Portal, create an app. Use the **Redirect URL** shown on the import page: your WorkflowCraft address followed by `/setup/import/workflowmax/callback`, for example `https://jobs.example.com.au/setup/import/workflowmax/callback`. It must be HTTPS and match exactly.
2. Paste the app's Client ID and Client Secret into WorkflowCraft and save. The secret and the sign-in tokens are stored encrypted.
3. Choose **Connect to WorkflowMax** and approve access. The person connecting needs the "Authorize 3rd Party Full Access" privilege in WorkflowMax.
4. Use **Test connection** to check it. WorkflowCraft refreshes the sign-in by itself; if it isn't used for 60 days, connect again.

The server must be able to reach `https://oauth.workflowmax.com` and `https://api.workflowmax.com`.

## Importing through the API

Once connected, **Preview import** under **Import from WorkflowMax** downloads staff, clients, contacts, jobs (current, on hold, completed and cancelled), tasks, invoices, payments, job costs and every time entry. WorkflowMax allows 60 requests a minute, so the download runs in short steps and can take a few minutes for a long history; keep the page open until the preview appears. The download is kept on the server for 12 hours so previews don't repeat it, and deleted once imported. **Download again** fetches fresh data.

The preview and staff list work the same as the export import, and records already here, including anything from an earlier export, are matched and only their empty fields are filled in.

Time is handled differently from the export:

- Every entry goes onto the person's timesheet as a normal entry they can edit, with WorkflowMax's cost and charge rates.
- Time WorkflowMax invoiced is linked to that invoice, so it's never billed again. Unbilled time is ready to invoice here. The preview warns about billable time on completed or cancelled jobs that was never invoiced.
- Timesheets for periods that ended before the [switch-over date](#switch-over-date), or before today if there isn't one, are created as approved. Later timesheets stay editable, and submitted or approved ones aren't changed.
- Time an earlier import kept as history is moved onto the timesheets, not copied. It's matched by its WorkflowMax ID, or by person, job task, date and length.
- Time on or before the WIP lock date, in a locked payroll period, or billed on an invoice that wasn't downloaded stays as read-only history.

Importing again matches what's already there and adds nothing twice.

## Resyncing until the switch-over

While you're still working in WorkflowMax, **Resync from WorkflowMax** (which replaces **Preview import** once the first API import has run) brings WorkflowCraft up to date. It shows when it last ran, downloads everything again, and previews what will change before you select **Apply changes**. WorkflowMax is treated as the source of truth for anything it brought in:

- New staff, clients, contacts, jobs, job tasks, invoices, payments, costs and time are added as in the first import.
- Clients, contacts, addresses, tasks and jobs linked to WorkflowMax take its current values, such as a job's status, dates or manager. A value WorkflowMax has left empty doesn't clear one here.
- Invoices follow WorkflowMax's number, dates and status (approved, paid or cancelled), and payments added or removed there are added or removed here. A draft also picks up its current lines; an approved invoice keeps its lines.
- Costs invoiced in WorkflowMax since the last import are linked to that invoice.
- Time edited in WorkflowMax is updated here, time moved to another day or person moves to that timesheet, and time deleted there is removed here. Time that has been paid, falls on or before the WIP lock date or in a locked payroll period, was invoiced by an invoice made in WorkflowCraft, or is on or after the switch-over date on a timesheet that's been submitted is never changed.

Anything deleted in WorkflowMax other than time and payments stays here. Changes made in WorkflowCraft to records that came from WorkflowMax are overwritten by a resync, so keep working in WorkflowMax until you switch over.

## Switch-over date

Set **Switched from WorkflowMax on** (Settings → Import → Switch-over date) to the day you started recording time in WorkflowCraft. Imported time on or after that date moves onto each person's timesheet as normal entries: they can edit and submit them, and once approved they're paid and invoiced here like any other time. Time before the date stays as read-only history, because WorkflowMax already paid and invoiced it. The [API import](#importing-through-the-api) instead puts earlier time onto approved timesheets, linked to its invoices.

Saving the date moves matching time straight away, and later imports do the same. Entries stay as history when their timesheet is already submitted or approved, or the date is on or before the WIP lock date or in a locked payroll period. A moved entry remembers its WorkflowMax ID, so importing the export again doesn't add it twice. Clearing the date doesn't move anything back.

## Importing historical time on its own

**Import historical time** (Import → Time) imports time without the rest of the export. Imported time before the [switch-over date](#switch-over-date) is read-only. It appears on each person's weekly timesheet alongside their other time, and in a job's Time tab and in reports as source "Imported". It does not feed invoices or payroll.

## Starting again

**Reset imported data** on the import page lets you import from scratch. It removes the organisation's:

- clients, contacts and addresses
- jobs and tasks
- timesheets, imported time, expenses and receipts
- invoices and payments
- custom fields

It keeps accounts, team members, pay rates, leave, settings and document templates. It asks for your password and the organisation's name, and saves a copy of a SQLite database to the backup folder first.

Reset is **unavailable once a payroll period has been locked**, so payroll history stays intact.

## Tips

- Import before staff start logging time in WorkflowCraft.
- Check the preview's warnings, especially unmatched staff and invoices.
- After importing, set the invoice number sequence in **Settings → General → Numbering** so new invoices continue after your imported ones. Imported invoices keep their original numbers and WorkflowCraft skips numbers already used.
- Keep the original export ZIP.
