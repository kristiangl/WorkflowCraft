# Command-line tools

Run these from the application directory over SSH or the host's Terminal. Use the PHP version the site uses.

## WorkflowCraft commands

### Create an administrator

```sh
php artisan workflow:admin you@example.com --name="Your Name"
```

Prompts for a password (at least 12 characters, at most 72). Creates an active administrator in the installation's main organisation. The email must not already be used. Use it when nobody can sign in.

### Set a password

```sh
php artisan workflow:password you@example.com
```

Prompts for a new password (at least 12 characters). Use it when mail is not configured. It does not remove an authenticator app or passkey.

## Laravel commands you may need

| Command | When |
| --- | --- |
| `php artisan migrate` | Apply database changes in a Git or local install. Updaters run this for you. |
| `php artisan config:cache` | After editing `.env` on an installation that caches configuration |
| `php artisan config:clear` | To stop using cached configuration |
| `php artisan up` / `down` | Leave or enter maintenance mode |
| `php artisan db:seed --class=DemoSeeder` | Local demo data only. Never in production. |
| `php artisan test` | Run the test suite (development) |

## Deployment scripts

| Script | Purpose |
| --- | --- |
| `deploy/update-zip.sh vX.Y.Z` | Update a release ZIP installation from GitHub |
| `deploy/update.sh vX.Y.Z` | Update a Git installation to a tag |
| `deploy/cpanel.sh` | Run by cPanel's deploy hook (`.cpanel.yml`) |
| `deploy/build-zip.sh vX.Y.Z outdir` | Build the release ZIPs (used by CI) |
| `deploy/generate-signing-key.php` | Create a release-signing key pair |
| `deploy/sign-release.php` | Sign the application ZIP (used by CI) |
| `deploy/verify-release.php` | Verify a release signature |
| `deploy/snapshot.php` | Take the pre-update database snapshot |

See [Updates and backups](../admin/updates-and-backups.md) and [Releasing](../development/releasing.md).
