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

## Open questions for the owner
- Q22 (Phase 3): an offline save that reaches the school the next day. A (recommended): accept it up to 3 days late if the phone saved it on that day; log "sent late"; never overwrite office changes. B: refuse (today's behaviour).
