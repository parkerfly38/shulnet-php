# Security Policy

ShulNET holds members' personal details, yahrzeit and family records, giving history, and the credentials for payment, email, SMS and Zoom accounts. We take reports about its security seriously and thank everyone who reports responsibly.

## Supported versions

Security fixes go into the newest release line. Please upgrade to the newest release before reporting. If you can't upgrade, say so in your report.

| Version | Security fixes |
| ------- | -------------- |
| 1.0.9.x (newest) | Yes |
| Older than 1.0.9 | No. Upgrade to the newest release. |

The WordPress plugin in `wordpress-plugin/` follows the same policy.

## Reporting a vulnerability

**Please do not open a public issue, pull request or discussion for a security problem.**

Report it privately through GitHub: open the repository's **Security** tab and choose **Report a vulnerability**, or go straight to <https://github.com/parkerfly38/shulnet-php/security/advisories/new>. Only the maintainers can see the report.

Please include:

- the version or commit you tested,
- what an attacker can do, and what access they need first (none, a member account, staff, an admin),
- steps to reproduce, or a proof of concept,
- any fix you suggest.

Please test only on an install you run yourself. Don't test against a congregation's live site, and don't access, change or keep anyone's personal data beyond what's needed to show the problem.

### What to expect

- We aim to acknowledge a report within 3 business days. ShulNET is maintained by volunteers, so a full assessment can take longer.
- We'll keep you informed as we confirm the problem and work on a fix.
- We publish a GitHub security advisory with the fixed release and credit you, unless you'd rather not be named.
- Please keep the problem private until a fixed release is out, or until 90 days have passed, whichever comes first. If a fix needs longer, we'll agree a date with you.

## In scope

- This repository: the Laravel application, the member portal, the public website and giving pages, the API, and the WordPress plugin.
- The Docker image built from this repository's `Dockerfile`.

Out of scope: hosting you run yourself (server, DNS, TLS, reverse proxy), third-party services (Stripe, Authorize.Net, PayPal, Twilio, Zoom, mail providers), a vulnerable dependency with no demonstrated effect on ShulNET (please report it upstream), and findings that need physical access or an already compromised admin account.

## For people running ShulNET

### How credentials are stored

API secrets and passwords entered in Settings and Email Settings are encrypted in the database with the application key (`APP_KEY`). These include:

- the Stripe secret key and webhook secret,
- the Authorize.Net transaction key and the PayPal secret,
- the Zoom client secret and the Twilio auth token,
- the SMTP password and the Mailgun, SendGrid and Amazon SES keys.

Admin screens never send a saved secret back to the browser; they show that one is saved. Secrets are not cached. The audit log records that a setting changed, never its value.

Because these secrets are encrypted with `APP_KEY`:

- **Back up `APP_KEY`** separately from the database. Without it, the saved secrets can't be read and must be entered again.
- **To rotate `APP_KEY`**, put the old key in `APP_PREVIOUS_KEYS` (comma-separated) when you set the new one. Old values stay readable, and are re-encrypted with the new key the next time each one is saved.
- A database backup alone does not expose the secrets. A backup that includes `.env` does, so protect it the same way.

### Card and bank details

- **Stripe and PayPal:** card and bank details go straight from the browser to the processor. ShulNET never receives them.
- **Authorize.Net card payments:** the card number is posted to the ShulNET server, which passes it to Authorize.Net. It is never stored. But it does put your server in PCI DSS scope, so use HTTPS everywhere, keep the server patched, and prefer Stripe if you can.
- **Authorize.Net eChecks:** only the last four digits of the account number are kept.

### Hardening checklist

- Set `APP_ENV=production` and `APP_DEBUG=false`. Debug pages expose configuration and stack traces.
- Serve ShulNET only over HTTPS, and set `SESSION_SECURE_COOKIE=true`.
- Keep `.env` out of the web root and out of version control, and readable only by the account that runs PHP.
- Give staff the fewest permissions they need (see `public/user-docs/user-roles.html`), and turn on two-factor authentication for admin accounts.
- Turn off modules you don't use on the Modules page (`/admin/modules`).
- Apply ShulNET releases promptly, and rebuild or pull the Docker image to pick up PHP and nginx patches.

## How we keep dependencies current

Once a month, maintainers run `composer audit --locked` and `npm audit --audit-level=high` against the lockfiles. Critical and high findings that have a fix on the current major version are fixed in that run. The rest are recorded with the reason they wait. The results are logged in `progress.ai`.
