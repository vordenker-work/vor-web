<?php

declare(strict_types=1);

final class JobsController
{
    public function __construct(
        private readonly ApiClient $api,
        private readonly Config $config,
    ) {
    }

    public function index(): void
    {
        $token = $this->requireToken();
        $result = $this->api->get('/api/v1/recruiter/jobs', $token);
        if (!$result->isOk()) {
            $this->handleApiError($result);
            return;
        }

        $jobs = is_array($result->data) ? $result->data : [];
        View::render('jobs/index.php', [
            'pageTitle' => 'Tin tuyển dụng',
            'jobs' => $jobs,
        ]);
    }

    public function createForm(): void
    {
        $token = $this->requireToken();
        $recruiter = Session::recruiter() ?? [];

        $defaultCompany = trim((string) ($recruiter['company_name'] ?? ''));
        $defaultLocation = trim((string) ($recruiter['company_location'] ?? ''));

        if ($defaultCompany === '') {
            $recent = $this->api->get('/api/v1/recruiter/jobs', $token);
            if ($recent->isOk() && is_array($recent->data) && isset($recent->data[0]['company'])) {
                $defaultCompany = (string) $recent->data[0]['company'];
            }
        }

        View::render('jobs/form.php', [
            'pageTitle' => 'Đăng tin tuyển dụng',
            'mode' => 'create',
            'actionUrl' => '/jobs/new',
            'cancelUrl' => '/jobs',
            'values' => [
                'title' => '',
                'company' => $defaultCompany,
                'location' => $defaultLocation,
                'salary' => '',
                'skills' => '',
                'gpa' => '',
                'languages' => '',
                'other_reqs' => '',
                'description' => '',
            ],
            'errors' => [],
            'formError' => null,
        ]);
    }

    public function create(): void
    {
        $token = $this->requireToken();
        $values = $this->readFormValues();
        $errors = $this->validate($values);

        if ($errors !== []) {
            View::render('jobs/form.php', [
                'pageTitle' => 'Đăng tin tuyển dụng',
                'mode' => 'create',
                'actionUrl' => '/jobs/new',
                'cancelUrl' => '/jobs',
                'values' => $values,
                'errors' => $errors,
                'formError' => 'Vui lòng kiểm tra lại các trường đánh dấu lỗi.',
            ], 422);
            return;
        }

        $result = $this->api->post('/api/v1/jobs', $this->toApiPayload($values), $token);
        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            View::render('jobs/form.php', [
                'pageTitle' => 'Đăng tin tuyển dụng',
                'mode' => 'create',
                'actionUrl' => '/jobs/new',
                'cancelUrl' => '/jobs',
                'values' => $values,
                'errors' => [],
                'formError' => $result->errorMessage ?? 'Không thể đăng tin lúc này.',
            ], $result->kind === 'validation' ? 422 : 503);
            return;
        }

