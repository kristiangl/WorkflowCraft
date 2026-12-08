# Testing

## Running the tests

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

`composer test` clears cached configuration first and runs the same suite. To run part of it:

```sh
php artisan test tests/Feature/InvoiceTest.php
php artisan test --filter=month_end
```

Tests use an in-memory SQLite database, array cache and sessions, and the array mail driver (see `phpunit.xml`). They need PHP extensions `mbstring`, `gd`, `zip`, `pdo_sqlite` and `sodium`.

## Continuous integration

`.github/workflows/tests.yml` runs the suite on PHP 8.2 and 8.3 for every push to `main` and every pull request. The release workflow runs it again before building. A change that does not pass should not be merged.

## What is covered

| Area | Test file |
| --- | --- |
| Jobs, status updates, overview | `WorkflowTest`, `JobPagesTest` |
| Task catalogue and job rates | `TaskCatalogueTest` |
| Timesheets and approval | `TimesheetTest`, `ReviewSafeguardsTest` |
| Expenses | `JobExpenseTest` |
| Invoices, billing, payments | `InvoiceTest`, `ClientsPaymentsAndResetTest` |
| Invoice layout builder | `InvoiceLayoutTest` |
| Word templates | `WordTemplateTest` |
| Leave and payroll | `PayrollTest` |
| Reports | `ReportTest` |
| Settings | `SettingsTest` |
| Wallboard | `WallboardTest` |
| Sign-in, security, remember me | `AccountManagementTest`, `AccountSecurityTest`, `RememberSignInTest` |
| Organisations and switching | `OrganisationMembershipTest`, `OrganisationSwitchingTest` |
| First-launch setup | `SetupTest` |
| WorkflowMax import | `FullWorkflowMaxImportTest`, `HistoricalTimeImportTest` |
| In-app updater | `UpdaterTest` |

## Writing tests

- Put feature tests in `tests/Feature` and use `RefreshDatabase`.
- `TestCase` sets the default organisation, so arranging records with models works outside a request. Requests still resolve their own organisation from the signed-in user's membership. To test a second organisation, create it and act as a user with a membership in it.
- Create users with `User::factory()->create(['role' => 'manager'])`. The factory turns the `role` and `base_pay_rate` attributes into an accepted membership in the main organisation. Leave `role` out for staff.
- `tests/Concerns/WorkflowMaxExport.php` builds sample export ZIPs for import tests.
- Test authorisation as well as the happy path. Each controller action should have a case showing staff cannot do what only managers or administrators can.
- For anything that allocates numbers or reserves rows, test the repeat and conflict paths, not only the first call.
- When you fix a bug, add the failing test first.

## Manual checks before a release

- Fresh install from the built `workflowcraft-install.zip` reaches the setup page (the release workflow smoke-tests this).
- Update a previous release in the browser and from the command line.
- Print an invoice with the standard layout, a designed layout and an uploaded Word template.
- Run payroll lock on a period with leave.
- Open `/.env` on the installed site and confirm a 404.
