<?php

declare(strict_types=1);

final class View
{
    private const TEMPLATE_ROOT = __DIR__ . '/../templates/';

    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(string $template, array $data = [], int $statusCode = 200): void
    {
        http_response_code($statusCode);

        $templatePath = self::TEMPLATE_ROOT . ltrim($template, '/');
        $content = self::renderFile($templatePath, $data);

        $layoutData = array_merge($data, [
            'content' => $content,
            'flashes' => Session::consumeFlashes(),
            'recruiter' => Session::recruiter(),
            'csrfToken' => Session::csrfToken(),
        ]);

        echo self::renderFile(self::TEMPLATE_ROOT . 'layout.php', $layoutData);
    }

    public static function applicationStatuses(): array
    {
        return [
            'applied' => 'Mới',
            'reviewing' => 'Đang xem xét',
            'interview' => 'Phỏng vấn',
            'accepted' => 'Đã nhận',
            'rejected' => 'Từ chối',
        ];
    }

    public static function statusLabel(string $status): string
    {
        $map = self::applicationStatuses();
        return $map[$status] ?? $status;
    }

    public static function formatDateTime(?string $iso): string
    {
        if ($iso === null || trim($iso) === '') {
            return '';
        }
        try {
            $dt = new DateTimeImmutable($iso);
            $dt = $dt->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'));
            return $dt->format('d/m/Y H:i');
        } catch (Throwable) {
            return $iso;
        }
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
        if ($parts === []) {
            return '?';
        }
        $tail = array_slice($parts, -2);
        $chars = array_map(
            static fn(string $word): string => mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8'),
            $tail
        );
        return implode('', $chars);
    }

    public static function avatarStyle(int $seed): string
    {
        $palette = [
            ['#dbe6ff', '#2347a5'],
            ['#f9e5d8', '#8f4b23'],
            ['#d9eee8', '#21665b'],
            ['#ebe2fa', '#714497'],
            ['#fae9c6', '#86580e'],
        ];
        [$wash, $pen] = $palette[abs($seed) % count($palette)];
        return sprintf('--wash:%s;--pen:%s', $wash, $pen);
    }

