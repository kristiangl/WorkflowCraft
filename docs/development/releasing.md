# Releasing

Releases are built, signed and published by GitHub Actions. Installations verify the signature before applying an update, so a release no installation trusts cannot be installed.

## Version numbers

Use `vMAJOR.MINOR.PATCH`, for example `v0.4.0`. Only this form is accepted. A new version must be higher than the latest existing tag.

## One-time setup: signing key

1. On a trusted machine with PHP and the `sodium` extension, run:

   ```sh
   php deploy/generate-signing-key.php
   ```

2. Add the **secret** key as the repository's Actions secret `WORKFLOWCRAFT_SIGNING_KEY`. Never commit it or paste it into an issue.
3. Add the **public** key to `public_keys` in `config/updates.php` and commit.

The release workflow fails if the secret is missing or does not match a committed public key.

### Rotating the key

Generate a new pair, replace the secret, and add the new public key to `config/updates.php`. **Keep the old public key listed for at least one release.** Installations on the previous version only trust the old key, so they need to verify the release that brings the new one.

## Publishing a release

1. Make sure `main` is green and contains what you want to ship.
2. Open the repository's **Actions** tab and choose **Publish installation ZIP**.
3. Select **Run workflow** on `main` and enter the version.

The workflow then:

1. Checks the version format, that it is run from `main`, that the tag does not exist and that it is newer than the latest tag.
2. Installs dependencies and runs the full test suite.
3. Installs production dependencies and runs `deploy/build-zip.sh`, which archives `HEAD` (without `.github`, `docs/screenshots` and `tests`), adds `vendor/`, writes `.workflowcraft-version` and produces:
   - `workflowcraft-app.zip`, the application payload
   - `workflowcraft-app.zip.sha256`, its checksum
   - `workflowcraft-install.zip`, the payload plus `index.php` and `.htaccess` for a fresh install
4. Signs the payload with `deploy/sign-release.php`, producing `workflowcraft-app.zip.sig`.
5. Smoke-tests the install ZIP: it serves it with PHP's built-in server, loads the installer, reaches the organisation wizard, checks the stylesheet, confirms `/.env` returns 404 and that the database and setup code were created.
6. Creates and pushes the annotated tag.
7. Publishes a GitHub Release with generated notes and the four files above.

Pushing a version tag by hand also triggers the same workflow.

## After releasing

- Download `workflowcraft-install.zip` from the release and install it on a scratch host, or update a test installation from the previous release in the browser.
- Check **Settings → Updates** shows the new version as available.

## Changes that need extra care

- **Database migrations** run on the first request after an update. If one fails, the updater restores the previous version and database. Make migrations safe to run once and keep them backward compatible for a release where practical.
- **The updater itself.** The version being replaced relies on the new version's `completePending()` to finish an in-app update. Keep the pending-file location and that method working in every future release. See the note in `Services/Updates/Updater.php`.
- **`public/index.php` and `.htaccess` in the install ZIP** are not replaced by updates. If you change them, say so in the release notes so administrators refresh them from the installer ZIP.
- **Changing dependencies** needs `composer.lock` updated and tested on both PHP 8.2 and 8.3.

## Hotfixes

Fix on a branch, merge to `main` once tests pass, then publish a new patch version. Do not move or delete a published tag. Installations may have already updated to it.
