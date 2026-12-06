# Modules: how to add one

Everything in SchoolMS is a module: Students, Staff, Timetable, Import…
A new module plugs in **without changing any core file**.

## Quick start

```bash
php artisan module:make Library      # StudlyCase name
php artisan migrate
php artisan modules:install          # gives the default rights to every school
npm run build                        # adds the page route
php artisan test modules/Library     # 4 starter tests
npx vitest run resources/js/modules/library
```

You now have a working page (`/library`) with a list, "Add" and "Delete",
a menu item, two rights, an API, a table and tests. Change it from there.

## What `module:make` writes

| File | What it is |
|---|---|
| `modules/<Name>/module.json` | The module's card (see below) |
| `modules/<Name>/Providers/<Name>ServiceProvider.php` | Loads migrations, texts and routes |
| `modules/<Name>/Routes/api.php` | API routes (under `/api/v1/`) |
| `modules/<Name>/Http/Controllers/…` | API code |
| `modules/<Name>/Models/…` + `Database/Factories/…` | Model (tied to the school) + factory |
| `modules/<Name>/Database/Migrations/…` | Tables |
| `modules/<Name>/Lang/en.json` | Server texts (names of rights, messages) |
| `modules/<Name>/Tests/<Name>Test.php` | Server tests |
| `resources/js/modules/<key>/index.tsx` + `<key>.test.tsx` | The page + its test |
| `resources/js/modules/<key>/locales/en.json` | Screen texts (one group named like the key) |
| `resources/js/routes/_authenticated/<path>/index.tsx` | The page address; 404 when the module is off |

Names: `LessonPlans` → key `lesson_plans`, address `/lesson-plans`, table `lesson_plans_items`.

## module.json

| Field | Meaning |
|---|---|
| `key` | Unique, `a-z`, `0-9`, `_` (2–40 letters). Also the ON/OFF switch name. |
| `name`, `version` | Shown to Super Admin. **Raise the version** when you add rights or defaults. |
| `core` | `true` = always on (Students, Staff…). New modules: `false`. |
| `depends_on` | Other module keys it needs (checked at start-up; no loops). |
| `provider` | The service provider class. |
| `default_plans` | Plans that get it ON: `free`, `basic`, `pro`. |
| `features` | Smaller switches inside the module, e.g. `{ "key": "generator", "default_plans": ["pro"] }` → switch `timetable.generator`. |
| `permissions` | Rights, e.g. `library.view`, `library.manage`, with a text key for their name. |
| `fields` | Protected fields (hidden / view / edit per role), e.g. `students.medical`. |
| `role_defaults` | Prebuilt role → rights it gets. Given **once** per school; the school may change them later. |
| `field_defaults` | Prebuilt role → field → `hidden`, `view` or `edit`. |
| `menu` | Menu items: `label` (screen text key), `path`, `icon`, `permission`, `group`, and optional `feature` (shown only while that feature is ON). |

Icons: `book`, `box`, `calendar`, `check`, `clock`, `import`, `graduation`, `id`, `layers`,
`qr`, `settings`, `today`, `users`, `family` (unknown names show a box).
Menu groups: `general`, `people`, `teaching`, `school`.

## Switching ON and OFF

Super Admin can switch every module and feature ON or OFF **for all schools,
per plan and per school**; a school owner can also switch off what its plan allows.
When a module is OFF its API answers 403, its page answers "Page not found"
and its menu item disappears. You get this for free: routes in `Routes/api.php`
are loaded behind sign-in, the chosen school, staff security and the module's switch.
For a feature inside a module, check it on the server (`feature:<module>.<feature>`
middleware) **and** on the screen (`moduleOn(me, '<module>.<feature>')`).

## Rules (tests check most of them)

1. **School data is separate.** Every table has `school_id`; every model uses
   `BelongsToSchool` + `#[UseEloquentBuilder(SchoolBuilder::class)]` and has a factory
   (`#[UseFactory(...)]`). The isolation test finds every model by itself and checks it.
   See `docs/dev/tenancy.md`.
2. **Rights on every route:** `->middleware('can:<key>.view')` or `.manage`.
3. **The office keeps its rights.** Anyone who gives a role must have all its rights.
   If you give teachers, parents or students a right, also give it to `registrar`,
   `principal` and `vice_principal` (`RoleDefaultsChainTest`).
4. **Texts in the module's own files** (`Lang/en.json`, `locales/en.json`).
   Very simple English. A module may add new texts anywhere (also in shared groups such as
   `activity.actions`), but never change one that exists (the app refuses it).
5. **Activity log:** models use `RecordsActivity`. Big batch jobs: `ActivityLog::quietly()`
   and one summary entry.
6. **Recycle bin:** deletable records use `Recyclable` and register a `RecycleType`
   in the provider (see Calendar).
7. **Private files** (documents, photos, medical): only through `App\Files\PrivateFiles`.
   Never a public URL.
8. **Dates** without time: `DateOnly` cast ("YYYY-MM-DD"). Times: "HH:MM" strings.
   Weekdays: 0 = Sunday … 6 = Saturday.
9. **Database names** ≤ 64 characters (give long indexes a short name). No SQL reserved
   words as column names. Must work on SQLite, MySQL 8 and MariaDB.
10. **Name search:** use `App\Search\NameSearch` (finds "Amina Yusuf" in any order).
11. **Plug-in points** (in the provider's `boot()`; the core never needs a change):

    | Registry | What a module adds | Example |
    |---|---|---|
    | `SearchRegistry` | results in Ctrl+K search | Students |
    | `ImportRegistry` | an Excel/CSV import type | Students, Staff |
    | `RecycleBin` | a type in the recycle bin | Calendar |
    | `DashboardWidgets` | a card on the home page | Attendance |
    | `InsightSources` / `StatSources` | short insights / numbers for charts | Attendance, Exams |
    | `ReportCatalog` | a ready-made report (Excel/PDF) | Fees |
    | `PortalCards` | a card in the parent/student portal | Homework |
    | `IncomeSources` | money in, for the owner's money page | Fees |
    | `Usage` | something counted against plan limits | Students |
    | `OnboardingSteps` | a "Getting started" step, ticked from real data | Attendance (`attendance.take`) |
    | `WatchdogChecks` | a health check for the platform owner | Notifications (low SMS credits) |

    Each registry checks its keys and refuses a duplicate; a step or card of a module
    that is switched OFF is not shown. Texts: `onboarding.steps.<key>`, `tour.text.<menu>`.
12. **Demo data:** add some to `database/seeders/Demo/` so no screen is empty.

## Before you open a PR

- [ ] `php artisan test` (SQLite) and the same on MySQL/MariaDB
- [ ] `vendor/bin/pint`, `vendor/bin/phpstan analyse`
- [ ] `npm run typecheck`, `npm run lint`, `npm run format`, `npm test`
- [ ] `npm run build && npm run test:browser` (add a browser test for the main page)
- [ ] Tests for: rights (403), other school (404 / empty), switched OFF, wrong input (422)
- [ ] Module `version` raised if rights or defaults changed
