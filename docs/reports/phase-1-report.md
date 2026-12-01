# Phase 1 report — Foundation

Date: 2026-12-01 · Top PR: see the Phase 1 PR into `develop`.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Project + CI | Laravel 13, React 19, shadcn/ui. CI on every PR. |
| 2 | Multi-school core | Every row tagged by school. Automatic scope. Fails closed. Tested for every table. |
| 3 | Modules + switches | Every module/feature ON/OFF for all schools, per plan, per school. |
| 4 | Sign-in | Password (email, phone or username), student PIN, 2-step, Google, invites, reset, history. |
| 5 | Roles | 8 prebuilt + custom roles, per-branch roles, field permissions, no climbing above your rights. |
| 6 | Sign-up + settings | School signs itself up. Settings, branches (plan limit), Ethiopian calendar. |
| 7 | App screens | shadcn-admin layout, PWA, dark mode, languages + right-to-left, Ctrl+K search. |
| 8 | Activity log + recycle bin | Tamper-evident log. 30-day bin, restore, owner-only delete forever. |
| 9 | Super Admin base | Schools, plans, switches, private log. Paused / read-only schools enforced. |
| 10 | Demo + browser tests | Demo school seeder. 14 real-browser tests (phone + desktop). |

## Proof

| Check | Result |
|---|---|
| PHP tests | 302 passed on SQLite, MySQL 8.0, MySQL 8.4, MariaDB 10.11 |
| Front-end tests | 35 passed |
| Browser tests (Playwright) | 14 passed, 0 console errors |
| Larastan (level 8), Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| Build | no warnings |
| gitleaks, composer audit, npm audit | clean |
| Load test of the log | 6 writers at once, chain intact |

Screenshots: `docs/screenshots/phase-1/`.

## Try it

```sh
php artisan migrate:fresh --seed     # local only: makes the demo school
```

| Account | Sign in with | Sees |
|---|---|---|
| Owner | `demo.owner` | Everything in the school |
| Teacher | `demo.teacher1` | Limited menu |
| Parent | `demo.parent` | Almost nothing yet (Phase 6) |
| Super Admin (local only) | `demo.platform` + 2-step key `JBSWY3DPEHPK3PXP` | `/admin` |

Password for all: `demo-password` (demo only).

## What I could NOT test

| Item | Why | When |
|---|---|---|
| Your real host (cron, PHP, MySQL version) | Host details not given yet | When you send them |
| Real emails (SMTP) | No SMTP details | When you send them |
| Google sign-in with real keys | No Google keys | When you send them |
| Real phones | Tested on a phone-sized browser only | Before launch |
| Lighthouse scores | Planned with the performance review | Phase 9 |
| Your PC folder | PC was off | Next sync |

## Decisions in this phase

D24–D50 in `DECISIONS.md`. Main ones: shadcn-admin layout (D41), hash-chained logs (D42, D47), privacy in logs (D43), recycle bin rules (D44), school dates (D45), Super Admin roles (D46), school status (D48), demo data (D49).

## Your open tasks

- Host details: PHP version, MySQL/MariaDB version, emails per hour.
- Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number.
- Test Phase 1 and say "OK" (or what to change) before Phase 2.

**The repo is PUBLIC; make it private when the project is finished.**
