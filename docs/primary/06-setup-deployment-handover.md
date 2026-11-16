# 6. Setup, deployment, backup, AI cost control and handover

## 6.1 Run it locally (VERIFIED: these are the steps used in this build)

Needs PHP 8.2+ with `intl`, `mbstring`, `mysqli`; Composer 2; MySQL 8.0; Node 20+ and Playwright only for the browser tests.

```bash
cd backend
composer install
cp .env.example .env
```

Edit `backend/.env` for local use: `CI_ENVIRONMENT = development`, `app.baseURL = 'http://localhost:8080/'`,
`app.forceGlobalSecureRequests = false`, your local database settings,
`cors.allowedOrigins = http://localhost:5174`, `PRIMARY_REQUIRE_REVIEWED_CONTENT = false` (demo only), and a
`PRIMARY_DEMO_PASSWORD` of your choosing.

```bash
php spark migrate --all
php spark db:seed PrimaryDemoSeeder
php spark primary:content
php spark serve --port 8080
```

In a second terminal:

```bash
cd primary
php -S localhost:5174
```

Open `http://localhost:5174`. Demo accounts (all invented): `demo.parent@example.test`, `demo.teacher@example.test`,
`demo.admin@example.test`, with the password you set. The seeder refuses to run when `CI_ENVIRONMENT = production`.

**Podman (manifest §2A):** `compose.yaml` and `containers/php/` are in the repo, copied from the agents repository at commit
`c122499`. They have **never been run** — this build environment had no Podman. Treat them as a draft: run
`podman compose config`, `build`, `up -d`, fix what breaks, and supply `MYSQL_DATABASE` yourself.

## 6.2 Configuration

| Setting (`backend/.env`) | Default | Meaning |
|---|---|---|
| `PRIMARY_REQUIRE_REVIEWED_CONTENT` | `true` | Children get only educator-approved lessons. `false` is for synthetic demos only |
| `PRIMARY_CONSENT_VERSION` | `2026-11-draft1` | Must match `consent-notice.en.json`. Changing it blocks every child until the guardian agrees again |
| `PRIMARY_LEARNER_SESSION_DAYS` | `30` | Lifetime of a child's device session |
| `PRIMARY_AI_HELP_ENABLED` | `false` | Reserved. Enables nothing |
| `cors.allowedOrigins` | – | Must include the exact origin serving `primary/` |

Client: `primary/config.js` holds one value, the API base URL. No secrets belong there. If the API moves off
`localhost:8080`, also update the `connect-src` list in `primary/index.html`.

## 6.3 Deployment (NOT DONE — nothing has been deployed, bought or changed)

When hosting exists (see `HANDOVER.md` for what IT must provide):

1. Deploy `backend/` as for the Grade 8–12 API; document root `backend/public/`. Keep `backend/content/` outside the web root (it is).
2. `composer install --no-dev --optimize-autoloader`, fill `.env`, `chmod 600 .env`, `php spark migrate --all`.
3. Database grants for the application user: `SELECT, INSERT` only on `audit_log` **and** `primary_access_log`.
4. Serve `primary/` (without `primary/tests/`) as static files over **HTTPS**. The service worker and offline mode need HTTPS.
   Send it with `Cache-Control: no-cache` for `index.html`, `config.js` and `sw.js` so updates arrive.
5. Set `primary/config.js` to the API URL; add that origin to `cors.allowedOrigins`; update `connect-src`.
6. Do **not** run `PrimaryDemoSeeder`. Leave `PRIMARY_REQUIRE_REVIEWED_CONTENT = true`.
7. Close the launch gates in document 4 first.

**Releasing a client update:** change `VERSION` in `primary/sw.js` whenever any client file changes; otherwise devices keep the
old cached copy. **Releasing a lesson update:** raise `version` in the lesson file. Devices fetch the new version the next time
they are online; offline devices continue with the saved version, and answers are marked against the current file on the
server (an item that no longer exists is rejected as `unknown_item`).

The existing GitHub Pages workflow builds only `frontend/` on `master` and `dev`. It does not publish `primary/`, and pushing
this feature branch triggers no workflow. Merging to `dev` **would** trigger the existing Pages deploy and backend tests —
do that deliberately.

## 6.4 Backup, restore and deletion

Not set up. Recommended, for the Information Officer and IT to confirm (launch gates G4, G6):

- Nightly encrypted MySQL dump, kept off the web host, access limited to named people.
- A restore test before the pilot and each term.
- A retention period for dumps (for example 30 days) so that a deleted profile ages out of backups; tell guardians this period.
- After any restore, re-apply deletions made since the dump. `primary_access_log` records `profile.delete` with the profile id
  and time (it survives because it is append-only), which gives the list to re-delete.
- The lesson files and consent notice are in git; no separate backup is needed.

## 6.5 AI use and cost control

**Primary learners: there is no AI, so the AI cost of the pilot is zero by construction, not by a spending cap.** Lessons,
hints and marking are files and deterministic code. No child data leaves the server for any model. No API key is needed to
run the primary app.

What still uses AI in the shared backend (unchanged, Grades 8–12 and adult applications): tutor chat, practice marking and
application vetting, with per-user hourly limits. Those limits are **rate limits, not a hard monetary cap**. No verified hard
spending limit exists in this codebase; if one is wanted it must be set in the provider's billing console and confirmed there.
No cost figures are given here because none were measured.

If AI help for primary learners is ever proposed, the minimum before any code is written: a written purpose; legal and privacy
review including the provider's terms for children's data and where it is processed; an educator-approved boundary on what it
may say; server-built prompts only; adult opt-in per child; no free text from the child without moderation and a human
escalation route; per-child and global quotas enforced on the server that fail closed; a prewritten-hint fallback; and a
measured cost model from a synthetic trial. It would be implemented behind `App\Libraries\Primary\HelpService`.

## 6.6 Handover

| Topic | State |
|---|---|
| Branch | `feature/phase-1-primary-pilot`, pushed to `AptivAi-droid/archie-learn`. Not merged. No pull request opened |
| Database | Local only. 7 new tables, all with `down()` |
| Rollback | Do not merge; or `php spark migrate:rollback` removes the 7 tables. Nothing existing was altered |
| Secrets | None committed. `backend/.env` is git-ignored |
| What a new engineer should read | This folder, then `backend/app/Libraries/Primary/GuardianService.php`, `LearnerService.php`, `primary/assets/js/sync.js`, `lesson.js` |
| Owed | Everything marked ⛔ in document 4; next steps in document 8 |
