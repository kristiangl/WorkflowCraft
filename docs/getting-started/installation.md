# Installation

There are three ways to install WorkflowCraft. Pick one per installation and stick with it, because each keeps its own version marker.

| Method | Best for | Database | In-app updates |
| --- | --- | --- | --- |
| [Release ZIP](#release-zip-recommended) | Shared hosting and most small businesses | SQLite | Yes |
| [cPanel Git deployment](#cpanel-git-deployment) | Hosts with cPanel Git Version Control, or MySQL/MariaDB needs | MySQL, MariaDB or SQLite | No, use the command line |
| [Local development](#local-development) | Trying it out or working on the code | SQLite | No |

## Requirements

- PHP 8.2 or newer with `mbstring`, `gd`, `zip` and `pdo_sqlite` (or `pdo_mysql`). `sodium` is needed for in-app updates.
- An HTTPS domain or subdomain for production. Passkeys need HTTPS and a stable domain.
- Optional: LibreOffice on the server, only to turn an uploaded Word invoice template into a PDF.
- Optional: working outbound mail settings, for password reset emails.

Use a dedicated domain or subdomain. Do not install into a folder of another site.

## Release ZIP (recommended)

This needs Apache with PHP. No Git, Composer or Node is required.

1. On [GitHub Releases](https://github.com/kristiangl/WorkflowCraft/releases), download **workflowcraft-install.zip** from a published release. Use that named file, not GitHub's automatic source ZIP.
2. Upload it with the host's file manager and extract it directly into the empty document root of the domain. Turn on hidden files and confirm `.htaccess` sits beside `index.php`. Delete the outer ZIP afterwards.
3. Open the domain and enter its HTTPS origin, for example `https://work.example.com`. The installer unpacks the application, generates its key and creates a SQLite database in a private directory outside the web root.
4. Continue to the [first launch wizard](first-launch.md). It asks for a setup code from `storage/app/private/setup-code.txt` inside the private directory.

### Where the private directory is

On a typical cPanel account it is a hidden `.workflowcraft-…` folder in the account home. A hosting administrator can choose another location by setting `WORKFLOWCRAFT_PRIVATE_PATH` to a path outside every document root. Keep it the same after installation. If the host limits PHP to the document root, ask for a private writable path or use the cPanel method with a `public/` document root.

### What the ZIP installer checks

The installer verifies the bundled application ZIP against its SHA-256 receipt before extracting, refuses unsafe paths and oversized archives, and refuses a private directory inside the web root.

## cPanel Git deployment

Use this when you want MySQL or MariaDB, or already deploy from Git.

1. Create the application directory (default `~/workflowcraft`) and copy `.env.example` to `.env` there.
2. Edit `.env`: `APP_ENV=production`, `APP_DEBUG=false`, your HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql` and the database credentials.
3. Generate a key once and set `APP_KEY` to the result:

   ```sh
   php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'
   ```

4. Point the domain's document root at the application's `public/` folder. Give PHP write access to `storage/` and `bootstrap/cache/`.
5. In cPanel Git Version Control, clone the repository. On the **Pull or Deploy** tab choose **Update from Remote**, then **Deploy HEAD Commit**. `.cpanel.yml` runs `deploy/cpanel.sh`.
6. Open the domain and complete the first launch wizard.

`deploy/cpanel.sh` installs dependencies, runs migrations and caches configuration, routes and views. It needs Composer, rsync, a compatible PHP CLI and `flock`. Set `WORKFLOWCRAFT_DEPLOY_PATH`, `WORKFLOWCRAFT_PHP_BIN` and `WORKFLOWCRAFT_COMPOSER_BIN` if your paths differ from the defaults. Every deployment onto an existing installation takes a backup first. See [Updates and backups](../admin/updates-and-backups.md).

Never run the demo seeder in production.

## Local development

```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate
php artisan serve
```

Open <http://127.0.0.1:8000> and complete the wizard. In the `local` environment the setup code is not required.

To load fictional sample jobs instead of running the wizard:

```sh
php artisan db:seed --class=DemoSeeder
```

Then sign in as `demo@workflowcraft.test` with the password `workflowcraft-local`. Do not use these credentials anywhere public.

Run the tests with `php artisan test`. See [Testing](../development/testing.md).

## After installing

- Complete [First launch](first-launch.md).
- Set the organisation details, numbering and security options in [Settings](../admin/settings.md).
- Set up mail if you want password reset emails. See [Configuration](../reference/configuration.md#mail).
- Decide where backups live and read [Updates and backups](../admin/updates-and-backups.md).
