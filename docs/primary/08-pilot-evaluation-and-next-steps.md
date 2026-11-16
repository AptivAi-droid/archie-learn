# 8. Pilot evaluation plan and next steps

## 8.1 Purpose and honest framing

The pilot should answer three questions, in this order:

1. **Is it safe and usable?** Can Grade 3 learners, parents and teachers use it without harm, confusion or exclusion?
2. **Is it feasible?** Does it work on the devices, data budgets and connectivity that families actually have?
3. **Is there a signal worth a proper trial?** Do practised skills improve more than they otherwise would?

A small pilot can answer 1 and 2 well. It can only give a rough indication on 3. It must not be reported as proof of impact.
Time in the app is not measured and must never stand in for learning.

## 8.2 Before any child takes part

- Launch gates G1–G11 in document 4 closed.
- **Ethics review** by a recognised research ethics committee (for example through a university partner), and permission
  from the provincial education department and each school, as required for research in schools.
- Written **parent/guardian consent** for the research, separate from consent to use the app, in the family's language;
  **child assent** explained simply; the right to stop at any time with no consequence.
- A named safeguarding contact and a distress protocol for assessment sessions.
- A data plan for research data: pseudonymous ids, who can link them, where it is stored, when it is destroyed.

## 8.3 Design

| Element | Proposal | Notes |
|---|---|---|
| Size | 2–4 schools, roughly 60–120 Grade 3 learners | ASSUMPTION; set by budget and access. Too small to detect modest effects |
| Duration | 8–10 school weeks | Baseline in week 1, follow-up in the final week |
| Comparison | **Waitlist comparison**: within each school, classes (not individual children) are randomly assigned to start now or after the follow-up assessment | Everyone gets the app in the end; avoids children in one class comparing access. If randomising classes is impossible, use matched comparison classes and say plainly that the result is weaker |
| Dose | Suggested 3 short sessions a week, recorded as lessons completed — not minutes | The suggestion itself is a HYPOTHESIS |

## 8.4 Measures

**Reading (baseline and follow-up), administered one-to-one by trained assessors, untimed where the tool allows:**
- Letter-sound knowledge and decoding of words containing the taught patterns, plus untaught patterns as a control.
- Word reading and passage reading with comprehension questions, using an established, locally validated instrument
  (an EGRA-type assessment adapted for South African English is the usual choice; the instrument and its licence are an OPEN
  DECISION for the research partner). Do not write a home-made test and call it a reading measure.
- A short researcher-made check of exactly the taught skills, reported separately and labelled as such.

**Maths (baseline and follow-up):**
- Number sense and place value to 999, addition and subtraction, and word problems, using an established instrument
  (EGMA-type) plus the same kind of taught-skills check.
- Give word problems **both read aloud by the assessor and, where possible, in the home language**, so that language and
  maths can be told apart.

**Usability and experience (during and after):**
- Learners: observed sessions with a think-aloud suited to the age; a 3-face rating of "easy / okay / hard" and
  "liked it / not sure / did not like it"; note where children get stuck, tap wrongly, or give up. Small groups, not surveys.
- Parents/guardians: short interview or voice-note survey in the home language — set-up, consent wording, the activity page,
  whether the support tips were usable, cost and device sharing at home.
- Teachers: interview — whether the class view is useful or misleading, how they read the "more practice" flag, workload.
- Record every time someone reads a flag as a judgement about a child. That is a design failure to fix.

**Accessibility:**
- Sessions with learners who use larger text, need read-aloud, have low vision, hearing loss or motor difficulties, recruited
  with the school's learning-support staff and without requiring or recording any diagnosis.
- A screen-reader pass (TalkBack on Android first, then VoiceOver, NVDA) by someone who uses one daily.
- Which comfort settings are actually chosen, and whether children can find and undo them.

**Access and cost:**
- Device census: models, Android versions, storage free, shared or personal.
- Data used per week per learner, measured on a metered SIM, for first load, lesson download and a week of syncing.
- Share of sessions done offline; number of answers lost to storage clearing; sync failures.

**Fairness checks (pre-specified, descriptive — the sample will be too small for strong claims):**
- Compare usage, completion and gains by home language, by access to a personal versus shared device, by connectivity,
  by sex, and for learners using comfort or support settings.
- If any group benefits less or drops out more, treat it as a product finding to investigate, not as a finding about
  the children.

## 8.5 Analysis and reporting

- Register the questions and measures before baseline.
- Report feasibility and safety first, then gains with confidence intervals, comparing start-now and waitlist classes and
  accounting for classes being the unit assigned.
- Report dropouts and everything that went wrong.
- State plainly that a pilot of this size cannot establish effectiveness and that no claim about dyslexia, ADHD or any
  condition can be made.

**Stop rules:** pause the pilot on any safeguarding incident linked to the app, any exposure of one child's data to another
person, or evidence that the app distresses children.

## 8.6 Prioritised next steps

**P0 — required before a controlled pilot**
1. Appoint the educator reviewer; review, correct and approve the 8 lessons; decide Home Language vs FAL (D2, D3, G1).
2. Legal review of the consent notice and processing; appoint/confirm the Information Officer; retention schedule (G2, G4).
3. Safeguarding policy and incident plan with named people (G3, G5).
4. Decide and document how guardians and teachers are vetted (G7).
5. Hosting over HTTPS with restricted database grants and tested backups (G6).
6. Independent code review and security test; run CI on the project pipeline; validate the Podman files (G8, G11).
7. Test on three real low-cost Android phones and one iPhone, offline and on mobile data; test with TalkBack (G9).

**P1 — strongly recommended for the pilot**
8. Recorded audio by a reading specialist for the two decoding lessons, with the adult control kept.
9. A primary admin screen to approve adult accounts, and a password-reset screen.
10. An "update available" prompt and a clearer storage-eviction warning.
11. A second guardian per child, once the lawyer has advised.
12. Split `GuardianService`; add static analysis.

**P2 — after the pilot reports**
13. More Grade 3 lessons, then Grades 2 and 4, each through the same review path.
14. A first additional language, authored natively by a specialist in teaching reading in that language.
15. Revisit the "practise again" rule using pilot data.
16. Only then consider whether any AI help is justified, under the conditions in document 6.5.

Also for a decision, outside this build: the 13 npm advisories in the existing Grade 8–12 `frontend/`.
