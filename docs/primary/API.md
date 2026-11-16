# Archie Learn Primary — REST contract (`/api/v1/primary`)

Conventions are those of [`docs/API.md`](../API.md): JSON in and out, errors as `{ "error": "…", "errors": {…}, "code": "…" }`.

Two kinds of credential, never interchangeable:

- 🔒 **adult** — Shield access token from `POST /auth/login` (`Authorization: Bearer <token>`), with a role.
- 🧒 **child** — device session token `alp_…` from `POST /primary/guardian/learners/{id}/sessions`.

A resource that is not yours answers **404** (not 403), so ids cannot be probed. A wrong role answers 403.

## Guardian (🔒 role `parent`)

| Method | Path | Body | Response |
|---|---|---|---|
| GET | `/guardian/consent-notice` | – | The current notice `{ version, status, title, purposes[], … }` |
| GET | `/guardian/learners` | – | `[learner]` |
| POST | `/guardian/learners` | `{ display_name, grade, avatar?, pin?, consent: { version, authority_confirmed: true, accepted: true } }` | `201 learner`. `422` invalid or consent missing; `409` profile limit (6) |
| GET | `/guardian/learners/{id}` | – | `learner + { devices[], classes[] }` |
| PUT | `/guardian/learners/{id}` | any of `{ display_name, grade, avatar, settings: {…}, pin }` (`pin: ""` removes it) | `learner` |
| DELETE | `/guardian/learners/{id}` | `{ confirm: "DELETE" }` | `{ ok }`; `422` unconfirmed |
| POST | `/guardian/learners/{id}/consent/withdraw` | – | `learner` (sessions revoked) |
| POST | `/guardian/learners/{id}/consent/grant` | `{ version, authority_confirmed: true, accepted: true }` | `learner` |
| POST | `/guardian/learners/{id}/sessions` | `{ device_label? }` | `201 { token, expires_at, learner, pin: { salt, hash, iterations } \| null }`; `403 CONSENT_REQUIRED` |
| DELETE | `/guardian/learners/{id}/sessions` | – | `{ ok, ended }` |
| GET | `/guardian/learners/{id}/activity` | – | `{ learner, lessons: [lessonSummary], last_practised_at }` |
| GET | `/guardian/learners/{id}/export` | – | `{ exported_at, profile, consents[], practice[], who_viewed[] }` |
| GET | `/guardian/learners/{id}/access-log` | – | `[{ role, you, action, at }]` (latest 100) |
| POST | `/guardian/learners/{id}/classes` (throttled) | `{ code }` | `201 { class }`; `400` one generic message for any bad code |
| DELETE | `/guardian/learners/{id}/classes/{classId}` | – | `{ ok }` |

`learner`: `{ id, display_name, grade, avatar, language, settings, has_pin, consent: { state: active|withdrawn|needs_renewal, version, granted_at, withdrawn_at }, has_content, created_at }`

`settings` — child may change: `text_size` 1–3, `spacing` normal|wide, `contrast` standard|high, `font` standard|serif|wide,
`reduce_motion`, `calm`. Guardian only: `read_aloud` instructions|off, `decoding_support`, `passage_support`.

`lessonSummary`: `{ lesson_id, lesson_version, subject, title, learner_goal, objective, skill, status: not_started|in_progress|completed|more_practice, times_completed, completed_at, first_try_correct, first_try_total, hints_opened, answered_items[], adult_support[], review_status }`

## Child (🧒)

The child is always the one the token belongs to. No route takes a child id.

| Method | Path | Body | Response |
|---|---|---|---|
| GET | `/learner/me` | – | `{ learner: { id, display_name, grade, avatar, language, settings } }` |
| GET | `/learner/catalog` | – | `{ content_status: available|none|unreviewed, lessons: [meta], progress: [{ lesson_id, lesson_version, status, answered_items[] }] }` |
| GET | `/learner/lessons/{lessonId}` | – | Full lesson including answer key and hints (needed for offline feedback) |
| POST | `/learner/sync` | `{ events: [event] }` (≤ 200) | `{ accepted, duplicates, rejected: [{ id, reason }], progress }`; `429` over quota |
| PUT | `/learner/settings` | `{ settings: {…child keys…} }` | `{ settings }`; `403` for guardian-only keys |
| POST | `/learner/signout` | – | `{ ok }` |

`event`: `{ id: uuid, kind: "answer"|"lesson_complete", lesson_id, item_id?, response?, attempt_no?, hints_used?, at: ISO-8601 }`.
The server marks `response` itself; any `correct` field is ignored. Repeating an `id` is harmless. Reject reasons:
`bad_id`, `unknown_lesson`, `unknown_item`, `bad_kind`, `bad_response`, `invalid`.

Errors: `401` no/expired/revoked session, guardian account not in good standing; `403 { code: "CONSENT_REQUIRED" }`.

## Teacher (🔒 role `teacher`)

| Method | Path | Body | Response |
|---|---|---|---|
| GET | `/teacher/classes` | – | `[{ id, name, grade, join_code, learner_count, created_at }]` |
| POST | `/teacher/classes` | `{ name, grade }` | `201 class` |
| GET | `/teacher/classes/{id}` | – | `{ class, learners: [{ id, display_name, grade, lessons: [lessonSummary], last_practised_at }] }` |
| DELETE | `/teacher/classes/{id}` | – | `{ ok }` |
| GET | `/teacher/classes/{id}/learners/{learnerId}` | – | one learner as above |
| DELETE | `/teacher/classes/{id}/learners/{learnerId}` | – | `{ ok }` |

A child is visible only with an active membership **and** active consent **and** a guardian account in good standing.

## Content map and admin

| Method | Path | Auth | Response |
|---|---|---|---|
| GET | `/content` | 🔒 parent, teacher, admin | `{ lessons: [meta + adult_support] }` — never steps or answers |
| GET | `/admin/overview` | 🔒 admin | `{ counts, settings, content[], content_problems, access_log[] }` — no child names or answers |

Bruno requests for these routes: `bruno/primary/`.
