# Vor Web — Recruiter & Candidate Marketplace Portal

Server-rendered PHP 8.3 recruiter portal behind Nginx. PHP calls FastAPI over the shared Docker network and keeps tokens in server-side sessions. Nginx also proxies `/api/`, `/health` and `/ws` for desktop clients.

## Running with Docker

Start the [development backend and migrations](docs/FP2-BFF-ARCHITECTURE.md#4-isolated-local-development) first. For plain HTTP on this machine:

```bash
APP_SECURE_COOKIES=false docker compose up --build -d
```

Open `http://127.0.0.1:8081/login`. Behind HTTPS keep secure cookies enabled. Set `FP2_NETWORK` to the same external network as the production backend and use a separate network from development.

## Verify the workflow

With Docker Compose 2.24.4+ and `uv`, run from this checkout:

```bash
uv run tests/verify_e2e.py ../vor-backend-main
```

This builds the two Compose projects with unique test names, temporary volumes and
a random loopback port. It checks template rendering and escaping, then exercises
all three recruiter tabs without JavaScript. The workflow publishes a profile,
sends an invitation, accepts it as the student, schedules an interview and
compares both timelines. It also checks CSRF, recruiter isolation, private draft
edits, invitation withdrawal and applications with and without a CV.
The script removes its own test resources on exit.
No running dev stack is needed.
