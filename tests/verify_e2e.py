"""Build both Compose projects with disposable storage and exercise the no-JS workflow."""
# /// script
# requires-python = ">=3.11"
# dependencies = ["httpx==0.27.0"]
# ///
from contextlib import ExitStack
from datetime import datetime, timezone
from html import unescape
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


def input_value(page, field):
    tag = re.search(rf'<input\b[^>]*\bid="{field}"[^>]*>', page.text)[0]
    return unescape(re.search(r'\bvalue="([^"]*)"', tag)[1])


def login(client, credentials):
    page = client.get("/login")
    assert 'href="/register"' in page.text
    old_id = client.cookies["vor_recruiter_session"]
    assert client.post("/login", data=credentials).status_code == 403
    wrong = client.post("/login", data={**credentials, "_csrf": csrf(page), "password": "wrong-password"})
    assert wrong.status_code == 401 and "Email hoặc mật khẩu không đúng." in wrong.text
    response = client.post("/login", data={**credentials, "_csrf": csrf(page)})
    assert response.status_code == 303 and response.headers["location"] == "/jobs"
    assert client.cookies["vor_recruiter_session"] != old_id
    return csrf(client.get("/jobs"))


def register(client, account, company=None):
    guest = client.get("/company")
    assert guest.headers["location"] == "/login"
    cookie = guest.headers["set-cookie"].lower()
    assert "httponly" in cookie and "samesite=lax" in cookie
    page = client.get("/register")
    assert 'href="/login"' in page.text and 'autocomplete="new-password"' in page.text
    token = csrf(page)
    credentials = {"email": f"{account}@example.com", "password": secrets.token_hex(16)}
    company = company or {}
    fields = {**credentials, **company, "name": "Nguyễn Minh", "title": "HR"}
    assert client.post("/register", data=fields).status_code == 403
    fields["_csrf"] = token
    invalid = client.post("/register", data={**fields, "title": " ", "company_website": "javascript:alert(1)"})
    assert invalid.status_code == 422 and input_value(invalid, "name") == fields["name"]
    assert 'id="title-error"' in invalid.text and 'id="company_website-error"' in invalid.text
    assert credentials["password"] not in invalid.text
    for email in ("invalid", "user@example.invalid"):
        result = client.post("/register", data={**fields, "email": email})
        assert result.status_code == 422 and 'id="email-error"' in result.text
        assert credentials["password"] not in result.text
    for password in ("short", "ế" * 25):
        result = client.post("/register", data={**fields, "password": password})
        assert result.status_code == 422 and 'id="password-help"' in result.text
        assert password not in result.text
    old_id = client.cookies["vor_recruiter_session"]
    created = client.post("/register", data=fields)
    assert created.status_code == 303 and created.headers["location"] == "/jobs"
    assert client.cookies["vor_recruiter_session"] != old_id
    jobs = client.get("/jobs")
    assert csrf(jobs) != token and 'href="/company"' in jobs.text
    assert company.get("company_name", fields["name"]) in jobs.text and "Đăng tin đầu tiên" in jobs.text
    assert client.get("/register").headers["location"] == "/jobs"
    assert client.post("/company", data=fields).status_code == 403
    assert client.post("/logout", data={"_csrf": csrf(jobs)}).status_code == 303
    duplicate = client.post("/register", data={
        **fields, "email": fields["email"].upper(), "_csrf": csrf(client.get("/register")),
    })
    assert duplicate.status_code == 409 and 'id="email-error"' in duplicate.text
    assert credentials["password"] not in duplicate.text and client.get("/jobs").status_code == 303
    token = login(client, credentials)
    # Direct API access is only for independent assertions and the existing API workflow.
    result = client.post("/api/v1/recruiters/login", json=credentials).raise_for_status()
    headers = {"Authorization": "Bearer " + result.json()["access_token"]}
    return token, headers, credentials


