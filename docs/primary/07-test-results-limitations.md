# 7. Test results and known limitations

## 7.1 Environment (VERIFIED)

Linux sandbox, PHP 8.3.6, CodeIgniter 4.7.4, MySQL 8.0.46 (apt), Node 22, Playwright Chromium, axe-core 4.10.2.
Run on 2026-11-16. Tools ran directly on the machine, **not in Podman** (see gap analysis 1.5).
All data was synthetic.

## 7.2 Commands and results

| # | Command (from repo root) | Result |
|---|---|---|
| 1 | `cd backend && CI_ENVIRONMENT=testing vendor/bin/phpunit` on `dev` before any change | **63 tests, 357 assertions, OK** (baseline) |
| 2 | Same, on this branch | **109 tests, 925 assertions, OK** — the 63 existing plus 46 new, 0 failures |
| 3 | `find app tests -name '*.php' -print0 \| xargs -0 -n1 php -l` | No syntax errors |
| 4 | `php spark migrate --all`, `php spark migrate:rollback -b 0 -f`, `php spark migrate --all` | All three completed (run against the local demo database) |
| 5 | `php spark primary:content` | 8 lessons valid, 0 problem files; all `draft` / `unverified` |
| 6 | `php spark routes` | Loads; 29 primary routes |
| 7 | `cd primary/tests && npm install && node --test unit.test.mjs` | **6 tests, 6 pass** |
| 8 | `PRIMARY_DEMO_PASSWORD=… node --test --test-concurrency=1 e2e.test.mjs` (API on :8080, client on :5174, demo seed) | **11 tests, 11 pass**, about 23 s |
| 9 | axe-core inside test 8 | **0 violations on 20 screens/states** (WCAG 2.0, 2.1, 2.2 A + AA rule tags) |
| 10 | `composer audit` (backend) | No advisories |
| 11 | `npm audit` in `primary/tests` | 0 vulnerabilities (test tooling only) |
| 12 | `npm audit --package-lock-only` in existing `frontend/` | **13 vulnerabilities (2 low, 2 moderate, 7 high, 2 critical)** — pre-existing, untouched |
| 13 | Pattern scan for hardcoded keys/passwords/tokens in new code and docs | No matches |

Failures met and fixed during the build (so the record is honest):
a lesson-complete event was rejected by model validation (missing `attempt_no`); the build-a-word answer tray rendered
`[object HTMLButtonElement]`; a double tap on "Check my answer" could count as two tries. Each has a test now.

**Not run:** the repository's GitHub Actions (`backend.yml` on MySQL 9.7) — this branch has no pull request and was not
merged; Podman validation; Bruno requests; PHPStan/PHPCS; any test on a physical phone or tablet; any screen reader.

## 7.3 What the automated tests cover

| Area required by the brief | Where |
|---|---|
| Core learner journeys, lesson progression, hints, deterministic marking | e2e 2–4; `PrimaryLearnerTest`; `PrimaryContentTest`; unit tests 1–4 |
| Parent/teacher permissions, consent states, revoked access, cross-user attempts | `PrimaryGuardianTest` (16), `PrimaryTeacherTest` (7); e2e 1, 10, 11 |
| Offline use, reconnect, reconciliation, shared device | e2e 5, 6; `testResendingTheSameEvents…`, `testTwoDevicesReconcile…` |
| Accessibility, responsive layouts, low bandwidth | e2e 3, 8, 9 + axe; unit test 5 (shell size, no third-party requests) |
| Input validation, security boundaries, AI-disabled fallback | `testMalformedAndOutOfScopeEvents…`, `testChildTokenCannotReach…`, `testNoPrimaryRouteEverCallsAnAiModel…` |
| Content metadata, sources, missing and unreviewed states | `PrimaryContentTest` (8) |

Manual checks done by the author: screenshots of the main screens at phone width reviewed by eye. Nothing else manual.

## 7.4 Measured sizes (VERIFIED)

- App shell: 108,541 bytes uncompressed in 18 files; about 35 KB gzipped (HTML, CSS, JS only).
- All 8 lessons: 68,434 bytes as files (the app reports about 70 KB when saving them).
- No fonts, images (one 0.3 KB icon), analytics or third-party requests.
- Data used per answer and per session was **not** measured on a real network.

## 7.5 Known limitations

**Learning**
1. Content is unreviewed and small: 8 lessons, 73 questions. It demonstrates the model; it is not a curriculum.
2. No evidence yet that this app improves reading or maths. Explicit instruction, worked examples and retrieval practice
   have research support in general; whether this implementation helps these learners is a HYPOTHESIS.
3. Phonics on a silent screen is weak. Without trustworthy audio the decoding lessons rely on meaning clues and letter
   patterns. Device voices may mispronounce letter sounds; recorded audio from a reading specialist is the real fix.
4. The "practise again" rule (under 60% of at least 3 first tries) is arbitrary until tested.
5. The number-sentence item cannot accept counting-on or repeated addition as typed sentences.
6. English only. A learner whose home language is not English may be held back by the language of maths story sums.
   The app says this to adults but does not solve it.

**Offline and devices**
7. Offline was proven in desktop Chromium only. iOS Safari can evict stored data after about a week without use; low-storage
   Androids can evict too. Unsent answers would be lost. The app warns about waiting answers but cannot prevent eviction.
8. If the same child works offline on two devices in the same lesson, both sets of answers are kept and merged; the lesson
   place is whichever device is used next. Nothing is lost, but the child may redo a question.
9. Child tokens and saved work are unencrypted in browser storage. The PIN is a courtesy latch.
10. A new client version reaches a device only when it is next online and the service worker updates; there is no in-app
    "update available" prompt.
11. Comfort settings changed offline stay on that device and are not pushed to the server until changed again online.

**Product**
12. No primary screen for approving adult accounts or resetting passwords; the existing app is needed for both.
13. Guardians cannot change a child's grade in the client (API only). No way to merge or transfer a profile between guardians
    (for example separated parents, or a caregiver changing).
14. One guardian per child. Real families will need more than one adult, which raises consent questions for the lawyer.
15. Teachers cannot be verified as teaching a given child; the class code is the only link.
16. No email is sent by the primary app (no notice when a teacher views, when consent changes, or when a device signs in).

**Engineering**
17. `GuardianService` exceeds the manifest's 300-line class limit and should be split.
18. No independent code review. The security pass was done by the author of the code.
19. Per-request queries in teacher and guardian views are simple and unoptimised; fine for a pilot of tens of learners,
    untested beyond that. No load test.
20. Login has per-IP throttling only; shared school networks could trip it, and there is no per-account lockout.
