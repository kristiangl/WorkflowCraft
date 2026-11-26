# WorkflowCraft

WorkflowCraft is an operations workspace for tracking jobs, hours budgets and dated project updates. The first release includes authenticated access, an operations overview, the job directory, and the high-contrast office wallboard at `/dashboard/tv`.

Administrators and managers can create or edit jobs and change where they appear. Staff can browse jobs and add status updates. The board shows the latest update, and each job keeps a dated history with the author.

## Run locally

Requires PHP 8.2+ with mbstring, Composer, and PDO SQLite or MySQL. Composer checks additional package extensions, including GD and ZIP for PHPWord. The UI uses Blade, Livewire 3 with Alpine and a static stylesheet under `public/`. Node is unnecessary.

1. Run `composer install`.
2. Copy `.env.example` to `.env` and configure your database. For SQLite, create the empty file `database/database.sqlite`.
3. Run `php artisan key:generate` and `php artisan migrate`.
4. Run `php artisan workflow:admin your@email.example --name="Your Name"` to create an admin. To try sample jobs locally, run `php artisan db:seed --class=DemoSeeder` and sign in with `demo@workflowcraft.test` and `workflowcraft-local`.
5. Run `php artisan serve` and open [the local app](http://127.0.0.1:8000).

## Deploy on cPanel

Use cPanel Git Version Control to check out the repository. The deployment script expects Composer, rsync, and a compatible PHP CLI. Its default application directory is `~/workflowcraft`. You can configure the paths with `WORKFLOWCRAFT_DEPLOY_PATH`, `WORKFLOWCRAFT_PHP_BIN`, and `WORKFLOWCRAFT_COMPOSER_BIN` in the deployment process environment.

Create the application directory and copy `.env.example` to `.env` there before deploying. Configure `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql`, and the database credentials for MySQL or MariaDB. Generate an application key once with `php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'` and set `APP_KEY` to the result. Set the domain document root to the application directory's `public/` folder. Give the PHP process write access to `storage/` and `bootstrap/cache/`.

From cPanel's **Pull or Deploy** tab, select **Update from Remote**, then **Deploy HEAD Commit**. Run the administrator command on the host to create the first account. [cPanel Git deployment guide](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/)

The cPanel script installs PHP dependencies, runs migrations and caches the app configuration, routes and views. Back up the database before deploying migrations. Keep the local demo seeder out of production workflows.

## Current scope

Hours used are maintained on each job and power the hours budget bar in the overview and wallboard. Budget amounts and billing methods are recorded for future use. Job-level task rates, expenses, timesheets, leave and payroll, invoicing and document/report generation remain future modules.