def edit_company(a, b, token, recruiter, credentials):
    path = "/api/v1/recruiters/me"
    original = a.get(path, headers=recruiter).raise_for_status().json()
    preserved = {"bio": "Existing bio", "skills": "Recruitment"}
    assert input_value(a.get("/jobs/new"), "location") == "Đà Nẵng"
    a.put(path, headers=recruiter, json={**original, **preserved, "company_location": "Huế"}).raise_for_status()
    assert input_value(a.get("/jobs/new"), "location") == "Huế"
    page = a.get("/company").raise_for_status()
    assert credentials["email"] in page.text and "Existing bio" not in page.text
    assert 'name="email"' not in page.text and 'name="password"' not in page.text
    assert input_value(page, "company_name") == "Studio first"
    updated = {
        "name": "Trần Ngọc", "title": "Trưởng phòng nhân sự",
        "company_name": 'Công ty "A & B"', "company_location": "Hà Nội",
        "company_website": "https://example.com/careers",
    }
    assert a.post("/company", data=updated).status_code == 403
    assert b.post("/company", data={**updated, "_csrf": token}).status_code == 403
    form = {**updated, "_csrf": token}
    for invalid in ({"company_location": "X" * 256}, {"name": " "}, {"company_website": "ftp://example.com"}):
        error = a.post("/company", data={**form, **invalid})
        assert error.status_code == 422 and input_value(error, "company_name") == updated["company_name"]
    assert a.get(path, headers=recruiter).json()["company_name"] == "Studio first"
    saved = a.post("/company", data={**form, "email": "second@example.com", "skills": "forged", "bio": "forged"})
    assert saved.status_code == 303 and saved.headers["location"] == "/company"
    page = a.get("/company").raise_for_status()
    assert "Đã lưu hồ sơ công ty" in page.text and "&quot;A &amp; B&quot;" in page.text
    assert all(input_value(page, field) == value for field, value in updated.items())
    stored = a.get(path, headers=recruiter).json()
    assert all(stored[key] == val for key, val in {**updated, **preserved, "email": credentials["email"]}.items())
    assert input_value(b.get("/company"), "company_name") == ""
    assert a.post("/logout", data={"_csrf": token}).status_code == 303
    token = login(a, credentials)
    assert "Trần Ngọc" in a.get("/company").text
    job = a.get("/jobs/new").raise_for_status()
    assert input_value(job, "company") == updated["company_name"]
    assert input_value(job, "location") == updated["company_location"]
    return token


def student(client, name):
    response = client.post("/api/v1/auth/register", json={
        "email": f"{name}@example.com", "username": name, "password": secrets.token_hex(16),
    })
    response.raise_for_status()
    return {"Authorization": "Bearer " + response.json()["access_token"]}


def publish(client, headers, draft):
    preview = client.post("/api/v1/cvs/preview", headers=headers, json=draft).raise_for_status().json()
    published = client.post("/api/v1/cvs/publish", headers=headers, json={"draft": draft, "profile": preview})
    assert published.raise_for_status().json()["is_published"] is True
    return preview


