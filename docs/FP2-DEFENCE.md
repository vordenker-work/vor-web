# FP2 live defence · Career Bridge

**Five minutes. One vacancy, one student, one decision about sharing.** Spoken lines are in English. Bold text gives the action and the actual interface label.

## Before the clock

Use the isolated demo environment. Sign in as a recruiter in the browser and as a different, fictional student in AppKit. Confirm both point to the same API. Keep a second recruiter in a separate browser profile for the ownership question. Disable JavaScript in the recruiter window. Use a fresh vacancy each rehearsal because a student can only be invited once per job.

Prepare **Đăng tin** for *Thực tập sinh Frontend* in Đà Nẵng with React, TypeScript, Git, GPA 3,0/4 and IELTS 6.0. Prepare Linh's unpublished CV with React and TypeScript in skills, a timetable project mentioning only React, GPA 3.5/4 and IELTS 7.0. Keep the screenshots open offline. Avoid real contact data, mail sends and production traffic.

Keep a second active vacancy open on **Tìm ứng viên**, filtered to Linh. Never invite her to this one. Refresh it after publishing and again after unpublishing to demonstrate withdrawal independently of invitation history.

## Five-minute script

**0:00–0:30 · Show the filled vacancy and click Đăng tin.**

“Most recruiting demos start with a student sending an application. Here the employer can approach a student first. I’ll show you exactly when the recruiter can see Linh’s email, and what Linh can still change privately. We’re hiring a frontend intern. The vacancy is open and has zero applications.”

**0:30–1:10 · Search Tìm ứng viên for Linh. Switch to CV Builder → Preview recruiter profile → Publish. Refresh the search.**

“Linh has a CV, but saving it leaves it private. She could apply directly without appearing in this search. This preview is the version she agrees to share. She publishes it, and now the recruiter can find her. Her contact details are still hidden. She can keep editing her draft without changing this version.”

**1:10–1:55 · Open Linh and scroll to Đối chiếu yêu cầu.**

“React has a project excerpt. TypeScript appears only in the skills list. Git is unknown. A project mention gives me a question to ask in interview. It cannot prove proficiency. Both the GPA and IELTS requirements are met on comparable scales. We rank by skill coverage first, then project mentions, then other criteria met. Only a tie reaches semantic similarity. The recruiter decides whether to proceed.”

**1:55–2:40 · Send Gửi lời mời ứng tuyển. Show Lời mời and the zero application count. In AppKit open Invitations → Accept & Apply.**

“This is an invitation to apply. It’s pending and the recruiter still has no application. Linh can decline. If she accepts, the prompt explains that the employer gets her latest published profile, account email and year of study. The API accepts the invitation, creates the application and records the first history event in one transaction. Retrying returns the same application.”

**2:40–3:40 · Refresh Thông báo and follow the new application. Select Phỏng vấn. Add a future time, Phòng A and ‘Mang theo bản thiết kế.’ Click Cập nhật. Save a different Ghi chú nội bộ and click Lưu hồ sơ. Show Application History in AppKit.**

“Now I can see Linh’s email and the submitted copy. We use that copy throughout review. The interview time is shown in Vietnam time. This message goes to Linh. My internal note asks about her timetable project. Let’s switch accounts and check what she sees. Her history shows the application and the interview details. My private note stays with my recruiter account.”

**3:40–4:20 · Show Đã lưu. Filter Đơn ứng tuyển by Phỏng vấn with Lọc. Show Xuất CSV and Soạn thư.**

“The shortlist helps me return to this application. The export contains the filtered applicants for this vacancy. Prospects and internal notes are excluded. The email draft uses the recorded interview details. I can review or copy it. Opening the page sends nothing. All of these browser interactions work with JavaScript disabled.”

**4:20–5:00 · Show the second vacancy, unpublish in AppKit and refresh. Return to Linh's first application and point to the original project.**

