<?php

declare(strict_types=1);

final class ApplicationsController
{
    public function __construct(
        private readonly ApiClient $api,
        private readonly Config $config,
    ) {
    }

    public function workspace(int $jobId, ?int $selectedAppId): void
    {
        $token = $this->requireToken();

        $jobResult = $this->api->get('/api/v1/recruiter/jobs/' . $jobId, $token);
        if (!$jobResult->isOk()) {
            $this->handleApiError($jobResult);
            return;
        }
        $job = is_array($jobResult->data) ? $jobResult->data : [];

        $appsResult = $this->api->get('/api/v1/recruiter/applications?job_id=' . $jobId, $token);
        if (!$appsResult->isOk()) {
            $this->handleApiError($appsResult);
            return;
        }
        $allApplications = is_array($appsResult->data) ? $appsResult->data : [];

        $query = trim((string) ($_GET['q'] ?? ''));
        $statusFilter = trim((string) ($_GET['status'] ?? ''));
        $validStatuses = array_keys(View::applicationStatuses());
        if ($statusFilter !== '' && !in_array($statusFilter, $validStatuses, true)) {
            $statusFilter = '';
        }

        $filtered = $this->filterApplications($allApplications, $query, $statusFilter);
        $isReadingMobile = $selectedAppId !== null;

        $targetAppId = $selectedAppId;
        if ($targetAppId === null && $filtered !== []) {
            $targetAppId = (int) $filtered[0]['application_id'];
        }

        $selectedDetail = null;
        if ($targetAppId !== null) {
            $detailResult = $this->api->get(
                '/api/v1/recruiter/applications/' . $targetAppId . '?job_id=' . $jobId,
                $token
            );
            if (!$detailResult->isOk()) {
                $this->handleApiError($detailResult);
                return;
            }
            $selectedDetail = is_array($detailResult->data) ? $detailResult->data : null;
        }

        $currentIndex = null;
        $prevAppId = null;
        $nextAppId = null;
        if ($selectedDetail !== null) {
            $selectedId = (int) $selectedDetail['application_id'];
            foreach ($filtered as $idx => $item) {
                if ((int) $item['application_id'] === $selectedId) {
                    $currentIndex = $idx;
                    $prevAppId = $idx > 0 ? (int) $filtered[$idx - 1]['application_id'] : null;
                    $nextAppId = $idx < count($filtered) - 1 ? (int) $filtered[$idx + 1]['application_id'] : null;
                    break;
                }
            }
        }

        $cvSnapshot = ($selectedDetail !== null && isset($selectedDetail['cv_snapshot']) && is_array($selectedDetail['cv_snapshot']))
            ? $selectedDetail['cv_snapshot']
            : null;
        $requirements = $selectedDetail !== null
            ? View::evaluateRequirements($job, $cvSnapshot)
            : [];

        View::render('review/workspace.php', [
            'pageTitle' => (string) ($job['title'] ?? 'Xem hồ sơ'),
            'bodyClass' => $isReadingMobile ? 'reading' : '',
            'job' => $job,
            'allCount' => count($allApplications),
            'applications' => $filtered,
            'selectedDetail' => $selectedDetail,
            'cvSnapshot' => $cvSnapshot,
            'requirements' => $requirements,
            'query' => $query,
            'statusFilter' => $statusFilter,
            'currentIndex' => $currentIndex,
            'prevAppId' => $prevAppId,
            'nextAppId' => $nextAppId,
            'filterQueryString' => $this->buildFilterQuery($query, $statusFilter),
        ]);
    }

    public function updateStatus(int $jobId, int $applicationId): void
    {
        $token = $this->requireToken();
        $nextStatus = trim((string) ($_POST['status'] ?? ''));
        $query = trim((string) ($_POST['q'] ?? ''));
        $statusFilter = trim((string) ($_POST['filter_status'] ?? ''));
        $returnUrl = '/jobs/' . $jobId . '/applications/' . $applicationId . $this->buildFilterQuery($query, $statusFilter);

        $validStatuses = array_keys(View::applicationStatuses());
        if (!in_array($nextStatus, $validStatuses, true)) {
            Session::flash('error', 'Trạng thái hồ sơ không hợp lệ.');
            $this->redirect($returnUrl);
        }

        // Confirm application belongs to this job and recruiter before updating.
        $checkResult = $this->api->get(
            '/api/v1/recruiter/applications/' . $applicationId . '?job_id=' . $jobId,
            $token
        );
        if (!$checkResult->isOk()) {
            $this->handleApiError($checkResult);
            return;
        }

        $updateResult = $this->api->patch(
            '/api/v1/applications/' . $applicationId . '/status',
            ['status' => $nextStatus],
            $token
        );

        if (!$updateResult->isOk()) {
            if ($updateResult->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($updateResult->kind === 'forbidden' || $updateResult->kind === 'not_found') {
                $this->handleApiError($updateResult);
                return;
            }
            Session::flash('error', $updateResult->errorMessage ?? 'Không thể cập nhật trạng thái hồ sơ.');
            $this->redirect($returnUrl);
        }

        Session::flash('success', 'Đã chuyển trạng thái hồ sơ sang "' . View::statusLabel($nextStatus) . '".');
        $this->redirect($returnUrl);
    }

    private function filterApplications(array $applications, string $query, string $statusFilter): array
    {
        $normalizedQuery = View::normalizeForSearch($query);

        $result = [];
        foreach ($applications as $app) {
            if ($statusFilter !== '' && ($app['application_status'] ?? '') !== $statusFilter) {
                continue;
            }
            if ($normalizedQuery !== '') {
                $haystack = View::normalizeForSearch(
                    (string) ($app['student_name'] ?? '') . ' '
                    . (string) ($app['student_major'] ?? '') . ' '
                    . (string) ($app['student_email'] ?? '')
                );
                if (!str_contains($haystack, $normalizedQuery)) {
                    continue;
                }
            }
            $result[] = $app;
        }
        return $result;
    }

    private function buildFilterQuery(string $query, string $statusFilter): string
    {
        $params = [];
        if ($query !== '') {
            $params['q'] = $query;
        }
        if ($statusFilter !== '') {
            $params['status'] = $statusFilter;
        }
        return $params === [] ? '' : '?' . http_build_query($params);
    }

    private function requireToken(): string
    {
        $token = Session::accessToken();
        if ($token === null) {
            $this->redirect('/login');
        }
        return $token;
    }

    private function handleApiError(ApiResult $result): void
    {
        if ($result->kind === 'unauthorized') {
            $this->expireSessionAndRedirect();
        }
        $httpCode = match ($result->kind) {
            'forbidden' => 403,
            'not_found' => 404,
            default => 503,
        };
        View::render('error.php', [
            'pageTitle' => 'Lỗi truy cập',
            'statusCode' => $httpCode,
            'message' => $result->errorMessage ?? 'Không thể tải dữ liệu lúc này.',
            'backUrl' => '/jobs',
            'backLabel' => 'Quay lại Tin tuyển dụng',
        ], $httpCode);
    }

    private function expireSessionAndRedirect(): never
    {
        Session::logout($this->config);
        Session::start($this->config);
        Session::flash('error', 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
        $this->redirect('/login');
    }

    private function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }
}
