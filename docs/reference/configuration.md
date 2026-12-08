# Configuration and environment variables

WorkflowCraft reads `.env` in the application directory. Release ZIP installs create it for you. Edit it with care and keep it private, because it holds the application key and database credentials.

If configuration is cached (installations updated from the command line cache it), run `php artisan config:cache` after changing `.env`.

## Core

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_NAME` | `WorkflowCraft` | Name used in titles and email |
| `APP_ENV` | `local` | Use `production` on live sites. Outside `local`, first-launch setup needs the setup code. |
| `APP_KEY` | none | Encryption key. Generate once and never change it, or sessions, remembered sign-ins, 2FA secrets and passkeys break. |
| `APP_DEBUG` | `true` | Must be `false` in production. |
| `APP_URL` | `http://localhost` | The exact HTTPS origin in production. Passkeys depend on it. |
| `APP_LOCALE` | `en` | Language. |
| `BCRYPT_ROUNDS` | `12` | Password hashing cost. |

## Database

| Variable | Notes |
| --- | --- |
| `DB_CONNECTION` | `sqlite` (default) or `mysql` for MySQL and MariaDB. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL and MariaDB connection. SQLite uses `database/database.sqlite`, or an absolute path in `DB_DATABASE`. |

Keep a custom SQLite file outside the installation, or use the default location, so updates preserve it.

## Sessions and cache

| Variable | Default | Purpose |
| --- | --- | --- |
| `SESSION_DRIVER` | `database` | Where sessions live. |
| `SESSION_LIFETIME` | `480` | Minutes of inactivity before a session ends. |
| `SESSION_SECURE_COOKIE` | unset | Set `true` on HTTPS sites. |
| `SESSION_ENCRYPT` | `false` | Encrypt session data. |
| `CACHE_STORE` | `database` | Cache backend. |
| `QUEUE_CONNECTION` | `database` | Queue backend. WorkflowCraft does not require a queue worker for normal use. |

The "Keep me signed in" length is a setting in the app (**Settings → General → Security**), not an environment variable.

## Mail

Password reset emails need real mail settings. The default `MAIL_MAILER=log` writes messages to `storage/logs` instead of sending them.

| Variable | Example |
| --- | --- |
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST`, `MAIL_PORT` | `smtp.example.com`, `587` |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP credentials |
| `MAIL_SCHEME` | `null`, or `smtps` for implicit TLS |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender shown on reset emails |

Without mail, set passwords from the server with `php artisan workflow:password`.

## WorkflowCraft variables

| Variable | Used by | Purpose |
| --- | --- | --- |
| `WORKFLOWCRAFT_SOFFICE_BIN` | App | Full path to LibreOffice's `soffice`, to turn Word templates into PDFs. Overrides the setting in the app. |
| `WORKFLOWCRAFT_PRIVATE_PATH` | ZIP installer | Private application directory, outside every document root. Keep it stable. |
| `WORKFLOWCRAFT_BACKUP_PATH` | Updaters | Where backups are written. Default `~/workflowcraft-backups`. Must be outside the application directory. |
| `WORKFLOWCRAFT_REPOSITORY` | In-app updater, `update.sh` | GitHub repository to read releases from. Default `kristiangl/WorkflowCraft`. |
| `WORKFLOWCRAFT_RELEASE_TOKEN` | In-app updater | Read-only GitHub token for a private release repository. |
| `WORKFLOWCRAFT_RELEASE_API` | In-app updater | GitHub API base URL. Default `https://api.github.com`. |

## Deployment script variables

Set these in the process environment of the deployment, not in `.env`.

| Variable | Default | Purpose |
| --- | --- | --- |
| `WORKFLOWCRAFT_DEPLOY_PATH` | `~/workflowcraft` | Application directory the scripts update |
| `WORKFLOWCRAFT_PHP_BIN` | `/usr/local/bin/php` | PHP CLI |
| `WORKFLOWCRAFT_COMPOSER_BIN` | `/usr/local/bin/composer` | Composer |
| `WORKFLOWCRAFT_MYSQL_DUMP_BIN` | auto | `mysqldump` or `mariadb-dump`, if named differently |
| `WORKFLOWCRAFT_PRIVATE_RELEASES` | `0` | Set `1` so `update-zip.sh` downloads from a private repository with GitHub CLI |
| `WORKFLOWCRAFT_RELEASE_TAG` | set by `update.sh` | Version being installed |
| `WORKFLOWCRAFT_PREBUILT` | `0` | Set by the ZIP updater: the payload already includes dependencies |

## CI and release only

| Variable | Purpose |
| --- | --- |
| `WORKFLOWCRAFT_SIGNING_KEY` | Ed25519 secret key used by the release workflow to sign ZIPs. Held as a GitHub Actions secret. Never commit it. |

## File locations

| Path | Contents |
| --- | --- |
| `.env` | Configuration |
| `database/database.sqlite` | Default database |
| `storage/app/private/` | Uploads: expense receipts, Word templates, logos. Also `setup-code.txt` until setup completes. |
| `storage/logs/` | Application logs |
| `.workflowcraft-version` | Installed release tag (release installs) |
| `config/updates.php` | Trusted release-signing public keys |
| `config/documents.php` | LibreOffice setting |