“Unpublishing removes the profile and its vector from discovery. The application Linh already sent still contains her submitted CV. One detail matters here. This vacancy already excludes previous invitees, so its empty search alone cannot prove withdrawal. To verify that, we use a second open vacancy where she was never invited. The student controls future discovery. The employer can still explain a past decision using the submitted evidence.”

If time is short, skip the CSV and email clicks. Preserve the two consent moments and the interview history. If a service fails, acknowledge the failure and switch to the corresponding saved screen. Never present a screenshot as a live response.

## Offline backup checklist

Use one fictional identity throughout. Files 01–12 in the local evidence folder cover the recruiter walkthrough. The recorded student actions used the real FastAPI endpoints. Native Mac screens are separate rehearsal captures.

- [ ] **01–03** Filled vacancy, discovery with the three skill labels and hidden email, pending invitation with zero applications.
- [ ] **04–06** Accepted application, interview history beside the separate private note, shortlist after publication is withdrawn.
- [ ] **07–10** Unsent draft, notifications, 390px dossier and filtered CSV containing one interview row. Open the CSV as data only.
- [ ] **Student side** Capture the AppKit publication preview, acceptance disclosure and Application History showing the interview and no private note. Use a fictional account and crop unrelated desktop content.
- [ ] **11–12** Compare the same name search on another open vacancy before and after unpublishing. Keep job, owner and filter fixed. No prior invitation or application on this second vacancy.
- [ ] **If asked** Keep the 403 and 503 captures, synthetic adoption results and the bilingual evaluation table available. Avoid tokens, personal data, private logs and environment files.

## Questions to expect

| Question | Short answer |
|---|---|
| Why PHP and FastAPI? | PHP handles sessions, CSRF and HTML. FastAPI owns authorization and persistence for both clients. The browser holds a session cookie. PHP holds the API token. |
| Trace the vacancy write. | Nginx routes `POST /jobs/new` to PHP. PHP validates CSRF and fields, splits skills and posts to `/api/v1/jobs`. FastAPI authenticates the recruiter, writes the owner and vacancy, then returns 201. PHP redirects with 303 to the new workspace. |
| Can another recruiter change the URL? | FastAPI checks ownership on each job and related resource. A different recruiter gets 403 on this job. A missing dossier gets 404. An expired session returns to sign-in. A service outage gets 503. |
| What is actually private? | Draft edits, academic context and planning data stay outside discovery. Publication shares an approved profile. It is identifiable by name. Unpublishing clears the public snapshot, while prior applications and separately written recruiter notes can remain. |
| Why separate invitations and applications? | The recruiter originates a request. The student controls acceptance. One invitation per job and student, one linked application, transactional writes and retry handling prevent duplicates. A direct application supersedes a pending invitation. |
| Why pgvector? | PostgreSQL keeps vectors beside their source records. MiniLM embeds allowlisted text. Cosine similarity breaks structured ties. Missing vectors leave the structured order usable. A stable CV ID resolves remaining ties. |
| Does it work better? | On the recorded 20-profile, four-job bilingual benchmark, Recall@10 rose from 0.8786 to 0.9500. Precision@5 stayed 0.7500. The small curated set measures ranking, not hiring outcomes. A weighted blend could reorder stronger structured evidence. |
| What about different grading systems? | Compare GPA only on compatible scales and language scores within the same exam. Missing evidence stays unknown. Incompatible scales or ambiguous criteria need review. |
| What would you test next? | Discovery currently evaluates eligible profiles per request. Measure latency and response size on a larger cohort. Windows feature parity remains open. |
| Is production ready? | Local synthetic rehearsal passed through `0008_shortlists_notes`. The real backup rehearsal and approvals are outstanding. No production deployment is claimed. |

For implementation details see [the PHP request flow](FP2-BFF-ARCHITECTURE.md) and the backend checkout's `docs/FP2-P13-MATCHING-EVAL.md` and `docs/FP2-REHEARSAL.md`.
