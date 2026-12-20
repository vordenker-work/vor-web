<?php

declare(strict_types=1);

require __DIR__ . '/../src/View.php';
require __DIR__ . '/../src/Session.php';
require __DIR__ . '/../src/CsvExporter.php';
require __DIR__ . '/../src/EmailDraft.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function renderDossier(bool $discovery, array $requirements, ?float $semanticSimilarity = null): string
{
    $cv = [
        'name' => 'Hoàng <Mai>',
        'major' => 'Kỹ thuật',
        'university' => 'Trường A & B',
        'projects' => '<script>project</script>',
        'gpa' => 8.5,
        'gpa_scale' => 10,
        'email' => 'private@example.com',
        'avatar' => 'private-image',
    ];
    $selectedDetail = [
        'profile' => $cv,
        'cv_snapshot' => $cv,
        'student_name' => $cv['name'],
        'student_email' => $cv['email'],
        'student_year' => 2,
        'student_major' => $cv['major'],
        'application_status' => 'interview',
        'requirements' => $requirements,
        'semantic_similarity' => $semanticSimilarity,
        'events' => [
            [
                'status' => 'applied', 'created_at' => '2030-08-01T10:00:00Z',
                'note' => null, 'interview_time' => null, 'interview_location' => null,
            ],
            [
                'status' => 'interview', 'created_at' => '2030-08-02T07:00:00Z',
                'note' => '<script>note</script>', 'interview_time' => '2030-08-09T07:30:00Z',
                'interview_location' => 'Phòng A & B',
            ],
        ],
    ];
    $selectedId = 7;
    $jobId = 2;
    $statuses = View::applicationStatuses();
    $query = '" onclick="test';
    $statusFilter = '';
    ob_start();
    require __DIR__ . '/../templates/review/dossier.php';
    return (string) ob_get_clean();
}

// FastAPI owns the comparisons. Both views must preserve its labels and evidence verbatim.
$statuses = [
    'project_evidence' => 'Nêu trong dự án',
    'self_reported' => 'Tự khai',
    'meets' => 'Đạt',
    'below' => 'Chưa đạt',
    'unknown' => 'Chưa rõ',
    'review' => 'Cần xem xét',
];
$rows = [];
foreach ($statuses as $status => $label) {
    $rows[] = [
        'status' => $status,
        'label' => $status === 'meets' ? 'GPA ≥ 7,5 / 10' : 'SQL <Test>',
        'evidence' => 'Dữ liệu <b>"A" & B</b>',
    ];
}

foreach ([false, true] as $discovery) {
    $html = renderDossier($discovery, $rows);
    foreach ($statuses as $status => $label) {
        check(str_contains($html, 'req-' . $status . '"'), "Missing class for $status");
        check(str_contains($html, "<strong>$label</strong>"), "Missing Vietnamese label for $status");
    }
    check(substr_count($html, 'GPA ≥ 7,5 / 10') === 1 && !str_contains($html, 'GPA GPA'), 'GPA label changed');
    check(str_contains($html, 'SQL &lt;Test&gt;'), 'Unsafe criterion');
    check(str_contains($html, '&lt;b&gt;&quot;A&quot; &amp; B&lt;/b&gt;'), 'Unsafe evidence');
    check(str_contains($html, 'Hoàng &lt;Mai&gt;') && str_contains($html, 'Trường A &amp; B'), 'Unsafe identity');
    check(!str_contains($html, '<script>') && !str_contains($html, ' onclick="'), 'Unsafe user input');
    check(!str_contains($html, 'private-image'), 'Private image exposed');
    check(str_contains($html, 'private@example.com') === !$discovery, 'Wrong email visibility');
    check(str_contains($html, '/jobs/2/applications/7/status') === !$discovery, 'Wrong status action');
    check(str_contains($html, 'name="_csrf" value="' . Session::csrfToken() . '"'), 'Missing CSRF token');
    check(str_contains($html, 'action="/jobs/2/invitations"') === $discovery, 'Wrong invitation action');
    check(str_contains($html, 'name="cv_id" value="7"') === $discovery, 'Missing invitation recipient');
    check(str_contains($html, 'name="interview_time"') === !$discovery, 'Wrong interview form');
    check(str_contains($html, 'Lịch sử ứng tuyển') === !$discovery, 'Wrong history visibility');
    check(str_contains($html, 'href="/jobs/2/applications/7/email"') === !$discovery, 'Soạn thư must appear only for applicants');
    if (!$discovery) {
        check(str_contains($html, '09/08/2030 14:30'), 'Interview should display in Vietnam time');
        check(str_contains($html, 'value="2030-08-09T14:30"') && str_contains($html, 'value="Phòng A &amp; B"'),
            'A note-only update would lose the scheduled interview');
        check(str_contains($html, 'Phòng A &amp; B') && str_contains($html, '&lt;script&gt;note'), 'Unsafe interview details');
        check(strpos($html, 'Đã ứng tuyển') < strpos($html, 'Lịch phỏng vấn'), 'Timeline out of order');
    }
    check(!str_contains($html, 'pgvector'), 'Semantic similarity note must stay hidden when null');
}

