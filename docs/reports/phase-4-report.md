# Phase 4 report — Exams, report cards, promotion, certificates, ID cards

Date: 2026-12-02 · The ONE PR to merge: **Phase 4 top PR** (`phase-4/finish` → `phase-3/finish`).
Merge **#22**, then **#29**, then this one. All with **"Create a merge commit"**.

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Exams setup | Exam types, exams per term with weights (add up to 100%), term weights for the year, grading scales: marks (A–E bands) or words only (KG). Pass mark, most failed subjects, "must pass" subjects. |
| 2 | Marks | A grid per subject and class, works offline (saved on the phone, sent later, never overwrites newer marks). Absent / excused. Teachers enter only what they teach. |
| 3 | Results | Term and year results with grades and positions (1, 2, 2, 4); words-only classes get no average or rank. Print and Excel. |
| 4 | Publish + lock | Open → closed → published (principal). Published marks are locked; a change needs a reason and the principal's yes. Big changes (20+ points) are flagged for the owner. Exam timetable, admit cards. |
| 5 | Report cards | Term and year cards. Smart comment suggestions the teacher can change. Principal approves (numbers frozen) → publishes. 3 PDF designs, A4 or Letter, school logo + colour. Fee lock ready for Phase 5. |
| 6 | Move up (promotion) | A suggestion for every student from the year results (move up, repeat, finish school). The office changes what it needs, sees how full each new class gets, then saves everything in one step. Then: make the new year current, archive the old one. |
| 7 | Certificates + letters | New module. 4 ready templates (achievement, participation, study letter, leaving letter) and the school's own, with placeholders like `{student_name}`. Every paper gets a number (CERT-2026-0001, LET-2026-0001). Never deleted, only withdrawn with a reason. |
| 8 | ID cards | New module. Students by class, and staff. 3 designs, photo or initials, front + back. The QR works with QR attendance. Card printer (CR80) or A4/Letter sheets to cut out. |
| 9 | School brand | Logo and main colour in School settings, used on every printed paper. |

Screenshots: `docs/screenshots/phase-4/` (marks on a phone, results, grading, 3 report cards, move-up list, certificates, a certificate, a letter, ID cards front/back/upright, an A4 sheet of card backs).

## Demo data

| School | Exams | Marks | Report cards | Papers |
|---|---:|---:|---:|---:|
| Sunrise Demo School | 24 | 47,524 | 2,672 | 8 |
| Hope Primary School (Ethiopian calendar) | 12 | 14,634 | 888 | 8 |
| Bright Future Skills Centre | 24 | 5,206 | 550 | 8 |

Last year: all exams published, all report cards published. This year: past exams closed or open for marks.

## Proof

| Check | Result |
|---|---|
| PHP tests | **1,161 passed** on SQLite; Phase 4 modules, PDF and demo also on MariaDB (CI: MySQL 8.0, 8.4, MariaDB 10.11) |
| Front-end tests | **160 passed** |
| Browser tests | **190 passed** on 6 setups, 0 console errors |
| Larastan, Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| composer audit, npm audit | 0 problems |
| Printed QR codes | Read back with a QR reader from the PDFs (10 of 10 on an A4 sheet) |
| CI | step PRs #30–#34 green; #35, #36 and the top PR: see the PR |

Speed (details in `docs/dev/speed.md`):

| Action | Time |
|---|---:|
| Save the move-up for 10,000 students | 1.3 s (was 42 s) |
| Make the move-up list | rounds of about 8 s at most, with a progress bar |
| 40 report cards as one PDF | about 1.3 s |
| 22 ID cards / 22 letters as PDF | 0.4 s / 0.1 s |

### Bugs found and fixed (each with a test that failed first)

| Bug | Fix |
|---|---|
| Report cards could show another school's name (cache) | Every cache key includes the school |
| Mark changes could be asked in an archived year | Refused |
| Max marks could change after marks were entered | Locked once marks exist |
| Demo exams fell on holidays | Exams use school days only |
| The move-up save took 42 s for 10,000 students | Bulk save (1.3 s) |
| Making the move-up list could run past a server time limit | Made class by class in short rounds |
| Classes all start with sort 0, so "Grade 10" came before "Grade 2" | Ladder: level, then sort, then the name read naturally |
| Card-size PDFs came out the wrong way round | Card size given tall-first (mPDF quirk), tested |
| Clearing a setting crashed | Settings may be empty |
| The activity-log browser test broke when the log got busier | It filters to roles first |

## Run steps (Laragon)

1. Merge **#22**, then **#29**, then the **Phase 4 top PR**, with **"Create a merge commit"**.
2. In a terminal:

```sh
cd C:\laragon\www\schoolms
git checkout develop
git pull
composer install
npm ci
npm run build
php artisan migrate:fresh --seed   # WIPES your local database; makes the 3 demo schools (about 90 s)
php artisan serve --port=8123
```

3. Open http://127.0.0.1:8123.

| Account | Try |
|---|---|
| `demo.teacher1` | **Exams** → Enter marks (try with Wi-Fi off) |
| `demo.owner` | **Exams** → Results, Report cards (last year → PDF), Mark changes, Move up. **Certificates** → Give, Given, Templates. **ID cards** → a class → Print. **School settings** → logo + colour |

Password for all: `demo-password` (demo only).
To try **Move up**: first add next year under Classes & years (the demo has no next year).

## What I could NOT test

| Item | Why | When |
|---|---|---|
| Your PC / Laragon with Phases 3–4 | PC copy has Phase 2 code | Next sync |
| Printing on a real card printer | No printer here; card size and sides checked in the PDF | Your test |
| Scanning a printed card with a real phone | QR read back from the PDF image | Your test |
| MySQL 8 locally | Only MariaDB here; CI runs MySQL 8.0 + 8.4 | Every PR |
| Real Safari / real phones | WebKit engine with phone and tablet sizes | Before launch |
| Emailing report cards to parents | Phase 6 (notifications) | Phase 6 |
| Lighthouse ≥ 95 | Planned with the speed review | Phase 9 |
| gitleaks locally | Not installed here; runs in CI | Every PR |

## Decisions in this phase

D79–D90 in `DECISIONS.md`: weighted terms (D79), year = average of terms (D80), promotion rules (D81), words-only scales (D82), publish + lock (D83), report cards (D84), school brand (D85), plug-in points FeeLock + PdfRenderer (D86), move up (D87), certificates (D88), ID cards (D89), move-up in rounds + bulk save (D90).

## Questions (all built as option A, the recommendation)

| # | Question | Built |
|---|---|---|
| Q27 | A student misses an exam | A: "absent" counts as 0, "excused" is left out |
| Q28 | PDF tool mPDF is GPL-2.0 (free, used only on our server) | A: keep mPDF |
| Q29 | QR code on certificates to check they are real | A: no QR; the office checks the number under "Given" |

## Your open tasks

- Test Phases 2–4; merge #22, then #29, then the Phase 4 top PR.
- Answer Q27, Q28, Q29 (or say "all A").
- Delete the `_to_delete` folder in your PC copy.
- Host details: PHP version, MySQL/MariaDB version, emails per hour.
- Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number.

**The repo is PUBLIC; make it private when the project is finished.**
