# Vor Web — Recruiter & Candidate Marketplace Portal

Server-rendered PHP 8.3 recruiter portal behind Nginx. PHP calls FastAPI over the shared Docker network and keeps tokens in server-side sessions. Nginx also proxies `/api/`, `/health` and `/ws` for desktop clients.

## Running with Docker

Start the [development backend and migrations](docs/FP2-BFF-ARCHITECTURE.md#4-isolated-local-development) first. For plain HTTP on this machine:

```bash
APP_SECURE_COOKIES=false docker compose up --build -d
```

Open [Đăng ký](http://127.0.0.1:8081/register) to create a recruiter account or
[Đăng nhập](http://127.0.0.1:8081/login) to sign in. In **Hồ sơ công ty** (`/company`),
edit your name, title and optional company details. New vacancy forms use the saved
company name and location. Existing vacancies keep their own values.

Behind HTTPS keep secure cookies enabled. Set `FP2_NETWORK` to the same external network as the production backend and use a separate network from development.

## Verify the workflow

With Docker Compose 2.24.4+ and `uv`, run from this checkout:

```bash
uv run tests/verify_e2e.py ../vor-backend-main
```

This builds the two Compose projects with unique test names, temporary volumes and
a random loopback port. It checks template rendering and escaping, registers two
recruiters, tests duplicate emails and verifies company defaults after sign-in,
changes from another session and clearing saved values. It then exercises all
four recruiter workspace tabs (**Đơn ứng tuyển**, **Tìm ứng viên**, **Lời mời**,
**Đã lưu**) plus **Thông báo**, filtered CSV export and applicant email drafts
without JavaScript. The workflow publishes student profiles, sends and withdraws
invitations, accepts an invitation as the student, schedules an interview, compares
both timelines, tests private notes and confirmed deletion after unpublishing, and
verifies CSRF, recruiter isolation, formula-safe CSV quoting, email draft injection
guards and notification deep links.
The script removes its own test resources on exit.
No running dev stack is needed.
