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

function renderDossier(bool $discovery, array $requirements): string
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
        'application_status' => 'applied',
        'requirements' => $requirements,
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
}

echo "Applicant and discovery dossiers passed rendering and escaping checks\n";
