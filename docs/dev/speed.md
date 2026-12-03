# Speed on a big school

How to check that SchoolMS stays fast for a big school, and the last numbers.

## Make the big test school (local only)

```bash
php artisan migrate:fresh --seed
php artisan demo:big-school            # 10,000 students, 190 school days (about 100 s)
php artisan demo:big-school --students=2000 --days=60   # smaller
```

- School code `BIG`. Sign in as `demo.big.owner` or `demo.big.teacher` (demo password).
- 250 classes of 40 students, one daily list per class per school day: **1.9 million marks**.
- It refuses to run on a real server (only `local` or `testing`), and refuses to run twice.

## Measure

Start the app on the same database, then:

```bash
node scripts/measure-big-school.mjs http://127.0.0.1:8123
```

Each screen is asked 8 times; the first is a warm-up. The script prints the middle time and the slowest.

## Last numbers (2 Dec 2026)

MariaDB 11, PHP 8.3, PHP's own small web server, `APP_DEBUG=false`, no caches.
Measured **right after the bulk insert**, before the database refreshed its table statistics
(the worst case, like a school just after a big import).

| Screen                              | Middle | Slowest |
| ----------------------------------- | -----: | ------: |
| Sign-in check                       |  28 ms |   38 ms |
| Classes to take                     |  45 ms |   46 ms |
| Open a class list (40 students)     |  31 ms |   37 ms |
| Save a class list (40 marks)        | 135 ms |  171 ms |
| Teacher: Today page                 |  40 ms |   45 ms |
| Class month report                  |  78 ms |   82 ms |
| Student year report                 |  30 ms |   39 ms |
| Whole school, one day (250 classes) |  37 ms |   48 ms |
| Students list, first page           |  37 ms |   39 ms |
| Students search by name             |  35 ms |   36 ms |

## What we learned

- **Do not join attendance marks to `attendance_statuses`.** With fresh table statistics the
  join is fine, but right after a big insert MariaDB may start from the tiny statuses table and
  walk every mark of a status: the month report took 3.5 s and a save 1 s. Statuses are a short
  list, so reports load them once (`Statuses::byId()`) and match them in PHP.
  `ReportTest::test_reports_never_join_marks_to_the_statuses_table` keeps it that way.
- **Overviews ask once, not once per class.** `AttendanceBook::countsFor()` and
  `SchoolCalendar::openOnDay()` keep the whole-school day and the Today page at a fixed number of
  questions (`test_the_day_overview_does_not_ask_the_database_once_per_class`).

## Phase 4: year-end and printing (measured locally on SQLite)

| Action | School | Time |
|---|---|---:|
| Make the move-up list | demo, 822 students with a full year of marks | 1.6 s |
| Make the move-up list | big test school, 10,000 students (no marks) | 4.1 s |
| One round of making the list | any size | about 8 s at most |
| Save the move-up (10,000 students) | big test school | 1.3 s (was 42 s) |
| Open the move-up list (10,000 lines) | big test school | 1.2 s, 0.2 MB compressed |
| Give 22 letters / PDF of 22 letters | demo | 40 ms / 0.1 s |
| 22 ID cards (front + back) / on A4 sheets | demo | 0.4 s / 0.5 s |

- **Year results cost about 3.4 ms per student** (all marks of the year are read). On a
  10,000-student school one request could take about 40 s, so the move-up list is made **class by
  class in rounds of about 8 s** (`Promotions::prepare()`); the screen shows a progress bar and asks
  for the next round. No request runs long, whatever the school size.
- **The move-up save works in bulk** (a few big updates and inserts, 500 rows at a time), not one
  student at a time: 42 s → 1.3 s for 10,000 students. Same rules and the same tests as before.

## Phase 5: fees and expenses (3 Dec 2026)

The big test school now also has fees: tuition in three parts for all 10,000 students (30,000
fees, all due), and 9,000 receipts (`demo:big-school` adds them in bulk with the same totals the
fee services keep). MariaDB 11, PHP 8.3, `php artisan serve`, `APP_DEBUG=false`, no caches.

| Screen                                   | Middle | Slowest |
| ---------------------------------------- | -----: | ------: |
| Fees: find a student                     |  48 ms |   74 ms |
| Fees: one student account                |  47 ms |   50 ms |
| Fees: debtors, first page                | 178 ms |  214 ms |
| Fees: debtors, only overdue, page 50     | 184 ms |  248 ms |
| Fees: debtors file (CSV, 10,000 lines)   | 1.25 s |  1.41 s |
| Fees: collected vs owed (year)           | 283 ms |  373 ms |
| Fees: reminders due today                | 109 ms |  113 ms |
| Fees: cashier's day                      |  52 ms |   74 ms |
| Fees: closings, this month               |  43 ms |   53 ms |
| Expenses: income vs expenses (12 months) |  51 ms |   75 ms |

- **Debtors: count and totals in one pass.** The list groups 30,000 fees by student once for the
  page and once for the count + totals (was twice for those): 210 → 178 ms.
- **Collected vs owed reads placements without models.** Loading 10,000 enrollments with their
  class took 575 ms; two light `pluck()` lookups take 283 ms.
- Every amount is summed by the database in whole minor units; nothing is added up in floats.