    public static function normalizeForSearch(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ];
        return strtr($lower, $map);
    }

    /**
     * Compare vacancy requirements against an optional application CV snapshot.
     * Unknown or unparseable criteria stay visible for human review rather than guessing.
     */
    public static function evaluateRequirements(array $job, ?array $cvSnapshot): array
    {
        $rows = [];
        $skills = isset($job['skills']) && is_array($job['skills']) ? $job['skills'] : [];
        $cvSkills = [];
        if ($cvSnapshot !== null && isset($cvSnapshot['skills']) && is_string($cvSnapshot['skills'])) {
            foreach (explode(',', $cvSnapshot['skills']) as $item) {
                $token = self::normalizeForSearch($item);
                if ($token !== '') {
                    $cvSkills[$token] = true;
                }
            }
        }

        foreach ($skills as $skill) {
            if (!is_string($skill) || trim($skill) === '') {
                continue;
            }
            $label = trim($skill);
            if ($cvSnapshot === null) {
                $rows[] = ['label' => $label, 'status' => 'unknown', 'evidence' => 'Chưa có CV'];
                continue;
            }
            $matched = isset($cvSkills[self::normalizeForSearch($label)]);
            $rows[] = [
                'label' => $label,
                'status' => $matched ? 'meets' : 'unknown',
                'evidence' => $matched ? 'Có trong CV' : 'Chưa nêu trong CV',
            ];
        }

        $jobGpa = trim((string) ($job['gpa'] ?? ''));
        if ($jobGpa !== '') {
            $rows[] = self::evaluateGpa($jobGpa, $cvSnapshot);
        }

        $jobLanguages = trim((string) ($job['languages'] ?? ''));
        if ($jobLanguages !== '') {
            $rows[] = self::evaluateLanguages($jobLanguages, $cvSnapshot);
        }

        $otherReqs = trim((string) ($job['other_reqs'] ?? ''));
        if ($otherReqs !== '') {
            $rows[] = [
                'label' => 'Yêu cầu khác',
                'status' => 'review',
                'evidence' => $otherReqs,
            ];
        }

        return $rows;
    }

    private static function evaluateGpa(string $jobGpa, ?array $cvSnapshot): array
    {
        $label = preg_match('/^gpa\b/i', $jobGpa) === 1 ? $jobGpa : 'GPA ' . $jobGpa;
        if ($cvSnapshot === null) {
            return ['label' => $label, 'status' => 'unknown', 'evidence' => 'Chưa có CV'];
        }

        $threshold = self::parseGpaScale4($jobGpa);
        $candidateGpa = isset($cvSnapshot['gpa']) && is_numeric($cvSnapshot['gpa'])
            ? (float) $cvSnapshot['gpa']
            : 0.0;

        if ($candidateGpa <= 0.0) {
            return ['label' => $label, 'status' => 'unknown', 'evidence' => 'Chưa có thông tin'];
        }

        $formatted = number_format($candidateGpa, 2, ',', '.') . ' / 4,0';
        if ($threshold === null || $candidateGpa > 4.0) {
            if ($candidateGpa > 4.0) {
                $formatted = (string) $candidateGpa;
            }
            return ['label' => $label, 'status' => 'review', 'evidence' => $formatted];
        }

        return [
            'label' => $label,
            'status' => $candidateGpa >= $threshold ? 'meets' : 'below',
            'evidence' => $formatted,
        ];
    }

    private static function parseGpaScale4(string $raw): ?float
    {
        // Bare thresholds are on the four-point scale specified on the vacancy form.
        if (!preg_match('~^(?:GPA\s*)?(?:(?:>=|≥|từ)\s*)?(\d(?:[.,]\d{1,2})?)(?:\s*/\s*4(?:[.,]0+)?)?\+?$~iu', $raw, $matches)) {
            return null;
        }
        $value = (float) str_replace(',', '.', $matches[1]);
        return ($value > 0.0 && $value <= 4.0) ? $value : null;
    }

    private static function evaluateLanguages(string $jobLanguages, ?array $cvSnapshot): array
    {
        if ($cvSnapshot === null) {
            return ['label' => $jobLanguages, 'status' => 'unknown', 'evidence' => 'Chưa có CV'];
        }

        $candidateLanguages = trim((string) ($cvSnapshot['languages'] ?? ''));
        if ($candidateLanguages === '') {
            return ['label' => $jobLanguages, 'status' => 'unknown', 'evidence' => 'Chưa có thông tin'];
        }

        $required = self::parseExam($jobLanguages, true);
        $candidate = self::parseExam($candidateLanguages, false);
        $status = 'review';
        if ($required && $candidate && $required['exam'] === $candidate['exam']) {
            $status = $candidate['score'] >= $required['score'] ? 'meets' : 'below';
        }
        return ['label' => $jobLanguages, 'status' => $status, 'evidence' => $candidateLanguages];
    }

    private static function parseExam(string $text, bool $requirement): ?array
    {
        // Only a single complete score is comparable; compound criteria need human review.
        $pattern = $requirement
            ? '/^(IELTS|TOEIC)\s*(?:>=|≥|từ|:)?\s*(\d{1,3}(?:[.,]\d)?)\+?$/iu'
            : '/^(IELTS|TOEIC)\s*:?\s*(\d{1,3}(?:[.,]\d)?)$/iu';
        if (!preg_match($pattern, $text, $matches)) {
            return null;
        }
        $exam = strtoupper($matches[1]);
        $score = (float) str_replace(',', '.', $matches[2]);
        $valid = $exam === 'IELTS'
            ? $score > 0 && $score <= 9 && floor($score * 2) === $score * 2
            : $score >= 10 && $score <= 990 && fmod($score, 5) === 0.0;
        return $valid ? ['exam' => $exam, 'score' => $score] : null;
    }

    private static function renderFile(string $path, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }
}