def discovery(a, b, job, recruiter, second_recruiter):
    tab = job + "/matches"
    api = "/api/v1/recruiter" + tab
    assert f'href="{tab}"' in a.get(job).raise_for_status().text
    assert b.get(tab).status_code == 403
    assert b.get(api, headers=second_recruiter).status_code == 403
    assert "Chưa có hồ sơ" in a.get(tab).raise_for_status().text

    # Neither an old client's save nor a preview grants discovery consent.
    candidate = student(a, "candidate")
    draft = dict(
        name="Đào Minh", major="Dữ liệu", university="Đại học A", skills="SQL, C#",
        projects="SQL <Pipeline> candidate@example.com", bio="0901234567 https://private.example.com",
        avatar="private-image", certificates='["private-certificate"]', gpa=8.5, gpa_scale=10,
        languages="IELTS 6.5",
    )
    a.post("/api/v1/cvs", headers=candidate, json={**draft, "is_published": True}).raise_for_status()
    preview = a.post("/api/v1/cvs/preview", headers=candidate, json=draft).raise_for_status().json()
    assert a.get(api, headers=recruiter).raise_for_status().json() == []
    assert a.post("/api/v1/cvs/publish", headers=candidate, json={
        "draft": {**draft, "name": "Changed"}, "profile": preview,
    }).status_code == 409

    # Publish the less relevant CV first to check that both API and HTML use evidence order.
    publish(a, student(a, "other"), {"name": "Ngọc Lan", "skills": "SQL", "gpa": 3.5, "gpa_scale": 4})
    assert publish(a, candidate, draft) == preview
    a.post("/api/v1/cvs", headers=candidate, json={**draft, "projects": "Unpublished changes"}).raise_for_status()
    assert a.get("/api/v1/cvs", headers=recruiter).json() == []
    result = a.get(api, headers=recruiter).raise_for_status()
    first, second = result.json()
    assert first["profile"] == preview
    assert first["profile"]["name"] == "Đào Minh" and second["profile"]["name"] == "Ngọc Lan"
    assert set(first) == {"cv_id", "profile", "requirements", "semantic_similarity"}
    assert first["semantic_similarity"] is None
    assert {"email", "student_id", "avatar", "certificates"}.isdisjoint(preview)
    assert [r["status"] for r in first["requirements"]] == ["project_evidence", "self_reported", "meets", "review"]
    assert second["requirements"][2]["status"] == "review"
    assert second["requirements"][3]["status"] == "unknown"

    first_path, second_path = (tab + "/" + str(row["cv_id"]) for row in (first, second))
    page = a.get(tab).raise_for_status()
    assert "no-store" in page.headers["cache-control"]
    assert page.text.index("Đào Minh") < page.text.index("Ngọc Lan")
    assert "Thông tin liên hệ được ẩn" in page.text and "application-status" not in page.text
    assert "SQL &lt;Pipeline&gt;" in page.text and "SQL <Pipeline>" not in page.text
    assert "Nêu trong dự án" in page.text and "Tự khai" in page.text
    assert "GPA ≥ 7,5 / 10" in page.text and "GPA GPA" not in page.text
    for value in ["candidate@example.com", "0901234567", "private.example.com", "private-image",
                  "private-certificate", "Unpublished changes"]:
        assert value not in result.text and value not in page.text
    assert f'href="{first_path}"' in page.text and 'data-nav="next"' in page.text
    assert 'data-nav="prev"' in a.get(second_path).raise_for_status().text
    assert b.get(first_path).status_code == 403
    filtered = a.get(tab, params={"q": "dao"}).raise_for_status().text
    assert f'href="{first_path}?q=dao"' in filtered and "Ngọc Lan" not in filtered
    assert f'href="{tab}?q=dao"' in a.get(first_path + "?q=dao").raise_for_status().text
    assert "Xóa bộ lọc" in a.get(tab + "?q=nomatch").raise_for_status().text

    a.post("/api/v1/cvs/unpublish", headers=candidate).raise_for_status()
    assert "Đào Minh" not in a.get(tab).raise_for_status().text
    assert a.get(first_path).status_code == 404
    assert a.get(second_path).status_code == 200


