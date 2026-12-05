# Phase 8 report — Dashboards, reports, insights, fraud checks, Super Admin full

Date: 2026-12-05 · The ONE PR for this phase: **#48** (`phase-8/dashboards` → `phase-7/payroll`).
It sits on #47 (Phase 7), on #46 (Phase 6), on #41 (Phases 2–5). Merge **#41 → #46 → #47 → #48**, each with **"Create a merge commit"**.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Summary tables | Daily numbers per school (attendance per class, money in) kept in small tables, so dashboards stay fast with 10,000 students. Today is always live; past days are counted again every night. |
| 2 | Dashboards per role | Owner, principal, accountant and teacher each see their own cards: attendance today and over time, classes, money in per month and method, enrolment. Charts can switch to a table. Teachers see only their classes. |
| 3 | Exam results | Latest published exam: results per class, per subject and per teacher. |
| 4 | Insights | Short alerts: students below 80% attendance (at least 5 counted days), and students whose average dropped 10 points or more between the last two exams. For teachers (their classes) and leaders (D165). |
| 5 | Fraud alarms | A published mark changed by more than 20 points, 10+ deletions by one person in an hour, a cash void after the day is closed or 3+ voids by one cashier in a day. The owner gets an alert and can change the numbers (D163, D166). |
| 6 | Reports | Ready-made reports (class attendance, student list, fee debtors, fee collection, exam results, income, payroll totals for the owner) on screen and as CSV, Excel or PDF. Each needs its own permission. |
| 7 | Billing | Monthly prices per plan and price region (A/B/C, World Bank groups, editable per country); extra 500-student packs; per term (−5%) and yearly (10 months). Super Admin activates or renews: unpaid invoice INV-YYYY-NNNN (PDF, emailed). Mark paid → receipt RCT-YYYY-NNNN (PDF, emailed). Void, never delete. Reminders 14, 7 and 1 days before the end, 7 grace days, then Free (if the school fits) or read-only. The owner's "Plan & billing" page: plan, use, invoices, upgrade request (to Super Admin + Telegram). Our company details and tax %. (D164, D167, D168) |
| 8 | Log in as + helpers | Only the platform owner: pick a person in a school, give a reason, see the app as them for at most 60 minutes. A red banner with "End". The person's own sign-in cannot be changed. Start, end and every change go in the private log. Helpers page: add support or billing helpers by email; they need 2-step sign-in. (D162, D169) |
| 9 | Super Admin tools | Maintenance for all schools or one (read-only + banner, D171). "What's new" posts. Feedback / bug button with a screenshot. Closure requests and data deletion on a chosen day (default 90 days after closing, owner emailed 7 days before, D170). Dashboard charts: new schools, money, countries, plans, health. |
| 10 | Finish | Demo data, speed check, browser tests, this report. |

Decisions this phase: **D162–D171**.

## Demo data (new)

| Thing | What is there to try |
|---|---|
| Dashboards | Sign in as **demo.owner**, **demo.principal**, **demo.accountant** or **demo.teacher1** and open the Dashboard. |
| Reports | demo.owner → Reports: try each report and the CSV / Excel / PDF buttons. |
| Fraud | demo.owner → Fraud alerts. |
| Plan & billing | demo.owner → Settings → Plan & billing. The demo school is never billed, so there is no request form. |
| What's new | Two posts (one for everyone, one for owners) in the person menu. |
| Feedback | One idea from the Sunrise owner in Super Admin → Feedback. |
| Super Admin (on your PC only) | Sign in as **demo.platform** (2-step code from the local secret): Billing, Helpers, Maintenance, What's new, Feedback, Closures, and "Log in as…" on a school's page. |

## Proof

| Check | Result |
|---|---|
| PHP tests | **2,198 passed** on SQLite and on MariaDB (CI also: MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **295 passed** |
| Browser tests | New: dashboard, reports, billing, log in as, tools. Run locally in Chrome on a phone and a desktop; CI runs Chrome, Firefox and WebKit |
| Larastan, Pint, ESLint, TypeScript, Prettier, build, composer/npm audit, gitleaks | 0 errors, 0 warnings |
| Tests fail before, pass after | Rules were broken on purpose in billing (18), log in as (14) and data deletion; every one that matters was caught. Two "always the same" checks were removed instead of kept untested. |
| School isolation | The isolation test covers every new school table (invoices, upgrade requests, feedback, closure requests, fraud alerts, stats). |
| Data deletion | Checked on a full demo school (114,000 rows): every row of that school gone, the other two schools exactly the same, our invoice kept. |

Speed on the big test school (10,000 students, 1.9 million attendance marks):

| Screen | Time |
|---|---:|
| Owner dashboard | 225 ms (first load of the day 500 ms) |
| Teacher dashboard | 97 ms |
| Super Admin charts | 26 ms |
| Plan & billing use counts | under 10 ms of queries |
| Hourly billing check | 1 ms when nothing is due |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| Dashboard was 930 ms on 10,000 students | Class/school totals in the summary tables and one enrolment query: 225 ms |
| Charts widened the page on phones; month names overlapped | Charts fit any width |
| A plan change reordered JSON keys on MySQL, so 2 tests failed there only | Tests compare without key order |
| Money chart in Super Admin always showed 0 | Fixed (a PHP closure copied the total instead of changing it) |
| "Log in as": ending the view failed because the app still sent the viewed school | The End button ignores it |
| Three old tests failed only on some days (Fridays, Saturdays, over the Christmas break) | Fixed in #41 and #47, carried up |
| Two security warnings for a web-push library appeared on 4 Dec | Updated (in #46, carried up) |

## What I could NOT test here

- Real email, Telegram and push delivery (invoice, receipt, reminders, upgrade and closure requests, feedback): tested with fakes, because the keys are not set yet.
- Safari and Firefox on real devices (CI runs WebKit and Firefox; here only Chrome).
- Invoice and receipt PDFs are checked by tests (content, who can download), not printed on paper.

The repo is PUBLIC; make it private when the project is finished.

## Your open tasks

1. Merge **#41**, then **#46**, then **#47**, then **#48** — "Create a merge commit".
2. Your company details and tax % in Super Admin → Billing → Company & regions (after merging).
3. Host details: PHP and MySQL/MariaDB versions, emails per hour.
4. Delete the `_to_delete` folder on your PC.
5. Later: Google keys, SMTP, Telegram bot + chat ID (also for upgrade requests and feedback), WhatsApp number, Twilio keys, VAPID (push) keys.
