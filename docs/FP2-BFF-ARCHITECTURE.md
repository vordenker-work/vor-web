# FP2 Recruiter Website — PHP BFF Architecture

## 1. Request Flow

`vor-web` is a server-rendered PHP 8.3 Backend-for-Frontend (BFF) behind Nginx. FastAPI and PostgreSQL remain the single source of truth for users, vacancies, applications, and CV snapshots.

```text
Browser ── HTML forms & links ──► Nginx (:8081) ──► PHP-FPM (:9000) ── Bearer JWT over HTTP ──► FastAPI (:8000) ──► PostgreSQL
        ├── /assets/* ──────────► Nginx static files
        └── /api/*, /health, /ws ► Nginx reverse proxy ────────────────────────────────────────► FastAPI (:8000)
```

### Defence Walkthrough: `POST /jobs/new`
1. The browser submits the HTML form to `POST /jobs/new` with the session cookie and hidden `_csrf` token.
2. Nginx routes `/jobs/new` to `/var/www/html/public/index.php` via FastCGI (`php:9000`).
3. `public/index.php` boots `Session` and verifies `_csrf` with `hash_equals()`.
4. `JobsController::create()` checks the recruiter session, validates required fields, splits comma-separated skills into a JSON array, and calls `ApiClient::post('/api/v1/jobs', ..., $token)`.
5. FastAPI authenticates the recruiter bearer token, records `recruiter_id`, persists the vacancy in PostgreSQL, and returns `201 Created`.
6. PHP stores a flash confirmation in `$_SESSION` and responds with `303 See Other` to `/jobs/{id}` (Post-Redirect-Get).
7. On validation failure, PHP returns `422` and re-renders the form with the recruiter's submitted values and inline field errors.

The same PRG + CSRF flow applies to `POST /jobs/{id}/edit`, `POST /jobs/{id}/status`, and `POST /jobs/{id}/applications/{applicationId}/status`.

---

## 2. Security Controls

- **Server-side token storage:** FastAPI JWTs live only in PHP `$_SESSION` (`/tmp/php-sessions`), never in browser `localStorage`, cookies, or HTML.
- **Session cookies** use `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `use_only_cookies=1`, and `Secure` by default (`APP_SECURE_COOKIES=true`). PHP rotates the session ID and CSRF token on registration or login and destroys the session on logout or `401` expiry.
- **CSRF protection:** Every `POST` request requires a per-session random 32-byte token verified in `public/index.php`.
- **Output escaping:** All template output passes through `View::e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
- **Source isolation:** `src/`, `templates/`, and `legacy/` sit outside Nginx's document root (`/var/www/html/public`). Direct requests to any `.php` path other than `/index.php` return `404`.
- **Without JavaScript**, registration, profile editing, navigation, filtering, pagination, mobile detail views and status updates use standard links and HTML forms. `public/assets/app.js` adds optional password visibility and keyboard shortcuts. Apply filters with **Lọc** so keyboard users can finish their selection before navigation.

---

## 3. Centralised API Error Handling

`src/ApiClient.php` enforces explicit connect/request timeouts (`5s` / `15s`), validates JSON responses, and maps failures cleanly:
- `401 unauthorized` -> clears PHP session and redirects to `/login` with an expiry notice.
- `403 forbidden` -> renders `403` error page (ownership isolation enforced by FastAPI).
- `404 not_found` -> renders `404` error page.
- `400` / `422 validation` -> surfaces FastAPI validation details inline without losing form input.
- `5xx` / timeout / network failure -> renders a distinct `503` service-unavailable state; never substitutes example data.

---

## 4. Isolated Local Development

Start the isolated development backend and PostgreSQL database from `vor-backend-main`:
```bash
cd ../vor-backend-main
docker compose -f docker-compose.dev.yaml build backend
docker compose -f docker-compose.dev.yaml run --rm backend alembic -c /app/alembic.ini upgrade head
docker compose -f docker-compose.dev.yaml up -d backend
```

Start `vor-web` on the shared `vor-fp2-net` Docker network (passing `APP_SECURE_COOKIES=false` only for plain-HTTP `127.0.0.1:8081` local testing):
```bash
cd ../vor-web
APP_SECURE_COOKIES=false docker compose up -d --build
```

Open `http://127.0.0.1:8081/register` or `/login`. Keep `APP_SECURE_COOKIES=true` (the default) behind HTTPS in production.

## 5. Evidence and consent

The three tabs share a vacancy header. Opening **Đơn ứng tuyển**
at `/jobs/{id}` fetches the recruiter's applications and the selected detail.
Review uses the snapshot attached at submission. Students may apply privately or
without a CV. Retrying an application leaves the original attachment unchanged.

Opening **Tìm ứng viên** at `/jobs/{id}/matches` fetches only
`GET /api/v1/recruiter/jobs/{id}/matches` and the vacancy summary. FastAPI checks
ownership and returns approved profiles in evidence order, excluding students who
already applied or received an invitation. A closed vacancy has no results. The browser's
`/jobs/{id}/matches/{cv_id}` link resolves against that fresh list on every
request, so an unpublished profile also disappears from bookmarked links.
The page hides contact details. The invitation form sends the public CV identifier
and an optional message to `POST /jobs/{id}/invitations`. FastAPI checks eligibility
again at submission time. The browser then redirects to the sent invitations list.

