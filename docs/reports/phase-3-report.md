# Phase 3 report — Attendance and the teacher's "Today" page

Date: 2026-12-02 · The ONE PR to merge: **Phase 3 top PR** (`phase-3/finish` → `phase-2/finish`).
Merge **#22 first**, then this one. Both with **"Create a merge commit"**.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Marks | Present, absent, late, excused are built in. Schools add their own (e.g. "Sick") and say what it counts as. |
| 2 | Daily or per lesson | A school takes attendance once a day (class teacher) or in every lesson (its teacher). Weekends, holidays, cancelled lessons are closed. |
| 3 | Take attendance | One tap per student; "Mark everyone present"; notes. Teachers change only their own classes, and only on the day (D74). The office can fix any day. Every change is logged. |
| 4 | Today page | A teacher's day: classes to take, lessons (own, covering, covered, cancelled), one tap to the list. |
| 5 | Offline | No internet: the list is saved on the phone and sent by itself later. Never overwrites a newer change. A list saved on its own day may arrive up to 3 days late; it is marked "sent late" (Q22, D78). |
| 6 | QR cards | Printable cards for students and staff (code has no personal data). Teacher's phone scans in class; a device at the gate in kiosk mode (D75). A USB card reader works too. |
| 7 | Staff check-in | In/out from own phone or at the gate (school chooses). "Staff today" for the office. |
| 8 | Parent alerts | Absent/late recorded now; sent in Phase 6 (D73). Corrected marks remove unsent alerts. |
| 9 | Reports | Student tab (rate, terms, days missed), class month grid, whole school one day, download for Excel. |
| 10 | Demo | A full year of attendance in all 3 demo schools (today left open to try). |
| 11 | Speed | Test school with 10,000 students and 1.9 million marks: every screen under 0.2 s. |

Screenshots: `docs/screenshots/phase-3/` (Today on a phone, list on a phone, offline, gate kiosk, reports, student tab in dark mode, marks and settings).

## Demo data

| School | Marks | Notes |
|---|---:|---|
| Sunrise Demo School | 192,644 | Daily, last year + this year up to yesterday, holidays, "Sick" mark, alerts, staff check-ins |
| Hope Primary School | 85,230 | Ethiopian calendar |
| Bright Future Skills Centre | 47,764 | Per lesson this year |

## Proof

| Check | Result |
|---|---|
| PHP tests | **882 passed** on SQLite and on MariaDB (CI also MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **122 passed** |
| Browser tests | **112 passed** on 6 setups (30 new for attendance), 0 console errors |
| Larastan, Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| composer audit, npm audit | 0 problems |
| CI | 8 jobs green on step PRs #23–#27; #28 and the top PR: see the PR |

Speed on the big test school (10,000 students, 1.9M marks, MariaDB, measured in the worst case right after the bulk insert):

| Screen | Time |
|---|---:|
| Open a class list | 31 ms |
| Save a class list (40 marks) | 135 ms |
| Teacher Today page | 40 ms |
| Class month report | 78 ms |
| Student year report | 30 ms |
| Whole school, one day (250 classes) | 37 ms |
| Students search | 35 ms |

Full table and how to repeat: `docs/dev/speed.md`.

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| Month report took 3.5 s and a save 1 s on a big school | No join to the statuses table (D76) |
| "Whole school today" asked the database once per class | One question for all classes |
| A teacher of a lesson could not open its list (per-lesson mode) | Lesson teachers and cover teachers may open it |
| A gate scan made the teacher's later save fail ("someone else saved") | Scans alone count as "not taken" |
| Signing out with an expired session could delete unsent offline lists | Only the session is cleared |
| Month-grid cells were not read by screen readers | Each cell is a labelled image ("Present", "Absent"…) |
| The activity log showed raw words for attendance ("marks_changed") | Plain labels ("Marks changed", "Sent late") |
| Clearing "Late after" (empty = never late) crashed | Settings may be saved empty (found while building Phase 4) |

## Run steps (Laragon)

1. Merge **#22**, then the **Phase 3 top PR**, with **"Create a merge commit"**.
2. In a terminal:

```sh
cd C:\laragon\www\schoolms
git checkout develop
git pull
composer install
npm ci
npm run build
php artisan migrate:fresh --seed   # WIPES your local database; makes the 3 demo schools (about 40 s)
php artisan serve --port=8123
```

3. Open http://127.0.0.1:8123 (or set `APP_URL` in `.env` to your Laragon address).

| Account | Try |
|---|---|
| `demo.teacher1` | **Today** → Grade 1 A → take attendance. Turn off Wi-Fi, save, turn it on again. |
| `demo.owner` | **Attendance** → Reports, Marks and settings, QR cards (Print). **Gate kiosk** (camera or type a card code). A student → Attendance tab. |
| `demo.skills.owner` | Per-lesson attendance |

Password for all: `demo-password` (demo only).
Optional speed test: `php artisan demo:big-school` (local only, about 2 minutes).

## What I could NOT test

| Item | Why | When |
|---|---|---|
| Your PC / Laragon with Phase 3 | PC copy has Phase 2 code | Next sync |
| Real phone cameras | Tested with a fake camera in Chrome and with typed codes | Your test |
| MySQL 8 locally | Only MariaDB here; CI runs MySQL 8.0 + 8.4 | Every PR |
| Real Safari / real phones | WebKit engine with phone and tablet sizes | Before launch |
| Sending parent alerts | Phase 6 (D73) | Phase 6 |
| "Sent late" with a real phone's clock | The phone's time is trusted within the rules (D78); a wrong clock is refused only when it is in the future | Your test |
| Lighthouse ≥ 95 | Planned with the speed review | Phase 9 |
| gitleaks locally | Not installed here; runs in CI | Every PR |

## Decisions in this phase

D72–D78 in `DECISIONS.md`: coloured initials (D72), alerts sent in Phase 6 (D73), teacher same day / office later (D74), phone + gate kiosk (D75), no status joins (D76), big test school command (D77), late offline lists (D78).

## Questions

None open. Q22 answered (A) and built: D78.

## Your open tasks

- Test Phase 2 + Phase 3; merge #22, then the Phase 3 top PR.
- Delete the `_to_delete` folder in your PC copy.
- Host details: PHP version, MySQL/MariaDB version, emails per hour.
- Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number.

**The repo is PUBLIC; make it private when the project is finished.**
