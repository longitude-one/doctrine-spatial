# Contributing

## Before starting

Describe bugs with a reproducer, expected behavior, and relevant PHP, Doctrine, and database versions. Discuss significant changes in an issue before implementation.
Public API, compatibility, architecture, and standards decisions require maintainer approval.

## Development

Keep each contribution focused. Cover behavior changes with tests, add regression tests for fixes, and update relevant documentation.
The [quality tools guide](quality/README.md) explains the local Docker setup and checks.

## Before committing

Run the applicable tests and quality checks from the repository root:

```bash
composer test-local
composer quality
git diff --check
```

`composer test-local` includes the database profiles; start the required database services first. Review the diff and stage only related files.
Do not commit dependencies, caches, or generated test reports.

Use Conventional Commits with an optional scope, such as `fix(sqlserver): preserve a spatial value` or `docs: clarify installation`.
The supported types are listed in the [release configuration](quality/commit-and-tag-version/.versionrc.json): `feat`, `fix`, `security`, `perf`,
`refactor`, `docs`, `eco`, `ci`, `chore`, `quality`, and `test`. Use `security` for security fixes.

Mark a breaking change with `!` before the colon, such as `feat(geometry)!: change coordinate handling`. When more explanation is needed,
add a `BREAKING CHANGE:` footer with migration guidance.

## Previewing a release

From the repository root, preview the next release with:

```bash
commit-and-tag-version --config quality/commit-and-tag-version/.versionrc.cjs --dry-run
```

The preview creates no commit or tag. Check the generated changelog, `docs/Installation.rst`, and `docs/conf.py` before an authorized release.

## Pull requests

Link the issue, describe the change and verification, and mention compatibility effects. Required CI and an independent review must pass before merge.
