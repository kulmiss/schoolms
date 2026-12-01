# Decisions

Big decisions, newest last. "Owner" = Kulmiss.

| # | Date | Decision | Why | By |
|---|---|---|---|---|
| D1 | 2026-12-01 | "Log in as": schools not told per visit; private log; privacy policy + terms say in general words that platform support staff may access accounts for support and safety | Legal + trust (children's data) | Owner (Q1 A) |
| D2 | 2026-12-01 | Usernames unique worldwide, school picks freely; instant free-name suggestions; PIN lock after 5 wrong tries | One login page, no school code | Owner (Q2 C) |
| D3 | 2026-12-01 | Support MySQL 8 + MariaDB 10.11+, PHP 8.3+, tested on both in CI | cPanel hosts vary | Owner (Q3 A) |
| D4 | 2026-12-01 | cPanel SMTP with a slow throttled queue; switch to a provider later by setting | Shared-host email limits | Owner (Q4 A) |
| D5 | 2026-12-01 | Live demo: separate database + subdomain, restored nightly from a snapshot, sends nothing | Never mixed with real schools; fast reset | Owner (Q5 A) |
| D6 | 2026-12-01 | Fee lock = overdue amount above school minimum; also hides results from student login; quiz results stay visible | Clear rule | Owner (Q6 A) |
| D7 | 2026-12-01 | ONE currency per school | Simple, exact totals | Owner (Q7 B) |
| D8 | 2026-12-01 | Recycle bin auto-purges after 30 days, except protected money/marks/log tables (never) | Clean + safe | Owner (Q8 A) |
| D9 | 2026-12-01 | Global from day one: global defaults, pluggable SMS per country, editable regional prices | Owner choice | Owner (Q9 B) |
| D10 | 2026-12-01 | E.C. money months: 12 months, Pagume joins Nehase | Simple payroll/fees | Owner (Q10 A) |
| D11 | 2026-12-01 | One account per person, roles per school; owner role at max one school | Parents/teachers in several schools | Owner (Q11 A) |
| D12 | 2026-12-01 | Billing "per term" = fixed 4 months | Terms differ per school | Owner (Q12 A) |
| D13 | 2026-12-01 | PDFs with mPDF; class teacher sees own class medical alerts; read-only mode = view/export/print only; messages show "may be seen by school leadership"; QR = random code; concept images as HTML/SVG → PNG | Approved small decisions | Owner |
| D14 | 2026-12-01 | Laravel 13 (latest stable, PHP 8.3+) | Brief: latest stable | Claude |
| D15 | 2026-12-01 | Money stored as BIGINT minor units + ISO 4217 decimals; never floats | Exact maths | Claude |
| D16 | 2026-12-01 | Dashboards read summary tables built by queued jobs | Speed at 10k students on shared hosting | Claude |
| D17 | 2026-12-01 | PIN lock = 15 minutes (not forever) + teacher/admin can unlock + alert after repeated locks | Stops guessing without letting others lock children out for good | Claude |
| D18 | 2026-12-01 | Ethiopian dates via a tested library (andegna/calender or own wrapper), all stored as Gregorian | Proven maths; one storage format | Claude |
| D19 | 2026-12-01 | Pro plan + extra 500-student packs for big schools | Big schools pay fairly | Owner (Q13 A) |
| D20 | 2026-12-01 | Platform invoices in USD | Simple | Owner (Q14 A) |
| D21 | 2026-12-01 | Product name: **SchoolMS** everywhere; book-and-sprout logo with text "SchoolMS" | Owner choice | Owner (Q15) |
| D22 | 2026-12-01 | Design direction A · Clarity (Inter, slate + indigo, amber accent); schools' own colours replace the accent on their portal | Best for dense screens | Owner (Q16 A) |
| D23 | 2026-12-01 | Plans, limits and prices as in docs/plan/names-and-pricing.md | Approved | Owner (Q17 A) |
| D24 | 2026-12-01 | Frontend = React SPA (TanStack Router since D41) served by one Blade page; all data through a versioned JSON API `/api/v1` with Sanctum cookie auth | API-first: the same API serves offline sync, a mobile app and a public API later | Claude |
| D25 | 2026-12-01 | Hand-written service worker (no vite-plugin-pwa/workbox) | The plugin brought build-time dependencies with security advisories; we need custom offline sync anyway | Claude |
| D26 | 2026-12-01 | Own Ethiopian calendar converter in PHP and TypeScript, tested against the same known dates (replaces D18 library choice) | Same maths on server and phone (offline) | Claude |
| D27 | 2026-12-01 | Static analysis: Larastan level 8 on app/database/routes; Pint with strict types + strict comparison | Catch bugs early | Claude |
| D28 | 2026-12-01 | Roles: 8 prebuilt per school + custom roles; permissions and field access stored on the role; owner (schools.owner_id) can do everything | Simple, fast checks | Claude |
| D29 | 2026-12-01 | A role given for one branch works only in that branch; school-wide actions need a role for all branches | Brief: permissions per branch | Claude |
| D30 | 2026-12-01 | Nobody can create, give, edit or remove a role with more rights than they have; the owner role can't be given by API | Stops privilege climbing | Claude |
| D31 | 2026-12-01 | Order on every API call: sign-in → school → module ON/OFF → permission → load records; so no-permission = 403 before any record lookup | No data hints to people without rights | Claude |
| D32 | 2026-12-01 | Teacher class/subject scopes come in Phase 2 (they need classes) | Classes don't exist yet | Claude |
| D33 | 2026-12-01 | Currency decimals from CLDR (same data browsers use), list in config/currencies.php; replaces "ISO decimals" in D15 | Server and app always show the same amount | Claude |
| D34 | 2026-12-01 | Self sign-up: owner account + school on Free + main branch + 8 roles; verification email sent but not blocking | Low friction, no trial (brief) | Claude |
| D35 | 2026-12-01 | Setup wizard in Phase 1 = basics, levels, branches, security, student ID format. Years/terms, classes, subjects, grading and sample data join the wizard in Phase 2/4 | Those modules come later | Claude |
| D36 | 2026-12-01 | Staff idle sign-out: choices 5–480 min or off; only browser sessions; parents/students never | Brief | Claude |
| D37 | 2026-12-01 | ~~UI built from Radix + Tailwind in shadcn style (hand-written)~~ Replaced by D41 | Small first load on phones | Claude |
| D38 | 2026-12-01 | /sw.js served by Laravel from the Vite manifest: built files cached, pages network-first with an offline shell, API never cached (offline sync comes with attendance/marks) | One source of truth, no build plugin | Claude |
| D39 | 2026-12-01 | Opera Mini (extreme mode) gets a friendly "open in Chrome" page | Brief | Claude |
| D40 | 2026-12-01 | Sign-in, sign-up and invitation-accept refuse requests without a session (400) before changing anything | Found while testing in a real browser | Claude |
| D41 | 2026-12-01 | UI = real shadcn/ui components + the shadcn-admin template (MIT) structure: TanStack Router file routes, TanStack Query/Table, react-hook-form + zod, sidebar/header/Ctrl+K/theme/settings layout. Primary colour indigo. Pinned: @tanstack/react-table 8 and react-day-picker 9.14.0 (newer ones break the template). Big libraries split into their own files. Licence in licenses/shadcn-admin-MIT.txt | Owner asked for shadcn + shadcn-admin | Owner |
| D42 | 2026-12-01 | Activity log: one hash chain per school (SHA-256, row = its fields + previous hash), chain head kept on the school row, rows locked one at a time. Append-only is enforced in the app (no DB triggers: shared hosts often cannot create them). A nightly check and a "Check the log" button find changed, removed or cut-off rows | Edits must be detectable; works on shared hosting | Claude |
| D43 | 2026-12-01 | Never logged: passwords, PINs, tokens, 2FA secrets, hidden fields. Email/phone logged as "changed" only (the log may be read by people who cannot see contact details). IP shown to the owner only | Privacy + field permissions | Claude |
| D44 | 2026-12-01 | Recycle bin: restore needs "restore" + the right for that kind; restoring a role cannot give more rights than you have; restoring a branch obeys the plan limit; "delete forever" = owner only + typing CONFIRM; cancelled invitations are never listed but are purged after 30 days | Safety + no privilege climbing | Claude |
| D45 | 2026-12-01 | All dates in the app use the school's time zone, calendar (Ethiopian adds "E.C.") and date format; times are 24-hour international time | One rule everywhere | Claude |
| D46 | 2026-12-01 | Super Admin base (Phase 1): platform roles owner / support / billing; 2-step sign-in required; non-staff get 404. Owner: everything; billing: change plans of schools; support: read only. "Log in as", billing and the rest come in Phase 8 | Least rights | Claude |
| D47 | 2026-12-01 | Private platform log (`platform_audit_log`, platform table): append-only, one hash chain, head in `chain_heads`; only the platform owner reads it. Plain ids, no foreign keys, in both logs: deleting a person or school never edits a log row | Tamper-evident; deletions cannot break the chain | Claude |
| D48 | 2026-12-01 | School status set by Super Admin is enforced: suspended/closed = no access to school data; read-only = reading only. Plan and status changes show in the school's own log as "SchoolMS team" with the reason in the private log | Transparent to schools, names of staff kept private | Claude |
| D49 | 2026-12-01 | Demo data = `DemoSeeder` ("Sunrise Demo School", code DEMO, password "demo-password"). Runs only locally, in tests or with SCHOOLMS_DEMO_DATABASE=true; a local Super Admin (demo.platform) is made only on local machines | Demo never mixed with real schools (D5) | Claude |
| D50 | 2026-12-01 | Browser tests with Playwright in the repo and in CI, on a desktop and a phone screen, failing on any console error | Catch what unit tests miss | Claude |
| D51 | 2026-12-02 | Phase 2 areas are real modules in `modules/` (module.json + provider + routes + migrations). Students, staff, classes and calendar are "core" modules: always on, but their features can be switched | "Everything is a module" + the app needs them | Claude |
| D52 | 2026-12-02 | A module gives default rights to the prebuilt roles ONCE per school (`module_installs`); later the school may change them. `php artisan modules:install` runs on every deploy | New modules reach old schools without undoing their choices | Claude |
| D53 | 2026-12-02 | The menu comes from the modules that are ON and the person's rights (sent with the session) | New modules plug in without changing the core | Claude |
| D54 | 2026-12-02 | Calendar days (no time) are stored as "YYYY-MM-DD" on every database (`DateOnly` cast), never "YYYY-MM-DD 00:00:00" | Laravel's date cast broke "same day" checks on SQLite | Claude |
| D55 | 2026-12-02 | Dates are picked as day / month name / year in the school's calendar and date-format order (not the browser date picker, which shows the browser's format) | 12/01 must never be read the wrong way | Claude |
| D56 | 2026-12-02 | Calendar: holidays close the school (all branches or one); events have an audience (everyone / staff / parents / students); parents and students see only theirs. iCal export comes with the portal (Phase 6) | Plan: calendar module 5 (Phase 2 / 6) | Claude |
| D57 | 2026-12-02 | Numbers like student numbers come from gap-free counters per school (`sequences` table, row lock, retried transaction). Format tokens {CODE} {YYYY} {YY} {SEQ:n}; the year is the school's calendar year (E.C. for Ethiopian schools) and the counter restarts each year | No two students share a number, even when two people add at the same second (tested: 150 parallel adds, 0 clashes) | Claude |
| D58 | 2026-12-02 | Students: a same name + birth date asks for a second yes; a guardian with a used phone number is offered as "link existing"; guardians are shared by siblings; families group siblings; moving a section ends the old place the day before (same-day move = correction); leaving keeps the record (left / alumni) | Plan: students module (Phase 2) | Claude |
| D59 | 2026-12-01 | The plan student limit counts ACTIVE students only (left, alumni and deleted do not). Checked when adding, rejoining and restoring, with the school row locked | Brief: plans limit number of students; schools keep their history | Claude |
| D60 | 2026-12-01 | Repeated PIN locks: each lock is saved in the login history now; the alert to the school is sent in Phase 6 with notifications | Owner's answer (option 1) | Kulmiss |
| D61 | 2026-12-01 | Private files: one core store (`stored_files` + `PrivateFiles`) on a private disk under schools/<school id>/; no public URL (Laravel's local file route is off); read only through permission-checked endpoints with no-store + nosniff; type read from content; pictures turned upright, made smaller and saved as WebP (GPS data dropped); all files count toward the plan storage (school row locked while checking); disk switchable later (R2/S3) | Brief: private files, storage limits, images WebP | Claude |
| D62 | 2026-12-01 | Student medical notes are encrypted in the database and logged only as "changed". New field rights students.medical + students.documents: principal + registrar edit, vice principal view, others none. "Edit" always also needs students.manage. Class-teacher medical alerts come with teacher scopes (step 6) | Brief: medical notes only for allowed staff | Claude |
| D63 | 2026-12-01 | Module installs remember every default right given; a newer module version gives only its NEW defaults, never re-adding what a school removed | New modules/fields must reach existing schools without undoing their choices | Claude |
