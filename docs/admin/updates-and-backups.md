# Updates and backups

There are three update paths. Pick the one that matches how you installed and stay on it. Mixing them makes the version marker meaningless.

| Installed by | Update with |
| --- | --- |
| Release ZIP | The in-app updater, or `deploy/update-zip.sh` |
| cPanel Git deployment | `deploy/update.sh vX.Y.Z`, or cPanel **Deploy HEAD Commit** |
| Local checkout | `git pull` and `composer install` |

## In-app updates

Administrators of the **main organisation** open **Settings → Updates**. The page asks for your password, shows the installed version and the latest GitHub release with its notes, and installs it with one button. The browser does the work in short steps, so hosts with tight PHP time limits still work.

1. **Download** the release. Its SHA-256 checksum and Ed25519 signature are checked against the keys built into the installed version.
2. **Extract** into a staging folder beside the private application directory.
3. **Install**: enter maintenance mode, snapshot the SQLite database, move `.env`, `storage/` and the database into the new release and swap the folders.
4. The first request served by the new version runs migrations and leaves maintenance mode. If a migration fails, the previous version and database snapshot are restored automatically and the page explains what happened.

### Requirements

In-app updates need all of these. The Updates page lists any that are missing:

- PHP `sodium` and `zip` extensions.
- A SQLite database. MySQL and MariaDB installs use the command-line updaters.
- A release installation (a `.workflowcraft-version` file exists), not a Git checkout. If you installed another way, update once from the command line to reach a release that includes the updater.
- Write access to the application directory and its parent folder.
- A backup folder outside the application folder.
- At least one trusted signing key in the installed version.

### Private release repositories

If releases come from a private repository, create a GitHub fine-grained personal access token limited to that repository with read-only **Contents** access. Add it to `.env`:

```
WORKFLOWCRAFT_RELEASE_TOKEN=github_pat_…
```

If the installation caches configuration, run `php artisan config:cache` afterwards. Use `WORKFLOWCRAFT_REPOSITORY` to follow a trusted fork.

## Updating a ZIP installation from the command line

From the private application directory, over SSH or the host's Terminal:

```sh
bash deploy/update-zip.sh v0.3.1
```

Use a newer published version. The script downloads the prebuilt payload, checks its SHA-256 receipt, signature and version, then runs the backup-first updater. The host needs Bash, PHP CLI, rsync, tar, unzip, flock and a downloader (curl, or GitHub CLI for private repositories with `WORKFLOWCRAFT_PRIVATE_RELEASES=1`).

The script updates the private application only. The entry point and Apache rules in the public root are stable. If a release says it changed them, refresh them from its installer ZIP after the update succeeds.

## Updating a Git installation

To install a specific tagged release, connect over SSH and run from the application directory:

```sh
bash deploy/update.sh v0.1.0
```

It fetches that exact tag, prints its commit and refuses to install the same or an older version. Set `WORKFLOWCRAFT_DEPLOY_PATH` for a non-default path and `WORKFLOWCRAFT_REPOSITORY` for a trusted fork. cPanel deployments use the same script and backup.

The command-line updaters need PHP CLI, Composer, Git, Bash, rsync, tar and flock. MySQL and MariaDB installs also need `mysqldump` or `mariadb-dump`. If it has another name, set `WORKFLOWCRAFT_MYSQL_DUMP_BIN`.

## Backups

Before an existing installation changes, WorkflowCraft enters maintenance mode and writes a private backup. Each one contains:

- a database export (a consistent SQLite snapshot, or a transactional MySQL/MariaDB dump)
- an archive of the previous installation, including `.env`, dependencies and uploaded files under `storage/`
- a `complete` marker file

Backups go to `~/workflowcraft-backups`, or the path in `WORKFLOWCRAFT_BACKUP_PATH`. In-app updates keep the previous application folder and database snapshot in `workflowcraft-backups` beside the application.

Rules of thumb:

- The backup folder must be outside the application directory.
- A failed backup aborts the update before any file changes.
- Stop external workers and other database writers during updates.
- Check the backup disk has room, and protect backups as carefully as the live site. They contain `.env` and your data.
- Delete old backups once you no longer need them.
- These are update safety nets, not a backup schedule. Take your own regular backups of the database and `storage/`.

## Recovering from a failed update

### In-app update

If the site stays unavailable, open the newest backup folder in the host's file manager. Rename the live application directory out of the way, move the backup's `application` folder into its place and copy the backup's `database.sqlite` over `database/database.sqlite`.

### Command-line update

If an update fails after files started changing, the installation stays in maintenance mode.

1. Take the server out of rotation.
2. Confirm the reported backup folder has a `complete` marker.
3. Restore its files into a clean installation directory.
4. Restore the matching database into an empty database with the right client. For SQLite, copy the separate `database.sqlite` snapshot.
5. Update `.env` if the location changed, then clear cached configuration.
6. Check the restored application, then run `php artisan up`.

## Release signing keys

Releases are signed with an Ed25519 key. Updaters refuse anything not signed by a key the installed version trusts. If you publish your own releases, see [Releasing](../development/releasing.md).
