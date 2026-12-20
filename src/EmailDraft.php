<?php

declare(strict_types=1);

final class EmailDraft
{
    /**
     * Allowed draft templates for the application's recorded status.
     * Prevents implying an outcome (accepted/rejected/interview) that has not been recorded.
     *
     * @return array<string, string>
     */
    public static function allowedTemplates(string $applicationStatus): array
    {
        $templates = [
            'acknowledgement' => 'Xác nhận tiếp nhận hồ sơ',
        ];
        if ($applicationStatus === 'interview') {
            return ['interview' => 'Mời phỏng vấn'] + $templates;
        }
        if ($applicationStatus === 'accepted') {
            return ['accepted' => 'Thông báo trúng tuyển'] + $templates;
        }
        if ($applicationStatus === 'rejected') {
            return ['rejected' => 'Thông báo kết quả ứng tuyển'] + $templates;
        }
        return $templates;
    }

    public static function defaultTemplate(string $applicationStatus): string
    {
        $allowed = self::allowedTemplates($applicationStatus);
        return (string) array_key_first($allowed);
    }

    public static function sanitizeRecipient(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }
        $trimmed = trim($email);
        if ($trimmed === '' || preg_match('/[\r\n\0,;<> \t]/', $trimmed) === 1) {
            return null;
        }
        $valid = filter_var($trimmed, FILTER_VALIDATE_EMAIL);
        return is_string($valid) ? $valid : null;
    }

    public static function sanitizeLine(string $text): string
    {
        $cleaned = preg_replace('/[\r\n\0\p{C}]+/u', ' ', $text) ?? $text;
        return trim(preg_replace('/\s{2,}/u', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Build a professional Vietnamese email draft and RFC 6068 mailto: URI.
     * Never uses private recruiter notes or unrecorded outcomes.
     *
     * @param array<string, mixed> $application
     * @param array<string, mixed> $job
     * @param array<string, mixed>|null $recruiter
     * @return array{
     *   recipient: ?string,
     *   template: string,
     *   templates: array<string, string>,
     *   subject: string,
     *   body: string,
     *   mailto: ?string
     * }
     */
    public static function build(
        array $application,
        array $job,
        ?array $recruiter,
        ?string $requestedTemplate = null,
    ): array {
        $status = (string) ($application['application_status'] ?? 'applied');
        $allowed = self::allowedTemplates($status);
        $template = ($requestedTemplate !== null && isset($allowed[$requestedTemplate]))
            ? $requestedTemplate
            : self::defaultTemplate($status);

        $recipient = self::sanitizeRecipient(
            is_string($application['student_email'] ?? null) ? $application['student_email'] : null
        );
        $applicantName = self::sanitizeLine((string) ($application['student_name'] ?? ''));
        if ($applicantName === '') {
            $applicantName = 'bạn';
        }
        $jobTitle = self::sanitizeLine((string) ($job['title'] ?? ($application['job_title'] ?? '')));
        $company = self::sanitizeLine(
            (string) (($job['company'] ?? '') !== '' ? $job['company'] : ($application['job_company'] ?? ''))
        );

        $recruiterName = self::sanitizeLine((string) ($recruiter['name'] ?? ''));
        $recruiterTitle = self::sanitizeLine((string) ($recruiter['title'] ?? ''));
        $recruiterCompany = self::sanitizeLine((string) ($recruiter['company_name'] ?? ''));
        $signatureCompany = $recruiterCompany !== '' ? $recruiterCompany : $company;

        $latestInterview = self::latestInterviewDetails($application);
        $interviewTime = $latestInterview['time'];
        $interviewLocation = $latestInterview['location'];

        $greeting = "Chào {$applicantName},";
        $closingLines = ['Trân trọng,'];
        if ($recruiterName !== '') {
            $closingLines[] = $recruiterTitle !== '' ? "{$recruiterName} — {$recruiterTitle}" : $recruiterName;
        }
        if ($signatureCompany !== '') {
            $closingLines[] = $signatureCompany;
        }
        $closing = implode("\n", $closingLines);

        if ($template === 'interview') {
            $subject = self::sanitizeLine("[{$company}] Mời phỏng vấn — {$jobTitle}");
            $details = [];
            if ($interviewTime !== null) {
                $details[] = "- Thời gian: {$interviewTime} (giờ Việt Nam)";
            }
            if ($interviewLocation !== null) {
                $details[] = "- Địa điểm / đường dẫn: {$interviewLocation}";
            }
            $scheduleBlock = $details !== []
                ? "Thông tin buổi phỏng vấn đã được ghi nhận:\n" . implode("\n", $details)
                : 'Chúng tôi sẽ trao đổi thêm với bạn để thống nhất thời gian và địa điểm phỏng vấn phù hợp.';
            $body = implode("\n\n", [
                $greeting,
                "Cảm ơn bạn đã ứng tuyển vào vị trí {$jobTitle} tại {$company}. Hồ sơ của bạn đã được chuyển sang vòng phỏng vấn.",
                $scheduleBlock,
                'Vui lòng phản hồi lại email này để xác nhận khả năng tham gia hoặc cho chúng tôi biết nếu bạn cần điều chỉnh lịch.',
                $closing,
            ]);
        } elseif ($template === 'accepted') {
            $subject = self::sanitizeLine("[{$company}] Thông báo trúng tuyển — {$jobTitle}");
            $body = implode("\n\n", [
                $greeting,
                "Chúc mừng bạn đã vượt qua quá trình tuyển dụng cho vị trí {$jobTitle} tại {$company}.",
                'Vui lòng phản hồi lại email này để chúng tôi trao đổi các bước tiếp theo và thời gian bắt đầu phù hợp.',
                $closing,
            ]);
        } elseif ($template === 'rejected') {
            $subject = self::sanitizeLine("[{$company}] Kết quả ứng tuyển — {$jobTitle}");
            $body = implode("\n\n", [
                $greeting,
                "Cảm ơn bạn đã dành thời gian ứng tuyển vào vị trí {$jobTitle} tại {$company}.",
                'Sau khi xem xét kỹ hồ sơ, chúng tôi rất tiếc chưa thể đồng hành cùng bạn ở vị trí này trong đợt tuyển dụng hiện tại. Chúc bạn nhiều sức khỏe và thành công trên chặng đường sắp tới.',
                $closing,
            ]);
        } else {
            $subject = self::sanitizeLine("[{$company}] Xác nhận đã tiếp nhận hồ sơ — {$jobTitle}");
            $body = implode("\n\n", [
                $greeting,
                "Cảm ơn bạn đã ứng tuyển vào vị trí {$jobTitle} tại {$company}. Chúng tôi đã tiếp nhận hồ sơ của bạn và đang trong quá trình xem xét.",
                'Chúng tôi sẽ liên hệ lại qua email này ngay khi có cập nhật tiếp theo về hồ sơ của bạn.',
                $closing,
            ]);
        }

        $body = str_replace("\0", '', $body);
        $mailto = $recipient !== null
            ? 'mailto:' . rawurlencode($recipient)
                . '?subject=' . rawurlencode($subject)
                . '&body=' . rawurlencode(str_replace("\n", "\r\n", $body))
            : null;

        return [
            'recipient' => $recipient,
            'template' => $template,
            'templates' => $allowed,
            'subject' => $subject,
            'body' => $body,
            'mailto' => $mailto,
        ];
    }

    /**
     * Extract confirmed interview time/location from the latest interview event only.
     *
     * @param array<string, mixed> $application
     * @return array{time: ?string, location: ?string}
     */
    private static function latestInterviewDetails(array $application): array
    {
        if (($application['application_status'] ?? '') !== 'interview') {
            return ['time' => null, 'location' => null];
        }
        $events = $application['events'] ?? null;
        if (!is_array($events) || $events === []) {
            return ['time' => null, 'location' => null];
        }
        $latest = $events[array_key_last($events)] ?? null;
        if (!is_array($latest) || ($latest['status'] ?? '') !== 'interview') {
            return ['time' => null, 'location' => null];
        }
        $formattedTime = is_string($latest['interview_time'] ?? null) && $latest['interview_time'] !== ''
            ? View::formatDateTime($latest['interview_time'])
            : null;
        $location = is_string($latest['interview_location'] ?? null)
            ? self::sanitizeLine($latest['interview_location'])
            : '';
        return [
            'time' => $formattedTime !== '' ? $formattedTime : null,
            'location' => $location !== '' ? $location : null,
        ];
    }
}
