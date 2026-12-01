# Modules + screens (Phase 0 draft)

## How modules work

- Each module lives in `modules/<Name>/` with: migrations, models, routes (web + API), policies/permissions, menu items, settings, notifications, React pages, tests, and a `module.json` (key, name, version, depends_on, default plans).
- The core reads `module.json` files; it never needs changes to add a module.
- A module is ON for a school only when: **global switch ON + plan switch ON + school switch ON**. Features inside a module have their own switches (same 3 levels).
- When a module is OFF: menu hidden, routes return 404, API returns 403, jobs/notifications skip it, data is kept.

## Module list

| # | Module | Type | Phase | Suggested plans |
|---|---|---|---|---|
| 1 | Core: tenants, auth, roles, field permissions, branches, settings, files, activity log, recycle bin, search, PWA shell | core | 1 | all |
| 2 | School setup (sign-up + wizard, sample data) | core | 1 | all |
| 3 | Super Admin base | platform | 1 | — |
| 4 | Academic structure (years, terms, classes, sections, subjects, electives) | core | 2 | all |
| 5 | Calendar (holidays, events, Ethiopian calendar, iCal) | core | 2 / 6 | all |
| 6 | Students + families + guardians | core | 2 | all |
| 7 | Staff records | core | 2 | all |
| 8 | Import (Excel/CSV + duplicates) | module | 2 | all |
| 9 | Timetable (bell schedule, manual, generator, substitutions) | module | 2 | Basic+ (generator: Pro) |
| 10 | Attendance (daily/period, QR, offline, alerts) | module | 3 | all (QR + staff check-in: Basic+) |
| 11 | Teacher Today screen | module | 3 | all |
| 12 | Exams + marks + grading | module | 4 | all |
| 13 | Report cards (templates, approval, fee lock, smart comments) | module | 4 | all (extra templates: Basic+) |
| 14 | Promotion + year archive | module | 4 | all |
| 15 | Certificates + letters | module | 4 | Basic+ |
| 16 | ID cards | module | 4 | Basic+ |
| 17 | Fees + receipts + cashier closing | module | 5 | all |
| 18 | Discounts, scholarships, late fees, refunds, credits | module | 5 | Basic+ |
| 19 | Expenses (simple) | core | 5 | all |
| 20 | Finance reports | module | 5 | Basic+ |
| 21 | Parent + student portal | module | 6 | all |
| 22 | Notices | module | 6 | all |
| 23 | Messages | module | 6 | Basic+ |
| 24 | Notifications + channels (push, email, SMS, WhatsApp) | core | 6 | push+email all; SMS/WhatsApp with credits |
| 25 | Homework (view only) | module | 6 | all |
| 26 | Quizzes + question bank | module | 6 | Pro |
| 27 | Behaviour | module | 6 | Basic+ |
| 28 | Parent requests | module | 6 | Basic+ |
| 29 | Surveys | module | 6 | Pro |
| 30 | Payroll | module | 7 | Pro |
| 31 | Leave | module | 7 | Basic+ |
| 32 | Lesson plans | module | 7 | Basic+ |
| 33 | Class diary | module | 7 | Basic+ |
| 34 | Dashboards per role | core | 8 | all (advanced charts: Basic+) |
| 35 | Reports + exports | core | 8 | all |
| 36 | Insights | module | 8 | Pro |
| 37 | Fraud checks | module | 8 | Pro |
| 38 | Super Admin: billing, credits, helpers, impersonation, What's new, maintenance, feedback | platform | 8 | — |
| 39 | Help centre, tours, checklist | core | 9 | all |
| 40 | Ops: backups, watchdog, daily summary | platform | 9 | — |
| Later | Library, transport, full accounting, inventory, canteen, hostel, online classes, alumni, health, public API | module | later | your choice |

## Screens per role (main ones)

| Role | Screens |
|---|---|
| Everyone | Sign in, choose school, PIN sign-in, 2-step, forgot password, profile, devices + sign-out-all, notification settings, help, Ctrl+K search |
| Owner | Dashboard, school settings, branches, roles + field permissions, modules on/off (within plan), plan + upgrade request, approvals (discounts, refunds, sibling rule, mark changes), cashier totals, fraud alerts, activity log, recycle bin, closure request |
| Principal / vice | Dashboard, classes/sections, teachers' scopes, timetable, exams, report-card approval + publish, mark change requests, lesson plan approval, messages oversight, notices, behaviour, leave approval |
| Registrar | Students list/profile/add/import, families, guardians, staff records, enrollments + branch moves, documents, certificates/letters, ID cards, promotion, requests inbox |
| Accountant / cashier | Fee setup, student account, take payment, receipt print (A4 / 80 mm), voids, refunds, daily closing, debtors, reminders, expenses, payroll, finance reports |
| Teacher | Today, attendance (tap list + QR), marks grid, homework, quizzes, behaviour, lesson plans, diary, own timetable + substitutions, class view (class teacher), messages |
| Parent | Home (child switcher), attendance, homework, fees + history, results + charts, report-card PDF, notices, events, messages, requests, surveys, simple mode |
| Student | Home, timetable, homework, results, attendance, quizzes, notices |
| Super Admin | Dashboard, schools (open, log in as), plans + prices, feature switches, billing + invoices, upgrade requests, SMS credits + providers, What's new, maintenance, feedback, closure requests, helpers + private log, health |

A full screen inventory (with every list/detail/form/dialog) is made at the start of each phase. It is also the list for the "every page has data in the demo" test.
