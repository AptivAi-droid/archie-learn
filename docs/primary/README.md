# Archie Learn Primary — Grade 3 pilot

_Branch `feature/phase-1-primary-pilot` (from `dev`). Written 2026-11-16. Confidential — NDA applies._

A separate, age-appropriate Archie Learn for South African primary learners. The direction is Grades 1–7;
what exists is a **pilot slice: Grade 3, English, foundational reading and maths (8 lessons)**. Nothing
here claims content for any other grade or language.

**Release verdict: LOCAL DEMO.** It runs end to end on a developer machine with synthetic data and its
automated tests pass. It is **not** ready for a controlled pilot with real children. The blockers are in
[04-safety-checklist.md](04-safety-checklist.md) and are mostly not code: educator review of the lessons,
legal review of the consent wording, a safeguarding policy, and hosting.

Labels used throughout these documents:
**VERIFIED** = checked in this build (command, test or file cited). **ASSUMPTION** = a default chosen so work
could continue; reversible. **OPEN DECISION** = needs a person with authority. **HYPOTHESIS** = a design
choice believed to help, not yet tested with learners.

## Documents

| # | Document | For |
|---|---|---|
| 1 | [01-gap-analysis.md](01-gap-analysis.md) | What the existing product is, what was reused, changed, excluded |
| 2 | [02-feature-matrix.md](02-feature-matrix.md) | Complete / partial / simulated / not implemented |
| 3 | [03-content-caps-mapping.md](03-content-caps-mapping.md) | Educators: lessons, objectives, CAPS reference, review status |
| 4 | [04-safety-checklist.md](04-safety-checklist.md) | Child safety, privacy, accessibility, security; launch gates |
| 5 | [05-user-manual.md](05-user-manual.md) | Parents, teachers, administrators |
| 6 | [06-setup-deployment-handover.md](06-setup-deployment-handover.md) | Setup, deployment, backup, AI cost control, handover |
| 7 | [07-test-results-limitations.md](07-test-results-limitations.md) | Exact commands and results, known limitations |
| 8 | [08-pilot-evaluation-and-next-steps.md](08-pilot-evaluation-and-next-steps.md) | Evaluation plan, prioritised next steps |
| – | [API.md](API.md) | REST contract for `api/v1/primary` |
| – | [testing-handoff.md](testing-handoff.md) | Script for an independent tester |

## Where things are

| Part | Path | Notes |
|---|---|---|
| API (additive) | `backend/app/**/Primary/`, 7 migrations dated 2026-11-16 | Same CodeIgniter 4 + MySQL backend as Grades 8–12; new routes under `api/v1/primary` only |
| Lessons | `backend/content/primary/en/grade3/*.json` | Versioned JSON, separate from interface code |
| Consent notice | `backend/content/primary/consent-notice.en.json` | Draft, not legally reviewed |
| Client | `primary/` | Static files, no build step, no runtime dependencies |
| Tests | `backend/tests/Feature/Primary/`, `primary/tests/` | PHPUnit, Node, Playwright + axe-core |

The Grade 8–12 app (`frontend/`, existing API routes, existing tables) is untouched: `git diff dev -- frontend legacy` is empty,
and its 63 backend tests still pass.

## Open decisions (need Neal or a named owner)

| # | Decision | Default used meanwhile |
|---|---|---|
| D1 | Pilot grade and subjects | ASSUMPTION: Grade 3 reading + maths |
| D2 | English as Home Language or First Additional Language for the pilot schools | ASSUMPTION: mapped to CAPS English Home Language; many Grade 3 learners take English as FAL, which changes pacing and vocabulary |
| D3 | Who reviews and signs off lessons (qualified Foundation Phase educator) | None. All lessons are `draft` and hidden from children unless demo mode is on |
| D4 | Legal review of consent notice, retention periods, Information Officer, operator agreements | None. Notice is marked draft in the product |
| D5 | Safeguarding lead and written disclosure/escalation policy | None. No free-text from children exists, which limits but does not remove the need |
| D6 | Hosting (cPanel per existing handover) and domain; where the static client is served | Not deployed anywhere |
| D7 | Whether adult-account applications for primary should pass through the existing AI vetting step | Existing behaviour kept (AI recommendation, human decides); see gap analysis |
| D8 | Any future AI help for primary learners | Off. No provider is wired in |
| D9 | Additional languages | None. Schema supports them; no translations exist or are implied |
| D10 | Ethics approval route and pilot schools | None |
| D11 | Standards deviations listed in the gap analysis (Podman, repository organisation, static client) | Recorded, not approved |
