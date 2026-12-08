# Team and organisations

Open **Settings → Organisation** (administrators only).

## Roles

| Role | In short |
| --- | --- |
| Administrator | Everything in the organisation, including settings, payroll, reports, templates, leave review and team management. |
| Manager | Runs jobs and clients, reviews time and expenses, invoices, maintains the task catalogue. Cannot change settings or see payroll. |
| Staff | Logs time, expenses and leave, and posts job status updates. |

The full matrix is in [Roles and permissions](../reference/roles-and-permissions.md).

## Adding people

- **Add a new person**: name, email, password (12 to 72 characters, entered twice) and a role of manager or staff. This creates an account and a membership in this organisation.
- **Invite an existing account** by email. The invitation appears in that person's organisation switcher and takes effect when they accept. The confirmation message is the same whether or not the email has an account, so administrators of other organisations cannot probe which emails exist.
- Only another administrator can make someone an administrator, by changing their role.

Passwords can be reset by email (needs [mail configured](../reference/configuration.md#mail)) or from the server with `php artisan workflow:password`.

## Pay rates

Set each person's **base pay rate** here. It is per membership, so the same person can have different rates in two organisations. A rate is copied onto each timesheet entry when the entry is created and onto leave when it is approved. Changing the rate later affects only new entries. Payroll gross uses the captured rates.

## Changing access

| Action | Effect |
| --- | --- |
| Change role | Takes effect immediately. |
| Suspend | Blocks access to this organisation. Their time, leave and pay history is kept and still appears in reports and payroll. |
| Restore | Reverses a suspension. |
| Cancel invitation | Removes a pending invitation. Accepted members are suspended instead of removed. |

You cannot change your own role, suspend yourself or remove your own access. Another administrator has to do it. Suspended members cannot be chosen as new job managers or report viewers, but their history stays.

## Several organisations

One installation can hold many organisations, each with its own clients, jobs, invoices, templates, numbering and settings.

- An administrator creates an organisation from **My account → Organisations**. They become its administrator.
- Anyone switches organisation from **My account → Organisations**, the Organisation tab or by clicking the organisation name at the top of any page.
- Switching discards any unfinished import preview and starts a fresh session for the new organisation.
- The first organisation is the **main organisation**. Only its administrators see **Settings → Updates** and the installation-wide options (see [Settings](settings.md#installation-wide-options)).

## Separate email accounts

An email address is one account for the whole installation. Create separate accounts for people who must not share a login, even across organisations.
