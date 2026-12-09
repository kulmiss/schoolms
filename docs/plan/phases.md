# Phases + weights

Weights are my estimate of the share of the total work. They're used for the "whole project %" number.

| Phase | What | Weight | Running total |
|---|---|---|---|
| 0 | Research + plan | 3% | 3% |
| 1 | Foundation (multi-tenant core, modules + switches, auth, roles + field permissions, branches, sign-up wizard, settings, PWA shell, theme, search, activity log, recycle bin, Super Admin base, demo seed start) | 16% | 19% |
| 2 | People + school structure + timetable | 12% | 31% |
| 3 | Attendance + Today screen | 7% | 38% |
| 4 | Exams, marks, report cards, promotion, certificates, ID cards | 14% | 52% |
| 5 | Fees + finance | 11% | 63% |
| 6 | Portal, notices, messages, notifications, quizzes, behaviour, requests, surveys, iCal | 12% | 75% |
| 7 | Payroll, leave, lesson plans, diary | 6% | 81% |
| 8 | Dashboards, reports, insights, fraud, Super Admin full | 9% | 90% |
| 9 | Landing, live demo, help, ops, performance + security review, deploy guide, module docs | 10% | 100% |

**Core launch ready** = Phases 0–5 + parent portal basics from Phase 6 ≈ **68%**.

## How each phase is delivered

- Small stacked PRs during the phase. At the end there's ONE top PR into `develop`, CI green, and the others are auto-closed.
- `claude/phase-N-report.md` + chat summary + STOP for your testing.
- The demo seed grows every phase.
