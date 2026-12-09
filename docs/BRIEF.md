# SchoolMS — Full brief

Saved: 2026-12-01. Read at the start of every session.

> Decisions made later (Q1–Q17 answers, the name SchoolMS, the shadcn-admin layout, and the 5 rules) are still valid and win over anything older in this brief.

```text
NEW PROJECT: a GLOBAL School Management System (SaaS) called
SchoolMS. Follow the project instructions all the time (progress
updates, ask when unsure, no mistakes, PC sync, secrets, very simple
English).

==================================================================
0. WHO, WHAT, HOW
==================================================================
- For: KG/nursery, primary, secondary schools, AND tuition centres +
  language/computer/skills centres. Global market, all countries
  equally from day one.
- Web only: phone-friendly + installable PWA (no mobile app). Built
  API-first so a mobile app or public API can come later.
- Users: owner/principal/vice, admin staff (registrar), accountant/
  cashier, teachers, parents, students, + my Super Admin team.
- Tech: Laravel 13 (PHP 8.3+), MySQL 8 AND MariaDB 10.11+, React +
  real shadcn/ui + the shadcn-admin layout (MIT, credited), Tailwind.
  Same stack for schools AND Super Admin.
- Hosting: cPanel shared hosting first (database queue run by cron
  every minute), VPS later. Must work on both. Domain: a subdomain of
  kulmiss.com for now.
- ONE login address for everyone. NO subdomain per school, NO public
  school page, NO school custom domains. The account knows its school.
  Owners have ONE school each. One person = one account (email or
  phone) with a role in each school; parents and teachers may belong
  to several schools and choose which one after signing in.
- Languages: English now, fully ready for more (no hard-coded text,
  RTL-safe). Landing page: English.
- Theme: light/dark following the device. Each school's logo +
  colours appear on its portal, report cards, receipts, ID cards and
  certificates.
- Browsers: Chrome/Edge, Firefox, Safari (iPhone/Mac), Samsung
  Internet (last 2 versions). Opera Mini extreme mode: a friendly
  "please open in Chrome" message.
- Speed: pages < 1 s on phones; schools up to 10,000 students.
- Smart features with ZERO cost (no paid AI): rule-based report-card
  comment suggestions, an automatic timetable generator, and insights
  (e.g. "5 students dropping in Maths").

==================================================================
1. ARCHITECTURE (modular)
==================================================================
- Core + modules. Each module: own migrations, models, routes, API,
  React pages, permissions, menu items, settings, notifications,
  tests, and a feature switch.
- Super Admin can turn EVERY feature/module ON/OFF: globally, per
  plan, per school (+ the school owner can turn things OFF).
  Effective = all levels ON. Plans also limit: number of students,
  branches, storage, modules.
- Multi-tenant: one database, every row tagged by school, a global
  scope applied automatically, and tests that prove no school can
  ever read or change another school's data (UI, API, files, exports,
  search, queues, notifications).
- Branches: one school can have many branches with shared reports;
  staff can work in several branches (permissions per branch);
  students can move between branches (history + fees follow).
- docs/modules.md ("how to build a new module") + a module template.
- Money stored as whole cents (no floats).

==================================================================
2. MY DECISIONS (follow all)
==================================================================
SIGN-UP, PLANS, BILLING (my income)
- Schools sign up themselves → setup wizard (name, levels, branches,
  year/terms, classes/sections, subjects, grading, calendar type,
  currency, time zone, date format, week start, weekend days, student
  ID format) → optional sample classes/subjects (1 click to clear).
- Plans by size: Free / Basic / Pro (limits + regional prices
  suggested in Phase 0, editable by me; extra 500-student packs on
  Pro; my invoices in USD). NO trial, NO referral, NO coupons.
  Billing periods: monthly, per term (fixed 4 months), yearly
  (discount).
- Schools pay me OUTSIDE the system: WhatsApp, email, or an "Upgrade
  request" form inside the system (→ Super Admin + Telegram) → I
  activate the plan by hand. Automatic PDF invoices + receipts from me
  (my company details, optional tax % set by me).
- Paid plan ends → reminders before → 7-day grace → if within Free
  limits: drop to Free and keep working; if over Free limits:
  read-only (data safe) until they upgrade.
- School closing: the owner requests closure → I decide. Data
  retention after a school leaves: I decide per school.

LOGIN + SECURITY
- Staff/parents: invited by the school (email/SMS link or code) OR
  given a username + password by the school; Google sign-in also
  allowed. Young students: username + PIN made by the school; the
  school can also set an age below which students have no login.
- Usernames unique worldwide, schools pick them freely; when taken,
  suggest free ones instantly. PIN: locks 15 min after 5 wrong tries,
  a teacher can unlock, repeated locks alert the school.
- Passwords: simple minimum length. 2-step sign-in optional; the
  school can require it for staff. Login history + "sign out all
  devices". Auto sign-out for staff after inactivity (school sets the
  time); parents stay signed in.
- Activity log of who changed what (marks, fees, settings), can't be
  edited. Marks locked after publishing (changes need the principal).
- Fraud checks: flag big mark changes after publishing, many
  deletions, odd cash voids → alert the owner.
- Delete = archive (restorable). Permanent delete only by the owner +
  typing CONFIRM. Recycle bin: 30 days, then auto-delete; receipts,
  payments, invoices, published marks and logs can never be deleted
  (only voided/archived).

ROLES
- Prebuilt roles: owner, principal, vice principal, registrar/admin
  staff, accountant/cashier, teacher, parent, student. PLUS custom
  roles with chosen permissions.
- Every field visible only to roles allowed to see it (e.g. medical
  notes, staff bank details only for owner/accountant). Class teachers
  see allergy/medical alerts for their own class only.
- Teachers: the school decides per teacher which classes/subjects they
  can see; a class teacher sees their own class fully.
- Parents see ONLY their own children; one parent account sees all
  their children (child switcher).

STUDENTS + FAMILIES
- Profile: photo (upload or device camera, auto crop), birth date,
  gender, address, several guardians + emergency contact, medical
  notes & allergies, documents (birth certificate, previous school),
  each visible only to allowed staff; private files (no public URLs).
  Storage limits per plan.
- Student ID numbers: the school chooses auto-generated (own format)
  or typed by hand.
- Staff add students (NO online admissions). Excel/CSV import of
  students, parents, staff (template + error check) + duplicate
  warning (same name + birth date + parent phone).
- NO transfers between different schools on the platform.
- Year end: bulk promotion with rules (pass → next class, fail →
  repeat, leavers → alumni), review before saving. Every year
  archived, read-only, searchable.

ACADEMICS
- Classes → sections (each with a class teacher); core subjects +
  electives per student.
- Years, terms, holidays and events set by each school; calendar type
  chosen by the school: Gregorian OR Ethiopian (E.C.). For money in
  E.C. schools: 12 money months, Pagume days added to Nehase.
- Events visible to parents; iCal export link.
- Holidays automatically: no attendance, timetable skips them,
  payroll absence ignores them, due dates move to the next working
  day.
- Bell schedule: periods + breaks set per day. NO rooms.
- Timetable: drag-and-drop with clash warnings AND an automatic
  generator with rules (max periods per teacher per day/week, teacher
  unavailable times, subjects spread across the week, double periods).
  Substitutions when a teacher is absent.

ATTENDANCE
- School chooses daily or per-period. Statuses: present, absent,
  late, excused + the school's own.
- Teacher taps on the class list, QR scan of the student ID card
  (random code, no personal data), staff check-in/out. Works OFFLINE
  and syncs later. Parents alerted for absent/late.
- Teacher "Today" screen: today's classes → one tap to attendance,
  marks, diary.

EXAMS, MARKS, REPORT CARDS
- The school defines exam types + weights + fully custom grading.
- Marks entry in an Excel-like grid (phone + PC), auto totals,
  grades, ranks. Works OFFLINE. Offline changes arriving AFTER
  publishing are rejected: "Results are locked. Ask the principal."
- Exam timetable, admit cards, mark sheets + class ranking. Rank shown
  to parents: school chooses.
- Report cards: several beautiful templates with school logo/colours
  (mPDF); principal approves → publish → parents notified + PDF in the
  portal + PDF emailed.
- FEE LOCK (school setting): a child counts as unpaid when the overdue
  amount (past due) is above a small minimum the school sets. Then: no
  results in the portal (parent AND student), NO report-card email, NO
  marks in the weekly summary until paid. Quiz results stay visible.
- Smart comment suggestions (rule-based) the teacher can edit.
- Certificates + letters: ready templates with placeholders.
- ID cards: several templates, school colours, front + back, QR.
- Paper sizes: A4, Letter, 80 mm thermal, CR80.

FEES + FINANCE (no money passes through my system)
- ONE currency per school. Fee types per class, instalments, due
  dates, automatic late fees (fixed or %, waivable with a reason).
- Discounts + scholarships approved by owner/principal. The SIBLING
  discount rule is approved ONCE by the owner, then applied
  automatically. Cashiers can never give discounts alone.
- The school records payments (cash, bank, mobile money). Partial
  payments → oldest debt first (cashier can change). Refunds +
  advance/credit balance (owner approval, logged).
- Receipts: automatic sequential numbers per branch; can't be edited
  or deleted, only voided (with reason).
- Opening balances import. Cashier daily closing; owner sees totals
  per cashier. Fee reminders on the school's schedule.
- Reports: collected vs owed, debtors + reminders, payroll totals,
  simple income vs expenses (simple expense log in the core).

STAFF + PAYROLL + TEACHER TOOLS
- Staff records: contracts + documents, qualifications, bank details
  (encrypted; owner/accountant only), emergency contact.
- Payroll: salary + allowances + deductions, simple deduction rules
  per school, automatic absence deduction (holidays ignored),
  payslips.
- Leave: simple request → approve.
- Lesson plans (school chooses if approval needed), class diary
  (school chooses per class if parents see it), own timetable +
  substitutions.

PARENTS + STUDENTS PORTAL
- Parent home: child switcher, today (attendance, homework), fees +
  payment history, latest results + progress charts, notices + events.
  "Simple mode" for parents.
- Parent requests: absence/leave, certificate/letter.
- Student: timetable, homework (VIEW ONLY, no uploads), results,
  attendance, online quizzes, notices.
- Quizzes: multiple choice, true/false, short/numeric (auto-marked),
  timer, random order, question bank, anti-cheat (shuffle, limited
  attempts, answers after deadline, tab-leave warning).
- Behaviour: incidents + merits as records (no points); parents
  notified if the school chooses.
- Surveys for parents.

COMMUNICATION
- Notices targeted (all, class, section, group, one parent, staff);
  read receipts + resend to unread.
- Messages: per school setting; default parent ↔ office, optional
  parent ↔ teacher; office hours; logged and visible to the principal
  (screen shows "Messages may be seen by school leadership"); can be
  turned off. No student-to-student chat.
- Notifications: absent/late, fees (due/overdue/receipt), results,
  behaviour, homework posted + reminder day before, quizzes, event
  reminder, weekly child summary. Parents choose per type AND channel.
- Channels: PWA push (asked politely after login), email (cPanel SMTP
  now with a slow throttled queue; provider later), SMS, WhatsApp.
  SMS/WhatsApp: the school buys credits from me OR connects its own
  provider; providers pluggable per country.

DASHBOARDS + REPORTS
- A dashboard per role with lots of data and beautiful, smooth charts
  (attendance, results per class/subject/teacher, fees over time,
  enrolment growth…), fed by summary tables for speed.
- Ready-made reports only. Excel/CSV + PDF export everywhere useful.
- Global search (Ctrl+K).

SUPER ADMIN (me) + MY HELPERS
- Dashboard with rich, smooth charts: schools (new, active, country,
  plan), money (plans sold, expiring, SMS credits), usage, health.
- Manage schools, plans/limits/prices, switches, billing, SMS
  credits + providers, "What's new" posts, maintenance mode (per school
  or all), feedback/bug reports, closure requests.
- I can open ANY school and "log in as" any user; schools are not told
  each time. The privacy policy and terms say only in general words:
  "Platform support staff may access accounts to give support and keep
  the service safe."
- Helpers (support, billing) only do their job; their actions go in a
  PRIVATE log only I can see.

HELP + SUPPORT
- WhatsApp support button, help centre (articles + video slots),
  simple docs with screenshots, guided tour per role + "Getting
  started" checklist, feedback/bug button (with screenshot) → Super
  Admin + Telegram.

OPERATIONS
- Backups: daily encrypted + weekly encrypted copy to my Telegram
  (split > 50 MB; key never in Telegram); restore test documented.
- Watchdog: email + Telegram alerts (errors, queues, backups, storage,
  low SMS credits). Daily summary to me by email + Telegram.
- Files: server disk now, R2/S3 later by switch. Images resized +
  WebP + size limits.
- Logo: book-and-sprout with the text "SchoolMS".

LATER MODULES (plan now, build later)
Library, transport, full accounting, inventory, canteen, hostel,
online classes, alumni, health/school nurse, public API, more.

==================================================================
3. LANDING PAGE: VERY COOL, MODERN, ATTRACTIVE
==================================================================
- 3 design directions (concept image), pick the best, show all 3.
- Premium modern design: bold hero, real screenshots in laptop +
  phone frames, subtle CSS animations (reduce motion respected), clean
  typography, light + dark.
- Sections: hero (Start free / Try the live demo) · trust strip (only
  REAL numbers, hidden until real) · module grid · role tabs (owner,
  teacher, parent, student) · key features (QR attendance, Excel-like
  marks, report cards, fees + receipts, parent portal, offline,
  phone-friendly) · insights + charts preview · security & privacy ·
  pricing (monthly/term/yearly toggle, from Super Admin) · 3 steps ·
  FAQ · final call to action · footer.
- Original illustrations/icons only; free-licence photos credited.
- Lighthouse mobile ≥ 95 in all 4, LCP < 1.5 s, CLS 0. SEO + sitemap.

==================================================================
4. DEMO DATA: FULL, REALISTIC, NOTHING EMPTY
==================================================================
- Dev seed AND live demo: realistic data in EVERY module and screen:
  3 schools (KG–secondary with 2 branches, primary, tuition/skills
  centre), 1,500 students (generated avatars), families with siblings,
  staff, classes/sections/subjects/electives, a full year + the
  previous year archived, timetables, a year of attendance, exams +
  marks + published report cards, fees (paid/partial/overdue/
  discounts/late fees/refunds), receipts, cashier closings, expenses,
  payroll + payslips, leave, lesson plans, diary, notices, messages,
  quizzes, behaviour, events, surveys, notifications, activity log.
- Dashboard charts show real-looking trends for every role.
- Live demo: its own database + address, restored nightly from a
  ready copy; logins for every role on the landing page; never sends
  real email/SMS/push; never touches real schools.
- Tests: every page of every role has data in the demo.

==================================================================
5. PHASES (stop after each so I can test)
==================================================================
P0 plan ✅ · P1 foundation ✅ · P2 people + structure + timetable ·
P3 attendance + Today screen · P4 exams/report cards/promotion/
certificates/ID cards · P5 fees + finance (core launch ready after P5
+ parent portal basics) · P6 portal + communication + quizzes ·
P7 payroll + teacher tools · P8 dashboards + Super Admin billing/
helpers/impersonation · P9 landing + live demo + help + ops + deploy
guide + module docs.

==================================================================
6. TESTS (must prove it)
==================================================================
School isolation on every model/endpoint · role/permission matrix ·
money maths (cents) · dates (time zones, E.C., weekends, holidays) ·
offline sync + locked results · fee lock · plan limits + plan end ·
demo has data everywhere · browsers (Chrome, Firefox, WebKit,
Samsung-size) on phone/tablet/desktop, light/dark · Lighthouse ≥ 95 ·
speed with 10,000 students · OWASP security, private uploads, rate
limits, 2-step, secrets scan.

==================================================================
7. REPORT (every phase: simple English, .md + short chat summary)
==================================================================
What was built + screenshots · test numbers, speed, CI · progress % ·
my tasks · questions (recommendation first) · what you could NOT
test · the ONE PR to merge + run steps (Laragon) · "The repo is
PUBLIC; make it private when the project is finished."
```
