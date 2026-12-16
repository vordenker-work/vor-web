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
- **Session cookies:** `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `use_only_cookies=1`, and `Secure` enabled by default (`APP_SECURE_COOKIES=true`). Session IDs are rotated on login (`session_regenerate_id(true)`) and destroyed on logout or `401` expiry.
- **CSRF protection:** Every `POST` request requires a per-session random 32-byte token verified in `public/index.php`.
- **Output escaping:** All template output passes through `View::e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
- **Source isolation:** `src/`, `templates/`, and `legacy/` sit outside Nginx's document root (`/var/www/html/public`). Direct requests to any `.php` path other than `/index.php` return `404`.
- **No-JS baseline:** All navigation, search/status filtering, pagination (`←`/`→`), mobile master/detail switching, and status updates use standard links and HTML forms. `public/assets/app.js` only adds optional keyboard shortcuts and filter auto-submit.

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

Open `http://127.0.0.1:8081/login`. Keep `APP_SECURE_COOKIES=true` (the default) behind HTTPS in production.

## 5. Evidence and consent

AppKit's CV Builder syncs the student's projects. The application confirmation
offers an unchecked attachment option when a saved CV exists. Publication is
independent of submission. The workspace uses only the submitted snapshot.
An application without an attachment stays that way on a retry.

The vacancy form defines bare GPA thresholds on a four-point scale. Other scales,
ambiguous text and compound language requirements are shown for human review.
Only single, comparable IELTS or TOEIC scores receive an automatic comparison.
Missing evidence remains unknown. No assessment changes the application status.
