<?php

declare(strict_types=1);

require __DIR__ . '/../src/View.php';

$cases = [
    ['gpa', '3.5/10', 3.3, 'review'],
    ['gpa', '3.5/4.0', 3.3, 'below'],
    ['gpa', 'GPA ≥ 3,25 / 4', 3.25, 'meets'],
    ['gpa', '3.0', 0, 'unknown'],
    ['gpa', '3.0', 8, 'review'],
    ['gpa', '3.0 or equivalent', 3.4, 'review'],
    ['languages', 'IELTS 6.0 + TOEIC 800', 'IELTS 6.5', 'review'],
    ['languages', 'IELTS 6.0', 'IELTS 6.5, IELTS 5.0', 'review'],
    ['languages', 'IELTS từ 6,5', 'IELTS 6.5', 'meets'],
    ['languages', 'TOEIC 800', 'TOEIC: 750', 'below'],
    ['languages', 'IELTS 6.5', 'TOEIC 850', 'review'],
    ['languages', 'IELTS 6.5', 'IELTS 16', 'review'],
    ['languages', 'IELTS 6.5', '', 'unknown'],
];

foreach ($cases as [$field, $requirement, $evidence, $expected]) {
    $rows = View::evaluateRequirements([$field => $requirement], [$field => $evidence]);
    if (count($rows) !== 1 || $rows[0]['status'] !== $expected) {
        throw new RuntimeException("Unexpected assessment of $requirement against $evidence: " . json_encode($rows));
    }
}

$labelChecks = [
    ['GPA ≥ 3,25 / 4', 'GPA ≥ 3,25 / 4'],
    ['3.5/4.0', 'GPA 3.5/4.0'],
];
foreach ($labelChecks as [$requirement, $expectedLabel]) {
    $rows = View::evaluateRequirements(['gpa' => $requirement], ['gpa' => 3.5]);
    if (count($rows) !== 1 || $rows[0]['label'] !== $expectedLabel) {
        throw new RuntimeException("Unexpected label for $requirement: " . json_encode($rows));
    }
}

echo (count($cases) + count($labelChecks)) . " requirement checks passed\n";