For both tabs, FastAPI supplies the requirement labels, statuses and evidence.
PHP escapes and renders these rows without computing another score. The dossier
distinguishes project mentions from self-reported skills. GPA comparisons require
the same scale (4 or 10), with bare vacancy thresholds using 4. Only single,
comparable IELTS or TOEIC scores receive an automatic comparison. Ambiguous text
requires review and missing evidence remains unknown. Assessments never change
the application status.

## 6. Invitations and interviews

**Lời mời** at `/jobs/{id}/invitations` lists the vacancy's invitations. Only a
pending invitation has a withdrawal form. PHP verifies that the invitation
belongs to the vacancy before calling the withdrawal endpoint. FastAPI checks
the recruiter and current state. The website uses the public candidate name
when available and an invitation number when the profile has been unpublished.
Only accepted invitations link to an applicant dossier. Students accept or
decline in their own authenticated desktop session.

Selecting **Phỏng vấn** reveals optional time, location or meeting link, and
a note for the student. The form uses Vietnam local time. PHP validates the
date and sends an ISO timestamp with the appropriate offset. The controller
ignores these fields when submitting any other status. The dossier renders
the API's chronological events, including the interview details. Every action
uses the usual session, CSRF and redirect flow, including with JavaScript disabled.

## 7. Recruiter accounts and company defaults

`GET /register` displays a Vietnamese form. `POST /register` validates the
fields and calls `POST /api/v1/recruiters/register`. A successful response signs
the recruiter in and redirects to `/jobs`. A duplicate email returns `409` with
an inline error. PHP repopulates only non-password fields. For new registrations
the portal requires at least eight characters and limits passwords to 72 bytes
to avoid truncation by the current bcrypt implementation.

**Hồ sơ công ty** uses `GET /api/v1/recruiters/me` for the signed-in recruiter's
profile. `POST /company` accepts name, title, company name, location and website.
Email is read-only. PHP reads the current bio and skills directly from FastAPI
before `PUT /api/v1/recruiters/me` because omitting them would reset both fields.
After saving, PHP updates the session from the returned profile and redirects
to `/company`. Sign-out remains available from the header on every signed-in page.

`GET /jobs/new` reads the current profile again so changes from another session
take effect. Clearing a default leaves the corresponding field blank. Recruiters
can override defaults per vacancy, and profile edits leave existing vacancies alone.

## 8. Shortlists and private recruiter notes

The fourth workspace tab, **Đã lưu** at `/jobs/{id}/shortlist` (and `/jobs/{id}/shortlist/{stateId}`), displays shortlisted candidates and note-only entries for an owned vacancy. Every save, unsave, note update and deletion uses standard CSRF-protected `POST` forms (`POST /jobs/{id}/shortlist`, `POST /jobs/{id}/notes`, `POST /jobs/{id}/shortlist/{stateId}/delete`) with Post-Redirect-Get, usable without JavaScript.

- **Prospects vs applications:** Each card and dossier explicitly badges whether the entry is an applicant (**Đã ứng tuyển**) or a discovered prospect (**Tiềm năng**). Saving a prospect never creates an application or reveals contact details.
- **Consent and no orphaned notes:** FastAPI resolves prospect profiles live from `published_snapshot` only while the profile is published and the vacancy is active. If a student unpublishes or the vacancy closes, the dossier hides all student profile fields and requirements while leaving the recruiter's own private note editable and deletable. Unsaved entries that still carry a private note stay visible under **Đã lưu** (badged **Chỉ có ghi chú**) so private notes are never orphaned.
- **Separation from student-visible notes:** Private recruiter notes live in their own form (`Ghi chú nội bộ — Chỉ mình bạn thấy`) and backend table (`recruiter_candidate_notes`), separate from student-visible interview/status notes (`application_status_events.note`), matching, notifications and embeddings.
- **Confirmed permanent deletion:** On unavailable prospects with a private note, **Bỏ lưu** keeps the note intact while **Xóa mục và ghi chú** opens a server-rendered confirmation step (`?confirm_delete=1`) with a cancel link before permanently deleting both the saved entry and the private note.

## 9. Recruiter conveniences (CSV export, email drafts and notifications)

- **Filtered CSV export (`GET /jobs/{id}/applications/export.csv`):** Reuses the applicant search (`q`) and status (`status`) filtering logic in `ApplicationsController` and generates a UTF-8 BOM CSV server-side with `fputcsv` (`src/CsvExporter.php`). Exports only the authenticated recruiter's matching applications for that vacancy (never prospects, private notes, or raw CV snapshots). Neutralizes spreadsheet formula triggers (`=`, `+`, `-`, `@`, `\t`, `\r`, `\n`), including prefixes preceded by whitespace or control characters, and sets `Cache-Control: private, no-store` with a safe ASCII filename.
- **Applicant email drafts (`GET /jobs/{id}/applications/{applicationId}/email`):** Available from applicant dossiers in **Đơn ứng tuyển** and **Đã lưu**, never for discovery-only prospects. `src/EmailDraft.php` validates recipients against header/recipient injection, builds status-aligned Vietnamese drafts (acknowledgement, interview with confirmed time/location only, acceptance, or rejection — never implying unrecorded outcomes or including private notes), renders selectable text fields as a fallback when no mail client is configured, and provides an RFC 6068 `mailto:` link. Career Bridge never sends email automatically or alters application status.
- **Notifications (`GET /notifications`):** Shown in header navigation for authenticated recruiters only. Fetches the latest 10 recruiter-owned applications from `GET /api/v1/recruiter/notifications`, formats Vietnam-local timestamps from `applied_at`, links each item directly to `/jobs/{job_id}/applications/{application_id}`, and provides a zero-JS **Làm mới** refresh action without fabricating unread counts.
