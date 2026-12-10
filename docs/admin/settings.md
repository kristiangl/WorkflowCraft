# Settings reference

Administrators open **Settings → General**. Settings belong to the current organisation unless marked installation-wide.

## Organisation

| Setting | Notes |
| --- | --- |
| ABN | 11 digits with the ABR checksum. Spaces are removed. Printed on invoices. |
| Timezone | Any PHP timezone. Decides what "today" is, which week a date is in, and how dates display. Default `Australia/Perth`. |
| Business address | Printed on invoices. |

## Numbering

### Invoices

Prefix, zero-padding (0 to 10 digits) and next number. The prefix can use:

| Token | Becomes |
| --- | --- |
| `{FY}` | Australian financial year, for example `2627` for July 2026 to June 2027 |
| `{YYYY}` | Four-digit year of the invoice date |
| `{YY}` | Two-digit year |

Example: prefix `INV-{FY}-`, padding 4, next 17 gives `INV-2627-0017`. Numbers that already exist are skipped.

### Jobs

Tick **Number new jobs automatically** to issue numbers from a prefix, padding and next number, using the same tokens. A number typed on the job form still wins. The suggested next number is one more than the highest plain number in use.

## Invoicing

| Setting | Notes |
| --- | --- |
| Payment terms | A number of days plus a rule: *days after the invoice date*, *day of the following month*, *day of the current month*, or *days after the end of the month*. This sets default due dates. |
| Timesheet notes on invoices | Leave out notes, add notes to the task line, or show date, staff and notes for each entry. |
| Move job when invoiced | Optionally set the job to Active, On hold, Completed or Cancelled when an invoice is approved. |
| Cost markup % | Sets a cost's charge-out amount when none is entered (0 to 1000). |
| Payment advice heading and text | Printed on invoices as the payment instructions (bank, BSB, account). The text is limited to 1,000 characters. |

## Invoice PDFs

Choose the standard layout, the layout designed in the app, or the uploaded Word template. The Word option is disabled until a template is uploaded. See [Document templates](../guides/document-templates.md).

## Time

| Setting | Notes |
| --- | --- |
| Round time entries up to | No rounding, or 5, 6, 10, 15, 20 or 30 minutes. Applies to entries entered after you change it. |
| Show time as | Decimal (1.50) or hours and minutes (1:30). Applies everywhere time is displayed. |
| Timesheet period | Weekly (Monday to Sunday) or fortnightly. Applies to timesheets started after the change; existing timesheets keep their dates. |
| Fortnights start on | Any Monday that begins a fortnight, such as the start of a pay period. Required for fortnightly timesheets. |
| Allow time entries on future dates | On by default. Staff can date time later in the week shown, for planning or adding calendar events ahead. Turn it off to limit time to today and earlier. Leave can always be booked ahead. |

## Reviews

| Setting | Notes |
| --- | --- |
| Let managers and administrators approve their own work | Off by default, so a second person reviews. When on, managers and administrators approve their own timesheets and expenses, and administrators their own leave. |

## Lock dates

| Lock | Blocks |
| --- | --- |
| WIP lock date | Adding, changing or removing time entries and costs dated on or before it. |
| Period lock date | Creating, changing, approving or voiding invoices dated on or before it. Payments can still be recorded. |

Use these after month end so figures you have already reported or invoiced stay put. Clear a date to unlock.

Payroll locking is separate. It locks a date range, see [Leave and payroll](../guides/leave-and-payroll.md).

## Security

| Setting | Notes |
| --- | --- |
| Require authenticator app or passkey | Every member must set one up before using this organisation. |
| Keep people signed in for | Installation-wide. Don't offer, or 1, 7, 14, 30 (default), 60, 90, 180 days or 1 year. |

## Office wallboard

Enable, password and refresh interval. See [Office wallboard](../guides/wallboard.md).

## Installation-wide options

These apply to every organisation and appear only to administrators of the **main organisation**:

- **Keep people signed in for**
- **LibreOffice program** path (under Invoice PDFs). Checked to be LibreOffice when saved. `WORKFLOWCRAFT_SOFFICE_BIN` in `.env` overrides it.
- **Settings → Updates** (see [Updates and backups](updates-and-backups.md))

## Other settings pages

| Page | Contents |
| --- | --- |
| **Organisation** | [Team and organisations](team-and-organisations.md) |
| **Task catalogue** | [Jobs and tasks](../guides/jobs-and-tasks.md#tasks). Managers can open this too. |
| **Document templates** | [Document templates](../guides/document-templates.md) |
| **Import** | [WorkflowMax import](workflowmax-import.md) |
| **Updates** | [Updates and backups](updates-and-backups.md) |
