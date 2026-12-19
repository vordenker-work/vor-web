<?php

declare(strict_types=1);

final class ApplicationsController
{
    public function __construct(
        private readonly ApiClient $api,
        private readonly Config $config,
    ) {
    }

    public function workspace(int $jobId, ?int $selectedId, bool $discovery = false): void
    {
        $token = $this->requireToken();
        header('Cache-Control: private, no-store');
        $jobPath = '/api/v1/recruiter/jobs/' . $jobId;
        $jobResult = $this->api->get($jobPath, $token);
        if (!$jobResult->isOk() || !is_array($jobResult->data)) {
            $this->handleApiError($jobResult);
            return;
        }
        $job = $jobResult->data;

        $listPath = $discovery ? $jobPath . '/matches' : '/api/v1/recruiter/applications?job_id=' . $jobId;
        $listResult = $this->api->get($listPath, $token);
        if (!$listResult->isOk() || !is_array($listResult->data) || !array_is_list($listResult->data)) {
            $this->handleApiError($listResult);
            return;
        }

        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $statusFilter = !$discovery && is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
        if (!isset(View::applicationStatuses()[$statusFilter])) {
            $statusFilter = '';
        }

        // Keep the API order. Only current results for this vacancy can open a dossier.
        $idKey = $discovery ? 'cv_id' : 'application_id';
        $items = array_column($listResult->data, null, $idKey);
        $visible = $this->filterItems($items, $query, $statusFilter, $discovery);
        $targetId = $selectedId ?? array_key_first($visible);
        $listUrl = '/jobs/' . $jobId . ($discovery ? '/matches' : '');
        $filterQs = $this->buildFilterQuery($query, $statusFilter);
        if ($targetId !== null && !isset($items[$targetId])) {
            View::render('error.php', [
                'pageTitle' => 'Không tìm thấy hồ sơ',
                'statusCode' => 404,
                'message' => 'Hồ sơ này không còn trong danh sách của tin tuyển dụng.',
                'backUrl' => $listUrl . $filterQs,
                'backLabel' => 'Quay lại danh sách',
            ], 404);
            return;
        }

        $selectedDetail = $items[$targetId] ?? null;
        if (!$discovery && $targetId !== null) {
            $detailResult = $this->api->get(
                '/api/v1/recruiter/applications/' . $targetId . '?job_id=' . $jobId,
                $token
            );
            if (!$detailResult->isOk() || !is_array($detailResult->data)) {
                $this->handleApiError($detailResult);
                return;
            }
            $selectedDetail = $detailResult->data;
        }

        $ids = array_keys($visible);
        $index = array_search($targetId, $ids, true);
        View::render('review/workspace.php', [
            'pageTitle' => ($discovery ? 'Tìm ứng viên — ' : '') . ($job['title'] ?? 'Xem hồ sơ'),
            'bodyClass' => $selectedId !== null ? 'reading' : '',
            'job' => $job,
            'discovery' => $discovery,
            'allCount' => count($items),
            'items' => $visible,
            'selectedId' => $targetId,
            'selectedDetail' => $selectedDetail,
            'query' => $query,
            'statusFilter' => $statusFilter,
            'currentIndex' => $index === false ? null : $index,
            'prevId' => $index === false ? null : ($ids[$index - 1] ?? null),
            'nextId' => $index === false ? null : ($ids[$index + 1] ?? null),
            'listUrl' => $listUrl,
            'detailBase' => $listUrl . ($discovery ? '/' : '/applications/'),
            'filterQs' => $filterQs,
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

    private function filterItems(array $items, string $query, string $statusFilter, bool $discovery): array
    {
        $needle = View::normalizeForSearch($query);
        $visible = [];
        foreach ($items as $id => $item) {
            if ($statusFilter !== '' && ($item['application_status'] ?? '') !== $statusFilter) {
                continue;
            }
            if ($needle !== '') {
                if ($discovery) {
                    $profile = $item['profile'];
                    $fields = [$profile['name'], $profile['major'], $profile['university'], $profile['skills']];
                } else {
                    $fields = [$item['student_name'], $item['student_major'], $item['student_email']];
                }
                if (!str_contains(View::normalizeForSearch(implode(' ', $fields)), $needle)) {
                    continue;
                }
            }
            $visible[$id] = $item;
        }
        return $visible;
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
