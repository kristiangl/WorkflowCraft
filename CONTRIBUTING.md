# Contributing to WorkflowCraft

Thanks for helping. This page covers how to propose changes and how the documentation is kept.

## Getting set up

Follow [Local development](docs/getting-started/installation.md#local-development), then run the tests:

```sh
php artisan test
```

## Making a change

1. Branch from `main` with a short descriptive name, for example `fix-invoice-rounding`.
2. Keep each pull request to one change. Add or update tests with it. See [Testing](docs/development/testing.md).
3. Update the documentation in the same pull request (see below).
4. Open a pull request against `main`. The **Tests** workflow must pass on PHP 8.2 and 8.3.
5. Describe what changed and why. Mention any migration or any change to `public/index.php`, `.htaccess` or the updater, because installations do not refresh some of those automatically (see [Releasing](docs/development/releasing.md#changes-that-need-extra-care)).

Follow `.editorconfig`: UTF-8, LF line endings, 4-space indents (2 for YAML), trailing newline. Format PHP with Laravel Pint (`vendor/bin/pint`) before committing.

## Documentation

The knowledge base lives in [`docs/`](docs/README.md) and is versioned with the code. It is written in Markdown and reviewed in pull requests like any other change.

### What to update

| If you change | Update |
| --- | --- |
| A screen, workflow or rule | The matching page under `docs/guides/` |
| A setting | [`docs/admin/settings.md`](docs/admin/settings.md) |
| Who can do something | [`docs/reference/roles-and-permissions.md`](docs/reference/roles-and-permissions.md) |
| A status or transition | [`docs/reference/statuses-and-workflows.md`](docs/reference/statuses-and-workflows.md) |
| An invoice template field | [`docs/reference/template-fields.md`](docs/reference/template-fields.md) |
| An environment variable or file location | [`docs/reference/configuration.md`](docs/reference/configuration.md) |
| Install or update steps | `docs/getting-started/` and [`docs/admin/updates-and-backups.md`](docs/admin/updates-and-backups.md) |
| An error message people hit | [`docs/admin/troubleshooting.md`](docs/admin/troubleshooting.md) |
| Architecture or release steps | `docs/development/` |

Add new pages to the index in [`docs/README.md`](docs/README.md).

### Style

- Write for the person doing the task. Lead with what to do, then explain.
- Use Australian English (organisation, colour, licence as a noun) and Australian dollars.
- Name screens exactly as they appear, in bold, with arrows for paths: **Settings → General**.
- Prefer short sentences, tables for options and fenced `sh` blocks for commands.
- State rules precisely: limits, dates, who can do it, and what happens when it is refused.
- Describe what the app does today. Put plans in the README roadmap, not in guides.
- Use relative links between pages, and check they work.
- Never put real credentials, setup codes, keys or client data in examples.

## Reporting bugs and requesting features

Open a [GitHub issue](https://github.com/kristiangl/WorkflowCraft/issues). Include the steps to reproduce, what you expected, what happened, the version and your PHP version. Do not include `.env` contents, setup codes, passwords or real client invoices.

## Security issues

Do not open a public issue for a security problem. Use GitHub's private vulnerability reporting on the repository's **Security** tab if it is enabled, otherwise contact the repository owner privately through their GitHub profile. Allow reasonable time for a fix before disclosing.

## Licence

By contributing you agree that your contribution is licensed under the project's [MIT License](LICENSE).
