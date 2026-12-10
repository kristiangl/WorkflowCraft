# WorkflowCraft

WorkflowCraft is a self-hosted, open-source operations workspace for service businesses.

- Track jobs, task budgets and dated status notes on the dashboard and office wallboard. The office wallboard can also run on a shared screen without anyone signed in: turn it on under **Settings → General → Office wallboard**, set a password and a refresh interval (1–30 minutes, default 5), and open the address shown there on the screen. The screen asks for the password once and remembers it for about 400 days; changing the password locks every screen. It reloads only when the server answers, so a dropped connection leaves the board up, and it keeps the display awake where the browser allows. Each job has Information, Time, Financials and Expenses tabs: the Time tab lists timesheet and imported time with date, task, staff, source, billable and note filters, sortable columns that can be hidden, totals and CSV export; the Financials tab compares estimated, actual, charged-out, invoiced and ready-to-bill amounts per task and for costs, with budget use, payments and outstanding balances.
- Keep a client list with contact details, ABN, addresses and contacts. Managers can add and edit clients, contacts and addresses.
- Log time on weekly or fortnightly timesheets (**Settings → General → Time**) and submit timesheets and expenses for review. Each entry picks a job, then one of that job’s tasks, can be dated on any day (it goes on the timesheet covering that date), and can be dated later in the week unless an administrator turns future time off under **Settings → General → Time**; choosing **Leave** instead of a job requests annual, personal or unpaid leave from the same form, and the week shows leave beside the hours. A leave request can be cancelled until it is reviewed. Anyone who keeps their time in a calendar can paste the calendar’s private ICS link under **My account → Calendar** and pick a default task. The timesheet then shows that week’s events as faded cards: click one to fill the form with the job (matched from a job number in the event title or description), the default task, the date, the hours and the full event text as notes, check it, then add it. Nothing is imported until you add it, an added event is marked and can’t be added twice, all-day events are skipped. The link is stored encrypted, only public HTTPS addresses are fetched, and the events are cached for ten minutes unless you press Refresh. Reviewers set pay multipliers and leave-accrual flags, and can reopen approved weeks that are not invoiced or in a locked payroll period. Reviewers cannot approve their own time, expenses or leave while another reviewer exists, unless an administrator allows self-review under **Settings → General → Reviews** (useful for small teams).
- Bill approved time and expenses through a cutoff date, sweep outstanding entries at month end, or create fixed-fee milestone invoices. Drafts reserve source entries and support GST settings per line. Each organisation numbers its invoices in its own sequence. Approved invoices can be voided, which returns their entries to unbilled, and a payment recorded in error can be undone. Record full or part payments against approved invoices; an invoice is paid once its balance reaches zero, and removing a payment reopens it. Invoice PDFs and Word documents are client-ready: they are titled “Tax invoice” when they include GST and show the organisation’s ABN and address, the client’s postal address and contact, the job and order reference, payments received, the balance due and the payment instructions set under **Document templates**.
- Set each staff member's yearly leave entitlement and ordinary-hours basis. Payroll locking records pro-rata accrual, approved leave usage and snapshotted gross amounts. Payroll summaries cover gross amounts and leave balances. Tax withholding, superannuation and Single Touch Payroll are outside the current payroll workflow.
- Save named reports on invoices, time (timesheets and imported time), costs, jobs, clients and payments. Choose and order fields, set a date range (this month, this or last financial year, custom and more) and conditions matched all or any, sort, group with subtotals or total by month, share each report with chosen members (optionally letting them change the dates), and export as CSV, Word or PDF. Starter reports include outstanding invoices by job and time by staff.
- Brand Word and PDF exports per organisation with invoice, report and payroll title, footer and accent settings.
- Upload your own invoice layout as a Word document with merge fields. WorkflowMax invoice templates work unchanged, and every invoice, client, contact, job, custom-field and organisation field can be printed, with repeating rows for tasks, time entries, costs, lines and payments. Invoice Word downloads use the template. The full field list is under **Document templates**.
- Design invoice PDFs in the app with **Document templates → Invoice layout**. Build the page from blocks (columns, headings, text, label/value grids, item tables for tasks, time, costs, lines or payments, totals, dividers and page breaks), upload a logo, pick fonts, colours and margins, and preview against a real invoice before saving. The preview is a web page laid out as A4 sheets and follows your edits as you type, so it works in browsers without a PDF viewer; **Download PDF** makes the real PDF from the unsaved layout. Text uses the same fields as Word templates, written `{InvoiceNumber}` or `{InvoiceDate:d/m/Y}`, and a line whose fields are all empty is left out. Start from the **Letterhead invoice** or **Simple invoice** preset.
- Choose which layout invoice PDFs use under **Settings → Invoice PDFs**: the standard layout, the one designed in the app, or the uploaded Word template. The Word option needs LibreOffice on the server; an installation admin can enter its path there, or set `WORKFLOWCRAFT_SOFFICE_BIN` in `.env`, which takes priority. The path must point at LibreOffice's `soffice` program and is checked before it is saved.
- Create an organisation on first launch, invite team members, link existing accounts and switch organisations. Administrators change member roles and suspend or restore access. Accounts support email password resets, profile and password changes, authenticator-app verification and passkeys over HTTPS. “Keep me signed in” on the sign-in page lasts 30 days by default; an installation admin can change that, or turn it off, under **Settings → Security**. Sessions otherwise end after 8 hours idle (`SESSION_LIFETIME`, in minutes), and a form submitted after its session expired returns with what was typed instead of showing “Page expired”.
- Preview a WorkflowMax export and import clients, contacts, jobs, tasks, invoices, payments, job costs, custom fields and historical time. Importing again adds only what is missing.