        $jobId = isset($result->data['job']['id']) ? (int) $result->data['job']['id'] : 0;
        Session::flash('success', 'Đã đăng tin tuyển dụng.');
        $this->redirect($jobId > 0 ? '/jobs/' . $jobId : '/jobs');
    }

    public function editForm(int $jobId): void
    {
        $token = $this->requireToken();
        $result = $this->api->get('/api/v1/recruiter/jobs/' . $jobId, $token);
        if (!$result->isOk()) {
            $this->handleApiError($result);
            return;
        }

        $job = is_array($result->data) ? $result->data : [];
        $skillsList = isset($job['skills']) && is_array($job['skills']) ? $job['skills'] : [];

        View::render('jobs/form.php', [
            'pageTitle' => 'Sửa tin tuyển dụng',
            'mode' => 'edit',
            'actionUrl' => '/jobs/' . $jobId . '/edit',
            'cancelUrl' => '/jobs/' . $jobId,
            'values' => [
                'title' => (string) ($job['title'] ?? ''),
                'company' => (string) ($job['company'] ?? ''),
                'location' => (string) ($job['location'] ?? ''),
                'salary' => (string) ($job['salary'] ?? ''),
                'skills' => implode(', ', $skillsList),
                'gpa' => (string) ($job['gpa'] ?? ''),
                'languages' => (string) ($job['languages'] ?? ''),
                'other_reqs' => (string) ($job['other_reqs'] ?? ''),
                'description' => (string) ($job['description'] ?? ''),
            ],
            'errors' => [],
            'formError' => null,
        ]);
    }

    public function update(int $jobId): void
    {
        $token = $this->requireToken();
        $values = $this->readFormValues();
        $errors = $this->validate($values);

        if ($errors !== []) {
            View::render('jobs/form.php', [
                'pageTitle' => 'Sửa tin tuyển dụng',
                'mode' => 'edit',
                'actionUrl' => '/jobs/' . $jobId . '/edit',
                'cancelUrl' => '/jobs/' . $jobId,
                'values' => $values,
                'errors' => $errors,
                'formError' => 'Vui lòng kiểm tra lại các trường đánh dấu lỗi.',
            ], 422);
            return;
        }

        $result = $this->api->put('/api/v1/jobs/' . $jobId, $this->toApiPayload($values), $token);
        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($result->kind === 'forbidden' || $result->kind === 'not_found') {
                $this->handleApiError($result);
                return;
            }
            View::render('jobs/form.php', [
                'pageTitle' => 'Sửa tin tuyển dụng',
                'mode' => 'edit',
                'actionUrl' => '/jobs/' . $jobId . '/edit',
                'cancelUrl' => '/jobs/' . $jobId,
                'values' => $values,
                'errors' => [],
                'formError' => $result->errorMessage ?? 'Không thể lưu thay đổi lúc này.',
            ], $result->kind === 'validation' ? 422 : 503);
            return;
        }

        Session::flash('success', 'Đã lưu thay đổi tin tuyển dụng.');
        $this->redirect('/jobs/' . $jobId);
    }

    public function toggleStatus(int $jobId): void
    {
        $token = $this->requireToken();
        $nextStatus = (string) ($_POST['status'] ?? '');
        if (!in_array($nextStatus, ['active', 'closed'], true)) {
            Session::flash('error', 'Trạng thái tin tuyển dụng không hợp lệ.');
            $this->redirect('/jobs/' . $jobId);
        }

        $result = $this->api->patch('/api/v1/jobs/' . $jobId . '/status', [
            'status' => $nextStatus,
        ], $token);

        if (!$result->isOk()) {
            if ($result->kind === 'unauthorized') {
                $this->expireSessionAndRedirect();
            }
            if ($result->kind === 'forbidden' || $result->kind === 'not_found') {
                $this->handleApiError($result);
                return;
            }
            Session::flash('error', $result->errorMessage ?? 'Không thể cập nhật trạng thái tin.');
            $this->redirect('/jobs/' . $jobId);
        }

        $label = $nextStatus === 'closed'
            ? 'Đã đóng tin tuyển dụng. Hồ sơ đã nộp vẫn được giữ lại để xem.'
            : 'Đã mở lại tin tuyển dụng.';
        Session::flash('success', $label);
        $this->redirect('/jobs/' . $jobId);
    }

    private function readFormValues(): array
    {
        return [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'company' => trim((string) ($_POST['company'] ?? '')),
            'location' => trim((string) ($_POST['location'] ?? '')),
            'salary' => trim((string) ($_POST['salary'] ?? '')),
            'skills' => trim((string) ($_POST['skills'] ?? '')),
            'gpa' => trim((string) ($_POST['gpa'] ?? '')),
            'languages' => trim((string) ($_POST['languages'] ?? '')),
            'other_reqs' => trim((string) ($_POST['other_reqs'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
        ];
    }

    private function validate(array $values): array
    {
        $errors = [];
        if (mb_strlen($values['title'], 'UTF-8') < 3) {
            $errors['title'] = 'Tên vị trí cần ít nhất 3 ký tự.';
        }
        if (mb_strlen($values['company'], 'UTF-8') < 2) {
            $errors['company'] = 'Tên công ty cần ít nhất 2 ký tự.';
        }
        if ($values['salary'] === '') {
            $errors['salary'] = 'Vui lòng nhập mức lương hoặc trợ cấp (ví dụ: 4–6 triệu ₫/tháng).';
        }
        if (mb_strlen($values['location'], 'UTF-8') < 2) {
            $errors['location'] = 'Vui lòng nhập địa điểm làm việc.';
        }
        if (mb_strlen($values['description'], 'UTF-8') < 10) {
            $errors['description'] = 'Mô tả công việc cần ít nhất 10 ký tự.';
        }
        return $errors;
    }

    private function toApiPayload(array $values): array
    {
        $skills = [];
        foreach (explode(',', $values['skills']) as $item) {
            $trimmed = trim($item);
            if ($trimmed !== '') {
                $skills[] = $trimmed;
            }
        }

        return [
            'title' => $values['title'],
            'company' => $values['company'],
            'location' => $values['location'],
            'salary' => $values['salary'],
            'skills' => $skills,
            'gpa' => $values['gpa'],
            'languages' => $values['languages'],
            'other_reqs' => $values['other_reqs'],
            'description' => $values['description'],
        ];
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
