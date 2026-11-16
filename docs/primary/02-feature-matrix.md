# 2. Feature matrix

**Complete** = implemented and covered by an automated test that passed in this build.
**Partial** = works, with a stated limit. **Simulated** = stands in for something real. **Not implemented** = absent.

## Learner

| Feature | Status | Evidence / limit |
|---|---|---|
| Adult-managed entry: guardian creates profile, hands device over | Complete | e2e 1 |
| Choose subject and lesson (Reading, Maths; 4 lessons each) | Complete | e2e 1, 2 |
| Short explanation and worked example before practice | Complete | Every lesson has a teach and an example step (schema enforces a teach step) |
| Interactive practice: pick one, build from pieces, type a number, number sentence | Complete | e2e 2, 3. A typed-word item type exists in the marker but no pilot lesson uses it |
| Specific, encouraging feedback; clue after a miss; retry; answer explained after 3 tries | Complete | e2e 2 |
| Revisit a skill: lesson offered again; optional extra questions | Complete | PHPUnit `testLessonMovesFromStarted…`; e2e 2. The 60% threshold is a HYPOTHESIS |
| Progress without labels or comparison (New / Started / Done / Practise again) | Complete | PHPUnit `testProgressNeverContainsRanksScores…` |
| Return to unfinished work, same device and another device | Complete | e2e 4 |
| Take a break at any time, no timers | Complete | Schema rejects timed content |
| Read-aloud of instructions and questions | Partial | Uses the device's own voice. Voice quality, South African English pronunciation and letter-sound accuracy are **untested**; some devices have no voice (buttons then hide) |
| Decoding protection (answer choices not spoken unless an adult allows it) | Complete | e2e 7 |
| Comfort settings: text size, spacing, font shape, contrast, less on screen, no movement | Complete | e2e 8 |
| Recorded human narration | Not implemented | – |
| Pictures/illustrations for vocabulary | Not implemented | Only generated block and number-line diagrams |
| Grades 1, 2, 4–7; any language other than English | Not implemented | Profiles can be made; the app says "No lessons for Grade N yet" (tested) |

## Parent / guardian

| Feature | Status | Evidence / limit |
|---|---|---|
| Create child profile with recorded consent (version, purposes, date) | Complete | PHPUnit consent tests |
| See activity in plain language with support suggestions | Complete | e2e 1, PHPUnit |
| "If something stays hard" guidance (talk to the teacher; no diagnosis) | Complete | Static text; wording not reviewed by an educator or psychologist |
| Reading-help settings, PIN, nickname | Complete | PHPUnit, e2e 7 |
| Add child to / remove from a teacher's class | Complete | e2e 10 |
| See who viewed the profile | Complete | e2e 10 |
| Download everything stored (JSON) | Complete | PHPUnit `testExport…` |
| Withdraw and re-grant consent | Complete | PHPUnit, e2e 11 |
| Delete profile and data | Complete | PHPUnit `testDeletion…`. Backups are not purged automatically (procedure in doc 6) |
| Sign child out of all devices | Complete | PHPUnit `testLostDevice…` |
| Ask for an adult account | Partial | Form posts to the existing application route; approval needs an admin using the **existing** Grade 8–12 admin screen |
| Password reset | Partial | Exists in the API and old client; no screen in the primary client |
| Change grade or language after creation | Partial | Grade via API only; language fixed to English |
| Email notifications | Not implemented | – |

## Teacher

| Feature | Status | Evidence / limit |
|---|---|---|
| Create class, share code | Complete | e2e 10 |
| See only authorised learners: objectives, completed work, skills flagged for practice | Complete | PHPUnit teacher tests |
| Remove a learner; delete a class | Complete | PHPUnit |
| Assign lessons, set homework, message parents | Not implemented | Deliberately out of scope |
| Class-level export | Not implemented | – |

## Administrator

| Feature | Status | Evidence / limit |
|---|---|---|
| Restricted overview: totals, safety settings, lesson review status, access trail | Complete | PHPUnit `testAdminSeesCounts…` |
| Approve adult accounts | Partial | Existing screen in the Grade 8–12 app |
| Edit lessons / mark as reviewed in a screen | Not implemented | Done by editing the JSON file and running `php spark primary:content` |
| Process data-subject requests on behalf of a guardian | Not implemented | Guardians self-serve; an assisted route needs a written procedure |

## Platform

| Feature | Status | Evidence / limit |
|---|---|---|
| Server-side authentication and authorisation on every route | Complete | 46 PHPUnit tests incl. cross-family and role-escalation attempts |
| Offline: app opens, saved lessons work, answers queue and reconcile | Complete (in Chromium) | e2e 5. **Not tested** on real low-end Android, iOS Safari, or with storage eviction |
| Shared device: switch learner, PIN latch, clear device | Complete | e2e 6. PIN is a privacy latch, not security |
| Deterministic marking, identical on device and server | Complete | Same 40 vectors pass in PHP and JS |
| Content schema with source, review status, rights, accessibility metadata | Complete | PHPUnit content tests |
| Demo data | **Simulated** | `PrimaryDemoSeeder`: invented adults and children; refuses to run in production |
| AI help | **Not implemented, by design** | `HelpService` returns prewritten hints only. A test proves no model is called even if the flag is set |
| Hosting, HTTPS, backups, monitoring | Not implemented | Nothing is deployed |
| Podman environment | Unverified | Files present, never run |
