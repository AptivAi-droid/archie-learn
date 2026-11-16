# Testing handoff — Phase 1: Archie Learn Primary (Grade 3 pilot)

Branch `feature/phase-1-primary-pilot`. Feature notes: this folder. For an independent tester; report against each case.

## Setup
Follow document 6.1 (local run, demo seed). Endpoints: API `http://localhost:8080/api/v1`, client `http://localhost:5174`.
Accounts: `demo.parent@example.test`, `demo.teacher@example.test`, `demo.admin@example.test`; password = your local
`PRIMARY_DEMO_PASSWORD`. Never use real names or real children's details. Bruno: open `bruno/`, environment `Local`.

Automated suites first: document 7.2 rows 2, 7, 8. Report any failure with full output.

## Manual cases

| # | Steps | Expected |
|---|---|---|
| 1 | Guardian: Add a child with name `Lulu2` | Refused: letters only |
| 2 | Add a child, leave a permission box unticked | Refused; no profile created |
| 3 | Add a child for Grade 5, hand over the device | Child sees "No lessons for Grade 5 yet" |
| 4 | Set `PRIMARY_REQUIRE_REVIEWED_CONTENT = true`, restart API, open a Grade 3 child | "Lessons are still being checked"; no lessons |
| 5 | Do a reading lesson with three wrong answers on one question | Two clues, then the answer explained; no negative wording; lesson continues |
| 6 | Finish a lesson getting most first tries wrong | End screen offers more practice kindly; tile shows "Practise again"; guardian sees "more practice may help" with tips |
| 7 | Mid-lesson: Take a break, close the browser, reopen | Tile "Started"; resumes on the same step |
| 8 | Save all lessons, turn on aeroplane mode, reload, do a lesson, turn it off | Works offline; "answers saved on this device" count; count clears after reconnect; guardian activity shows the work |
| 9 | Two children on one device, one with a PIN | Wrong PIN refused; neither sees the other's place; typing `#/learn` in the address bar does not bypass the PIN |
| 10 | Remove everyone from this device | Back to the welcome screen; browser storage for the site is empty |
| 11 | Guardian B opens `#/adult/child/<id of guardian A's child>` | Error; nothing shown |
| 12 | With a child token (Bruno `learner-adult-route-blocked`) | 401 |
| 13 | Teacher: open a class before and after the guardian removes the child | Child present, then gone immediately |
| 14 | Guardian: "Who has looked at this profile" after case 13 | Shows that a teacher looked |
| 15 | Guardian: withdraw permission while the child's device is open; reload the device | Child told to ask a grown-up; no lessons sync |
| 16 | Guardian: delete profile | Gone from server; database has no rows for it in `primary_attempts`, `primary_consents`, `primary_learner_sessions`; `audit_log` has a delete row without the nickname |
| 17 | Admin overview | Totals only; no nickname or answer anywhere on the page |
| 18 | Keyboard only: complete one reading and one maths lesson | Possible; focus always visible; focus starts at the heading of each step |
| 19 | Screen reader (TalkBack or NVDA): complete a build-a-word question | **Never tested — report in detail** |
| 20 | 320 px wide, text "Biggest", high contrast | No sideways scroll; nothing cut off |
| 21 | Real low-cost Android on mobile data | **Never tested — report load time, data used, any failure** |
| 22 | Regression: existing Grade 8–12 app sign-up, tutor and practice | Unchanged |

## Reporting
For each case: pass / fail / blocked, device and browser, what happened, screenshot. Flag separately anything a child or
parent could misread, and any wording that sounds like a judgement about a child.
