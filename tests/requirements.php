<?php

declare(strict_types=1);

require __DIR__ . '/../src/View.php';
require __DIR__ . '/../src/Session.php';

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

echo "Dossiers, invitations and timelines passed rendering and escaping checks\n";
