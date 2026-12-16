"""Build both Compose projects with disposable storage and exercise the no-JS workflow."""
# /// script
# requires-python = ">=3.11"
# dependencies = ["httpx==0.27.0"]
# ///
from contextlib import ExitStack
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import time

import httpx


WEB = Path(__file__).resolve().parents[1]
BACKEND = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else WEB.parent / "vor-backend-main"


def compose(project, directory, override, env, *args):
    command = [
        "docker", "compose", "--env-file", os.devnull, "-p", project,
        "-f", directory / "docker-compose.yaml", "-f", WEB / "tests" / override, *args,
    ]
    return subprocess.check_output(command, env=env, text=True).strip()


def csrf(page):
    page.raise_for_status()
    return re.search(r'name="_csrf" value="([^"]+)"', page.text)[1]


def login(client, account):
    credentials = {"email": f"{account}@example.com", "password": secrets.token_hex(16)}
    registration = client.post("/api/v1/recruiters/register", json={
        **credentials, "name": "Test Recruiter", "title": "HR",
    })
    registration.raise_for_status()
    page = client.get("/login")
    cookie = page.headers["set-cookie"].lower()
    assert "httponly" in cookie and "samesite=lax" in cookie
    old_id = client.cookies["vor_recruiter_session"]
    assert client.post("/login", data=credentials).status_code == 403
    response = client.post("/login", data={**credentials, "_csrf": csrf(page)})
    assert response.status_code == 303 and response.headers["location"] == "/jobs"
    assert client.cookies["vor_recruiter_session"] != old_id
    return csrf(client.get("/jobs")), {"Authorization": "Bearer " + registration.json()["access_token"]}


def student(client, name):
    response = client.post("/api/v1/auth/register", json={
        "email": f"{name}@example.com", "username": name, "password": secrets.token_hex(16),
    })
    response.raise_for_status()
    return {"Authorization": "Bearer " + response.json()["access_token"]}


def workflow(a, b):
    token, recruiter = login(a, "first")
    other, _ = login(b, "second")
    fields = dict(
        _csrf=token, title="Data Engineer", company="Test Company", location="Ha Noi",
        description="Build and test databases.", skills="SQL, C#", salary="5M",
        gpa="3.5/10", languages="IELTS 6.0 + TOEIC 800",
    )
    create = a.post("/jobs/new", data=fields)
    assert create.status_code == 303
    job = create.headers["location"]
    assert re.fullmatch(r"/jobs/\d+", job)
    api = "/api/v1" + job
    original = a.get(api).raise_for_status().json()
    a.put(api, headers=recruiter, json={**original, "logo": "legacy-logo"}).raise_for_status()
    assert a.post(job + "/edit", data={**fields, "title": "Database Engineer"}).status_code == 303
    assert "Database Engineer" in a.get(job).text
    assert a.get(api).json()["logo"] == "legacy-logo"

    applicant = student(a, "applicant")
    cv = dict(name="Test Student", skills="SQL", projects="Project Test A", gpa=3.3, languages="IELTS 6.5")
    a.post("/api/v1/cvs", headers=applicant, json=cv).raise_for_status()
    assert a.get("/api/v1/cvs", headers=recruiter).json() == []
    first = a.post(api + "/apply", headers=applicant, json={"attach_cv": True})
    assert first.status_code == 201
    app = job + "/applications/" + str(first.json()["application_id"])
    a.post("/api/v1/cvs", headers=applicant, json={**cv, "projects": "Project Test B"}).raise_for_status()
    second = a.post(api + "/apply", headers=student(a, "plain"), json={})
    assert second.status_code == 201
    plain = job + "/applications/" + str(second.json()["application_id"])
    assert "Chưa có CV được đính kèm" in a.get(plain).text
    assert a.post(app + "/status", data={"_csrf": token, "status": "interview"}).status_code == 303
    again = a.post(api + "/apply", headers=applicant, json={})
    assert again.status_code == 200 and again.json()["already_applied"]
    page = a.get(app).raise_for_status().text
    assert "Phỏng vấn: 1" in page and "Project Test A" in page and "Project Test B" not in page
    assert page.count("Cần xem xét") >= 2
    assert b.get(app).status_code == 403
    assert b.post(app + "/status", data={"_csrf": other, "status": "rejected"}).status_code == 403
    assert a.post(job + "/status", data={"_csrf": token, "status": "closed"}).status_code == 303
    assert a.get(api).json()["status"] == "closed"
    assert "Project Test A" in a.get(app).text
    assert a.post("/logout", data={"_csrf": token}).status_code == 303
    assert a.get("/jobs").headers.get("location") == "/login"
    assert all(a.get(path).status_code == 404 for path in ["/legacy/", "/src/", "/templates/"])


def main():
    if not __debug__:
        raise RuntimeError("Python assertions must be enabled")
    name = "fp2test" + secrets.token_hex(6)
    password = secrets.token_hex(16)
    env = dict(
        os.environ, FP2_NETWORK=name, POSTGRES_USER="tester", POSTGRES_PASSWORD=password,
        POSTGRES_DB="test", DATABASE_URL=f"postgresql://tester:{password}@db:5432/test",
        JWT_SECRET_KEY=secrets.token_hex(32), APP_SECURE_COOKIES="false", SEED_DEMO_JOBS="false",
        BACKEND_UPSTREAM="http://backend:8000", API_BASE_URL="http://backend:8000",
    )
    backend = (name + "api", BACKEND, "backend.override.yaml", env)
    web = (name + "web", WEB, "web.override.yaml", env)
    with ExitStack() as stack:
        subprocess.run(["docker", "network", "create", name], check=True)
        stack.callback(subprocess.run, ["docker", "network", "rm", name], check=True)
        for project in (backend, web):
            compose(*project, "config", "--quiet")
            stack.callback(compose, *project, "down", "--volumes", "--rmi", "local")
            compose(*project, "up", "-d", "--build")
        compose(*backend, "run", "--rm", "--no-deps", "migrate", "alembic", "-c", "/app/alembic.ini", "check")
        print(compose(*web, "run", "--rm", "--no-deps", "-v", f"{WEB}/tests:/var/www/html/tests:ro",
                      "php", "php", "tests/requirements.php"))
        url = "http://" + compose(*web, "port", "web", "80")
        a = stack.enter_context(httpx.Client(base_url=url, trust_env=False))
        b = stack.enter_context(httpx.Client(base_url=url, trust_env=False))
        deadline = time.monotonic() + 30
        while time.monotonic() < deadline:
            try:
                if a.get("/health").status_code == 200:
                    break
            except httpx.TransportError:
                pass
            time.sleep(0.25)
        else:
            raise RuntimeError("Local stack did not become ready")
        workflow(a, b)
        print("PASS: no-JS recruitment, privacy, persistence, session and isolation checks")


if __name__ == "__main__":
    main()
