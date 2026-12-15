# Architecture

WorkflowCraft is a conventional Laravel 12 application with server-rendered Blade pages, Livewire 3 for the live job board and one small script per interactive page. There is no Node build.

## Stack

| Layer | Choice |
| --- | --- |
| Language and framework | PHP 8.2+, Laravel 12 |
| UI | Blade, Livewire 3 (with Alpine), one stylesheet `public/workflow.css`, vanilla scripts in `public/*.js` |
| Auth | Laravel Fortify (password, authenticator app, recovery codes) and `laravel/passkeys` |
| Database | SQLite by default. MySQL and MariaDB supported. |
| PDF | `barryvdh/laravel-dompdf` |
| Word | `phpoffice/phpword`, plus the in-house `DocxMerge` for templates |
| Money maths | `brick/math` for decimals |
| Font | Geist Sans, served locally |

## Layout

```
app/
  Actions/Fortify/        Password and profile actions for Fortify
  Http/Controllers/       One controller per area (jobs, invoices, timesheets, payroll…)
  Http/Middleware/        SelectOrganisation, RequireTwoFactor, RememberSignIn, CompletePendingUpdate
  Livewire/JobBoard.php   The live job list used by overview, jobs and wallboards
  Models/                 Eloquent models. Concerns/ holds the organisation scope and custom fields.
  Providers/              Fortify views, rate limiters, Livewire route
  Services/               Business logic (billing, payroll, imports, reports, templates, updater)
  Support/                SetupCode, ReleaseSignature
config/                   documents.php (LibreOffice), updates.php (release keys) plus Laravel defaults
database/migrations/      Schema, in dated order
deploy/                   Install, update, build and signing scripts
public/                   index.php, workflow.css, per-page scripts, fonts, brand assets
resources/views/          Blade templates by area
routes/web.php            All routes
routes/console.php        workflow:admin and workflow:password
tests/Feature/            The test suite
```

## Request flow

1. `CompletePendingUpdate` runs first on every request. If an in-app update left a `pending.json`, it finishes the update (migrate and leave maintenance mode, or roll back) before anything else loads.
2. Guests can reach setup (only while no account exists), login and the public wallboard.
3. Signed-in routes run through `auth`, `SelectOrganisation` and `RequireTwoFactor`.
4. `SelectOrganisation` picks the membership for the session's organisation, falling back to the user's first active one, and attaches it to the request. All role checks and the organisation scope read it.
5. Controllers authorise with small private methods (`canManageJobs()`, `organisationRole() === 'admin'`) and delegate to services.

A health check is served at `/up`.

## Multiple organisations

One installation holds many organisations. Isolation comes from one trait.

`BelongsToInstallationOrganisation` adds a global scope that filters every query by `Organisation::currentId()`, and fills `organisation_id` on create. Models that use it include clients, jobs, invoices, timesheet weeks, expenses, reports, templates, leave and payroll records.

`Organisation::currentId()` reads the membership attached to the request. Outside a request (console commands, seeders, tests) it throws unless you wrap the work in `Organisation::actingAs($id, fn () => …)` or call `Organisation::useByDefault($id)`. Tests do the latter in `TestCase`.

Organisation settings live in one JSON column, with defaults and types in `Organisation::SETTINGS`. Read them with `Organisation::option('key')` inside a request. Installation-wide settings (`remember_days`, `soffice_path`) are stored on the main organisation (`Organisation::DEFAULT_ID`).

Roles and pay rates are on `organisation_memberships`, not on the user.

## Money and numbers

- Invoice amounts are stored as **integer cents** (`amount_cents`, `unit_cents`, `gst_rate` as 0 or 10). GST is 10% of the taxable lines rounded half away from zero to the cent.
- Timesheet hours, pay rates and charge-out rates are decimals, calculated with `Brick\Math` and rounded half up.
- Expense amounts are decimals converted to cents when they become invoice lines.
- Each timesheet entry **snapshots** the pay rate and charge-out rate when created or when its job task changes. Reports and payroll read the snapshot, never the live rate.

## Concurrency and idempotency

Anything that allocates a number, reserves rows or posts a ledger runs in a transaction and takes a row lock:

