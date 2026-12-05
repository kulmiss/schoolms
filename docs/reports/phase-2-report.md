# Phase 2 report — People, structure and timetable

Date: 2026-12-02 · The ONE PR to merge: **#22** (`phase-2/finish` → `develop`).

## What is built

| # | Part | What it does |
|---|---|---|
| 1 | Modules base | Every area is a module (own tables, routes, rights, menu, ON/OFF). |
| 2 | Classes & years | Years, terms, classes, sections, subjects, electives. Last year can be archived (read-only). |
| 3 | School calendar | Holidays and events, per branch. |
| 4 | Students | Profiles, student numbers (school format, E.C. years too), guardians, families with siblings, class history, plan student limit. |
| 5 | Private files | Photo, medical notes (encrypted), documents. No public links. Storage limit per plan. |
| 6 | Staff | Staff records, personal and bank details (protected fields), qualifications, documents. |
| 7 | Teacher scopes | Teachers see only their own students. Class teachers see medical alerts only. |
| 8 | Import | Excel/CSV: students + parents, parents, staff. Check first, then all-or-nothing. |
| 9 | Timetable | Bell times, lessons, clash rules, drag-and-drop, teacher week, substitutions. |
| 10 | Timetable generator (Pro) | Builds every class's week with no clashes, keeps rules (doubles, free times, daily max). |
| 11 | Setup guide | `/setup`: details → levels → branches → year + terms → sample classes → student numbers → bell times → finish. |
| 12 | Demo data | 3 schools, 1,555 students, families, staff, 2 years, full timetables (see below). |
| 13 | Module kit | `docs/modules.md` + `php artisan module:make Name` (a working module in one command). |

Screenshots: `docs/screenshots/phase-2/` (45 pictures: phone, tablet, desktop, light, dark).

## Demo schools

| School | Kind | Students | Notes |
|---|---|---|---|
| Sunrise Demo School | KG → Grade 12, 2 branches | 822 active (+30 finished, 8 left) | Kenya, 3 terms |
| Hope Primary School | Primary | 444 active (+20 finished, 6 left) | Ethiopian calendar, 2 semesters |
| Bright Future Skills Centre | Tuition, language, computer, skills | 211 active (+10, 4) | Somalia, Saturday–Thursday, afternoons, 4 quarters |

Every class has a full timetable (0 clashes, every lesson has a teacher), class teachers,
cover lessons, medical notes, siblings and an archived previous year.
Same names on every run (fixed random seed).

## Proof

| Check | Result |
|---|---|
| PHP tests | **765 passed** on SQLite and MariaDB 10.11 (CI also MySQL 8.0 and 8.4) |
| Front-end tests | **89 passed** |
| Browser tests | **82 passed** on 6 setups, 0 console errors |
| Browser setups | Chrome desktop · Chrome phone (dark) · Samsung-size phone · Firefox desktop (dark) · WebKit (Safari) tablet · WebKit phone |
| Larastan, Pint, ESLint, TypeScript, Prettier | 0 errors, 0 warnings |
| composer audit, npm audit | 0 problems |
| gitleaks | runs in CI on every PR |
| CI | 8 jobs green on every step PR (#13–#21); #22 see the PR |

Speed with the demo data (local, median of 5):

| Request | Time |
|---|---|
| Students list (822 students) | 38 ms |
| Search "Joy Achieng" | 29 ms |
| Staff list | 40 ms |
| Classes | 33 ms |
| Ctrl+K search | 27 ms |
| Generator: 30 classes, 1,050 lessons | ≥ 1,045 placed; whole test under 5 s |
| Demo data for 3 schools | 32 s |

### Bugs the new tests found (all fixed, each with a test)

| Bug | Fix |
|---|---|
| Searching "Amina Yusuf" (first + last name) found nobody | Every word is matched, in any order (students, Ctrl+K, families, guardians) |
| A 6-day week was wider than a tablet screen | The week scrolls inside its own box |
| Sample KG "Play and art" and primary "Art" shared one code | Own code `PLAY` |
| A new module could stop the registrar from inviting teachers | New check for every module (`RoleDefaultsChainTest`) |
| "Current year: 2019 E.C.." (two dots) | Text fixed |

## Run steps (Laragon)

1. Merge **#22** with **"Create a merge commit"**.
2. In Laragon, turn on PHP extensions `zip`, `gd`, `intl`, `bcmath`, `xmlreader`
   (Menu → PHP → Extensions).
3. In a terminal:

```sh
cd C:\laragon\www\schoolms
git checkout develop
git pull
composer install
npm ci
npm run build
php artisan migrate:fresh --seed   # WIPES your local database, then makes the 3 demo schools (about 30 s)
php artisan serve --port=8123      # or use Laragon's own address
```

4. Open http://127.0.0.1:8123. If you use another address, set `APP_URL` in `.env` to it.

| Account | School | Sees |
|---|---|---|
| `demo.owner` | Sunrise | Everything; try `/setup`, Students, Timetable |
| `demo.teacher1` | Sunrise | Only her classes and students |
| `demo.parent` | Sunrise | Little yet (parent portal is Phase 6) |
| `demo.hope.owner` | Hope Primary | Ethiopian calendar dates |
| `demo.skills.owner` | Skills Centre | Saturday–Thursday week |
| `demo.platform` (+ 2-step key `JBSWY3DPEHPK3PXP`) | Super Admin | `/admin` |

Password for all: `demo-password` (demo only).

## What I could NOT test

| Item | Why | When |
|---|---|---|
| Your PC / Laragon | PC was off the whole phase | Next sync |
| MySQL 8 locally | Only MariaDB here; CI runs MySQL 8.0 + 8.4 | Every PR |
| Real phones and real Safari | Tested with phone/tablet sizes in Chrome, Firefox and WebKit engines | Before launch |
| Lighthouse ≥ 95 | Planned with the speed review | Phase 9 |
| Speed with 10,000 students | Demo has 1,555; big test planned with attendance | Phase 3 |
| Real emails (staff invitations from import) | No SMTP details | When you send them |
| gitleaks locally | Not installed here; runs in CI | Every PR |

## Decisions in this phase

D51–D71 in `DECISIONS.md`. Main ones: modules (D51–D53), plain dates (D54),
student numbers (D57), private files (D61), module versions give new defaults only (D63),
teacher scopes (D64), staff records (D65), import (D66), timetable + generator (D67, D68),
demo schools (D69), name search (D70), browser setups (D71).

## Questions (recommendation first)

| # | Question | Options |
|---|---|---|
| Q18 | Demo pictures for students (the brief says "generated avatars") | **A: keep coloured initials** (no files, fast, already shown) · B: make simple drawn avatars as private files (slower seed, +~20 MB) |

## Your open tasks

- Test Phase 2 and say "OK" (or what to change) before Phase 3.
- Answer Q18.
- Host details: PHP version, MySQL/MariaDB version, emails per hour; check PHP `zip` is on.
- Later: Google keys, SMTP, Telegram bot + chat ID, WhatsApp number.

**The repo is PUBLIC; make it private when the project is finished.**
