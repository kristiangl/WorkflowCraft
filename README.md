# WorkflowCraft

WorkflowCraft is an operations workspace for tracking jobs, hours budgets and dated project updates. The first release includes authenticated access, an operations overview, the job directory, and the high-contrast office wallboard at `/dashboard/tv`.

Administrators and managers can create or edit jobs and change where they appear. Staff can browse jobs and add status updates. The board shows the latest update, and each job keeps a dated history with the author.

## Brand

The WorkflowCraft wordmark pairs **Workflow** in white with **Craft** in mint on deep navy. Use the shared Blade wordmark on dark surfaces. The [PNG wordmark](public/brand/workflowcraft-wordmark.png) is ready to use outside the app.

| Use | Colour |
| --- | --- |
| Brand background | Deep navy `#101C2D` |
| Craft accent | Mint `#75E5BB` |
| Workflow lettering and panel surfaces | White `#FFFFFF` |
| Workspace background | Cloud `#F4F7F8` |
| Primary buttons and links | Dark teal `#126654` |

The interface and wordmark use [Geist Sans](https://github.com/vercel/geist-font). The font is served locally with its [SIL Open Font License](public/fonts/Geist-OFL.txt).


## Run locally

Requires PHP 8.2+ with mbstring, Composer, and PDO SQLite or MySQL. Composer checks additional package extensions, including GD and ZIP for PHPWord. The UI uses Blade, Livewire 3 with Alpine and a static stylesheet under `public/`. Node is unnecessary.

1. Run `composer install`.
2. Copy `.env.example` to `.env` and configure your database. For SQLite, create the empty file `database/database.sqlite`.
3. Run `php artisan key:generate` and `php artisan migrate`.
4. Complete the first-launch wizard in the browser after starting the server. Alternatively, seed sample jobs locally with php artisan db:seed --class=DemoSeeder and sign in with demo@workflowcraft.test and workflowcraft-local.
5. Run `php artisan serve` and open [the local app](http://127.0.0.1:8000).

## Deploy on cPanel

Use cPanel Git Version Control to check out the repository. The deployment script expects Composer, rsync, and a compatible PHP CLI. Its default application directory is `~/workflowcraft`. You can configure the paths with `WORKFLOWCRAFT_DEPLOY_PATH`, `WORKFLOWCRAFT_PHP_BIN`, and `WORKFLOWCRAFT_COMPOSER_BIN` in the deployment process environment.

Create the application directory and copy `.env.example` to `.env` there before deploying. Configure `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql`, and the database credentials for MySQL or MariaDB. Generate an application key once with `php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'` and set `APP_KEY` to the result. Set the domain document root to the application directory's `public/` folder. Give the PHP process write access to `storage/` and `bootstrap/cache/`.

From cPanel's **Pull or Deploy** tab, select **Update from Remote**, then **Deploy HEAD Commit**. Open the domain and complete the first-launch wizard. [cPanel Git deployment guide](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/)

The cPanel script installs PHP dependencies, runs migrations and caches the app configuration, routes and views. Back up the database before deploying migrations. Keep the local demo seeder out of production workflows.

## First launch and WorkflowMax import

A fresh installation opens the setup wizard. The first step creates the organisation and signs in its first administrator. The next step lets the administrator add staff and managers, then continue to the optional WorkflowMax import. Existing installations keep their accounts and can name the organisation from **Organisation** in the sidebar. Each installation has one organisation.

Complete first-launch setup before making a fresh installation publicly reachable. The browser setup route closes once an account exists. Sign-in remains password-based until the planned authenticator and passkey work lands.

The administrator can select a WorkflowMax by BlueRock organisation-export ZIP and preview it before importing. The current mapping uses `clients.csv`, `jobs.csv`, `job_statuses.csv`, `tasks.csv`, and `job_tasks.csv`. It imports names, job numbers and state, catalogue charge-out rates, and job task labels, estimates, overrides, billability and completion. Import is one-time and requires an empty client, job and task catalogue. ZIPs are parsed from temporary uploads and are never extracted into the application directories.

The original ZIP remains the source for staff, timesheets, invoices, payments, contacts, addresses, notes, expenses, custom fields and other fields outside this mapping, including job budgets. Staff logins are created separately in the wizard. The ZIP limit is 20 MiB and the host must allow uploads of that size to use the full limit.

## Current scope

The overview and wallboard use starting hours plus approved timesheet hours from the optional cutover date. Existing jobs retain their previous manual total until a date is set. Enter only hours from before the chosen date in Starting hours. Set starting hours to zero to count a job entirely from timesheets. Budget amounts and billing methods are recorded for future use.

### Reusable tasks and job rates

Administrators and managers can create, edit, and archive reusable work in **Task catalogue**. On a job, use **Job tasks** to add assignments with optional labels and hours estimates, then mark them complete from the assignment details. A label can distinguish repeated uses of the same work on one job. Staff can see assignments and estimates. Charge-out rates are visible to administrators and managers.

A job task inherits the catalogue charge-out rate unless it has an explicit override, including a deliberate zero. Non-billable tasks have a zero effective charge-out rate. Archiving removes a catalogue task from the assignment picker and keeps existing assignments visible. Rates displayed here are current configuration. Future timesheets need to preserve their applied rates separately.

### Weekly timesheets

Open **Timesheets** to log hours against an open job task, see daily totals and submit a Monday-to-Sunday week for review. Confirm or correct hours before submitting. A manager or administrator can approve the week or return it with a note. Returned weeks become editable. Submitted and approved weeks are locked.

Administrators can set each user's base pay rate under **Organisation**. An entry captures the staff pay rate and the task's effective charge-out rate. Changes to the hours or notes keep those rates. Changing the selected job task captures current rates. The pay multiplier applies to labour cost and can also be applied to charge-out. Approved time is recorded on timesheets. Managers can review submitted weeks and find currently approved or returned weeks in the review queue. Payroll, invoices and historical WorkflowMax time are pending integration.


## WorkflowMax reference and implementation sequence

The feature map uses the public help centre for the current BlueRock product. The public English index listed 509 articles across 144 sections on 26 November 2026. The map uses the index for coverage and the linked articles for detailed workflow rules. [Use WorkflowMax](https://support.workflowmax.com/hc/en-us/categories/24490708460825-Use-WorkflowMax), [Extend WorkflowMax](https://support.workflowmax.com/hc/en-us/categories/24490708528153-Extend-WorkflowMax), [Reference library](https://support.workflowmax.com/hc/en-us/categories/24490711247897-Reference-library)

| Area | WorkflowCraft scope and acceptance criteria |
| --- | --- |
| Clients and sales | Add contacts, billing details and terms to the current client records. Model leads, quotes and optional items, then make conversion idempotent so accepting a quote twice cannot create a second job. Keep issued quote revisions and accepted amounts auditable. [Clients](https://support.workflowmax.com/hc/en-us/articles/24773379250073-About-clients), [Accept a quote](https://support.workflowmax.com/hc/en-us/articles/24773489499801-Accept-a-quote-or-estimate), [Quote revisions](https://support.workflowmax.com/hc/en-us/articles/24872390596121-Quotes-and-estimates-FAQs) |
| Job delivery | The board, status history and reusable task assignments are in place. Templates should copy independent job tasks, costs, phases, milestones and checklists. Staff allocation, deadlines, capacity and recurring jobs build on that structure. [Job Manager](https://support.workflowmax.com/hc/en-us/articles/24773450531481-About-job-manager), [Job templates](https://support.workflowmax.com/hc/en-us/articles/24773439752857-About-job-templates), [Job task fields](https://support.workflowmax.com/hc/en-us/articles/24773547845401-Add-tasks-to-a-job) |
| Time and rates | Next, add time against a specific job assignment, with daily or weekly entry, submit, approve and return. Separate staff cost from customer charge-out and snapshot both applied rates on an explicit transition. Test edits after submission, approval, and linkage to draft or issued invoices. Keep the planned overtime multiplier independent of ordinary-hours classification. Staff and client rate overrides are further parity work. [Rate hierarchy](https://support.workflowmax.com/hc/en-us/articles/24773393980825-About-custom-billing-rates), [Approval workflow](https://support.workflowmax.com/hc/en-us/articles/54858520905497-About-timesheet-approvals), [Timesheet editing](https://support.workflowmax.com/hc/en-us/articles/24872261215129-Edit-timesheets) |
| Expenses and purchasing | Track disbursements separately from labour, including cost, markup, billability and receipt. Add supplier and purchase order records. Reconcile receipts to costs without counting both the commitment and receipt as actual spend. [Costs](https://support.workflowmax.com/hc/en-us/articles/24872373465113-Set-up-your-costs), [Purchase orders](https://support.workflowmax.com/hc/en-us/articles/24773467070745-About-purchase-orders) |
| WIP and invoices | Preview approved, billable and unallocated time and expenses through an inclusive cutoff. A month-end run includes older unbilled work. Reserve selected source rows atomically when drafting, carry forward deselected rows, and keep billing adjustments separate from actual time. Support quoted progress and final billing, deposits, credits, and later accounting reconciliation. [Actual-cost progress invoices](https://support.workflowmax.com/hc/en-us/articles/24773561550873-Create-a-progress-invoice-for-actual-time-and-costs), [WIP batch billing](https://support.workflowmax.com/hc/en-us/articles/24872200278809-Create-invoices-in-WIP-manager), [Final quoted billing](https://support.workflowmax.com/hc/en-us/articles/24773555020313-Create-a-final-invoice-for-quoted-or-estimated-times-and-costs) |
| Leave and payroll | Keep requests and approvals separate from the payroll ledger. Use an idempotent accrual and usage journal. For staff covered by the Australian National Employment Standards, the accrual calculation must include eligible paid leave and distinguish paid leave, overtime and non-accruing absence. [WorkflowMax time off](https://support.workflowmax.com/hc/en-us/articles/59996091551513-Leave-Management-Time-Off), [Fair Work annual leave](https://www.fairwork.gov.au/leave/annual-leave), [Fair Work paid personal leave](https://www.fairwork.gov.au/leave/sick-and-carers-leave/paid-sick-and-carers-leave) |
| Reporting and documents | Reconcile estimated, actual, billable, invoiced and outstanding values to their underlying records. Expose those fields in permission-filtered reports and exports. Add custom fields, entity-specific templates, and email or scheduled delivery after report totals reconcile. [Report field reference](https://support.workflowmax.com/hc/en-us/articles/43351748808729-Report-builder-data-fields-reference-Standard-and-Premium), [Custom templates](https://support.workflowmax.com/hc/en-us/articles/24872390149273-Use-a-custom-print-template) |
| Administration and integrations | Expand roles to capability-level permissions. Verify that financial data is protected through exports and APIs as well as screens. Phase in imports, archives, search, email and notifications, then accounting sync with stable remote identifiers and retry-safe posting. Evaluate mobile, API and third-party integration equivalents separately. [Privileges](https://support.workflowmax.com/hc/en-us/articles/24872339607577-Privileges-and-permissions), [Xero interface](https://support.workflowmax.com/hc/en-us/articles/24773474581785-About-the-Xero-interface), [Extensions](https://support.workflowmax.com/hc/en-us/categories/24490708528153-Extend-WorkflowMax) |

## Per-staff leave and sign-in requirements

- Store an effective-dated annual entitlement per staff member and leave type, entered in days or hours. When entered in days, convert it using the staff member's configured ordinary hours per leave day. An entitlement already set for that employee is accrued against their own annual ordinary-hours schedule. For example, someone entitled to 15 days for a full year on their schedule accrues 7.5 days over half a year of qualifying service on the same schedule. Use the employee's applicable minimum and preserve rate changes and ledger history. [Fair Work annual leave](https://www.fairwork.gov.au/leave/annual-leave), [Fair Work paid personal leave](https://www.fairwork.gov.au/leave/sick-and-carers-leave/paid-sick-and-carers-leave)
- Use password plus a time-based code from an authenticator app, with single-use recovery codes. Require successful code confirmation at enrolment and before password-based sign-in grants access. Permit a registered passkey as a quick sign-in path with authenticator user verification required. Users should be able to register and revoke multiple passkeys. Treat each credential as trusted after enrolment and account for passkey providers that sync credentials across devices. Keep sensitive account changes behind recent verification. [Laravel Fortify](https://laravel.com/docs/13.x/fortify), [WebAuthn](https://www.w3.org/TR/webauthn-3/), [Passkey types](https://passkeys.dev/docs/reference/terms/)
- Authenticator codes and passkeys can run on the application and the user's device without SMS delivery or a paid authentication API. Production passkeys require HTTPS and a stable domain for the WebAuthn relying-party ID. Verify registration, sign-in, revocation and account recovery before enabling the feature for staff. Authentication currently uses a password. The leave ledger and upgraded sign-in flows are pending implementation.
