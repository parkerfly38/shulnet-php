# Shulnet agent notes

## Monthly vulnerability audit

Run this audit only when `progress.ai` shows it is overdue. At most one run every 30 days.

The first sentence of your first reply must say whether this audit is running or not, and why.

At the start of a session, read `progress.ai` and find the newest **completed** monthly vulnerability audit entry. When a session-start hook has already computed that status, use it.

A completed entry is one that records that both `composer audit` and `npm audit` actually ran, with the date and the severity counts (or a written statement of the command output). These do not count, and they do not move the 30-day clock:

- a note that the audit is not due
- a note that the rule was added
- a note that no scan was run
- a feature, deploy, or dependency change that never ran those two commands

If that completed entry is dated within the last 30 days, the audit is current. Say so, name the entry date, and continue other work. Do not run `composer audit` or `npm audit` again until 30 days after that date.

If there is no completed entry, or the newest one is older than 30 days, the audit is overdue. Run it once, before other discretionary work, then write the completed entry in `progress.ai` before the session ends. That entry starts the next 30-day window. A later session in the same window must not scan again.

When the audit is overdue, run both commands from the repo root:

```bash
composer audit --locked
npm audit --audit-level=high
```

`composer audit --locked` reads `composer.lock`, so the scan still runs when `vendor/` is absent. `npm audit --audit-level=high` stays quiet when only moderate findings remain. Record moderates, and treat critical and high as the ones to fix.

Fix critical and high findings that stay on the current major: `composer update <package>` for PHP packages, and `npm audit fix` without `--force` for Node. After either lockfile changes, run `./vendor/bin/phpunit` and `npm run lint`. If neither lockfile changed, skip those suites.

Leave a finding in place when the fix is a new major of Laravel, Vite, TinyMCE, or a payment SDK, or when it sits only in a dev tool. Record the package, the advisory, and why it stayed. A coordinated upgrade belongs in its own change, not in the audit commit.

Write the completed entry with the date, both commands, the before and after counts, every bump, every deferred advisory, and the test results. Summarize. Do not paste full scanner output.

The WordPress plugin under `wordpress-plugin/` has no Composer or npm lockfile. It is outside this scan.

## TOCA

When engineering, stay TOCA compliant as specified in `resources/TOCA.md`. Prefer changes that a person or an agent can understand, test, and modify without unrelated context.
