# Security review (Phase 9)

A check of SchoolMS against the OWASP Top 10 (2021), done before going live.
"Test" names the automatic test that keeps it true.

| # | Risk | How SchoolMS handles it | Test |
|---|---|---|---|
| A01 | Broken access control | Every school's rows carry `school_id` with an automatic scope; every route needs a right (`can:` / `platform:`); field rights for medical notes etc.; Super Admin roles; "log in as" is time-limited, logged and cannot touch the person's own security. | `SchoolIsolationTest` (all models), `SchemaGuardTest`, rights tests per module, `ViewAsTest` |
| A02 | Cryptographic failures | HTTPS only (HSTS on the real server); passwords hashed (bcrypt); 2-step secrets and recovery codes encrypted; backups AES-256-GCM in 1 MiB signed pieces with a key kept off the server; private files never public. | `BackupCipherTest`, `SecurityHeadersTest`, private file tests |
| A03 | Injection | Eloquent / query builder with bindings only; name search escapes LIKE wildcards; help articles strip raw HTML and unsafe links; React escapes all text; PDFs from server templates. | `SearchTest`, `PublicPagesTest` (HTML in articles) |
| A04 | Insecure design | Modules ON/OFF at three levels; read-only and maintenance modes; recycle bin; tamper-proof activity log (hash chain, nightly check); the live demo on its own database and refuses lock-out changes. | `ActivityLogTest` (hash chain), `LiveDemoTest`, `EnsureSchoolActive` tests |
| A05 | Security misconfiguration | Safety headers on every answer: CSP (only our own scripts, no framing), nosniff, referrer policy, permissions policy (camera only for QR), COOP; no `X-Powered-By`; `APP_DEBUG=false` in the deploy guide; `.env` never committed (gitleaks). | `SecurityHeadersTest`, gitleaks in CI |
| A06 | Vulnerable components | `composer audit` and `npm audit` on every PR; Dependabot-style updates done during each phase (e.g. jwt library in Phase 6). Today: 0 advisories in both. | CI "Security" job |
| A07 | Identification & authentication | Wrong passwords limited per account, PINs locked after tries, 2-step sign-in (required for Super Admin staff, optional per school for staff), login history, sign out everywhere, rate limits on sign-in, sign-up, reset, password change and 2-step. | `RateLimitsTest`, `SecurityHeadersTest`, auth tests |
| A08 | Software & data integrity | Signed email links; receipts and activity entries hash-chained; build from the lock files only (`composer install`, `npm ci`); backups signed (a changed byte or a cut file never opens). | `BackupCipherTest`, `ActivityLogTest` |
| A09 | Logging & monitoring | Activity log per school, platform audit log, the watchdog every 15 minutes (errors, queue, failed jobs, backups, disk, low SMS credits) and a daily summary, by email + Telegram. | `WatchdogTest` |
| A10 | Server-side request forgery | The server only calls fixed addresses (Telegram, Twilio, Google, push services); no URL from a user is fetched. | code review |

## Rate limits (per minute unless noted)

| What | Limit |
|---|---|
| Sign-in, PIN, 2-step challenge (per network) | 300 — plus per-account locks for wrong passwords/PINs |
| Forgot password | 5 |
| Reset password, change password, turn 2-step on/off | 10 |
| Sign-up | 10 per hour |
| Invitations | 20 |
| Search, dashboard | 120 |
| Reports, PDFs, CSV downloads | 20–60 |
| Feedback, upgrade requests | 10 per hour |

Behind Cloudflare set `TRUSTED_PROXIES=*`, so limits count real visitors and not Cloudflare.

## Things to do on the server (deploy guide)

- `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`, `chmod 600 .env`.
- `expose_php = Off`; nginx denies dot-files.
- Make the GitHub repository private when the project is finished.
- Run securityheaders.com and Lighthouse after go-live.

## What was not tested here

- A paid penetration test by an outside company (recommended once there are paying schools).
- The real Cloudflare / nginx / TLS set-up (it depends on the host).