- `Payroll::lockOrganisation()` locks the organisation row and serialises timesheet edits, reviews, leave and payroll changes for that organisation.
- Invoice creation locks the organisation, issues the next number from the organisation's sequence (skipping any in use), and claims each source row with a conditional `UPDATE … WHERE invoice_id IS NULL`. If a row was claimed first, the whole request fails safely.
- Draft invoices carry a UUID `request_key` so a repeated submit returns the first invoice.
- State transitions (approve, return, pay) use conditional updates that match the expected prior status, so two reviewers cannot both win.

Transactions pass an attempt count of 3 to ride out lock waits.

## Domain pieces worth knowing

| Piece | File | Notes |
| --- | --- | --- |
| Billing | `Services/InvoiceBilling.php` | `eligible()` selects approved, billable, uninvoiced rows. `create()` builds the draft. |
| Invoice totals | `Models/Invoice.php` | `totals()`, `balanceCents()`, `title()` |
| Documents | `Services/InvoiceDocument.php` | Chooses standard, designed or Word layout for PDFs and Word downloads |
| Template data | `Services/Templates/InvoiceTemplateData.php` | The field catalogue and per-invoice values |
| Word merge | `Services/Templates/DocxMerge.php` | Merge fields, switches and repeating regions in `.docx` |
| Layout builder | `Services/Templates/InvoiceLayout.php` | Sanitises a layout and renders it to HTML for DomPDF or the screen preview |
| Word to PDF | `Services/Templates/WordToPdf.php` | Finds and runs LibreOffice |
| Payroll | `Services/Payroll.php` | Locking, accrual and ledger posting |
| Reports | `Services/Reports/ReportCatalogue.php`, `ReportRunner.php` | Field definitions per type, then filter, sort, group, total |
| Exports | `Services/TableExport.php` | CSV, PDF and Word tables with document-template branding |
| WorkflowMax import | `Services/WorkflowMaxImport.php`, `WorkflowMaxTimeImport.php` | Idempotent, rollback-able preview, match-by-ID. API imports also resync: records whose `updated_at` is no later than `workflowmax_connections.last_synced_at` follow WorkflowMax (jobs overwritten, draft invoices rebuilt, issued invoices only move forward, open time entries updated) |
| Updater | `Services/Updates/Updater.php`, `ReleaseSwap.php` | In-app update steps and rollback |
| Release signatures | `Support/ReleaseSignature.php` | Ed25519 verification |

### Adding a report field

Add an entry to the type's list in `ReportCatalogue::fields()` with a label, a value type (`text`, `number`, `money` in cents, `hours` in minutes, `date`, `bool`) and a resolver. Eager-load whatever the resolver needs in `rows()`. Report builder and exports pick it up automatically.

### Adding an invoice template field

Add it to `InvoiceTemplateData::catalogue()` for the documentation and field check, and to the `fields` array in `build()` for the value. Update [Template merge fields](../reference/template-fields.md).

### Adding an organisation setting

Add a key and default to `Organisation::SETTINGS`, validate it in `SettingsController::update()`, add the control to `resources/views/settings/index.blade.php`, and document it in [Settings](../admin/settings.md).

## Security notes

- First-launch setup needs a one-time code outside `local`, written to private storage.
- Uploaded files (receipts, Word templates, logos, import ZIPs) are stored on the private `local` disk or read from the temporary upload, never under `public/`. Receipts download with `no-store` and `nosniff`.
- Release ZIPs are checked by SHA-256 and an Ed25519 signature before use. The ZIP installer rejects absolute paths, `..` segments, symlinks and oversized archives.
- Sensitive fields are removed from flashed input after validation errors.
- Rate limits cover setup, wallboard unlock, update checks and downloads, and import preview and run.
- Wallboard access is a password plus an HMAC cookie tied to the app key and the password, so changing either invalidates every screen.

## Frontend

Pages are server-rendered. Scripts in `public/` add behaviour to one page each: the timesheet entry form, report builder, invoice layout builder, import review, update steps, passkey enrolment and column toggles. They use no build step and no framework beyond Livewire's bundled Alpine.