def invitations(a, b, job, recruiter):
    tab = job + "/invitations"
    assert b.get(tab).status_code == 403
    assert "Chưa có lời mời" in a.get(tab).raise_for_status().text
    token, other = csrf(a.get(tab)), csrf(b.get("/jobs"))
    candidate = student(a, "invited")
    draft = {"name": "Nguyễn Linh", "skills": "SQL", "projects": "Approved SQL pipeline"}
    publish(a, candidate, draft)
    a.post("/api/v1/cvs", headers=candidate, json={**draft, "projects": "Private project"}).raise_for_status()
    matches = a.get("/api/v1/recruiter" + job + "/matches", headers=recruiter).raise_for_status().json()
    ids = {m["profile"]["name"]: m["cv_id"] for m in matches}
    cv_id = ids["Nguyễn Linh"]
    form = a.get(f"{job}/matches/{cv_id}").raise_for_status().text
    assert f'action="{tab}"' in form and f'name="cv_id" value="{cv_id}"' in form
    assert 'name="message"' in form and "Gửi lời mời ứng tuyển" in form
    invite = dict(cv_id=cv_id, message="Mời bạn <ứng tuyển>!")
    assert a.post(tab, data=invite).status_code == 403
    assert b.post(tab, data={**invite, "_csrf": other}).status_code == 403
    sent = a.post(tab, data={**invite, "_csrf": token})
    assert sent.status_code == 303 and sent.headers["location"] == tab
    page = a.get(tab).raise_for_status()
    assert "no-store" in page.headers["cache-control"]
    assert "Nguyễn Linh" in page.text and "Chờ phản hồi" in page.text
    assert "Mời bạn &lt;ứng tuyển&gt;!" in page.text and "invited@example.com" not in page.text
    assert "Private project" not in page.text and "/applications/" not in page.text
    assert "Nguyễn Linh" not in a.get(job + "/matches").raise_for_status().text
    assert a.get(f"{job}/matches/{cv_id}").status_code == 404
    inbox = "/api/v1/student/invitations"
    invitation, = a.get(inbox, headers=candidate).raise_for_status().json()
    assert invitation["status"] == "pending" and invitation["message"] == invite["message"]
    withdraw = f"{tab}/{invitation['id']}/withdraw"
    assert f'action="{withdraw}"' in page.text
    assert a.post(withdraw).status_code == 403
    assert b.post(withdraw, data={"_csrf": other}).status_code == 403

    response = f"{inbox}/{invitation['id']}/respond"
    accepted = a.post(response, headers=candidate, json={"action": "accept"}).raise_for_status().json()
    app_id = accepted["application_id"]
    assert accepted["status"] == "accepted" and app_id
    app = f"{job}/applications/{app_id}"
    page = a.get(tab).raise_for_status().text
    assert "Đã chấp nhận" in page and f'href="{app}"' in page and "Thu hồi lời mời" not in page
    dossier = a.get(app).raise_for_status().text
    assert "invited@example.com" in dossier and "Approved SQL pipeline" in dossier
    assert "Private project" not in dossier and "Đã ứng tuyển" in dossier
    schedule = dict(
        _csrf=token, status="interview", interview_time="2030-08-09T14:30",
        interview_location="Phòng A & B", note="Mang theo <CV>",
    )
    for field in ("interview_time", "interview_location", "note"):
        assert f'name="{field}"' in dossier
    assert a.post(app + "/status", data={**schedule, "interview_time": "2030-02-30T14:30"}).status_code == 303
    assert "Ngày giờ phỏng vấn không hợp lệ" in a.get(app).text
    assert a.post(app + "/status", data=schedule).status_code == 303
    timeline = a.get(app).raise_for_status().text
    assert 'value="2030-08-09T14:30"' in timeline and 'value="Phòng A &amp; B"' in timeline
    assert timeline.index("Đã ứng tuyển") < timeline.index("Lịch phỏng vấn · 09/08/2030 14:30")
    assert "Mang theo &lt;CV&gt;" in timeline and "Phòng A &amp; B" in timeline
    history, = a.get("/api/v1/applications/me/details", headers=candidate).raise_for_status().json()
    assert history["application_id"] == app_id and history["status"] == "interview"
    assert [event["status"] for event in history["events"]] == ["applied", "interview"]
    assert history["events"][1]["note"] == schedule["note"]
    assert history["interview_location"] == schedule["interview_location"]
    assert datetime.fromisoformat(history["interview_time"]) == datetime(2030, 8, 9, 7, 30, tzinfo=timezone.utc)

    # A separate invitation with no message can be withdrawn from the list.
    assert a.post(tab, data={"_csrf": token, "cv_id": ids["Ngọc Lan"]}).status_code == 303
    page = a.get(tab).raise_for_status().text
    pending = re.search(r'action="(/jobs/\d+/invitations/\d+/withdraw)"', page)[1]
    assert a.post(pending, data={"_csrf": token}).status_code == 303
    page = a.get(tab).raise_for_status().text
    assert "Đã thu hồi" in page and "Thu hồi lời mời" not in page


