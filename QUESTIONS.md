# Questions log

## Answered (2026-12-01)
Q1 A · Q2 C · Q3 A · Q4 A · Q5 A · Q6 A · Q7 B · Q8 A · Q9 B · Q10 A · Q11 A · Q12 A. See DECISIONS.md D1–D13.

## Answered (2026-12-01, round 2)
Q13 A (extra 500-student packs) · Q14 A (USD) · Q15 name = "SchoolMS" · Q16 A (Clarity) · Q17 A (plans OK). See D19–D23.

## Open
None.

## Small technical choices (Claude decided)
- Docs live in `docs/plan/`, design files in `docs/design/`.
- Branches: `main` (releases), `develop` (integration), `phase-N/...` feature branches.
- Speed numbers and how to repeat them: `docs/dev/speed.md` (`scripts/measure-big-school.mjs`).
- Browser tests read the demo data through the app's own API (with the page's sign-in) to pick a class and a school day.
- Dashboards (Phase 8): day totals live in a summary table (`stat_days`). Modules plug in a `StatSource`; a past day is counted once and kept, a change to a watched record makes that day count again, today is always live. Nightly `stats:recount` (01:45) counts the last 7 days again (safety net for bulk changes) and a year ahead. Attendance is also kept per class and for the whole school, so a chart reads a few rows a day. Measured with 10,000 students (1.9 million attendance marks): owner dashboard 225 ms (500 ms cold), teacher 97 ms; nightly count 0.8 s (first night 12 s).
- Q91–Q94 answered — see D162–D165.
- Reports (Phase 8): one core exporter for all ready-made reports. CSV (BOM, formula-safe, money as exact text), Excel (numbers stay numbers), PDF (school header, sideways when wide). Modules add reports; each checks its own right. The core reports page uses class sections from the Academic module, which is a core module (always on). The "Reports" menu item shows only to people with at least one report.
- Fraud alerts (D163, D166): a core FraudAlarm interface (quiet by default); the Fraud module gives the real one. Exams and Fees call the interface, so no module depends on another. Deletions are counted from the activity log ("deleted" or "archived").