$htmlWithSim = renderDossier(true, $rows, 0.8421);
check(str_contains($htmlWithSim, 'pgvector') && str_contains($htmlWithSim, '0,84'), 'Discovery dossier should render formatted pgvector similarity');
$htmlAppWithSim = renderDossier(false, $rows, 0.8421);
check(!str_contains($htmlAppWithSim, 'pgvector'), 'Application dossier must not show discovery similarity note');

$jobId = 2;
$isActive = true;
$items = [];
foreach (['pending', 'accepted', 'declined', 'withdrawn', 'expired', 'superseded'] as $index => $status) {
    $items[] = [
        'id' => $index + 1, 'status' => $status, 'created_at' => '2030-08-01T10:00:00Z',
        'candidate_name' => $status === 'withdrawn' ? null : 'Mai <Anh>', 'message' => 'Thư <script>',
        'expires_at' => null, 'responded_at' => null, 'application_id' => $status === 'accepted' ? 7 : null,
    ];
}
ob_start();
require __DIR__ . '/../templates/review/invitations.php';
$html = (string) ob_get_clean();
check(str_contains($html, 'Mai &lt;Anh&gt;') && str_contains($html, 'Thư &lt;script&gt;'), 'Unsafe invitation text');
check(str_contains($html, 'Ứng viên #4'), 'Missing fallback identity after unpublishing');
check(substr_count($html, '/withdraw') === 1 && str_contains($html, '/jobs/2/invitations/1/withdraw'), 'Wrong withdrawal');
check(str_contains($html, 'name="_csrf" value="' . Session::csrfToken() . '"'), 'Missing withdrawal token');
check(substr_count($html, '/applications/') === 1 && str_contains($html, '/jobs/2/applications/7'), 'Wrong dossier link');
foreach (['Chờ phản hồi', 'Đã chấp nhận', 'Đã từ chối', 'Đã thu hồi', 'Đã hết hạn', 'Đã tự ứng tuyển'] as $label) {
    check(str_contains($html, $label), "Missing invitation label $label");
}

// Shortlist dossier rendering: unpublished prospect must hide CV and escape private note.
$tab = 'shortlist';
$discovery = false;
$isActive = true;
$selectedId = 19;
$jobId = 2;
$statuses = View::applicationStatuses();
$query = '';
$statusFilter = '';
$selectedDetail = [
    'id' => 19,
    'job_id' => 2,
    'is_shortlisted' => false,
    'private_note' => 'Nhận xét <script>alert(1)</script> & cần xem lại',
    'stage' => 'prospect',
    'availability' => 'unpublished',
    'application_id' => null,
    'cv_id' => null,
    'invitation_id' => null,
    'invitation_status' => null,
    'candidate_name' => null,
    'profile' => null,
    'cv_snapshot' => null,
    'requirements' => [],
    'events' => [],
];
$savedState = $selectedDetail;
$currentReturnUrl = '/jobs/2/shortlist/19';
ob_start();
require __DIR__ . '/../templates/review/dossier.php';
$unpublishedHtml = (string) ob_get_clean();
check(str_contains($unpublishedHtml, 'Hồ sơ đã ẩn · #19'), 'Missing unpublished shortlist fallback title');
check(str_contains($unpublishedHtml, 'Sinh viên đã thu hồi hồ sơ công bố'), 'Missing unpublished notice');
check(str_contains($unpublishedHtml, 'Nhận xét &lt;script&gt;alert(1)&lt;/script&gt; &amp; cần xem lại'), 'Private note not escaped');
check(!str_contains($unpublishedHtml, '<script>'), 'Unescaped script in shortlist dossier');
check(str_contains($unpublishedHtml, 'action="/jobs/2/notes"'), 'Missing private note form action');
check(str_contains($unpublishedHtml, 'name="state_id" value="19"'), 'Missing state_id target');
check(str_contains($unpublishedHtml, 'name="clear_note" value="1"'), 'Missing clear note control');
check(str_contains($unpublishedHtml, 'href="/jobs/2/shortlist/19?confirm_delete=1"'), 'Missing delete confirmation link');
check(str_contains($unpublishedHtml, 'Xóa hồ sơ &amp; ghi chú'), 'Missing explicit delete-with-note label');
check(!str_contains($unpublishedHtml, 'action="/jobs/2/shortlist/19/delete"'), 'Delete form must require confirmation step when note exists');
check(!str_contains($unpublishedHtml, 'action="/jobs/2/invitations"'), 'Unpublished prospect must not show invite form');