def shortlists(a, b, job, app, applicant, recruiter, credentials, token, other):
    tab = job + "/shortlist"
    assert f'href="{tab}"' in a.get(job).raise_for_status().text
    assert b.get(tab).status_code == 403
    assert "Chưa có hồ sơ đã lưu" in a.get(tab).raise_for_status().text

    # Publish a fresh prospect for shortlist + private note + unpublish verification.
    prospect = student(a, "shortlisted")
    draft = {
        "name": "Phạm Quân", "major": "Khoa học máy tính", "university": "ĐH Bách Khoa",
        "skills": "SQL, C#", "projects": "Distributed SQL engine",
        "bio": "shortlisted@example.com 0912345678",
    }
    publish(a, prospect, draft)
    a.post("/api/v1/cvs", headers=prospect, json={**draft, "projects": "Unpublished private draft"}).raise_for_status()
    matches = a.get("/api/v1/recruiter" + job + "/matches", headers=recruiter).raise_for_status().json()
    prospect_cv_id = next(m["cv_id"] for m in matches if m["profile"]["name"] == "Phạm Quân")
    app_id = int(app.rsplit("/", 1)[1])

    # Save & note the applicant and the prospect with CSRF enforcement and two-recruiter isolation.
    secret_app_note = "Nội bộ <app> & vòng kỹ thuật"
    secret_prospect_note = "Ưu tiên <prospect> & hỏi thêm SQL"
    assert a.post(tab, data={"application_id": app_id, "action": "save"}).status_code == 403
    assert b.post(tab, data={"_csrf": other, "application_id": app_id, "action": "save"}).status_code == 403
    assert b.post(job + "/notes", data={"_csrf": other, "application_id": app_id, "private_note": "x"}).status_code == 403

    save_app = a.post(tab, data={
        "_csrf": token, "application_id": app_id, "action": "save", "return_to": app,
    })
    assert save_app.status_code == 303 and save_app.headers["location"] == app
    note_app = a.post(job + "/notes", data={
        "_csrf": token, "application_id": app_id, "private_note": secret_app_note, "return_to": app,
    })
    assert note_app.status_code == 303 and note_app.headers["location"] == app

    match_url = f"{job}/matches/{prospect_cv_id}"
    save_prospect = a.post(tab, data={
        "_csrf": token, "cv_id": prospect_cv_id, "action": "save", "return_to": match_url,
    })
    assert save_prospect.status_code == 303 and save_prospect.headers["location"] == match_url
    note_prospect = a.post(job + "/notes", data={
        "_csrf": token, "cv_id": prospect_cv_id, "private_note": secret_prospect_note, "return_to": match_url,
    })
    assert note_prospect.status_code == 303 and note_prospect.headers["location"] == match_url

    # Saving a prospect must not create an application or expose private notes in matching or student APIs.
    matches_resp = a.get("/api/v1/recruiter" + job + "/matches", headers=recruiter).raise_for_status()
    assert secret_prospect_note not in matches_resp.text
    assert set(matches_resp.json()[0]) == {"cv_id", "profile", "requirements", "semantic_similarity"}
    for path, headers in [
        ("/api/v1/applications/me/details", applicant),
        ("/api/v1/student/invitations", prospect),
        ("/api/v1/cvs/me", prospect),
    ]:
        student_resp = a.get(path, headers=headers).raise_for_status()
        assert secret_app_note not in student_resp.text and secret_prospect_note not in student_resp.text

    # Reload in a brand-new browser session to prove server-side persistence.
    assert a.post("/logout", data={"_csrf": token}).status_code == 303
    token = login(a, credentials)
    shortlist_page = a.get(tab).raise_for_status()
    assert "no-store" in shortlist_page.headers["cache-control"]
    assert "Phạm Quân" in shortlist_page.text and "applicant" in shortlist_page.text
    assert "shortlisted@example.com" not in shortlist_page.text and "Unpublished private draft" not in shortlist_page.text

    # Verify prospect state_id, then unsave prospect while keeping its private note.
    states = a.get("/api/v1/recruiter" + tab, headers=recruiter).raise_for_status().json()
    prospect_state = next(item for item in states if item["cv_id"] == prospect_cv_id)
    state_url = f"{tab}/{prospect_state['id']}"
    dossier = a.get(state_url).raise_for_status().text
    assert "Ưu tiên &lt;prospect&gt; &amp; hỏi thêm SQL" in dossier
    assert b.get(state_url).status_code == 403

    unsave = a.post(tab, data={
        "_csrf": token, "state_id": prospect_state["id"], "action": "unsave", "return_to": state_url,
    })
    assert unsave.status_code == 303 and unsave.headers["location"] == state_url

    # Student now unpublishes -> profile vanishes immediately, but unsaved note stays retrievable and deletable.
    a.post("/api/v1/cvs/unpublish", headers=prospect).raise_for_status()
    after_unpublish = a.get(state_url).raise_for_status().text
    assert "Sinh viên đã thu hồi hồ sơ công bố" in after_unpublish
    assert "Phạm Quân" not in after_unpublish and "Distributed SQL engine" not in after_unpublish
    assert "Ưu tiên &lt;prospect&gt; &amp; hỏi thêm SQL" in after_unpublish
    assert "Chỉ có ghi chú" in after_unpublish
    assert f'href="{state_url}?confirm_delete=1"' in after_unpublish
    assert "Xóa mục và ghi chú" in after_unpublish

    # Unconfirmed POST to delete must NOT delete an entry containing a private note.
    unconfirmed = a.post(state_url + "/delete", data={"_csrf": token})
    assert unconfirmed.status_code == 303 and unconfirmed.headers["location"] == state_url + "?confirm_delete=1"
    confirm_page = a.get(state_url + "?confirm_delete=1").raise_for_status().text
    assert "Xóa vĩnh viễn mục này và ghi chú nội bộ?" in confirm_page
    assert 'id="confirm-delete-title" tabindex="-1" autofocus' in confirm_page
    assert f'href="{state_url}"' in confirm_page  # Cancel path
    assert "Ưu tiên &lt;prospect&gt; &amp; hỏi thêm SQL" in confirm_page

    # Another recruiter cannot confirm-delete either.
    assert b.post(state_url + "/delete", data={"_csrf": other, "confirm_delete": "1"}).status_code == 403

    # Confirmed permanent deletion removes both entry and note cleanly (no orphan).
    confirmed = a.post(state_url + "/delete", data={"_csrf": token, "confirm_delete": "1"})
    assert confirmed.status_code == 303 and confirmed.headers["location"] == tab
    assert a.get(state_url).status_code == 404
    remaining = a.get("/api/v1/recruiter" + tab, headers=recruiter).raise_for_status().json()
    assert len(remaining) == 1 and remaining[0]["application_id"] == app_id
    return token


