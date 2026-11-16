# 1. Gap analysis of the existing Archie Learn

## 1.1 What was inspected (VERIFIED on 2026-11-16)

| Item | Finding |
|---|---|
| Repository | `AptivAi-droid/archie-learn`, branches `master`, `dev`, `archie-production-rebuild`, `frontend-hallmark-redesign`, `add-hallmark-ci-skill` |
| `master` (production) | React 19 + Vite 7 + Supabase client; Netlify functions for AI. `HANDOVER.md` on `dev` states the Supabase project is paused/gone and logins fail. That statement was read, not independently tested |
| `archie-production-rebuild` | Differs from `master` by two documentation files (108 added lines). It contains **no** rebuilt code. The brief's warning was correct |
| `dev` | A real rebuild: CodeIgniter 4.7.4 + Shield + MySQL REST API (`backend/`), React app moved to `frontend/` and ported to that API, old code parked in `legacy/`. 287 files changed vs `master` |
| Standards repo | `aptiv-consulting/agents` **was accessible** (commit `c122499`). Manifest v2.3 read in full |
| Existing tests | Backend: 63 PHPUnit feature/unit tests. **Ran here: 63 passed, 357 assertions, MySQL 8.0.46, PHP 8.3.6.** Frontend: no test files and no test script |
| Dependencies | `composer audit` (backend): no advisories. `npm audit` (existing `frontend/`): **13 advisories (2 critical, 7 high)**, mostly build tooling. Not changed here; reported for a decision |
| User manual | `User Manual/Archie Learn - User Manual.html` describes the Grade 8–12 product |

Because `dev` is the active integration branch and already follows the Aptiv stack, this work branches from
`dev`, not `master`.

## 1.2 Security findings in the old `master` implementation (not reused)

Read from `netlify/functions/chat.js` on `master`:

- The browser supplies the `system` prompt, so any caller can replace the tutor's instructions.
- The browser supplies `userId`; there is no verified login on the function. Anyone can act as any learner, and learner memory for that id is injected into the prompt.
- Rate limiting only applies when a `userId` is sent, and **fails open** if the check errors.
- CORS defaults to `*`.
- The server-side client uses the public anon key.

None of this is carried forward. The `dev` rebuild had already fixed these for Grades 8–12 (server-built prompts,
bearer tokens, role filters); the primary build goes further by having no free-text or AI path for children at all.

## 1.3 What the `dev` product does, and its fit for primary learners

| Existing concept (Grades 8–12) | Reused | Changed for primary | Why |
|---|---|---|---|
| CodeIgniter 4 + Shield + MySQL API, `api/v1`, thin controllers, services | Yes, as is | New namespace `Primary`, new routes under `api/v1/primary` | Smallest safe architecture; one deployment |
| Adult accounts created only after admin approval | Yes | – | Right posture for minors |
| Roles `parent`, `teacher`, `admin`, role filter | Yes | – | – |
| Append-only `audit_log` via `AuditableModel` | Yes | Child nickname and PIN material are excluded from the audit copy; practice answers are not audited | An undeletable log must not defeat a guardian's right to delete |
| Per-IP throttle filter | Yes (class-code entry) | Per-child sync quota added | – |
| Class join by code as consent | Concept reused | Guardian enters the code, not the child; guardian can revoke | A Grade 3 child cannot consent |
| Student accounts with email + password + date of birth | **No** | Children have no account, email, password or birth date. A guardian creates a nickname profile and hands a device over | Data minimisation; existing registration correctly blocks under-13s |
| AI tutor chat | **No** | Not available to primary learners. A child session token cannot reach the chat route (tested) | Open-ended AI for young children is excluded from the pilot |
| AI-marked practice | **No** | Deterministic marking, mirrored on device and re-done on the server | Works offline, costs nothing, cannot hallucinate |
| Lesson content in frontend JS (`frontend/src/data/caps/*.js`) | **No** | Versioned JSON with source, rights, review status and accessibility metadata, validated on load | Separate content from code; reviewable |
| Companion/"buddy", streak counts in the progress screen | **No** | No streaks, points, badges or leaderboards | Avoid compulsion loops and comparison |
| Admin overview listing all profiles and chat transcripts | **No** | Primary admin view shows counts, content status and an access trail only | Least privilege |
| React + Vite + Tailwind client | **No** | Static client, plain JavaScript modules, hand-written CSS | See 1.4 |
| Password reset, feedback form | Available to adults unchanged | Not surfaced in the primary client | PARTIAL: adults reset passwords through the existing app |

