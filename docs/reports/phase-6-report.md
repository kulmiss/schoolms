# Phase 6 report — Portals and communication

Date: 2026-12-03 · The ONE PR for this phase: **#46** (`phase-6/notifications` → `release/phases-2-5`).
It sits on top of #41 (Phases 2–5). Merge #41 first, then #46, both with **"Create a merge commit"**.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Notifications core | The bell, "my channels" per person and kind, school channels, push (PWA), email, SMS and WhatsApp (Twilio), SMS credits. The owner may use the school's own Twilio account (owner only). Each person gets the text in their own language. |
| 2 | Real alerts | Absent/late (after a 10-minute wait for corrections), PIN locked, receipts, fee reminders (once a day from 08:00), results and report cards published. |
| 3 | Notices | To the whole school, classes, sections, groups, one parent or staff. Teachers: only their own classes. Read receipts, "send again to unread", one private file. |
| 4 | Messages | Parent ↔ office (one shared inbox), parent ↔ teacher (school switch), office hours, leadership can read. Text only. |
| 5 | Parent portal | My children, a card from each module, fees / results (with a chart) / attendance pages, simple view, requests (absence, letters). |
| 6 | Student portal | "My school": today's lessons, the week, own results and attendance. No fees. |
| 7 | Homework | Teachers post for what they teach; electives only reach students who take them; one private file; alert when posted and a reminder the day before at the school's hour (17:00 at first), once. |
| 8 | Quizzes | Question bank (multiple choice, true/false, short answer, number). Timer kept by the server, 1–5 tries, mixed order per student, right answers only after closing, leaving the page is warned and counted. Scores stay out of exams. |
| 9 | Behaviour | Merits and incidents as records (no points). Teachers for their students, office for all. Ready category list the school edits. Parent alerts are a school switch (off at first). Families see only shared records, never the staff note. |
| 10 | Surveys | The office asks parents (school, classes, sections). One choice, several choices, rating 1–5, free text. One answer per family. Anonymous (no name and no time kept) or with names. |
| 11 | Finish | Demo data, speed check, browser tests, this report. |

Every part is its own module with its own ON/OFF switch (except notifications core and the portal frame).
Decisions this phase: **D118–D152** (all your answers of this phase are in DECISIONS.md).

## Demo data (new in this phase, Sunrise Demo School)

| Thing | What is there to try |
|---|---|
| New sign-in | **demo.student** (Omondi Achieng, Grade 4, child of demo.parent) — "My school", quizzes, homework |
| Demo parent | Her second child is now in **Grade 4** (was KG 3), so the child is old enough to sign in |
| Notices | "Mid-term break" (whole school) and "Class trip to the museum" (Grade 4) |
| Homework | 3 pieces: due tomorrow, in 2 days and next week |
| Quiz | "Quick number check" — open for 7 days, 15 minutes, 2 tries, 5 questions |
| Behaviour | A shared merit (parent told) and a staff-only incident |
| Survey | "School lunch", anonymous, sent; waits for the parent's answer |
| Messages | Parent asks the office about the bus; the office answered |

## Proof

| Check | Result |
|---|---|
| PHP tests | **1,847 passed** on SQLite and on MariaDB (CI also: MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **243 passed** |
| Browser tests | 6 new (portal + cards, results page, survey answer, quiz taken by the student, staff pages, teacher blocked from surveys). All pass locally in Chrome on a phone and a desktop |
| Results chart | Shown when a child has 2 or more published exams this year. Checked by eye with CAT 1 + CAT 2 published (in the demo, this year's exams wait for you to publish them) |
| Larastan, Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| Tests fail before, pass after | Every key rule was broken on purpose once and a test failed (about 45 checks this phase) |
| School isolation | The isolation test covers every new table (it caught survey answers without time columns) |

Speed on the demo school (822 students), best of 3:

| Screen | Time |
|---|---:|
| Parent portal / one child's cards | 35 / 38–66 ms |
| Student "My school" | 73 ms |
| Homework, quizzes, behaviour, surveys, notices, messages lists | 22–38 ms |
| Survey totals with 3,000 answers | 158 ms |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| Rate limits were shared between pages (typing in one search box blocked another action) | Counted per page |
| Phones: the bell made the top bar too wide at 320 px; ID cards and Grading too wide | Fixed; the width check now uses the real screen |
| A certificates test sometimes failed | A real focus race when clicking a placeholder |
| Behaviour: "settings" was read as a record id | Settings routes come first |
| Demo: the parent's "older" child was in KG (too young to sign in) | Second child is now in Grade 4 |

## What I could NOT test here

- Real push, email, SMS and WhatsApp delivery (needs your keys; the code is tested with fakes).
- Safari/Firefox on real devices (CI runs WebKit and Firefox; here only Chrome).

The repo is PUBLIC; make it private when the project is finished.

## Your open tasks

1. Merge **#41** (Phases 2–5), then **#46** (Phase 6) — "Create a merge commit".
2. Host details: PHP and MySQL/MariaDB versions, emails per hour.
3. Delete the `_to_delete` folder on your PC.
4. Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number, Twilio keys, VAPID (push) keys.