## Answered
- Q38 owner/principal only, Q39 A, Q40 A, Q41 A, Q42 both add up — see D102–D106.
- Q27 A, Q28 A, Q29 A — see D99–D101. D98 approved by the owner.
- Q30 A, Q31 owner approves, Q32 A, Q33 A, Q34 A, Q35 A, Q36 A, Q37 A — see D91–D97.
- Q22: A — see D78.
- Exams (Phase 4): weights kept in hundredths of a percent (`weight_bp`, 100% = 10000) so they add up exactly. Built-in scales "Standard (A–E)" and "Words (KG)" are made the first time they are needed; KG classes use words by default.
- Exam types and grading scales are deleted only when unused (like attendance marks); exams go to the recycle bin.
- Settings may now be saved empty (new migration): "late after" could not be cleared before (bug found in Phase 4 step 1).
- Marks (Phase 4 step 2): a mark sheet = one subject of one exam for one section, saved whole with a version (offline-safe, like attendance). Every applied save id is kept, so a re-sent save is never an error.
- Results are worked out from the marks each time (never stored), so they can never be out of date. Positions: equal averages share a place (1, 2, 2, 4).
- Teachers enter the subjects they are assigned (teacher scopes); the exams office enters all, also after an exam is closed. Demo: exams stay open for 30 days after they end.
- Promotion ladder (Phase 4 step 5): KG → primary → secondary are one ladder; each centre level (tuition, language, computer, skills) is its own ladder. Order: level, then the class's sort number, then the name read naturally ("Grade 2" before "Grade 10"). The new section is the one with the same name in the next class, else its first section.
- "Must pass" subjects are a school setting (`exams.must_pass`); a deleted subject simply stops counting.
- Promotion suggestions use all marks of the year, also from exams not yet published; the screen warns how many exams are not published.
- Certificates (Phase 4 step 6) are their own module ("certificates", all plans, can be switched off). Numbers: CERT-YYYY-NNNN and LET-YYYY-NNNN, counted per school and per calendar year of the issue date (gap-free counter). The text is stored exactly as printed; a template change never changes a paper already given. Papers are never deleted, only withdrawn with a reason.
- Placeholders are a fixed list (e.g. {student_name}, {section}, {his_her}); an unknown one is refused when the template is saved. Every value is escaped on the paper.
- PDF maker (core): custom sizes (the CR80 card) are given tall-first because mPDF turns wide-first sizes the wrong way round; tested in tests/Unit/Pdf. A new `sheets()` puts card pages on A4/Letter to cut out (FPDI, already inside mPDF).
- Fee lock rule: owner only (D109); logged as "Changed the fee lock".
- The "Waiting" tab shows extra money and refunds of the students the person may see; only the owner gets the decision buttons, people with `fees.collect` get "Mark as given back".
- Lock order for money steps is always: student row first, then charges (no two steps wait on each other).
- Closing is per cashier (the person who received the money) and school day; a cashier closes only their own day, today or up to 31 days back (like backdating). A day can be closed with nothing taken (counted 0).
- Expected cash = cash receipts (not void) − cash given back that day by that cashier. Bank and mobile money given back do not touch the drawer, so they are still allowed on a closed day.
- A receipt voided after closing does not change the closing (it is a snapshot); the closings list marks it "Changed after closing".
- New right `fees.reopen_day` (default: accountant; the owner has every right). People with it see every cashier's closings; others see only their own.
- Debtors: every fee still owed (all years), most overdue first; overdue groups by days late 1–30, 31–60, 61–90, 91+; class/section = where the student is now; CSV with formula guard. Former students who still owe are listed and marked.
- Reminder schedule is changed by people with `fees.manage` (like the late fee rule); days from -60 to 365, at most 8.
- Expenses and other income are a core module "finance" (always on, like the brief's "expense log in the core"); menu "Expenses" in the Money group. Rights: finance.view (principal, accountant), finance.record and finance.void (accountant; the owner has all).
- Entries: dated today or up to 366 days back; bank and mobile money need a reference; starting categories (8 expense, 4 income) are made the first time a school opens the log, and can be added, renamed and deleted (recycle bin; entries keep their category).
- Other income and expenses are not part of the cashier daily closing (that counts fee cash only, D110).
- Income vs expenses: fees received (receipts not void, by payment date) minus fees given back (by the date given back) + other income − expenses, per month; default the last 12 months, at most 24. Modules plug income in through the core `IncomeSources` (the core never names Fees).
- Collected vs owed: one school year, per class (the class the student was last placed in that year); cancelled fees left out; % collected with one decimal, rounded half up. Shown on the Fees "Reports" tab above the debtors list.
- Notifications (Phase 6 step 1) is a core module (always on). Right `notifications.manage` (principal by default) switches channels for the school; each person picks channels per notification kind; "in the app" is always on.
- Phone numbers for SMS/WhatsApp must be in international form (E.164, e.g. +254712345678); others are skipped with a note.
- Sending is off on test servers (`SCHOOLMS_NOTIFICATIONS_FAKE=true` by default) and always off on the demo school; skipped items are marked "Not sent" and credits are given back.
- Email: at most `SCHOOLMS_EMAIL_PER_HOUR` per school per hour (default 100), the rest wait; failed items are tried 3 times; a stuck item is retried after 30 minutes.
- SMS credits: one part = 1 credit (160 letters, or 70 with non-Latin letters; longer texts are split into 153/67), one WhatsApp message = 1 credit.
- Default channels (a person can change them): absent = app + push + email + SMS; late, receipts, results, report cards = app + push + email; fee reminders = app + push + email + SMS; PIN locked = app + push + email. SMS only goes out when the school turns SMS on and has credits (or its own account).
- A fee reminder covers only the fees due a reminder that day (same as the Phase 5 "due a reminder today" list), with the earliest due day in the text.
- Parents are found through guardians who have an account; students and guardians in the recycle bin are left out. Brothers and sisters: each child is its own notification.
- Parents of students whose results are held by the fee lock are still told results are ready (they see "held" when they open them).
- A wrong PIN lock for an unknown username tells nobody (there is no school to tell).
- Rate limits: every "throttle:N,M" now counts per route (own middleware `ThrottlePerRoute`). Laravel's unnamed limits shared one count per person across all limited routes, so for example typing in a search box could block a logo upload. Found by the permission test when Notices added routes; test `RateLimitsTest` fails before, passes after.
- Notices: a teacher's "staff too" tick is ignored (only the office may reach staff); "whole school" means parents of active students, plus staff when ticked; a class or section means students placed there now (current school year).
- "Send again to unread" at most once an hour per notice; the list of who read it shows up to 2,000 people, unread first.
- Messages: new rights messages.office (principal, vice principal, registrar), messages.teacher (teacher; also the office roles, because they invite teachers and may only give rights they hold), messages.view_all (principal, vice principal: read every conversation), messages.manage (principal: office hours, parent ↔ teacher switch). Parent ↔ teacher starts OFF; office hours start Mon–Fri 08:00–16:00.
- Leadership reads every conversation but writes only where they are a side (the office inbox). When the school turns parent ↔ teacher off, those conversations stay readable but closed.
- A message alert says who wrote and the subject only (not the text), so emails/SMS carry less private detail. Text up to 2,000 letters; a subject up to 120.
- Students cannot use messages (no student chat, brief).
- Parent portal: a new module "portal" with rights portal.view (parents; also the office roles, because they invite parents) and portal.requests (principal, vice principal, registrar). Menu "My children" (portal.view) and "Parent requests" (portal.requests).
- Portal cards are a core plug-in point (`App\Portal\PortalCards`): each module gives its own card (attendance, fees, results, notices, events) and the screen draws every card the same way, so new modules plug in without changing the portal. A card that fails is left out; the page still shows.
- Cards: attendance = today + absent/late in the last 30 days; fees = still to pay, late, next to pay; results = latest published exam (average + grade; position only when allowed); notices = new count + latest; events = parents' events in the next 14 days (all branches).
- Simple view (D135) and the chosen child are remembered on that phone/computer only.
- Requests: an absence is 1 to 30 days, from 2 weeks back to 3 months ahead. Issuing a letter also needs certificates.issue. A letter the school takes back (revoked) can no longer be downloaded.
- Exam setting "parents see the position" (exams.parents_see_rank, off) only works when positions are shown at all.
- Student portal: right portal.self (students; also the office roles, because they invite students), menu "My school" (/portal/me). Students see attendance, results, notices, events and today's lessons, not fees (the brief lists no fees for students). Fee pages stay for parents only.
- Portal cards say who they are for (parents, students). Parents also can open the child's week timetable page; the "today's lessons" card is on the student page only.
- The week timetable leaves out electives the student does not take.
- Certificates template form: after a placeholder button, the cursor goes back to the text only if focus did not move elsewhere (fixed a race that sometimes put typing in the wrong box).
- Behaviour: a record that tells parents is always shared with the family too (a parent should be able to open what they were told about).
- Behaviour: the ready category list is made for a school the first time its categories are needed; hidden categories stay on old records.
- Behaviour: the day it happened is from one year back to today (not in the future).
- Surveys: a survey can be changed only before it is sent. Once sent, the list of parents is fixed (parents who join later are not added).
- Surveys: open until the end of a "last day" the school picks (school time), from today up to 90 days ahead.
- Anonymous surveys: the answer is stored without the parent and without a time; the "who answered" list keeps only yes/no, and texts are shown in A–Z order, so the order cannot point to a person.
- Leave: the days of a request count against the school year that holds its first day (or, between two years, the next year). A request cannot run into the next school year; ask for two parts.
- Leave: working days follow the school calendar (weekends and school-wide holidays are not counted).
- Leave: a request may not overlap another waiting or approved request of the same person; it may not use more days than are left (types with no limit excepted).
- Leave: the person cancels their own waiting request; an approver cancels approved leave (not their own); refused and cancelled leave gives the days back.
- Leave: the ready list (Annual 21, Sick 10, Maternity 90, Paternity 5, Unpaid no limit) is made the first time; the school changes or hides types.
- Payroll: the absence cut is worked out on the basic pay only (allowances stay whole); % of basic means % of the full basic pay.
- Payroll: allowances come first, then deductions; "% of gross" deductions use the gross after the cut and allowances.
- Payroll: a month's payroll can be made for this month or earlier months; one per month; a draft can be worked out again (days the owner typed stay) or thrown away; approved months are locked.
- Payroll: who is on it = active members with pay set and "on the monthly payroll" ticked; people taken off disappear from a draft when it is worked out again.
- Payroll: missing check-ins are shown only in schools where staff check in at all.
- Payroll: amounts are typed without thousands separators (25000.00), like everywhere else in the app.
- Lesson plans: one plan per teacher, class, subject and week; the week is the school week that holds the day chosen. Reviewers (principal, vice) may plan for any class. Sending back needs a note. With approval off, plans are simply kept (no status shown).
- Class diary: written for a lesson of the timetable (class, subject and period taken from it) or for a class and subject chosen; from 60 days back to today; families see the last 30 days, without electives the child does not take, and never the teacher's name.
- Teacher "Today": each lesson now has one tap to the diary and to marks (when those modules are on). Own timetable and cover lessons were already there (Phase 2–3).
- Billing: prices are monthly in US cents per region; term = 4 × monthly − 5% (half a cent up), yearly = 10 × monthly. Tax is kept in hundredths of a percent, half a cent up.
- Billing: a period runs from its first day to the day before the same date next month/term/year (31 Jan → 27 Feb, never into March).
- Billing: renewing the same plan with the same packs (also in the 7 grace days) continues after the last paid day; any other change starts today (see the open question on mid-period upgrades).
- Billing: invoice and receipt numbers count per year (INV-2026-0001, RCT-2027-0001), gap-free; void keeps the number. Invoices are never deleted.
- Billing: the plan check runs hourly (each school has its own "today"); each reminder and the end step happen once per end date, and missed days send only the latest reminder.
- Billing: "fits Free" = active students, branches, staff accounts (owner + people with a staff or custom role; parents and students do not count) and storage within Free's limits.
- Billing: a plan set by hand in Super Admin has no end date and no invoice; a school opened by hand after running out is not closed again for the same end date.
- Billing: a read-only school's owner can still open "Plan & billing" and send an upgrade request. The demo school is never billed.
- Billing: upgrade requests email the platform owner + billing helpers; Telegram too when SCHOOLMS_TELEGRAM_BOT_TOKEN and _CHAT_ID are set. One open request per school.
- Landing (Q-landing-1): prices show the visitor's region from the CF-IPCountry header (Cloudflare); with no header or an unknown country it shows region C, and the visitor can switch region on the page.
- Landing: the numbers strip (schools, people) shows only real open non-demo schools, counted once an hour, and stays hidden below SCHOOLMS_TRUST_MIN_SCHOOLS (25). A person in two schools counts once.
- Landing: the "Try the live demo" button and the demo logins show only when SCHOOLMS_DEMO_URL is set; WhatsApp and email only when SCHOOLMS_SUPPORT_WHATSAPP / _EMAIL are set.
- Landing: screenshots are made from the demo school with scripts/landing-shots.mjs, then turned into small WebP files with scripts/landing-images.php (desktop 560/800/1600, phone 260/390/780 wide).
- Help: an article file name is its address (/help/take-attendance); a bad header stops the page with a clear error (tested for every article).
- Live demo: `demo:reset` loads in about 8 seconds on MariaDB (49 MB copy, 1,555 students); building takes about 3 minutes while the demo keeps working. If the server stops in the middle of loading, run `php artisan up` on the demo.
- Live demo: needs a second empty database (<demo db>_build) that the demo's database user may change; the MySQL/MariaDB client tools (mysqldump/mysql or mariadb-dump/mariadb) must be installed.
- Getting started: the list hides itself when every step is done; "Hide" keeps it hidden until "Getting started" in the person menu. It can be changed while the school is read-only or in maintenance (it is the person's own list).
- Tour: a step whose menu item is not on screen (phones, closed menu) shows in the middle with "open the menu (☰)".