## Documentation

The [knowledge base](docs/README.md) covers installing, using and administering WorkflowCraft, plus reference pages and developer notes. Good places to start:

- [Installation](docs/getting-started/installation.md) and [first launch](docs/getting-started/first-launch.md)
- [Roles and permissions](docs/reference/roles-and-permissions.md)
- [Invoicing](docs/guides/invoicing.md) and [leave and payroll](docs/guides/leave-and-payroll.md)
- [Troubleshooting](docs/admin/troubleshooting.md) and the [FAQ](docs/reference/faq.md)
- [Contributing](CONTRIBUTING.md)

## Screenshots

The dashboard and office wallboard below use fictional records from the local demo seeder.

![Operations dashboard with dummy jobs](docs/screenshots/dashboard.jpg)

![Office wallboard with dummy jobs](docs/screenshots/wallboard.jpg)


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
6. Run the test suite with `php artisan test`. GitHub Actions runs it on every push to `main`, every pull request and before each release is published.

## Install from a release ZIP

Use a dedicated domain or subdomain on an Apache/PHP host with PHP 8.2+, ZIP, mbstring, and PDO SQLite. The PHP process must be able to create a private directory in the hosting account. Git, Composer, and Node are unnecessary for this installation path.

1. In [GitHub Releases](https://github.com/kristiangl/WorkflowCraft/releases), download **workflowcraft-install.zip** from a published release. Choose the named asset rather than GitHub’s automatically generated source ZIP.
2. Upload the ZIP with your host’s file manager. Extract its contents directly into the empty document root for the domain. Enable hidden-file display and check that `.htaccess` was extracted beside `index.php`. Remove the outer ZIP after extraction.
3. Open the domain. Enter its HTTPS origin, such as `https://work.example.com`. The installer prepares the application, generates its key and creates a SQLite database in a private directory outside the web root.
4. Complete the organisation wizard to create the first administrator. The wizard asks for a setup code from `storage/app/private/setup-code.txt` inside the private application directory, which you can open with the host’s file manager once hidden files are shown. The code stops a stranger who finds the fresh site first from claiming it.

On a typical cPanel account the private directory is a hidden `.workflowcraft-…` directory in the account home. A hosting administrator can set `WORKFLOWCRAFT_PRIVATE_PATH` to a dedicated path outside every domain’s document root. Keep it stable after installation. If the host restricts PHP to the document root, request a private writable path or use the manual installation with a `public/` document root.

### Update a ZIP installation

Use the host’s Terminal or SSH from the private application directory:

```sh
bash deploy/update-zip.sh v0.3.1
```

Choose a newer published version. The command downloads the prebuilt payload, checks its SHA-256 receipt, signature and version, then runs the backup-first updater. The host needs Bash, PHP CLI, rsync, tar, unzip, flock and a downloader. For a private source repository, authenticate GitHub CLI with read access and set `WORKFLOWCRAFT_PRIVATE_RELEASES=1`. For public releases the downloader is curl.

The script updates the private application. The entry point and Apache rules in the public root are stable. If a release explicitly changes those files, refresh them from its installer ZIP after the private update succeeds.

### Update from inside WorkflowCraft

Administrators of the installation’s first organisation can open **Settings → Updates**. The page shows the installed version and the latest GitHub release with its notes, and installs it with one button. The browser does the work in short steps, so hosts with tight PHP time limits still work:

1. Download the release and check its SHA-256 checksum and its Ed25519 signature against the keys built into the installed version.
2. Extract the files into a staging folder beside the private application directory.
3. Enter maintenance mode, snapshot the SQLite database, move `.env`, `storage/` and the database into the new release and swap the folders.
4. The first request served by the new version runs the database migrations and leaves maintenance mode. If a migration fails, the previous version and database snapshot are restored automatically and the page explains what happened.

When the release repository is private, create a GitHub fine-grained personal access token limited to that repository with read-only **Contents** access, and add it to the installation’s `.env` as `WORKFLOWCRAFT_RELEASE_TOKEN=…`. If the installation caches its configuration (installations updated from the command line do), run `php artisan config:cache` afterwards.

Each update keeps the previous application folder and database snapshot under `workflowcraft-backups` beside the application directory, or `WORKFLOWCRAFT_BACKUP_PATH`. Delete old backups when you no longer need them. In-app updates need PHP sodium and ZIP, a SQLite database, and write access to the application directory and its parent. MySQL, MariaDB and Git-checkout installations keep using the command-line updaters. An installation reaches the in-app updater by updating to the first release that includes it from the command line once.

If the site stays unavailable after an update, open the newest backup folder in the host’s file manager. Rename the live application directory out of the way, move the backup’s `application` folder into its place and copy the backup’s `database.sqlite` over `database/database.sqlite`.

### Release signing

Releases are signed in GitHub Actions. Both the in-app updater and `deploy/update-zip.sh` refuse a release whose signature does not match a key trusted by the installed version. To set signing up, or to rotate the key:

1. On a trusted machine with PHP, run `php deploy/generate-signing-key.php`.
2. Add the secret key as the repository’s Actions secret `WORKFLOWCRAFT_SIGNING_KEY`. Never commit it.
3. Add the public key to `public_keys` in `config/updates.php` and commit it. During a rotation, keep the old public key listed for at least one release so installations can still verify the update that brings the new key.

The release workflow fails without the secret, or when the secret does not match a committed public key.

To publish a release, open the repository’s **Actions** tab, choose **Publish installation ZIP**, select **Run workflow** on `main` and enter the new version, such as `v0.4.0`. The workflow runs the tests, builds and signs the ZIPs, smoke-tests the installer, then creates the tag and publishes the release. Pushing a version tag from Git still works too.

## Alternative deployment with cPanel Git Version Control

Use cPanel Git Version Control to check out the repository. The deployment script expects Composer, rsync, and a compatible PHP CLI. Its default application directory is `~/workflowcraft`. You can configure the paths with `WORKFLOWCRAFT_DEPLOY_PATH`, `WORKFLOWCRAFT_PHP_BIN`, and `WORKFLOWCRAFT_COMPOSER_BIN` in the deployment process environment.

Create the application directory and copy `.env.example` to `.env` there before deploying. Configure `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql`, and the database credentials for MySQL or MariaDB. Generate an application key once with `php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'` and set `APP_KEY` to the result. Set the domain document root to the application directory's `public/` folder. Give the PHP process write access to `storage/` and `bootstrap/cache/`.

From cPanel's **Pull or Deploy** tab, select **Update from Remote**, then **Deploy HEAD Commit**. Open the domain and complete the first-launch wizard. [cPanel Git deployment guide](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/)

The cPanel script installs PHP dependencies, runs migrations and caches configuration, routes and views. Existing installations are backed up automatically before changes. Keep the local demo seeder out of production workflows.

## Updates and automatic backups

Production ZIP updates use the release updater described above. The alternative Git update workflow needs PHP CLI, Composer, Git, Bash, rsync, tar, and flock. MySQL or MariaDB installations also need a compatible `mysqldump` or `mariadb-dump` binary. Set `WORKFLOWCRAFT_MYSQL_DUMP_BIN` to its path if it is named differently. Keep the application in a dedicated directory and its persistent application files under `storage/`. Keep custom SQLite files outside the installation, or use `database/database.sqlite`.

To install a [GitHub release tag](https://github.com/kristiangl/WorkflowCraft/tags), connect over SSH and run from the installed application directory:

```sh
bash deploy/update.sh v0.1.0
```

Use the exact version you intend to install. The script fetches that tag and prints its commit. The command targets the same application directory as cPanel; set `WORKFLOWCRAFT_DEPLOY_PATH` if using a custom path. Use `WORKFLOWCRAFT_REPOSITORY` for a trusted fork. The command refuses to replace an already-installed release tag with the same or an older version. cPanel deployments use the same backup and update script. Pick a single update workflow for an installation to keep its version marker meaningful.

Before an existing installation changes, WorkflowCraft enters maintenance mode and writes a private backup under `~/workflowcraft-backups` or `WORKFLOWCRAFT_BACKUP_PATH`. Each complete backup contains a database export, an archive of the previous installation (including `.env`, dependencies, and uploaded files under `storage/`), and a `complete` marker. Database backups use a consistent SQLite snapshot or a transactional MySQL/MariaDB dump. Stop external workers and other database writers during updates. Ensure the backup disk has space and protect backups as carefully as the live installation.

A failed backup aborts the update before application files are changed. If an update fails after copying files begins, the installation stays in maintenance mode. For recovery, take the server out of rotation, verify the reported backup has a `complete` marker, and restore its files into a clean installation directory. Restore the matching database into an empty database using the appropriate database client, update `.env` if the restored location differs, clear cached configuration, verify the restored application, and run `php artisan up`. For SQLite, restore from the separate `database.sqlite` snapshot. Keep copies of backups according to your retention needs.

## Roadmap

- **Multiple organisations** are available. Administrators can create organisations and separate email accounts. An existing account can accept invitations and switch workspaces. Roles and base pay rates are per membership.
- **Custom fields and layouts**. Add typed organisation-defined fields and support for uploaded Word layouts.

## First launch and WorkflowMax import

A fresh installation opens the setup wizard. The first step creates the organisation and signs in its first administrator. The next step lets the administrator add staff and managers, then use the optional WorkflowMax import under **Settings → Import**. People, roles and pay rates are under **Settings → Organisation**. Administrators can create additional organisations and invite existing accounts by email; anyone can switch organisation from **My account → Organisations**, the Organisation tab, or by clicking the organisation name at the top of any page.

Outside the `local` environment the first step asks for a one-time setup code. WorkflowCraft writes it to `storage/app/private/setup-code.txt` in the application directory when the setup page first opens, and deletes it once the administrator exists. The browser setup route closes once an account exists. After setup, click your name at the bottom of the sidebar to open **My account**: the profile, links to your timesheet and leave, **Sign-in security** for the password, authenticator app and passkeys, and **Organisations**.

The sidebar groups pages into Overview, Jobs, Clients, Timesheets (my timesheet, review queue, leave), Finance (invoices, payroll), Reports and Settings. Settings has tabs for General, Organisation, Task catalogue, Document templates, Import and Updates.

Admins set the organisation’s details and preferences under **Settings → General**: ABN, address and timezone (which decides “today”); invoice and job numbering with prefix, padding and next number, where the prefix can include {FY} for the financial year, {YYYY} or {YY}; payment terms that set default due dates; the payment advice heading and details printed on invoices; whether timesheet notes appear on invoice lines; a job state to move jobs to once invoiced; the cost markup used when a cost has no charge-out amount; rounding time entries up to 5–30 minutes; showing time as 1.50 or 1:30; a WIP lock date for time and costs and a period lock date for invoices; and requiring every member to use an authenticator app or passkey. Every invoice page has an in-browser preview laid out like the PDF, with a link to download the PDF itself.

Password reset emails need working mail settings (`MAIL_MAILER`, `MAIL_HOST` and related values) in `.env`. Without them, the host operator can set a password over SSH with `php artisan workflow:password person@example.com`.

On the team page administrators change roles, suspend or restore a member’s access and cancel pending invitations. Suspending keeps the person’s time, leave and pay history. Administrators cannot change their own access, so another administrator has to do it.

The administrator can select a WorkflowMax by BlueRock organisation-export ZIP and preview it before importing. The preview runs the whole import and rolls it back, so its counts and warnings are exactly what the import will do. The import brings in:

- Clients with their contact details, ABN, ACN, addresses, contacts and other client fields. TFNs are deliberately left out.
- Jobs with descriptions, categories, client contacts, order numbers, start, due and completed dates, managers, budgets, phases, team members and job notes.
- The task catalogue, job tasks with estimates, rates, billability and completion, and staff allocations.
- Custom fields and their client and job values.
- Invoices with their original WorkflowMax numbers, task and cost lines (including credits), GST exactly as issued, draft, unpaid, paid and cancelled states, and every payment.
- Job costs. Costs an invoice billed are linked to that invoice so they are never billed again. Billable costs no invoice billed wait for review on the job’s expenses page.
- Historical time, matched to members by email.

The preview lists every WorkflowMax staff member, matched to a member by email where possible. For each person choose **Assign to member**, **Create staff member** or **Don’t import**; select many people at once and apply an action to all of them, filter to people needing a choice, or search. Created staff get a staff account with their WorkflowMax name, email and base rate, and set a password with “Forgot password”; people WorkflowMax lists as no longer working are created with access suspended. An email already used by an account in another organisation is not duplicated: invite that account from the team page, then assign it. Choices are saved for later imports and the separate historical time import. The import can run again with the same or a newer export. Records already in WorkflowCraft, including those from earlier core-only imports, are matched by WorkflowMax ID, client name, job number or task name. Only missing records and empty fields are added, so changes made in WorkflowCraft are kept. Lead stages and accounting-export settings have no counterpart in WorkflowCraft and are skipped. ZIPs are parsed from temporary uploads and are never extracted into the application directories. The ZIP limit is 20 MiB and the host must allow uploads of that size to use the full limit.

**Import historical time** remains available for importing time on its own.

To import again from scratch, use **Reset imported data** on the import page. It removes the organisation’s clients, contacts, jobs, tasks, timesheets, imported time, expenses and receipts, invoices, payments and custom fields, and keeps accounts, team members, pay rates, leave, settings and document templates. It asks for the password and the organisation name, saves a copy of a SQLite database to the backup folder first, and is unavailable once a payroll period has been locked.

## Current scope

The overview and wallboard use starting hours plus approved timesheet hours from the optional cutover date. Existing jobs retain their previous manual total until a date is set. Enter only hours from before the chosen date in Starting hours. Set starting hours to zero to count a job entirely from timesheets. The job billing method controls which invoice workflow is available.

### Reusable tasks and job rates

Administrators and managers can create, edit, and archive reusable work in **Settings → Task catalogue**. On a job, use **Job tasks** to add assignments with optional labels and hours estimates, then mark them complete from the assignment details. A label can distinguish repeated uses of the same work on one job. Staff can see assignments and estimates. Charge-out rates are visible to administrators and managers.

A job task inherits the catalogue charge-out rate unless it has an explicit override, including a deliberate zero. Non-billable tasks have a zero effective charge-out rate. Archiving removes a catalogue task from the assignment picker and keeps existing assignments visible. Rates displayed here are current configuration. Timesheets store their applied pay and billing rates separately.

### Weekly timesheets

Open **Timesheets** to log hours against an open job task, see daily totals and submit a Monday-to-Sunday week for review. Confirm or correct hours before submitting. A manager or administrator can approve the week or return it with a note. Returned weeks become editable. Submitted and approved weeks are locked.

Administrators can set each user's base pay rate under **Organisation**. An entry captures the staff pay rate and the task's effective charge-out rate. Changes to the hours or notes keep those rates. Changing the selected job task captures current rates. The pay multiplier applies to labour cost and can also be applied to charge-out. Approved time is recorded on timesheets. Managers can review submitted weeks and find currently approved or returned weeks in the review queue. Payroll includes approved eligible time and leave. Time-and-materials invoices include approved billable time and expenses. Time imported from WorkflowMax shows on each person's weekly timesheet with their other time; time from before the switch-over date (**Settings → Import**) is read-only history, and time on or after it becomes normal entries to edit, submit, pay and invoice.


## WorkflowMax reference and implementation sequence

The feature map uses the public help centre for the current BlueRock product. The public English index listed 509 articles across 144 sections on 26 November 2026. The map uses the index for coverage and the linked articles for detailed workflow rules. [Use WorkflowMax](https://support.workflowmax.com/hc/en-us/categories/24490708460825-Use-WorkflowMax), [Extend WorkflowMax](https://support.workflowmax.com/hc/en-us/categories/24490708528153-Extend-WorkflowMax), [Reference library](https://support.workflowmax.com/hc/en-us/categories/24490711247897-Reference-library)

| Area | WorkflowCraft scope and acceptance criteria |
| --- | --- |
| Clients and sales | Add contacts, billing details and terms to the current client records. Model leads, quotes and optional items, then make conversion idempotent so accepting a quote twice cannot create a second job. Keep issued quote revisions and accepted amounts auditable. [Clients](https://support.workflowmax.com/hc/en-us/articles/24773379250073-About-clients), [Accept a quote](https://support.workflowmax.com/hc/en-us/articles/24773489499801-Accept-a-quote-or-estimate), [Quote revisions](https://support.workflowmax.com/hc/en-us/articles/24872390596121-Quotes-and-estimates-FAQs) |
| Job delivery | The board, status history and reusable task assignments are in place. Templates should copy independent job tasks, costs, phases, milestones and checklists. Staff allocation, deadlines, capacity and recurring jobs build on that structure. [Job Manager](https://support.workflowmax.com/hc/en-us/articles/24773450531481-About-job-manager), [Job templates](https://support.workflowmax.com/hc/en-us/articles/24773439752857-About-job-templates), [Job task fields](https://support.workflowmax.com/hc/en-us/articles/24773547845401-Add-tasks-to-a-job) |
| Time and rates | Weekly time attaches to a job assignment and supports submission, approval and return. Entry snapshots preserve both rates. Ordinary-hours classification is independent of the pay multiplier. Staff and client rate overrides are further parity work. [Rate hierarchy](https://support.workflowmax.com/hc/en-us/articles/24773393980825-About-custom-billing-rates), [Approval workflow](https://support.workflowmax.com/hc/en-us/articles/54858520905497-About-timesheet-approvals), [Timesheet editing](https://support.workflowmax.com/hc/en-us/articles/24872261215129-Edit-timesheets) |
| Expenses and purchasing | Track disbursements separately from labour, including cost, markup, billability and receipt. Add supplier and purchase order records. Reconcile receipts to costs without counting both the commitment and receipt as actual spend. [Costs](https://support.workflowmax.com/hc/en-us/articles/24872373465113-Set-up-your-costs), [Purchase orders](https://support.workflowmax.com/hc/en-us/articles/24773467070745-About-purchase-orders) |
| WIP and invoices | Preview approved, billable and unallocated time and expenses through an inclusive cutoff. A month-end run includes older unbilled work. Reserve selected source rows atomically when drafting, carry forward deselected rows, and keep billing adjustments separate from actual time. Support quoted progress and final billing, deposits, credits, and later accounting reconciliation. [Actual-cost progress invoices](https://support.workflowmax.com/hc/en-us/articles/24773561550873-Create-a-progress-invoice-for-actual-time-and-costs), [WIP batch billing](https://support.workflowmax.com/hc/en-us/articles/24872200278809-Create-invoices-in-WIP-manager), [Final quoted billing](https://support.workflowmax.com/hc/en-us/articles/24773555020313-Create-a-final-invoice-for-quoted-or-estimated-times-and-costs) |
| Leave and payroll | Keep requests and approvals separate from the payroll ledger. Use an idempotent accrual and usage journal. For staff covered by the Australian National Employment Standards, the accrual calculation must include eligible paid leave and distinguish paid leave, overtime and non-accruing absence. [WorkflowMax time off](https://support.workflowmax.com/hc/en-us/articles/59996091551513-Leave-Management-Time-Off), [Fair Work annual leave](https://www.fairwork.gov.au/leave/annual-leave), [Fair Work paid personal leave](https://www.fairwork.gov.au/leave/sick-and-carers-leave/paid-sick-and-carers-leave) |
| Reporting and documents | Reconcile estimated, actual, billable, invoiced and outstanding values to their underlying records. Expose those fields in permission-filtered reports and exports. Add custom fields, entity-specific templates, and email or scheduled delivery after report totals reconcile. [Report field reference](https://support.workflowmax.com/hc/en-us/articles/43351748808729-Report-builder-data-fields-reference-Standard-and-Premium), [Custom templates](https://support.workflowmax.com/hc/en-us/articles/24872390149273-Use-a-custom-print-template) |
| Administration and integrations | Expand roles to capability-level permissions. Verify that financial data is protected through exports and APIs as well as screens. Phase in imports, archives, search, email and notifications, then accounting sync with stable remote identifiers and retry-safe posting. Evaluate mobile, API and third-party integration equivalents separately. [Privileges](https://support.workflowmax.com/hc/en-us/articles/24872339607577-Privileges-and-permissions), [Xero interface](https://support.workflowmax.com/hc/en-us/articles/24773474581785-About-the-Xero-interface), [Extensions](https://support.workflowmax.com/hc/en-us/categories/24490708528153-Extend-WorkflowMax) |

## Per-staff leave and sign-in requirements

- Store an effective-dated annual entitlement per staff member and leave type, entered in days or hours. When entered in days, convert it using the staff member's configured ordinary hours per leave day. An entitlement already set for that employee is accrued against their own annual ordinary-hours schedule. For example, someone entitled to 15 days for a full year on their schedule accrues 7.5 days over half a year of qualifying service on the same schedule. Use the employee's applicable minimum and preserve rate changes and ledger history. [Fair Work annual leave](https://www.fairwork.gov.au/leave/annual-leave), [Fair Work paid personal leave](https://www.fairwork.gov.au/leave/sick-and-carers-leave/paid-sick-and-carers-leave)
- **Authenticator app and passkeys are available.** The account security page lets a user enrol an authenticator app, save single-use recovery codes, and add or remove passkeys. A confirmed authenticator is required for subsequent password sign-ins. A verified passkey can sign in on its own. [Laravel Fortify](https://laravel.com/docs/13.x/fortify), [WebAuthn](https://www.w3.org/TR/webauthn-3/)
- Both methods run without SMS or a paid authentication API. Set APP_URL to the exact HTTPS origin for production passkeys, and keep the production domain and application key stable. Passkeys require support for the native WebAuthn JSON API. Use the password and authenticator route where a browser lacks that support.

## License

WorkflowCraft is available under the [MIT License](LICENSE).
