# Troubleshooting

## Signing in and access

| Problem | Cause and fix |
| --- | --- |
| Forgot password and no email arrives | Mail is not configured (`MAIL_MAILER=log` writes emails to the log instead). Configure mail, or set a password from the server with `php artisan workflow:password you@example.com`. |
| "No active organisation membership" (403) | The account has no accepted, unsuspended membership. An administrator needs to restore or invite it. |
| Redirected to **Sign-in security** and cannot use anything else | The organisation requires an authenticator app or passkey. Set one up, then continue. |
| Passkey does not work | Passkeys need HTTPS, `APP_URL` set to the exact origin, and a stable domain and application key. Use password and authenticator as a fallback. |
| "Page expired" | The session ended. Sessions last 8 hours idle by default. You return to the form with your text kept. |
| Locked out as the only administrator | Run `php artisan workflow:admin new@example.com` on the server to create another one. |

## Setup

| Problem | Cause and fix |
| --- | --- |
| Setup asks for a code | Read `storage/app/private/setup-code.txt` inside the private application directory. Show hidden files in the file manager. It is created when the setup page first opens. |
| Setup page redirects to sign in | An account already exists. Setup runs once. |
| ZIP installer says the private directory is invalid | It cannot be inside the web root. Set `WORKFLOWCRAFT_PRIVATE_PATH` to a writable path outside every document root. |
| `.htaccess` missing after extracting | Show hidden files, and re-extract. Apache needs it to route requests. |
| `/.env` returns something other than 404 | Stop and fix the document root. Only `public/` should be served. |

## Time and approvals

| Message or symptom | Meaning |
| --- | --- |
| "Time entries dated … are locked" | The date is on or before the organisation's **WIP lock date**. An administrator can move or clear it in Settings. |
| "This date belongs to a locked payroll period" | A locked payroll period covers it. Time and leave in locked periods cannot change. |
| "Choose an open assignment on an active or on-hold job" | The task is complete, or the job is not Active or On hold. |
| "Total time for one day cannot exceed 24 hours" | Entries on that day, including other jobs, add to more than 24 hours. |
| "Another manager or administrator needs to review your own timesheet" | A reviewer cannot approve their own week while another reviewer exists. An administrator can allow it under **Settings → General → Reviews**. |
| "Void the invoice that bills this week before reopening it" | An invoice has billed entries in that week. Void it first. |
| "This week has already been reviewed" | Someone else approved or returned it first. Refresh. |

## Invoices

| Message or symptom | Meaning |
| --- | --- |
| "No approved, unbilled time or expenses through that cutoff" | Nothing is eligible. Time must be in an approved week, billable and not already invoiced. Expenses must be approved and billable. |
| "An entry was billed by another request. Preview the cutoff again." | Two people billed the same job at once. Reload the preview. |
| "Invoices dated … are locked" | The invoice date is on or before the **period lock date**. |
| "Remove its payments before voiding this invoice" | Void is blocked while payments exist. Remove them on the invoice first. |
| Word PDF looks like the standard layout | LibreOffice was not found. See below. |

### LibreOffice not found

- Install LibreOffice and enter the full path to `soffice` in **Settings → General → Invoice PDFs**, or set `WORKFLOWCRAFT_SOFFICE_BIN` in `.env`.
- The path must be the actual LibreOffice program. It is checked when saved.
- Without it, the standard layout is used for PDFs, and Word downloads still use your template.

## Payroll

| Message | Meaning |
| --- | --- |
| "Resolve all pending time and leave before locking this period." | Some time in the period is not approved, or some leave is still submitted. |
| "Set a leave entitlement effective on or before … for …" | That person has qualifying hours before their first entitlement date. Add an entitlement with an earlier effective date. |
| "Payroll periods cannot overlap." | Choose dates that do not intersect an existing period. |
| Cannot export payroll | Exports are available only after the period is locked. |

## Updates

| Message | Meaning |
| --- | --- |
| "This installation is a Git checkout" | In-app updates are for ZIP installs. Use `deploy/update.sh` or Git. |
| "This installation was not installed from a release" | Update once with `deploy/update-zip.sh` to adopt a release. |
| "In-app updates support SQLite installations" | Use the command-line updater for MySQL or MariaDB. |
| "The web server cannot write to the application folder and the folder that contains it" | The updater swaps folders and needs write access to both. |
| Site stuck in maintenance mode after a command-line update | Follow [Recovering from a failed update](updates-and-backups.md#recovering-from-a-failed-update). |
| Pages look broken or unstyled just after updating to v0.4.11 or earlier | The browser is still using the previous version's stylesheet or scripts. Reload with Ctrl+Shift+R (Cmd+Shift+R on a Mac) once. From v0.4.12 every stylesheet and script link carries a fingerprint of the file, so browsers fetch new copies by themselves after an update. |
| Update page cannot reach GitHub | Check outbound HTTPS from the host. For a private repo, set `WORKFLOWCRAFT_RELEASE_TOKEN` and run `php artisan config:cache`. |

## Imports

| Problem | Fix |
| --- | --- |
| Upload fails | The ZIP limit is 20 MiB. Check the host's `upload_max_filesize` and `post_max_size`. |
| A person's time is missing | They were set to **Don't import**, or their email did not match. Re-run the import and assign them. |
| Reset is unavailable | A payroll period has been locked. That is deliberate. |

## Where to look

- Application log: `storage/logs/`.
- Setting `APP_DEBUG=true` shows detailed errors. Do that only briefly on a production site, then set it back to `false`.
- If you still cannot solve it, [open an issue](https://github.com/kristiangl/WorkflowCraft/issues) with the message, what you did and your PHP version. Do not paste `.env` contents, setup codes or invoices that identify clients.
