# Reports

Reports are saved, shareable definitions. Administrators build them. Other members see only the reports shared with them.

Open **Reports** in the sidebar. It appears for administrators and for anyone a report has been shared with.

## Data types

| Type | One row per | Date range applies to |
| --- | --- | --- |
| Invoices | Invoice | Invoice date |
| Time | Timesheet entry or imported time entry | Entry date |
| Costs | Expense | Expense date |
| Jobs | Job | Start date |
| Clients | Client | Not applicable |
| Payments | Invoice payment | Payment date |

Each type has its own field list (for example Invoices include amounts ex and incl GST, paid, outstanding, days overdue and last payment date). The builder shows the exact fields.

Reports read up to 20,000 source rows. Narrow the date range if you hit that.

## Building a report

1. **Reports → New report**, choose a type.
2. Name it and add a description.
3. **Fields**: choose and order up to 40 columns.
4. **Conditions**: up to 20, each a field, an operator and a value. Operators are equals, does not equal, contains, less than, greater than, less than or equal to, greater than or equal to, is empty and is not empty. Match **all** or **any**.
5. **Date range**: All dates, This month, Last month, This quarter, This financial year, Last financial year, Last 12 months, or custom dates. Financial years run 1 July to 30 June.
6. **Sort** by a field, ascending or descending.
7. **Group** by any field or by month. Groups show subtotals. Grouping by month shows totals only.
8. **Sharing**: pick members who can see the report and choose whether they may change its dates.

Money columns total in the footer. Time columns respect the organisation's time format (1.50 or 1:30).

## Starter reports

**Add starter reports** creates four ready-made reports (skipping any whose name already exists):

- Outstanding invoices by job
- Time by staff this month
- Invoicing by month this financial year
- Active jobs (estimated against actual time, with invoicing to date)

## Running and exporting

Open a report to run it. Viewers can export CSV, Word or PDF. CSV has plain numbers. Word and PDF use the **Report** document template (title, footer, accent colour) from **Settings → Document templates**.

If a viewer has been allowed to change dates, a date selector appears on the report. Changing it does not alter the saved report.

## Permissions

- Only administrators create, edit, delete or share reports.
- A shared member can run and export only the reports they are named on. Because a report can include amounts and staff names, share only with people who should see that data.