def export_csv_check(a, b, job, applicant_note):
    export_base = job + "/applications/export.csv"
    assert b.get(export_base).status_code == 403

    # Add a formula-injection & multiline applicant to verify server-side sanitization end-to-end.
    tricky = student(a, "tricky")
    tricky_apply = a.post("/api/v1" + job + "/apply", headers=tricky, json={
        "display_name": '   =SUM(1,1), "Trần"',
        "major": "Kỹ thuật\nphần mềm",
        "student_year": 4,
    })
    assert tricky_apply.status_code == 201

    # Filtered workspace page exposes the matching CSV export link.
    filtered_page = a.get(job, params={"q": "tricky", "status": "applied"}).raise_for_status().text
    assert f'href="{export_base}?q=tricky&amp;status=applied"' in filtered_page

    # Export with combined search + status filter returns only the matching row, sanitized.
    res = a.get(export_base, params={"q": "tricky", "status": "applied"}).raise_for_status()
    assert "text/csv" in res.headers["content-type"].lower()
    assert "utf-8" in res.headers["content-type"].lower()
    assert "no-store" in res.headers["cache-control"]
    assert "attachment; filename=\"ung-vien-tin-" in res.headers["content-disposition"]
    assert res.content.startswith(b"\xef\xbb\xbf")

    import csv as csv_mod, io
    rows = list(csv_mod.reader(io.StringIO(res.content.decode("utf-8-sig"))))
    assert rows[0] == [
        "Mã đơn", "Họ và tên", "Email", "Chuyên ngành", "Năm học",
        "Vị trí ứng tuyển", "Công ty", "Trạng thái", "Ngày ứng tuyển", "Có CV đính kèm",
    ]
    assert len(rows) == 2
    assert rows[1][1] == '\'   =SUM(1,1), "Trần"'
    assert rows[1][2] == "tricky@example.com"
    assert rows[1][3] == "Kỹ thuật\nphần mềm"
    assert rows[1][7] == "Mới"
    assert rows[1][9] == "Chưa có"

    # Unfiltered export excludes private notes, raw CV snapshots and discovery-only prospects.
    full = a.get(export_base).raise_for_status().content.decode("utf-8-sig")
    assert applicant_note not in full
    assert "Project Test A" not in full
    assert "Ngọc Lan" not in full
    assert "Phỏng vấn" in full

    # Empty filtered export returns header-only CSV cleanly.
    empty = a.get(export_base, params={"q": "khongtontai"}).raise_for_status()
    empty_rows = list(csv_mod.reader(io.StringIO(empty.content.decode("utf-8-sig"))))
    assert len(empty_rows) == 1 and empty_rows[0][0] == "Mã đơn"


