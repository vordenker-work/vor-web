<?php

declare(strict_types=1);

final class CsvExporter
{
    public const UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * Neutralize spreadsheet formula triggers, including dangerous prefixes
     * preceded by whitespace or control characters.
     */
    public static function sanitizeCell(string|int|float|null $value): string
    {
        $text = (string) ($value ?? '');
        if ($text === '') {
            return '';
        }

        if (str_starts_with($text, "\t") || str_starts_with($text, "\r") || str_starts_with($text, "\n")) {
            return "'" . $text;
        }

        $trimmed = preg_replace('/^[\s\p{C}]+/u', '', $text) ?? $text;
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $text;
        }

        return $text;
    }

    public static function safeFilename(int $jobId, string $jobTitle, ?DateTimeImmutable $now = null): string
    {
        $normalized = View::normalizeForSearch($jobTitle);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '';
        $slug = trim($slug, '-');
        if (strlen($slug) > 40) {
            $slug = rtrim(substr($slug, 0, 40), '-');
        }
        $date = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Ymd');
        $prefix = 'ung-vien-tin-' . $jobId;
        return $slug !== '' ? "{$prefix}-{$slug}-{$date}.csv" : "{$prefix}-{$date}.csv";
    }

    /**
     * Render filtered applicant rows into an RFC 4180 UTF-8 CSV with BOM.
     *
     * @param array<int|string, array<string, mixed>> $applications
     * @param array<string, mixed> $job
     */
    public static function buildApplicationsCsv(array $applications, array $job): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Cannot allocate temporary CSV stream.');
        }

        try {
            fwrite($stream, self::UTF8_BOM);
            $headers = [
                'Mã đơn',
                'Họ và tên',
                'Email',
                'Chuyên ngành',
                'Năm học',
                'Vị trí ứng tuyển',
                'Công ty',
                'Trạng thái',
                'Ngày ứng tuyển',
                'Có CV đính kèm',
            ];
            fputcsv($stream, $headers, ',', '"', '');

            $fallbackTitle = (string) ($job['title'] ?? '');
            $fallbackCompany = (string) ($job['company'] ?? '');

            foreach ($applications as $app) {
                $row = [
                    self::sanitizeCell((int) ($app['application_id'] ?? 0)),
                    self::sanitizeCell((string) ($app['student_name'] ?? '')),
                    self::sanitizeCell((string) ($app['student_email'] ?? '')),
                    self::sanitizeCell((string) ($app['student_major'] ?? '')),
                    self::sanitizeCell((int) ($app['student_year'] ?? 1)),
                    self::sanitizeCell((string) ($app['job_title'] ?? $fallbackTitle)),
                    self::sanitizeCell((string) ($app['job_company'] ?? $fallbackCompany)),
                    self::sanitizeCell(View::statusLabel((string) ($app['application_status'] ?? ''))),
                    self::sanitizeCell(View::formatDateTime((string) ($app['applied_at'] ?? ''))),
                    self::sanitizeCell(!empty($app['has_cv_snapshot']) ? 'Có' : 'Chưa có'),
                ];
                fputcsv($stream, $row, ',', '"', '');
            }

            rewind($stream);
            $csv = stream_get_contents($stream);
            return is_string($csv) ? $csv : '';
        } finally {
            fclose($stream);
        }
    }
}
