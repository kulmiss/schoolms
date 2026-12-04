# Phase 7 report — Staff tools (leave, payroll, lesson plans, class diary)

Date: 2026-12-04 · The ONE PR for this phase: **#47** (`phase-7/payroll` → `phase-6/notifications`).
It sits on top of #46 (Phase 6), which sits on #41 (Phases 2–5). Merge **#41 → #46 → #47**, each with **"Create a merge commit"**.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Staff leave | Leave types the school edits (Annual 21, Sick 10, Maternity 90, Paternity 5, Unpaid with no limit at first). Staff ask for leave and see days left. Only working days count (no weekends or holidays). No overlaps, no leave across two school years. The principal or vice approves (D158); nobody decides or cancels their own approved leave. |
| 2 | Payroll setup | Allowances and deductions: a fixed amount, a % of basic or a % of gross, with an optional cap (D155). Each staff member gets a basic pay, can be taken off one item, or get their own amount. |
| 3 | Payroll months | **Owner only** (D153). Open a month (not a future month, one per month). Unpaid days are approved unpaid leave plus days the owner types; missing check-ins only show as a hint (D161). The cut is basic × unpaid days ÷ working days, half up (D154). Approve locks the month, makes payslips and tells each person. Approval is blocked when anyone's net pay is below zero or nobody is on the payroll. Ethiopian-calendar schools use E.C. months. |
| 4 | Payslips | Staff see their own approved payslips and download a PDF (private, no public link) (D156). |
| 5 | Lesson plans | Per section, subject and week. Approval is a school switch (off at first). When it is on, the principal or vice approves the plan or sends it back with a note. Nobody reviews their own plan (D159). |
| 6 | Class diary | After each lesson the teacher writes what was taught (from "Today" in one tap, or by class and subject, up to 60 days back). "Families see the diary" is a switch per class (off at first). Families see the last 30 days, without electives the child does not take, and no staff names (D160). |
| 6b | Teacher "Today" | Each lesson on "Today" now has one tap to the diary and to marks. My timetable and cover lessons were already built in Phase 3. |
| 7 | Finish | Demo data, phone fixes, speed check, browser tests, this report. |

Every part is its own module with its own ON/OFF switch. Decisions this phase: **D153–D161**.

## Demo data (new, Sunrise Demo School)

| Thing | What is there to try |
|---|---|
| Leave | demo.teacher1: annual leave last month (approved), sick leave next week (waiting for the principal). demo.teacher2: one unpaid day last month (approved). |
| Payroll | Sign in as **demo.owner** → Payroll. Last month is approved (36 payslips; teacher2's unpaid day is cut). This month is a draft you can change and approve. Items: Transport, Housing, Income tax, Pension. |
| Payslips | demo.teacher1 → My payslips: last month, with PDF. |
| Lesson plans | Approval is on. demo.teacher1 has one approved, one waiting and one sent back ("Please add a group task."). |
| Class diary | demo.parent / demo.student: the child's Grade 4 class shares its diary (23 entries from the last 5 school days). |

## Proof

| Check | Result |
|---|---|
| PHP tests | **1,981 passed** on SQLite and on MariaDB (CI also: MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **258 passed** |
| Browser tests | 6 new (payroll owner, staff blocked + own payslips, leave and lesson plans, leave requests, diary teacher, diary child). The whole browser suite (106 runs) passes locally in Chrome on a phone and a desktop |
| Larastan, Pint, ESLint, TypeScript, Prettier, build | 0 errors, 0 warnings |
| Tests fail before, pass after | 18 rules were broken on purpose (pay cut, caps, owner only, future months, empty or negative payroll, own leave, own plan, "say what to change", diary days, family 30 days, electives, class switch). 3 had no test; tests were added (see below). One left alive is harmless: a "never below zero" guard on gross pay, which cannot go below zero. |
| School isolation | The isolation test covers every new table |

Speed on the demo school (822 students, 36 staff on payroll), best of 3:

| Screen | Time |
|---|---:|
| Payroll months / one month / staff pay | 31 / 33–42 / 68 ms |
| Recalculate a month (36 people) | 53 ms |
| Leave requests / my leave | 40 / 31 ms |
| Lesson plans / class diary lists | 34 / 33 ms |
| My payslips | 27 ms |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| A signed-out call to the API without a JSON header gave a server error (500) instead of "not signed in" (401) | Fixed for the whole API (`SignedOutApiTest`) |
| Phones (320 px): the diary form was too wide; the month name in date fields was cut off ("Decembe") | Narrower day and year boxes; "September" now fits |
| A timetable browser test failed only on Fridays (a hidden phone day picker also said "Saturday") | The test now reads the day headings |
| No test for: net pay of exactly −0.01 blocks approval; an approver cancelling their own approved leave; the edge of the family diary's 30 days | Tests added; each now catches the broken rule |

## What I could NOT test here

- Real email and push delivery of "your payslip is ready" (tested with fakes).
- Safari/Firefox on real devices (CI runs WebKit and Firefox; here only Chrome).
- The payslip PDF is checked by tests (it opens as a PDF; only the person and the owner can get it; not before approval), not printed on paper.

The repo is PUBLIC; make it private when the project is finished.

## Your open tasks

1. Merge **#41**, then **#46**, then **#47** — "Create a merge commit".
2. Host details: PHP and MySQL/MariaDB versions, emails per hour.
3. Delete the `_to_delete` folder on your PC.
4. Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number, Twilio keys, VAPID (push) keys.
