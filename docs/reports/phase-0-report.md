# Phase 0 report: research + plan

Date: 2026-12-01 · Repo: `kulmiss/schoolms` · Branch: `phase-0/plan` → `develop`

## Progress

📍 Phase 0 of 9 · Step 8 of 8: report done → next: STOP, wait for your picks
📊 This phase: ▓▓▓▓▓▓▓▓▓▓ 100% done · 0% left
📊 Whole project: ▓░░░░░░░░░ 3% done · 97% left

## What was made

| Item | File |
|---|---|
| Data model (all areas, money/date/tenant rules, 10k-student scale check) | `docs/plan/data-model.md` |
| 40 modules + plan placement + screens per role | `docs/plan/modules-and-screens.md` |
| Phase weights (core launch ready ≈ 68%) | `docs/plan/phases.md` |
| 5 name ideas, plans, limits, regional prices, message credits | `docs/plan/names-and-pricing.md` |
| Logo mark + favicon (original, SVG) | `docs/design/logo-mark.svg`, `docs/design/favicon.svg` |
| 3 app design directions, one concept image | `docs/design/directions.png` (source: `directions.html`) |
| Decisions D1–D18 | `DECISIONS.md` |
| Questions log | `QUESTIONS.md` |

## Research findings

| Topic | Finding | Effect |
|---|---|---|
| Laravel | Laravel 13 is the latest; it needs PHP 8.3+ | We build on Laravel 13 |
| Competitor prices | Roughly $0.50–$3 per student per month | Our region C prices are far lower, on purpose |
| Ethiopian calendar | Tested PHP libraries exist | We use one, wrapped and tested |
| PDF | mPDF supports RTL + complex scripts | Report cards in many languages |
| WhatsApp | Meta charges per message by country + type; utility messages are paid from Oct 2026 | WhatsApp credits cost more than SMS |
| SMS | Prices vary a lot by country | Providers pluggable per country |
| Names | "Darasa" is already used by a Kenyan school system | Dropped |

## Design directions

![3 directions](../design/directions.png)

**My pick: A · Clarity.** It's the easiest to read in dense screens (marks grid, fees, reports), and the charts are the clearest. A neutral base also works best with **each school's own colours**, which replace the accent on that school's portal. Its one weak point (it can feel "corporate" to KG parents) is fixed by simple mode and friendly illustrations.

## Brief check (after your answers)

No new conflicts. One risk I fixed myself: with worldwide usernames, someone could lock a child out by typing wrong PINs. So the lock lasts **15 minutes**, a teacher can unlock it, and repeated locks alert the school (D17).

## Tests, speed, CI

- This phase is plans and docs only. **No code yet, so no tests or CI to run.** CI (tests on SQLite + MySQL 8 + MariaDB, Larastan, Pint, ESLint, TypeScript, gitleaks, audits) is set up at the start of Phase 1.
- Checked by hand: phase weights add up to 100%; price maths (term = 4 × monthly − 5%, year = 10 × monthly); scale estimate (10,000 students × 7 periods × 190 days ≈ 13.3 million attendance rows a year).

## What I could NOT test

- Name trademarks and domains. I only did a quick web search.
- Real prices from SMS/WhatsApp providers for each country. You'll set these in Super Admin.
- Your cPanel host (details come later).

## Questions for you (recommendation first)

| # | Question | Options |
|---|---|---|
| Q13 | Schools above 1,000 students | **A: extra 500-student packs on Pro** · B: Pro unlimited |
| Q14 | Currency of your invoices | **A: USD everywhere** · B: local currency per region |
| Q15 | Product name | **A: Ilmora** · B: Classbloom · C: Schoolnest · D: Bellwise · E: Kulmiss Schools |
| Q16 | Design direction | **A: Clarity** · B: Sunrise · C: Savanna |
| Q17 | Plans, limits, prices as suggested | **A: OK** · B: changes (tell me) |

## PR + run steps

- ONE PR: `phase-0/plan` → `develop`. Merge with **"Create a merge commit"**.
- Nothing to run yet. Open `docs/design/directions.png` to see the designs.

## Your open tasks

1. Answer Q13–Q17.
2. After you pick the name: rename `C:\laragon\www\New folder` (lowercase, no spaces) and send me the new path. I'll then ask you to approve access.
3. Host details: PHP version, MySQL/MariaDB version, email-per-hour limit.
4. Later (Phase 1+): Google sign-in keys, SMTP details, Telegram bot + chat ID, WhatsApp support number.

---
"The repo is PUBLIC; make it private when the project is finished."

## Owner answers (added later, 2026-12-01)

Q13 A · Q14 A · Q15: name is **SchoolMS** · Q16 A (Clarity) · Q17 A. PC folder: `C:\laragon\www\schoolms`.
