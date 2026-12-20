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

    public static function invitationStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Chờ phản hồi',
            'accepted' => 'Đã chấp nhận',
            'declined' => 'Đã từ chối',
            'withdrawn' => 'Đã thu hồi',
            'expired' => 'Đã hết hạn',
            'superseded' => 'Đã tự ứng tuyển',
            default => $status,
        };
    }

    public static function shortlistFilters(): array
    {
        return [
            'saved' => 'Đang lưu',
            'noted' => 'Chỉ có ghi chú',
            'applicant' => 'Đã ứng tuyển',
            'prospect' => 'Tiềm năng',
        ];
    }

    public static function sortOptions(string $tab): array
    {
        return match ($tab) {
            'matches' => [
                'semantic' => 'Tương đồng ngữ nghĩa',
                'name_asc' => 'Tên A–Z',
            ],
            'shortlist' => [
                'updated' => 'Cập nhật gần nhất',
                'name_asc' => 'Tên A–Z',
            ],
            default => [
                'oldest' => 'Cũ nhất',
                'cv_first' => 'Có CV đính kèm trước',
                'name_asc' => 'Tên A–Z',
            ],
        };
    }

    public static function formatDateTime(?string $iso, string $format = 'd/m/Y H:i'): string
    {
        if ($iso === null || trim($iso) === '') {
            return '';
        }
        try {
            $dt = new DateTimeImmutable($iso);
            $dt = $dt->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'));
            return $dt->format($format);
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

    private static function renderFile(string $path, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }
}
