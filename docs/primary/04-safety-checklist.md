# 4. Child-safety, privacy, accessibility and security checklist

✅ done and tested in this build · 🟡 partly done · ⛔ **launch gate: must be closed before any real child uses this**

Nothing in this document is legal advice, and nothing here claims POPIA compliance. It describes what the software does
so that a lawyer and an Information Officer can assess it.

## A. Launch gates (unresolved)

| # | Gate | Owner needed |
|---|---|---|
| G1 ⛔ | **Educator review** of all 8 lessons and verification of CAPS references. Until then keep `PRIMARY_REQUIRE_REVIEWED_CONTENT = true` | Foundation Phase educator |
| G2 ⛔ | **Legal review** of the consent notice and the whole processing design under POPIA (children's information, competent-person consent, purpose limitation, cross-border hosting, operator contracts). The notice is labelled "draft" in the product | Attorney / Information Officer |
| G3 ⛔ | **Safeguarding policy**: named lead, what staff do if a child or adult discloses harm, reporting duties, who is contacted and how fast. The app has no free-text from children and promises no monitoring, but teachers and parents will still raise concerns | Product owner + school |
| G4 ⛔ | **Retention and deletion schedule** incl. backups, inactive profiles, and the append-only logs (which keep ids and actions, never names or answers) | Information Officer |
| G5 ⛔ | **Incident response plan**: who decides, notification to the Information Regulator and guardians, contact list | Product owner |
| G6 ⛔ | **Hosting with HTTPS**, database user restricted to `SELECT, INSERT` on `audit_log` and `primary_access_log`, tested backup and restore | IT |
| G7 ⛔ | **Vetting of adult accounts**: how an admin verifies that an applicant is a real guardian or teacher, and of which child. Today approval is a judgement call on a form | Product owner |
| G8 ⛔ | **Independent security review / penetration test** of the deployed system | External or second engineer |
| G9 ⛔ | **Testing with real users and assistive technology** (section C) | Researcher + schools |
| G10 ⛔ | **Ethics approval and school/department permission** for the pilot | Product owner |
| G11 ⛔ | CI run on the project's own pipeline (MySQL 9.7) and an independent Gate 4 code review | Engineering |

## B. Privacy and data

| Item | Status | Detail |
|---|---|---|
| Collect as little as possible | ✅ | Child: nickname (letters only, so no emails/phone numbers/ID numbers), grade, a drawn picture, display settings, practice answers. No surname, birth date, photo, voice, location, school, diagnosis. Test asserts the table has no other columns |
| No sensitive information by default | ✅ | No field asks for health or disability information. Comfort settings are choices, not labels, and are not shown to teachers |
| Adult with legal authority manages consent | 🟡 | Guardian must tick an authority statement; version, purposes, date and IP are recorded. The software **cannot verify** legal authority (G7) |
| Withdraw consent | ✅ | Child sessions die at once, nothing new is accepted, teachers lose sight. Data stays until deleted or consent is given again |
| New notice version forces fresh consent | ✅ | Tested |
| Access and export | ✅ | Guardian downloads a JSON file of everything held |
| Deletion | 🟡 | Removes profile, answers, sessions, consents, class links. Does not reach into backups (G4) |
| Who looked | ✅ | Every adult view of a child is logged and shown to the guardian |
| No advertising, tracking, analytics, third-party scripts or fonts | ✅ | Unit test scans the client; Content-Security-Policy limits connections |
| No time-in-app measurement | ✅ | Not collected |
| Guardian IP address stored with consent record | 🟡 | Kept as evidence of consent; lawyer to confirm it is proportionate |
| Data stored on the device | 🟡 | Nickname, settings, child token, saved place and unsent answers sit unencrypted in the browser. Documented to guardians; "clear this device" removes it |
| Logs | 🟡 | Application error logs do not include request bodies. Web-server access logs on the host will include IP addresses and URLs containing profile ids (never names); retention to be set in G4 |
| Cross-border transfer | ⛔ | Depends on hosting choice (G2, G6) |

## C. Accessibility (target: WCAG 2.2 AA)

| Item | Status | Detail |
|---|---|---|
| Automated checks | ✅ | axe-core, WCAG 2.0/2.1/2.2 A and AA rule sets, 0 violations on 20 screens/states including largest text and high contrast |
| Keyboard only | ✅ | Automated: every question type completed with keyboard alone; focus moves to each new step's heading and to "Next" after feedback; visible two-colour focus ring; skip link |
| Touch targets | ✅ | Automated: all controls ≥ 44 px at 320–768 px (design minimum 48 px) |
| Reflow | ✅ | Automated: no sideways scroll at 320, 375, 414, 768 px, also at largest text |
| Not colour alone | ✅ | States carry words ("Done", "Not yet"); selected answers get a thicker border and filled marker |
| Not sound alone | ✅ | All speech has visible text; app is fully usable with read-aloud off |
| No timing | ✅ | No timers anywhere; schema rejects timed content |
| Motion | ✅ | One 120 ms button transition; removed under reduced-motion or the child's "keep things still" setting |
| Text alternatives for diagrams | ✅ | Blocks and number lines have descriptions that give the same information without giving the answer |
| Contrast | 🟡 | axe contrast rules pass. Not hand-measured for every state |
| **Screen readers (NVDA, JAWS, VoiceOver, TalkBack)** | ⛔ | **Not tested.** Roles, labels and live regions were written to the specification, but no assistive technology was run. The build-a-word activity and live announcements need a real check |
| Switch access, voice control, screen magnifiers | ⛔ | Not tested |
| Real children, including children with reading, attention, visual, hearing or motor difficulties | ⛔ | Not tested. Every comfort setting is a HYPOTHESIS until children use it |
| Cognitive load of the adult screens | 🟡 | Guardian page is long; no usability test |

No font, colour or overlay in this app is presented as treatment for dyslexia or any condition. The app does not diagnose,
does not infer a diagnosis, and the teacher view says so in words.

## D. Security

| Item | Status | Detail |
|---|---|---|
| Authentication on every route | ✅ | Adults: Shield bearer tokens. Children: separate hashed session tokens |
| Authorisation on every relationship | ✅ | Tests: another family (11 routes → 404), body-supplied guardian id ignored, teacher of another class, own class + foreign child, parent on teacher routes, everyone on admin routes, admin on child routes |
| Child token cannot reach adult, tutor or admin routes; adult token cannot act as a child | ✅ | Tested both ways |
| Server ignores client claims | ✅ | Device-sent `correct`, `learner_id`, `skill`, `phase` are ignored; server re-marks |
| Input validation | ✅ | Allow-lists for settings, event shape, ids; size limits; lesson ids matched against known files only (path traversal attempt tested) |
| Output encoding | ✅ | Client builds the page with `textContent`, never `innerHTML`; CSP forbids inline script |
| Tokens at rest | ✅ | Only SHA-256 hashes stored; never written to the audit log (tested) |
| Sessions end when they should | ✅ | Expiry, sign-out, guardian revoke, consent withdrawn, profile deleted, guardian account banned or changed |
| Quotas | 🟡 | Per-child sync quota (server-side, fails closed) and per-IP throttle on class codes. Login throttle is the existing per-IP one; no account lockout |
| Secrets | ✅ | None in repo; demo password comes from `.env` or is generated |
| Dependencies | 🟡 | Backend: no advisories. Primary client: no runtime dependencies. **Existing Grade 8–12 `frontend/` has 13 npm advisories** (not touched) |
| Transport security | ⛔ | Local demo is plain HTTP. Production must force HTTPS (G6) |
| PIN | 🟡 | 4 digits, checked on the device so it works offline. It stops a sibling by accident; it does not stop a determined person |
| Device loss | 🟡 | Guardian can end the session remotely; data already on the device stays until cleared |
| Review | 🟡 | Self-reviewed by the author; no independent review (G8, G11) |

## E. AI

| Item | Status |
|---|---|
| No generative AI for primary learners | ✅ No route, no provider, no child data sent to any model. Tested |
| Core lessons and marking need no AI and no paid service | ✅ |
| Future AI would sit behind `HelpService` on the server, off by default | ✅ seam exists; **nothing is built behind it** |
| AI never used to diagnose, profile or make decisions about a child | ✅ nothing of the kind exists |
