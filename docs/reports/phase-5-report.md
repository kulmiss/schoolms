# Phase 5 report — Fees and money

Date: 2026-12-03 · The ONE PR to merge: **#41** (`release/phases-2-5` → `develop`).
It now holds Phases 2, 3, 4 **and all of Phase 5**. Merge it with **"Create a merge commit"**.
The step PRs (#22, #29, #37–#40, #42–#45) close by themselves when #41 is merged.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Money basics + fee plans | One currency per school, exact amounts (no rounding errors), the currency is locked once money exists. Fee types; a plan per class and fee type, in parts with due dates. Students are charged by themselves; a mid-year joiner owes only parts not yet due (D94). |
| 2 | Payments + receipts | Cash, bank, mobile money (bank/mobile need the reference). Oldest debt first, or the cashier chooses. Receipt numbers per branch that never restart (MAIN-000123). Never edited; voided with a reason. A4 or 80 mm receipt. |
| 3 | Discounts | Scholarships and discounts (owner/principal only). The sibling rule, approved once by the owner, then automatic. Late fees (fixed or %) after grace days, once per part; waived with a reason. |
| 4 | Extra money, credit, refunds | Paying more needs the cashier's tick; you decide. Kept = credit that pays later fees by itself. Given back = accountant asks, you decide, cashier pays out. Old balances import (owner only). |
| 5 | Fee lock | Off at first. **Only you** turn it on and set the minimum (D109). On = results and report cards are held while more than the minimum is overdue. |
| 6 | Cashier closing | The cashier counts the cash; the system shows expected and the difference. Short/over needs a reason. A closed day takes no more money from that cashier; the accountant or you can reopen it. |
| 7 | Debtors + reminders | Debtors list (most overdue first, how late, filters, CSV). Reminder days (start: 7 before, due day, 7 and 30 late) and the "due a reminder today" list. Sending comes in Phase 6. |
| 8 | Expenses + other income | New core module **Expenses** (menu "Expenses"). You and the accountant record; principal looks. Never edited, only voided. Optional private bill photo/PDF. |
| 9 | Reports | Collected vs owed per class (Fees → Reports). Income vs expenses per month: fees received − fees given back + other income − expenses, with a CSV file. |

## Demo data (new in this phase)

| School | Students | Fees | Receipts | Due fees collected | With a scholarship | Late fees | Closings | Expense/income entries |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Sunrise Demo School (KES) | 822 | 3,837 | 1,000 | 77.6% | 35 | 556 | 20 | 89 |
| Hope Primary School (ETB) | 444 | 1,639 | 541 | 78.5% | 19 | 310 | 20 | 93 |
| Bright Future Skills Centre (USD) | 211 | 1,280 | 250 | 60.9% | 9 | 239 | 19 | 94 |

Each school also has: the sibling rule, old balances, opening credit, extra money (2 kept, 1 given back,
1 **waiting for you**), a refund request waiting, 3 void receipts, one short and one over closing day with
reasons, yesterday not closed yet, and a year of expenses with one voided. Everything is made through the
real fee services, so every total adds up (the demo test checks every fee, one by one).

## Proof

| Check | Result |
|---|---|
| PHP tests | **1,407 passed** on SQLite and on MariaDB (CI also: MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **196 passed** |
| Browser tests | 7 new (fees: payment, reports + CSV, cashier, waiting; expenses: record + void, report, principal). 244 run in CI on 6 setups; locally 42 also pass in Chrome at iPad size |
| Larastan, Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| Tests fail before, pass after | Every key rule was broken on purpose once and a test failed (about 40 checks) |
| School isolation | The isolation test covers every new table (it caught a missing factory) |

Speed on a 10,000-student school (details in `docs/dev/speed.md`):

| Screen | Time |
|---|---:|
| One student's fee account | 47 ms |
| Debtors list, a page | 178 ms |
| Collected vs owed | 283 ms (was 575 ms) |
| Debtors file, 10,000 lines | 1.25 s |
| Income vs expenses, 12 months | 51 ms |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| Editing a fee plan cancelled every charge | The "keep" list compared the wrong ids |
| A fee paid from credit could not be cancelled or changed | The credit goes back to the book first |
| `0.00` printed wrong on papers | Fixed in the money formatter |
| The sibling right blocked the principal's discounts screen | Its own right, owner only |
| 80 mm receipts came out sideways | Page direction set on every page |
| Debtors list included students in the recycle bin | Left out |
| The expense log started too early (it loaded module switches before the app was ready) | Looks them up only when needed |
| Big-school test data had all due days on one date | Each due day is its own date |
| Tablet: a student's fee totals widened the page by 13 px (big amounts did not fit 5 boxes in a row) | As many boxes per row as fit; a huge amount wraps |
| Phones: ID cards and Exams → Grading were wider than a 320 px screen | Fixed single columns on small screens |
| The browser width check could miss phone problems (the phone widens the page to fit) | It now uses the real screen size and names what sticks out |

## Run steps (Laragon)

1. Merge **#41** with **"Create a merge commit"**.
2. In a terminal:

```sh
cd C:\laragon\www\schoolms
git checkout develop
git pull
composer install
npm ci
npm run build
php artisan migrate:fresh --seed   # WIPES your local database; makes the 3 demo schools (about 3–4 minutes)
php artisan serve --port=8123
```

3. Open http://127.0.0.1:8123. Password for all: `demo-password` (demo only).

| Account | Try |
|---|---|
| `demo.owner` | **Fees** → Students (take a payment, print a receipt), **Waiting** (keep or give back extra money), **Reports** (collected vs owed, debtors, CSV), Fee setup (fee lock, reminder days). **Expenses** → report |
| `demo.accountant` | **Fees** → **Cash** (close the day, reopen one), Reminders. **Expenses** → add one with a photo, void one |
| `demo.principal` | Fees discounts; Expenses (look only) |

## What I could NOT test

| Item | Why | When |
|---|---|---|
| Browser tests here | Test browsers cannot be downloaded in my workspace; CI runs all 6 setups | Every PR |
| Your PC / Laragon | PC copy has the #41 code from 2 Dec | Next sync |
| Printing on a real 80 mm printer | No printer here; checked in the PDF | Your test |
| Sending reminders (SMS/email) | Phase 6 | Phase 6 |
| MySQL 8 locally | Only MariaDB here; CI runs MySQL 8.0 + 8.4 | Every PR |
| gitleaks locally | Not installed here; runs in CI | Every PR |

## Decisions in this phase

D91–D117 in `DECISIONS.md`. Main ones: late fees (D91), extra money (D92, D108), sibling rule (D93, D104),
receipts (D95, D98), fee lock owner-only (D97, D109), discounts (D102–D107), cashier closing (D110–D112),
reminders (D96, D113), expenses and other income (D114–D117).

## Questions this phase

Q30–Q50: all answered by you (mostly option A). Small choices I made are in `QUESTIONS.md`.

## Your open tasks

- Test and merge **#41** (one merge for Phases 2–5).
- Host details: PHP version, MySQL/MariaDB version, emails per hour.
- Delete the `_to_delete` folder in your PC copy.
- Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number.

**The repo is PUBLIC; make it private when the project is finished.**
