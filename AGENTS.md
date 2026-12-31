# PHPMailer Agent Guidelines

## AI Policy

PHPMailer will accept AI PRs but only if they include minimal changes, suitable tests, adequate documentation, and lack BC breaks. Contributors are expected to be responsive to review feedback and make requested changes promptly. AI-generated code must be reviewed and approved by a human maintainer before it will be accepted.

## Project requirements

- PHPMailer supports **PHP 5.5 and later**. Changes must preserve compatibility with the oldest supported PHP version; do not introduce newer syntax, functions, classes, or language features without an appropriate compatibility fallback.
- Preserve public API behaviour and backward compatibility unless a change is explicitly requested or intentionally documented as a breaking change. Avoid unnecessary changes to public method signatures, return values, exceptions, and error handling.
- Follow the existing code style and project conventions. PHP files are checked with PHPCS using the PSR-12 ruleset and PHPCompatibility configuration in `phpcs.xml.dist`.

## Validation

Run the smallest relevant checks first, then broader checks when needed:

```sh
composer style
composer lint
composer test
```

Use focused PHPUnit selectors while iterating. Ensure new or changed behavior has appropriate test coverage, and distinguish pre-existing environment failures from regressions.

## Git commits

All PR commits must be cryptographically signed with GPG or SSH.
