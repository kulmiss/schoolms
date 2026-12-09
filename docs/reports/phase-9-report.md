# Phase 9 report — Landing page, live demo, help, operations, security, deploy

Date: 2026-12-06 · The ONE final PR: **#50** (`phase-9/launch` → `develop`). It holds Phases 2–9
(it includes everything in #49). Merge **#50** with **"Create a merge commit"**; GitHub should then mark #49 as merged by itself (if not, just close it).

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Landing page | A fast page made on the server (not the app), concept A of 3 (D172). Real screenshots in drawn laptop and phone frames, light + dark, gentle animations (off with "reduce motion"). Hero, real numbers (hidden until 25 real schools), 12 modules, role tabs, key features, insights, security, prices per region and per month/term/year from Super Admin, 3 steps, live demo logins, questions, footer, WhatsApp button. Signed-in people and the installed app go straight to the app. |
| 2 | Help centre | 12 short articles with screenshots at `/help` (search box, video slot per article), privacy policy and terms with your company details, `robots.txt` and `sitemap.xml` (D173). |
| 3 | Live demo | Its own address and database. Every night a fresh demo is built in a second database and swapped in (about 8 s offline); if the build fails, the last good copy is loaded. It never sends email/SMS/push, refuses lock-out changes (passwords, 2-step, suspending people…), shows a banner with a link to your main site, and is not in search engines (D5, D174, D175). |
| 4 | In-app help | Person menu: Help centre, Take the tour, WhatsApp us, What's new, Send feedback. "Getting started" checklist on the home page and the family portal, ticked from real data. A guided tour that points at the person's own menu (D176). Modules add steps without touching the core. |
| 5 | Backups | Every night one encrypted file (database + private school files). Kept 14 days + 8 Sundays. Every Sunday a copy goes to your Telegram in parts below 50 MB (the key never does) and an automatic restore test loads it into an empty database (D177). |
| 6 | Watchdog + daily summary | Every 15 minutes: many errors, stuck queue, failed jobs, old/missing backup, full disk, schools low on SMS credits → email + Telegram to you (each problem again only after 6 h). Every morning: yesterday in 5 lines (D178). |
| 7 | Security review | Safety headers on every answer (CSP with only our own scripts, no framing, camera only for QR…), more rate limits, real visitor IPs behind Cloudflare, OWASP Top 10 check in `docs/security-review.md` (D179). |
| 8 | Deploy guide | `docs/deploy.md`: server, databases, `.env`, nginx (gzip + caching), queue worker, scheduler, live demo, go-live checklist, updates, restore. Module plug-in points in `docs/modules.md`. |

Decisions this phase: **D172–D179**.

## Proof

| Check | Result |
|---|---|
| PHP tests | **2,274 passed** on SQLite and on MariaDB (CI also MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **310 passed** |
| Browser tests | **402 passed** here in all 6 set-ups (Chrome phone, desktop and dark phone; Firefox dark desktop; WebKit phone and tablet), with the new security headers on |
| Lighthouse (phone, with gzip like the real server) | Landing **100 / 100 / 100 / 100**, LCP 1.2 s, CLS 0 · Help article and terms 100 ×4, LCP ≤ 1.4 s |
| Live demo, real run on MariaDB | Build 3.5 min (the demo keeps working), swap **8 s**, 3 schools, 1,555 students |
| Backup, real run on the demo data | 49 MB database → **3.9 MB** encrypted file in 2 s; restore test passed in 8 s (140 tables, 3 schools) |
| Larastan, Pint, ESLint, TypeScript, Prettier, build, composer/npm audit | 0 errors, 0 warnings, 0 advisories |
| Tests fail before, pass after | Rules were broken on purpose in the landing page, help, demo guard, demo reset, backups, watchdog and onboarding; each change was caught. Three gaps found this way got new tests (the newest backup is always kept; a long job is not "stuck"; a job failing during a check is counted once). |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| The guided tour froze the page on a real screen (it re-drew itself without end) | It follows the step number, not the step object |
| A demo test deleted the real "ready copy" file in storage/ | Tests now use a temporary storage folder |
| The restore test counted tables of every database on MySQL (580 instead of 140) | It counts only its own database |
| Firefox reported "eval blocked" on every page once the CSP was on | Zod is told not to try eval |
| The landing page was 20 px too wide on an iPad (WebKit) | The drawn laptop base is clipped at the screen edge |
| Parents and students saw an empty dashboard | They go to their portal |

## What I could NOT test here

- Real email, Telegram, WhatsApp and push delivery (backups to Telegram, alerts, summary): tested with fakes; the keys are not set yet.
- The real server: nginx, Cloudflare, HTTPS/HSTS and Lighthouse on the real address (the deploy guide's checklist covers them).
- Safari and Firefox on real phones (only their engines in tests).
- A paid outside security test (recommended once there are paying schools).

The repo is PUBLIC; make it private when the project is finished.

## Your open tasks

1. Merge **#50** — "Create a merge commit" (it includes #49).
2. Pick a host and follow `docs/deploy.md` (or send me the host details and I adapt it).
3. Run `php artisan backup:key` on the server and keep the key in your password manager.
4. Company details and tax % in Super Admin → Billing.
5. Keys when ready: SMTP, Telegram bot + chat ID, WhatsApp number, Google, Twilio, VAPID.
6. Optional: record short videos for the help articles (put the YouTube id in the article's `video:` line).
7. Delete the `_to_delete` folder on your PC.
8. Make the GitHub repository private when everything is live.