def email_drafts_check(a, b, job, app, recruiter, applicant_note):
    email_url = app + "/email"
    # Applicant dossier and shortlist applicant dossier expose Soạn thư.
    assert f'href="{email_url}"' in a.get(app).raise_for_status().text
    shortlist_html = a.get(job + "/shortlist").raise_for_status().text
    assert f'href="{email_url}?back=' in shortlist_html
    # Discovery prospect dossiers never expose Soạn thư.
    matches_html = a.get(job + "/matches").raise_for_status().text
    assert "/email" not in matches_html and "Soạn thư" not in matches_html
    # Recruiter isolation on email draft route.
    assert b.get(email_url).status_code == 403

    # Applicant currently has status="interview" with no scheduled time/location -> must not invent fake schedule.
    draft_page = a.get(email_url).raise_for_status()
    assert "no-store" in draft_page.headers["cache-control"]
    assert "applicant@example.com" in draft_page.text
    assert "Thư nháp chưa được gửi" in draft_page.text
    assert "mailto:applicant%40example.com?subject=" in draft_page.text
    assert "Mời phỏng vấn" in draft_page.text
    assert "thống nhất thời gian và địa điểm" in draft_page.text
    assert applicant_note not in draft_page.text

    # Switching to acknowledgement template works without JS.
    ack_page = a.get(email_url, params={"template": "acknowledgement"}).raise_for_status().text
    assert "Xác nhận đã tiếp nhận hồ sơ" in ack_page

    # Invited applicant who has confirmed interview time + location includes them verbatim in draft & mailto.
    job_id = int(job.rsplit("/", 1)[1])
    all_apps = a.get(f"/api/v1/recruiter/applications?job_id={job_id}", headers=recruiter).raise_for_status().json()
    scheduled_app = next(item for item in all_apps if item["student_email"] == "invited@example.com")
    sched_page = a.get(f"{job}/applications/{scheduled_app['application_id']}/email").raise_for_status().text
    assert "mailto:invited%40example.com?subject=" in sched_page
    assert "09/08/2030 14:30" in sched_page and "Phòng A &amp; B" in sched_page
    assert "Mang theo" not in sched_page  # Interview event note is separate; draft stays clean & factual.