**Open point (D7):** adult applications go through the existing `VettingService`, which sends the adult's application
form to Claude for a recommendation that an admin then decides on. That is existing, approved behaviour for adults and no
child data is involved. With no API key configured it fails safe to "needs review". It is worth an explicit decision
whether primary should keep it.

## 1.4 Architecture chosen, and why

- **One backend, additive.** Seven new tables, one new filter, five controllers, eight services. No existing file's behaviour
  changes; `Routes.php` and `Filters.php` gain entries only.
- **Child identity is a separate credential.** `primary_learner_sessions` holds a SHA-256 hash of a random token issued
  when a signed-in guardian hands a device over. It can only call `api/v1/primary/learner/*`. The adult's token is removed
  from the device at hand-over.
- **MySQL has no row-level security.** The equivalent is one ownership check per service (`GuardianService::owned`,
  `TeacherService::ownedClass` + `visibleLearners`), with direct-object and role-escalation tests for every route.
- **Static no-build client.** 109 KB uncompressed, about 35 KB gzipped, no web fonts, no third-party requests. Reasons: low
  data cost, runs on older phones, nothing to compile on cPanel, and the team can read every line. The manifest's November
  2026 correction makes "no build step, plain JavaScript" the house default; it also says server-rendered CI4 views, which
  this is not (see 1.5).

## 1.5 Deviations from the Aptiv manifest — recorded, **not approved**

Compliance with the manifest is **not claimed**. Followed: CodeIgniter 4, MySQL/InnoDB/utf8mb4, BIGINT keys, timestamped
migrations with `down()`, explicit `$allowedFields`, validation on models, PHPDoc, thin controllers, versioned REST routes,
audit trail intact, no secrets committed, `feature/phase-n-…` branch from `dev`, `hallmark-ci` loaded before interface work.

| Manifest rule | What happened | Why |
|---|---|---|
| All tooling runs in Podman | PHP, Composer, MySQL and Node ran directly in the build sandbox | No Podman and no container daemon in this environment. `compose.yaml` and `containers/` were added from the agents repo but are **unverified** |
| Phase 0 only, then wait for approval | Phase 0 and the feature were built in one pass | The brief explicitly asked for a working implementation rather than a plan |
| One feature per branch/commit | One branch, a few commits covering the whole pilot slice | Same reason; should be split if merged formally |
| Ask for the database name | Local demo uses `archie_dev` / `archie_test` (the names already in the repo's test config) | No production database was created or named |
| Repository under `aptiv-consulting` | Stayed in `AptivAi-droid/archie-learn` | Moving a repo needs explicit permission |
| Server-rendered CI4 views; `hallmark-ci` CI4 emit path; Tailwind | Static client; hand-written CSS with a token file | The existing API is API-only with a static client, and offline use needs a client the service worker can cache whole |
| Colours as OKLCH | Hex tokens | Older Android browsers do not parse `oklch()` |
| `hallmark-ci` "always ask three questions", theme rotation, mandatory motion (Hum) | Audience/use/tone inferred; a restrained custom theme; almost no motion | The skill targets marketing pages; calm and predictability matter more for this audience |
| Tests on MySQL 9.7 (CI) | Ran on MySQL 8.0.46 | 8.0 is what the manifest says the cPanel host runs. CI on 9.7 has **not** run for this branch |
| PHPUnit 11 | PHPUnit 10.5 (already in the repo) | Left as found |
| Bruno collection | Added for the primary routes, not executed in Bruno | No Bruno in this environment |
| Subagent Gate 4 review | Self-review plus automated tests | An independent review is still owed; see next steps |
| Class ≤ 300 lines | `GuardianService` is longer | Should be split (consent, sessions, class links) before merge |
