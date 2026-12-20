<?php

declare(strict_types=1);

final class ApplicationsController
{
    private const MAX_NOTE_LENGTH = 2000;

    public function __construct(
        private readonly ApiClient $api,
        private readonly Config $config,
    ) {
    }

    public function workspace(int $jobId, ?int $selectedId, string $tab = 'applications'): void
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

        $listPath = match ($tab) {
            'matches' => $jobPath . '/matches',
            'invitations' => $jobPath . '/invitations',
            'shortlist' => $jobPath . '/shortlist',
            'applications' => '/api/v1/recruiter/applications?job_id=' . $jobId,
        };
        $listResult = $this->api->get($listPath, $token);
        if (!$listResult->isOk() || !is_array($listResult->data) || !array_is_list($listResult->data)) {
            $this->handleApiError($listResult);
            return;
        }

        if ($tab === 'invitations') {
            View::render('review/workspace.php', [
                'pageTitle' => 'Lời mời — ' . $job['title'],
                'job' => $job,
                'tab' => $tab,
                'items' => $listResult->data,
            ]);
            return;
        }

        $discovery = $tab === 'matches';
        $shortlistTab = $tab === 'shortlist';

        $savedByTarget = [];
        if (!$shortlistTab) {
            $savedResult = $this->api->get($jobPath . '/shortlist', $token);
            if (!$savedResult->isOk() || !is_array($savedResult->data) || !array_is_list($savedResult->data)) {
                $this->handleApiError($savedResult);
                return;
            }
            $savedByTarget = $this->indexSavedStates($savedResult->data, $discovery ? 'cv_id' : 'application_id');
        }

        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $statusFilter = $tab === 'applications' && is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
        if (!isset(View::applicationStatuses()[$statusFilter])) {
            $statusFilter = '';
        }
        $shortlistFilter = $shortlistTab && is_string($_GET['filter'] ?? null) ? trim($_GET['filter']) : '';
        if (!isset(View::shortlistFilters()[$shortlistFilter])) {
            $shortlistFilter = '';
        }
        $sort = is_string($_GET['sort'] ?? null) ? trim($_GET['sort']) : '';
        if (!isset(View::sortOptions($tab)[$sort])) {
            $sort = '';
        }

        // Keep the API order unless a sort option is selected. Only current results can open a dossier.
        $idKey = match ($tab) {
            'matches' => 'cv_id',
            'shortlist' => 'id',
            default => 'application_id',
        };
        $items = array_column($listResult->data, null, $idKey);
        $visible = $shortlistTab
            ? $this->filterShortlistItems($items, $query, $shortlistFilter)
            : $this->filterItems($items, $query, $statusFilter, $discovery);
        $visible = $this->sortItems($visible, $tab, $sort);
        $targetId = $selectedId ?? array_key_first($visible);
        $listUrl = '/jobs/' . $jobId . match ($tab) {
            'matches' => '/matches',
            'shortlist' => '/shortlist',
            default => '',
        };
        $detailBase = match ($tab) {
            'matches' => $listUrl . '/',
            'shortlist' => $listUrl . '/',
            default => $listUrl . '/applications/',
        };
        $filterQs = $shortlistTab
            ? $this->buildShortlistQuery($query, $shortlistFilter, $sort)
            : $this->buildFilterQuery($query, $statusFilter, $sort);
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
        if ($targetId !== null && $tab === 'applications') {
            $detailResult = $this->api->get(
                '/api/v1/recruiter/applications/' . $targetId . '?job_id=' . $jobId,
                $token
            );
            if (!$detailResult->isOk() || !is_array($detailResult->data)) {
                $this->handleApiError($detailResult);
                return;
            }
            $selectedDetail = $detailResult->data;
        } elseif ($targetId !== null && $shortlistTab) {
            $detailResult = $this->api->get($jobPath . '/shortlist/' . $targetId, $token);
            if (!$detailResult->isOk() || !is_array($detailResult->data)) {
                $this->handleApiError($detailResult);
                return;
            }
            $selectedDetail = $detailResult->data;
        }

        $savedState = $shortlistTab
            ? $selectedDetail
            : ($targetId !== null ? ($savedByTarget[$targetId] ?? null) : null);