def notifications_check(a, b, job, app, applicant_note):
    # Guests are redirected to /login and never see Thông báo navigation.
    login_page = httpx.Client(base_url=a.base_url, trust_env=False)
    try:
        guest_redir = login_page.get("/notifications")
        assert guest_redir.status_code == 303 and guest_redir.headers["location"] == "/login"
        assert 'href="/notifications"' not in login_page.get("/login").raise_for_status().text
    finally:
        login_page.close()

    # Second recruiter has no applicants -> sees empty state and none of first recruiter's notifications.
    empty_page = b.get("/notifications").raise_for_status()
    assert "no-store" in empty_page.headers["cache-control"]
    assert "Chưa có thông báo mới" in empty_page.text
    assert app not in empty_page.text and "Database Engineer" not in empty_page.text

    # First recruiter sees recent applications with exact deep links and no private notes.
    page = a.get("/notifications").raise_for_status()
    assert "no-store" in page.headers["cache-control"]
    assert 'href="/notifications"' in page.text and "Làm mới" in page.text
    assert f'href="{app}"' in page.text
    assert "Database Engineer" in page.text
    assert applicant_note not in page.text

    # Following the exact notification deep link opens the dossier for owner, 403 for other, 404 for missing app.
    assert a.get(app).status_code == 200
    assert b.get(app).status_code == 403
    missing = a.get(job + "/applications/999999")
    assert missing.status_code == 404 and "Quay lại danh sách" in missing.text


def workflow(a, b):
    company = {"company_name": "Studio first", "company_location": "Đà Nẵng"}
    token, recruiter, credentials = register(a, "first", company)
    other, second_recruiter, _ = register(b, "second")
    token = edit_company(a, b, token, recruiter, credentials)
    fields = dict(
        _csrf=token, title="Data Engineer", company="Test Company", location="Ha Noi",
        description="Build and test databases.", skills="SQL, C#", salary="5M",
        gpa="GPA ≥ 7,5 / 10", languages="IELTS 6.0 + TOEIC 800",
    )
    invalid = a.post("/jobs/new", data={"_csrf": token})
    assert invalid.status_code == 422
    for field in ("title", "company", "location", "salary", "description"):
        assert f'aria-invalid="true" aria-describedby="{field}-error"' in invalid.text
        assert f'id="{field}-error"' in invalid.text
    create = a.post("/jobs/new", data=fields)
    assert create.status_code == 303
    job = create.headers["location"]
    assert re.fullmatch(r"/jobs/\d+", job)
    forbidden = b.get(job)
    assert forbidden.status_code == 403 and "Bạn không có quyền truy cập mục này." in forbidden.text
    missing = a.get("/jobs/999999")
    assert missing.status_code == 404 and "Không tìm thấy dữ liệu yêu cầu." in missing.text
    api = "/api/v1" + job
    original = a.get(api).raise_for_status().json()
    # Clearing account defaults must not pull in a previous vacancy or change existing jobs.
    clear = dict(_csrf=token, name="Trần Ngọc", title="HR", company_name="", company_location="", company_website="")
    assert a.post("/company", data=clear).status_code == 303
    new_job = a.get("/jobs/new")
    assert input_value(new_job, "company") == input_value(new_job, "location") == ""
    assert input_value(a.get(job + "/edit"), "company") == fields["company"]
    assert a.get("/api/v1/recruiters/me", headers=recruiter).json()["company_website"] is None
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
    publish(a, applicant, {**cv, "projects": "Public version"})
    discovery(a, b, job, recruiter, second_recruiter)
    invitations(a, b, job, recruiter)
    token = shortlists(a, b, job, app, applicant, recruiter, credentials, token, other)
    export_csv_check(a, b, job, "Nội bộ <app> & vòng kỹ thuật")
    email_drafts_check(a, b, job, app, recruiter, "Nội bộ <app> & vòng kỹ thuật")
    notifications_check(a, b, job, app, "Nội bộ <app> & vòng kỹ thuật")
    assert a.post(job + "/status", data={"_csrf": token, "status": "closed"}).status_code == 303
    assert a.get(api).json()["status"] == "closed"
    assert a.get("/api/v1/recruiter" + job + "/matches", headers=recruiter).json() == []
    assert "Tin đã đóng" in a.get(job + "/matches").raise_for_status().text
    final = a.get(app).raise_for_status().text
    assert "Project Test A" in final and "Public version" not in final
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
        compose(*backend, "stop", "backend")
        offline = b.get("/jobs")
        assert offline.status_code == 503 and "Vui lòng thử lại sau." in offline.text
        print("PASS: no-JS registration, company profiles, recruitment, discovery, invitations, shortlists, private notes, interviews, history and isolation")


if __name__ == "__main__":
    main()