$confirmDelete = true;
ob_start();
require __DIR__ . '/../templates/review/dossier.php';
$confirmHtml = (string) ob_get_clean();
check(str_contains($confirmHtml, 'Xác nhận xóa vĩnh viễn hồ sơ và ghi chú nội bộ?'), 'Missing delete confirmation dialog');
check(str_contains($confirmHtml, 'action="/jobs/2/shortlist/19/delete"'), 'Missing confirmed delete form');
check(str_contains($confirmHtml, 'name="confirm_delete" value="1"'), 'Missing confirm_delete hidden field');
check(str_contains($confirmHtml, 'href="/jobs/2/shortlist/19"'), 'Missing cancel link');

// CSV exporter checks: UTF-8 BOM, quoting, multiline, Vietnamese labels, formula injection defence.
check(CsvExporter::sanitizeCell('=SUM(A1:A2)') === "'=SUM(A1:A2)", 'Direct = formula not neutralized');
check(CsvExporter::sanitizeCell('   +1+1') === "'   +1+1", 'Space-prefixed + formula not neutralized');
check(CsvExporter::sanitizeCell("\t-2+3") === "'\t-2+3", 'Tab-prefixed formula not neutralized');
check(CsvExporter::sanitizeCell("\x00@cmd") === "'\x00@cmd", 'Control-prefixed @ formula not neutralized');
check(CsvExporter::sanitizeCell(" \u{00A0}=1+1") === "' \u{00A0}=1+1", 'NBSP-prefixed = formula not neutralized');
check(CsvExporter::sanitizeCell('Nguyễn Minh') === 'Nguyễn Minh', 'Normal Vietnamese text altered');

$csv = CsvExporter::buildApplicationsCsv(
    [
        [
            'application_id' => 11,
            'student_name' => '  =CMD("calc"), "An"',
            'student_email' => 'an@example.com',
            'student_major' => "Khoa học\ndữ liệu",
            'student_year' => 3,
            'job_title' => 'Thực tập sinh "AI", Backend',
            'job_company' => 'Công ty A & B',
            'application_status' => 'interview',
            'applied_at' => '2030-08-09T07:30:00Z',
            'has_cv_snapshot' => true,
            'private_note' => 'SECRET_PRIVATE_NOTE',
            'cv_snapshot' => ['projects' => 'SECRET_CV_TEXT'],
        ],
    ],
    ['title' => 'Fallback', 'company' => 'Fallback Co']
);
check(str_starts_with($csv, CsvExporter::UTF8_BOM), 'CSV missing UTF-8 BOM');
check(!str_contains($csv, 'SECRET_PRIVATE_NOTE') && !str_contains($csv, 'SECRET_CV_TEXT'), 'CSV leaked private note or CV snapshot');
$csvStream = fopen('php://temp', 'r+');
fwrite($csvStream, substr($csv, strlen(CsvExporter::UTF8_BOM)));
rewind($csvStream);
$headerRow = fgetcsv($csvStream, 0, ',', '"', '');
$dataRow = fgetcsv($csvStream, 0, ',', '"', '');
fclose($csvStream);
check($headerRow === [
    'Mã đơn', 'Họ và tên', 'Email', 'Chuyên ngành', 'Năm học',
    'Vị trí ứng tuyển', 'Công ty', 'Trạng thái', 'Ngày ứng tuyển', 'Có CV đính kèm',
], 'Unexpected CSV headers');
check($dataRow === [
    '11', "'  =CMD(\"calc\"), \"An\"", 'an@example.com', "Khoa học\ndữ liệu", '3',
    'Thực tập sinh "AI", Backend', 'Công ty A & B', 'Phỏng vấn', '09/08/2030 14:30', 'Có',
], 'Unexpected CSV data row');

$emptyCsv = CsvExporter::buildApplicationsCsv([], ['title' => 'Empty', 'company' => 'Co']);
check(str_starts_with($emptyCsv, CsvExporter::UTF8_BOM) && str_contains($emptyCsv, 'Mã đơn'), 'Empty CSV should still emit headers');