        $currentReturnUrl = $targetId !== null
            ? $detailBase . $targetId . $filterQs
            : $listUrl . $filterQs;

        $confirmDelete = $shortlistTab && (($_GET['confirm_delete'] ?? '') === '1');
        $ids = array_keys($visible);
        $index = array_search($targetId, $ids, true);
        $titlePrefix = match ($tab) {
            'matches' => 'Tìm ứng viên — ',
            'shortlist' => 'Đã lưu — ',
            default => '',
        };
        View::render('review/workspace.php', [
            'pageTitle' => $titlePrefix . ($job['title'] ?? 'Xem hồ sơ'),
            'bodyClass' => $selectedId !== null ? 'reading' : '',
            'job' => $job,
            'tab' => $tab,
            'allCount' => count($items),
            'items' => $visible,
            'savedByTarget' => $savedByTarget,
            'savedState' => $savedState,
            'selectedId' => $targetId,
            'selectedDetail' => $selectedDetail,
            'confirmDelete' => $confirmDelete,
            'query' => $query,
            'statusFilter' => $statusFilter,
            'shortlistFilter' => $shortlistFilter,
            'sort' => $sort,
            'currentIndex' => $index === false ? null : $index,
            'prevId' => $index === false ? null : ($ids[$index - 1] ?? null),
            'nextId' => $index === false ? null : ($ids[$index + 1] ?? null),
            'listUrl' => $listUrl,
            'detailBase' => $detailBase,
            'filterQs' => $filterQs,
            'currentReturnUrl' => $currentReturnUrl,
        ]);
    }

    public function notifications(): void
    {
        $token = $this->requireToken();
        header('Cache-Control: private, no-store');

        $result = $this->api->get('/api/v1/recruiter/notifications', $token);
        if (!$result->isOk() || !is_array($result->data) || !array_is_list($result->data)) {
            $this->handleApiError($result);
            return;
        }

        View::render('notifications/index.php', [
            'pageTitle' => 'Thông báo',
            'notifications' => $result->data,
        ]);
    }

    public function emailDraft(int $jobId, int $applicationId): void
    {
        $token = $this->requireToken();
        header('Cache-Control: private, no-store');

        $jobResult = $this->api->get('/api/v1/recruiter/jobs/' . $jobId, $token);
        if (!$jobResult->isOk() || !is_array($jobResult->data)) {
            $this->handleApiError($jobResult);
            return;
        }

        $detailResult = $this->api->get(
            '/api/v1/recruiter/applications/' . $applicationId . '?job_id=' . $jobId,
            $token
        );
        if (!$detailResult->isOk() || !is_array($detailResult->data)) {
            $this->handleApiError($detailResult);
            return;
        }

        $requestedTemplate = is_string($_GET['template'] ?? null) ? trim($_GET['template']) : null;
        $draft = EmailDraft::build(
            $detailResult->data,
            $jobResult->data,
            Session::recruiter(),
            $requestedTemplate !== '' ? $requestedTemplate : null,
        );

        $defaultBack = "/jobs/$jobId/applications/$applicationId";
        $rawBack = is_string($_GET['back'] ?? null) ? trim($_GET['back']) : '';
        $backUrl = $this->validateJobReturnUrl($jobId, $rawBack, $defaultBack);

        View::render('review/email_draft.php', [
            'pageTitle' => 'Soạn thư — ' . ($detailResult->data['student_name'] ?: $detailResult->data['student_email']),
            'job' => $jobResult->data,
            'application' => $detailResult->data,
            'draft' => $draft,
            'backUrl' => $backUrl,
        ]);
    }

    public function exportCsv(int $jobId): void
    {
        $token = $this->requireToken();
        $jobResult = $this->api->get('/api/v1/recruiter/jobs/' . $jobId, $token);
        if (!$jobResult->isOk() || !is_array($jobResult->data)) {
            $this->handleApiError($jobResult);
            return;
        }
        $job = $jobResult->data;

        $listResult = $this->api->get('/api/v1/recruiter/applications?job_id=' . $jobId, $token);
        if (!$listResult->isOk() || !is_array($listResult->data) || !array_is_list($listResult->data)) {
            $this->handleApiError($listResult);
            return;
        }

        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
        if (!isset(View::applicationStatuses()[$statusFilter])) {
            $statusFilter = '';
        }
        $sort = is_string($_GET['sort'] ?? null) ? trim($_GET['sort']) : '';
        if (!isset(View::sortOptions('applications')[$sort])) {
            $sort = '';
        }

        $items = array_column($listResult->data, null, 'application_id');
        $visible = $this->sortItems(
            $this->filterItems($items, $query, $statusFilter, false),
            'applications',
            $sort
        );
        $csv = CsvExporter::buildApplicationsCsv($visible, $job);
        $filename = CsvExporter::safeFilename($jobId, (string) ($job['title'] ?? ''));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($csv));
        echo $csv;
    }

    public function toggleShortlist(int $jobId): void
    {
        $token = $this->requireToken();
        $returnUrl = $this->safeReturnUrl($jobId, "/jobs/$jobId/shortlist");
        $target = $this->extractCandidateTarget();
        $action = $this->postText('action');
        if ($target === null || !in_array($action, ['save', 'unsave'], true)) {
            Session::flash('error', 'Yêu cầu lưu hồ sơ không hợp lệ.');
            $this->redirect($returnUrl);
        }

        $save = $action === 'save';
        $payload = $target + ['is_shortlisted' => $save];
        $result = $this->api->put("/api/v1/recruiter/jobs/$jobId/shortlist", $payload, $token);
        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($result->kind === 'forbidden') {
                $this->handleApiError($result);
                return;
            }
            if ($result->statusCode === 404 || $result->statusCode === 409) {
                Session::flash('error', 'Hồ sơ hiện không khả dụng để cập nhật trạng thái lưu.');
                $this->redirect($returnUrl);
            }
            $this->handleApiError($result);
            return;
        }

        $deleted = is_array($result->data) && !empty($result->data['deleted']);
        if ($save) {
            Session::flash('success', 'Đã lưu hồ sơ vào danh sách ưu tiên.');
        } elseif ($deleted) {
            Session::flash('success', 'Đã bỏ lưu hồ sơ.');
            $returnUrl = $this->fallbackIfDeletedShortlistDetail($jobId, $returnUrl);
        } else {
            Session::flash('success', 'Đã bỏ lưu khỏi danh sách ưu tiên. Ghi chú nội bộ vẫn được giữ lại.');
        }
        $this->redirect($returnUrl);
    }

    public function savePrivateNote(int $jobId): void
    {
        $token = $this->requireToken();
        $returnUrl = $this->safeReturnUrl($jobId, "/jobs/$jobId/shortlist");
        $target = $this->extractCandidateTarget();
        if ($target === null) {
            Session::flash('error', 'Không xác định được hồ sơ để lưu ghi chú.');
            $this->redirect($returnUrl);
        }

        $clear = $this->postText('clear_note') === '1';
        $note = $clear ? '' : $this->postText('private_note');
        if (mb_strlen($note, 'UTF-8') > self::MAX_NOTE_LENGTH) {
            Session::flash('error', 'Ghi chú nội bộ không được vượt quá 2.000 ký tự.');
            $this->redirect($returnUrl);
        }

        $payload = $target + ['private_note' => $note === '' ? null : $note];
        $result = $this->api->put("/api/v1/recruiter/jobs/$jobId/shortlist", $payload, $token);
        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($result->kind === 'forbidden') {
                $this->handleApiError($result);
                return;
            }
            if ($result->statusCode === 404 || $result->statusCode === 409) {
                Session::flash('error', 'Hồ sơ không còn khả dụng để cập nhật ghi chú.');
                $this->redirect($returnUrl);
            }
            Session::flash('error', $result->errorMessage ?? 'Không thể lưu ghi chú nội bộ.');
            $this->redirect($returnUrl);
        }

        $deleted = is_array($result->data) && !empty($result->data['deleted']);
        if ($deleted) {
            Session::flash('success', 'Đã xóa ghi chú nội bộ.');
            $returnUrl = $this->fallbackIfDeletedShortlistDetail($jobId, $returnUrl);
        } elseif ($note === '') {
            Session::flash('success', 'Đã xóa ghi chú nội bộ.');
        } else {
            Session::flash('success', 'Đã lưu ghi chú nội bộ.');
        }
        $this->redirect($returnUrl);
    }

    public function deleteSavedState(int $jobId, int $stateId): void
    {
        $token = $this->requireToken();
        $detail = $this->api->get("/api/v1/recruiter/jobs/$jobId/shortlist/$stateId", $token);
        if (!$detail->isOk() || !is_array($detail->data)) {
            $this->handleApiError($detail);
            return;
        }

        $hasNote = is_string($detail->data['private_note'] ?? null) && trim($detail->data['private_note']) !== '';
        $confirmed = $this->postText('confirm_delete') === '1';
        if ($hasNote && !$confirmed) {
            Session::flash('info', 'Mục này có ghi chú nội bộ. Vui lòng xác nhận trước khi xóa vĩnh viễn.');
            $this->redirect("/jobs/$jobId/shortlist/$stateId?confirm_delete=1");
        }

        $result = $this->api->delete("/api/v1/recruiter/jobs/$jobId/shortlist/$stateId", $token);
        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($result->kind === 'forbidden' || $result->kind === 'not_found') {
                $this->handleApiError($result);
                return;
            }
            Session::flash('error', $result->errorMessage ?? 'Không thể xóa mục đã lưu.');
            $this->redirect("/jobs/$jobId/shortlist/$stateId");
        }

        Session::flash(
            'success',
            $hasNote
                ? 'Đã xóa mục và ghi chú nội bộ khỏi danh sách.'
                : 'Đã xóa mục khỏi danh sách.'
        );
        $this->redirect("/jobs/$jobId/shortlist");
    }

    public function invite(int $jobId): void
    {
        $token = $this->requireToken();
        $cvId = filter_var($_POST['cv_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$cvId || $cvId < 1) {
            Session::flash('error', 'Vui lòng chọn một hồ sơ để gửi lời mời.');
            $this->redirect("/jobs/$jobId/matches");
        }
        $message = $this->postText('message');
        $result = $this->api->post("/api/v1/recruiter/jobs/$jobId/invitations", [
            'cv_id' => $cvId,
            'message' => $message === '' ? null : $message,
        ], $token);
        if ($result->isOk()) {
            Session::flash('success', 'Đã gửi lời mời ứng tuyển.');
        } elseif ($result->statusCode === 409) {
            Session::flash('error', 'Không thể gửi thêm lời mời cho hồ sơ này. Vui lòng kiểm tra danh sách lời mời.');
        } elseif ($result->statusCode === 429) {
            Session::flash('error', 'Bạn đã đạt giới hạn lời mời đang chờ phản hồi.');
        } else {
            $this->handleApiError($result);
            return;
        }
        $this->redirect("/jobs/$jobId/invitations");
    }

    public function withdraw(int $jobId, int $invitationId): void
    {
        $token = $this->requireToken();
        // The API withdrawal route takes only an invitation ID. Verify its vacancy first.
        $list = $this->api->get("/api/v1/recruiter/jobs/$jobId/invitations", $token);
        if (!$list->isOk() || !is_array($list->data)) {
            $this->handleApiError($list);
            return;
        }
        if (!in_array($invitationId, array_column($list->data, 'id'), true)) {
            $this->handleApiError(new ApiResult('not_found', 404, null, 'Không tìm thấy lời mời trong tin này.'));
            return;
        }
        $result = $this->api->post("/api/v1/recruiter/invitations/$invitationId/withdraw", null, $token);
        if ($result->isOk()) {
            Session::flash('success', 'Đã thu hồi lời mời.');
        } elseif ($result->statusCode === 409) {
            Session::flash('error', 'Trạng thái đã thay đổi. Không thể thu hồi lời mời này.');
        } else {
            $this->handleApiError($result);
            return;
        }
        $this->redirect("/jobs/$jobId/invitations");
    }

    public function updateStatus(int $jobId, int $applicationId): void
    {
        $token = $this->requireToken();
        $nextStatus = $this->postText('status');
        $query = $this->postText('q');
        $statusFilter = $this->postText('filter_status');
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

        $payload = ['status' => $nextStatus];
        if ($nextStatus === 'interview') {
            $time = $this->postText('interview_time');
            $payload['interview_time'] = null;
            if ($time !== '') {
                $date = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $time)
                    ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, new DateTimeZone('Asia/Ho_Chi_Minh'))
                    : false;
                if (!$date || $date->format('Y-m-d\TH:i') !== $time) {
                    Session::flash('error', 'Ngày giờ phỏng vấn không hợp lệ.');
                    $this->redirect($returnUrl);
                }
                $payload['interview_time'] = $date->format(DATE_ATOM);
            }
            foreach (['interview_location', 'note'] as $field) {
                $value = $this->postText($field);
                $payload[$field] = $value === '' ? null : $value;
            }
        }
        $updateResult = $this->api->patch('/api/v1/applications/' . $applicationId . '/status', $payload, $token);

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

    private function extractCandidateTarget(): ?array
    {
        foreach (['state_id', 'application_id', 'cv_id'] as $field) {
            $value = filter_var($_POST[$field] ?? null, FILTER_VALIDATE_INT);
            if ($value !== false && $value > 0) {
                return [$field => $value];
            }
        }
        return null;
    }

    private function safeReturnUrl(int $jobId, string $fallback): string
    {
        return $this->validateJobReturnUrl($jobId, $this->postText('return_to'), $fallback);
    }

    private function validateJobReturnUrl(int $jobId, string $candidate, string $fallback): string
    {
        $pattern = '#^/jobs/' . $jobId . '(?:/(?:applications/\d+|matches(?:/\d+)?|shortlist(?:/\d+)?))?(?:\?[a-zA-Z0-9_=&%+\-.]*)?$#D';
        return preg_match($pattern, $candidate) === 1 ? $candidate : $fallback;
    }

    private function fallbackIfDeletedShortlistDetail(int $jobId, string $returnUrl): string
    {
        if (preg_match('#^/jobs/' . $jobId . '/shortlist/\d+(\?.*)?$#', $returnUrl, $matches)) {
            return "/jobs/$jobId/shortlist" . ($matches[1] ?? '');
        }
        return $returnUrl;
    }

    private function indexSavedStates(array $states, string $key): array
    {
        $indexed = [];
        foreach ($states as $state) {
            if (is_array($state) && isset($state[$key]) && is_int($state[$key])) {
                $indexed[$state[$key]] = $state;
            }
        }
        return $indexed;
    }

    private function postText(string $field): string
    {
        return is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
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
                if (!$this->matchesSearch(implode(' ', $fields), $needle)) {
                    continue;
                }
            }
            $visible[$id] = $item;
        }
        return $visible;
    }

    private function filterShortlistItems(array $items, string $query, string $filter): array
    {
        $needle = View::normalizeForSearch($query);
        $visible = [];
        foreach ($items as $id => $item) {
            $isShortlisted = !empty($item['is_shortlisted']);
            $stage = (string) ($item['stage'] ?? 'prospect');
            if ($filter === 'saved' && !$isShortlisted) {
                continue;
            }
            if ($filter === 'noted' && $isShortlisted) {
                continue;
            }
            if ($filter === 'applicant' && $stage !== 'applicant') {
                continue;
            }
            if ($filter === 'prospect' && $stage === 'applicant') {
                continue;
            }
            if ($needle !== '') {
                $fields = [
                    (string) ($item['candidate_name'] ?? ''),
                    (string) ($item['subtitle'] ?? ''),
                    (string) ($item['summary'] ?? ''),
                    (string) ($item['private_note'] ?? ''),
                ];
                if (!$this->matchesSearch(implode(' ', $fields), $needle)) {
                    continue;
                }
            }
            $visible[$id] = $item;
        }
        return $visible;
    }

    private function matchesSearch(string $haystack, string $needle): bool
    {
        $normalized = View::normalizeForSearch($haystack);
        // Short 1–2 character tokens (e.g. "AI", "Go", "TS") require word boundaries so "ai" does not match "Đại học".
        if (mb_strlen($needle, 'UTF-8') <= 2) {
            $escaped = preg_quote($needle, '/');
            $endBoundary = preg_match('/[\p{L}\p{N}]$/u', $needle) === 1 ? '(?![\p{L}\p{N}])' : '';
            return preg_match('/(?<![\p{L}\p{N}])' . $escaped . $endBoundary . '/u', $normalized) === 1;
        }
        return str_contains($normalized, $needle);
    }

    private function sortItems(array $items, string $tab, string $sort): array
    {
        if ($sort === '' || count($items) < 2) {
            return $items;
        }
        $keys = array_keys($items);
        $positions = array_flip($keys);
        $pairs = [];
        foreach ($items as $id => $item) {
            $pairs[] = [$id, $item];
        }
        usort($pairs, static function (array $a, array $b) use ($tab, $sort, $positions): int {
            [$idA, $itemA] = $a;
            [$idB, $itemB] = $b;
            $cmp = 0;
            if ($sort === 'name_asc') {
                $nameA = match ($tab) {
                    'matches' => (string) ($itemA['profile']['name'] ?? ''),
                    'shortlist' => (string) ($itemA['candidate_name'] ?? ''),
                    default => (string) ($itemA['student_name'] ?: ($itemA['student_email'] ?? '')),
                };
                $nameB = match ($tab) {
                    'matches' => (string) ($itemB['profile']['name'] ?? ''),
                    'shortlist' => (string) ($itemB['candidate_name'] ?? ''),
                    default => (string) ($itemB['student_name'] ?: ($itemB['student_email'] ?? '')),
                };
                $cmp = strcmp(View::normalizeForSearch($nameA), View::normalizeForSearch($nameB));
            } elseif ($tab === 'applications' && $sort === 'oldest') {
                $cmp = strcmp((string) ($itemA['applied_at'] ?? ''), (string) ($itemB['applied_at'] ?? ''));
            } elseif ($tab === 'applications' && $sort === 'cv_first') {
                $cmp = (!empty($itemB['has_cv_snapshot']) ? 1 : 0) <=> (!empty($itemA['has_cv_snapshot']) ? 1 : 0);
            } elseif ($tab === 'matches' && $sort === 'semantic') {
                $simA = is_numeric($itemA['semantic_similarity'] ?? null) ? (float) $itemA['semantic_similarity'] : -1.0;
                $simB = is_numeric($itemB['semantic_similarity'] ?? null) ? (float) $itemB['semantic_similarity'] : -1.0;
                $cmp = $simB <=> $simA;
            } elseif ($tab === 'shortlist' && $sort === 'updated') {
                $cmp = strcmp((string) ($itemB['updated_at'] ?? ''), (string) ($itemA['updated_at'] ?? ''));
            }
            return $cmp !== 0 ? $cmp : ($positions[$idA] <=> $positions[$idB]);
        });
        $sorted = [];
        foreach ($pairs as [$id, $item]) {
            $sorted[$id] = $item;
        }
        return $sorted;
    }

    private function buildFilterQuery(string $query, string $statusFilter, string $sort = ''): string
    {
        $params = [];
        if ($query !== '') {
            $params['q'] = $query;
        }
        if ($statusFilter !== '') {
            $params['status'] = $statusFilter;
        }
        if ($sort !== '') {
            $params['sort'] = $sort;
        }
        return $params === [] ? '' : '?' . http_build_query($params);
    }

    private function buildShortlistQuery(string $query, string $filter, string $sort = ''): string
    {
        $params = [];
        if ($query !== '') {
            $params['q'] = $query;
        }
        if ($filter !== '') {
            $params['filter'] = $filter;
        }
        if ($sort !== '') {
            $params['sort'] = $sort;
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
            'validation' => 422,
            default => 503,
        };
        View::render('error.php', [
            'pageTitle' => $httpCode === 503 ? 'Dịch vụ tạm thời gián đoạn' : 'Lỗi truy cập',
            'statusCode' => $httpCode,
            'message' => $result->errorMessage ?? 'Không thể tải dữ liệu lúc này.',
            'backUrl' => '/jobs',
            'backLabel' => 'Về danh sách tin',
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