$filename = CsvExporter::safeFilename(7, 'Thực tập sinh AI / "Backend" ..\\test', new DateTimeImmutable('2030-08-09T00:00:00Z'));
check($filename === 'ung-vien-tin-7-thuc-tap-sinh-ai-backend-test-20300809.csv', 'Unsafe CSV filename: ' . $filename);

// Email draft checks: recipient/header injection prevention, status-aligned wording, interview details, URL encoding.
check(EmailDraft::sanitizeRecipient("victim@example.com\r\nBcc: evil@example.com") === null, 'CRLF email injection allowed');
check(EmailDraft::sanitizeRecipient('a@example.com, b@example.com') === null, 'Multi-recipient email allowed');
check(EmailDraft::sanitizeRecipient('student@example.com') === 'student@example.com', 'Valid email rejected');

$interviewDraft = EmailDraft::build(
    [
        'application_id' => 7,
        'student_name' => "Nguyễn\r\nAn",
        'student_email' => 'an@example.com',
        'application_status' => 'interview',
        'private_note' => 'SECRET_PRIVATE_NOTE',
        'events' => [
            ['status' => 'applied', 'interview_time' => null, 'interview_location' => null],
            [
                'status' => 'interview',
                'interview_time' => '2030-08-09T07:30:00Z',
                'interview_location' => "Phòng A & B\r\nTầng 3",
            ],
        ],
    ],
    ['title' => "Backend\nIntern", 'company' => 'Công ty A & B'],
    ['name' => 'Trần Ngọc', 'title' => 'HR Lead', 'company_name' => 'Công ty A & B'],
);
check($interviewDraft['template'] === 'interview', 'Interview status should default to interview template');
check(!str_contains($interviewDraft['subject'], "\r") && !str_contains($interviewDraft['subject'], "\n"), 'Subject newline not stripped');
check(str_contains($interviewDraft['body'], '09/08/2030 14:30') && str_contains($interviewDraft['body'], 'Phòng A & B Tầng 3'), 'Confirmed interview details missing');
check(!str_contains($interviewDraft['body'], 'SECRET_PRIVATE_NOTE'), 'Private note leaked into email draft');
check(str_starts_with((string) $interviewDraft['mailto'], 'mailto:an%40example.com?subject='), 'Malformed mailto URI');
check(str_contains((string) $interviewDraft['mailto'], 'body='), 'Missing mailto body');

// An applied application must NOT allow forcing an unrecorded outcome template.
$appliedDraft = EmailDraft::build(
    ['student_name' => 'Lan', 'student_email' => 'lan@example.com', 'application_status' => 'applied', 'events' => []],
    ['title' => 'Frontend', 'company' => 'Co'],
    ['name' => 'HR', 'title' => 'HR'],
    'accepted',
);
check($appliedDraft['template'] === 'acknowledgement', 'Unrecorded accepted template must not be allowed for applied status');
check(!str_contains($appliedDraft['body'], 'trúng tuyển'), 'Applied draft implied unrecorded outcome');

// Notification template checks: escaping, deep link, Vietnam time, empty state.
$notifications = [
    [
        'application_id' => 14,
        'job_id' => 3,
        'message' => 'Ignored raw message',
        'timestamp' => '07:30',
        'applied_at' => '2030-08-09T07:30:00+00:00',
        'application_status' => 'applied',
        'applicant' => [
            'name' => 'Lê <Bình>',
            'email' => 'binh@example.com',
            'major' => 'Kỹ thuật & AI',
            'student_year' => 3,
            'job_title' => 'Thực tập sinh <Go>',
            'job_company' => 'Công ty A & B',
        ],
    ],
];
ob_start();
require __DIR__ . '/../templates/notifications/index.php';
$notifHtml = (string) ob_get_clean();
check(str_contains($notifHtml, 'href="/jobs/3/applications/14"'), 'Missing exact notification deep link');
check(str_contains($notifHtml, 'Lê &lt;Bình&gt;') && str_contains($notifHtml, 'Thực tập sinh &lt;Go&gt;'), 'Unsafe notification escaping');
check(str_contains($notifHtml, '09/08/2030 14:30'), 'Notification should render Vietnam time from applied_at');
check(str_contains($notifHtml, 'href="/notifications"'), 'Missing manual refresh action');

$notifications = [];
ob_start();
require __DIR__ . '/../templates/notifications/index.php';
$emptyNotifHtml = (string) ob_get_clean();
check(str_contains($emptyNotifHtml, 'Chưa có thông báo mới'), 'Missing empty notification state');

echo "Dossiers, invitations, shortlists, CSV export, email drafts, notifications and timelines passed rendering and escaping checks\n";
