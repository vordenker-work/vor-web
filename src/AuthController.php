<?php

declare(strict_types=1);

final class AuthController
{
    public function __construct(
        private readonly ApiClient $api,
        private readonly Config $config,
    ) {
    }

    public function showLogin(): void
    {
        View::render('auth/login.php', [
            'pageTitle' => 'Đăng nhập nhà tuyển dụng',
            'email' => '',
            'error' => null,
        ]);
    }

    public function handleLogin(): void
    {
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if ($email === '' || $password === '') {
            View::render('auth/login.php', [
                'pageTitle' => 'Đăng nhập nhà tuyển dụng',
                'email' => $email,
                'error' => 'Vui lòng nhập đầy đủ email và mật khẩu.',
            ], 422);
            return;
        }

        $result = $this->api->post('/api/v1/recruiters/login', [
            'email' => $email,
            'password' => $password,
        ]);

        if (!$result->isOk()) {
            [$status, $error] = match ($result->kind) {
                'unauthorized' => [401, 'Email hoặc mật khẩu không đúng.'],
                'validation' => [422, 'Vui lòng kiểm tra lại email và mật khẩu.'],
                default => [503, 'Không thể đăng nhập lúc này. Vui lòng thử lại sau.'],
            };

            View::render('auth/login.php', [
                'pageTitle' => 'Đăng nhập nhà tuyển dụng',
                'email' => $email,
                'error' => $error,
            ], $status);
            return;
        }

        $this->signIn($result, 'Đăng nhập thành công.');
    }

    public function register(bool $submitted): void
    {
        if (!$submitted) {
            $this->accountForm(true);
            return;
        }

        [$values, $errors] = $this->readProfile();
        $values['email'] = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Vui lòng nhập địa chỉ email hợp lệ.';
        }
        // The current API uses bcrypt. Reject input that would be silently truncated.
        if (!mb_check_encoding($password, 'UTF-8') || str_contains($password, "\0")) {
            $errors['password'] = 'Mật khẩu chứa ký tự không hợp lệ.';
        } elseif (mb_strlen($password, 'UTF-8') < 8 || trim($password) === '') {
            $errors['password'] = 'Mật khẩu cần ít nhất 8 ký tự.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'Mật khẩu vượt quá 72 byte. Vui lòng dùng mật khẩu ngắn hơn.';
        }
        if ($errors) {
            $this->accountForm(true, $values, $errors, 422);
            return;
        }

        $result = $this->api->post('/api/v1/recruiters/register', $values + ['password' => $password]);
        if ($result->statusCode === 409) {
            $this->accountForm(true, $values, ['email' => 'Email này đã được đăng ký.'], 409);
        } elseif ($result->kind === 'validation') {
            // Map field names only. The API's validation details can include submitted values.
            $details = $result->data['detail'] ?? null;
            foreach (is_array($details) ? $details : [] as $issue) {
                $key = $issue['loc'][1] ?? null;
                if (is_string($key) && (isset($values[$key]) || $key === 'password')) {
                    $errors[$key] = $key === 'email'
                        ? 'Vui lòng nhập địa chỉ email hợp lệ.'
                        : 'Vui lòng kiểm tra lại trường này.';
                }
            }
            $this->accountForm(true, $values, $errors, 422);
        } elseif (!$result->isOk()) {
            $this->accountForm(true, $values, [], 503);
        } else {
            $this->signIn($result, 'Đã tạo tài khoản nhà tuyển dụng.');
        }
    }

    public function company(bool $submitted): void
    {
        $token = Session::accessToken();
        if ($token === null) {
            $this->redirect('/login');
        }
        $result = $this->api->get('/api/v1/recruiters/me', $token);
        if (!$result->isOk()
            || !isset($result->data['id'], $result->data['email'], $result->data['bio'], $result->data['skills'])) {
            $this->profileError($result);
            return;
        }
        $current = $result->data;
        Session::updateRecruiter($current);
        if (!$submitted) {
            $this->accountForm(false, $current);
            return;
        }

        [$values, $errors] = $this->readProfile($current);
        if ($errors) {
            $this->accountForm(false, $values, $errors, 422);
            return;
        }

        // PUT replaces these two fields even when omitted. Never trust hidden form values for them.
        $result = $this->api->put('/api/v1/recruiters/me', $values + [
            'bio' => $current['bio'],
            'skills' => $current['skills'],
        ], $token);
        if ($result->kind === 'unauthorized') {
            $this->profileError($result);
            return;
        }
        if (!$result->isOk() || ($result->data['user']['id'] ?? null) !== $current['id']
            || !isset($result->data['user']['email'])) {
            $this->accountForm(false, $values, [], $result->kind === 'validation' ? 422 : 503);
            return;
        }
        Session::updateRecruiter($result->data['user']);
        Session::flash('success', 'Đã lưu hồ sơ công ty.');
        $this->redirect('/company');
    }

    private function readProfile(array $current = []): array
    {
        $values = [];
        $errors = [];
        foreach (['name', 'title', 'company_name', 'company_location', 'company_website'] as $key) {
            $required = in_array($key, ['name', 'title'], true);
            $raw = $_POST[$key] ?? ($required ? '' : ($current[$key] ?? ''));
            $text = is_string($raw) ? trim($raw) : '';
            $values[$key] = $text;
            $length = mb_strlen($text, 'UTF-8');
            if (!is_string($raw) || !mb_check_encoding($text, 'UTF-8')) {
                $errors[$key] = 'Dữ liệu không hợp lệ.';
            } elseif ($length > 255) {
                $errors[$key] = 'Vui lòng nhập tối đa 255 ký tự.';
            } elseif ($length < 2 && ($text !== '' || $required)) {
                $errors[$key] = 'Vui lòng nhập ít nhất 2 ký tự.';
            }
        }
        $website = $values['company_website'];
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['https', 'http'], true)
            || parse_url($website, PHP_URL_USER) !== null)) {
            $errors['company_website'] = 'Vui lòng nhập đường dẫn bắt đầu bằng https:// hoặc http://.';
        }
        return [$values, $errors];
    }

    private function accountForm(bool $registering, array $values = [], array $errors = [], int $status = 200): void
    {
        View::render('auth/account.php', [
            'pageTitle' => $registering ? 'Đăng ký nhà tuyển dụng' : 'Hồ sơ công ty',
            'registering' => $registering,
            'values' => $values,
            'errors' => $errors,
            'email' => Session::recruiter()['email'] ?? '',
            'status' => $status,
        ], $status);
    }

    private function signIn(ApiResult $result, string $message): void
    {
        $token = $result->data['access_token'] ?? null;
        $user = $result->data['user'] ?? null;
        if (!is_string($token) || $token === '' || !isset($user['id'], $user['email'])) {
            View::render('auth/login.php', [
                'pageTitle' => 'Đăng nhập nhà tuyển dụng',
                'email' => '',
                'error' => 'Không thể xác nhận phiên đăng nhập. Vui lòng đăng nhập lại.',
            ], 502);
            return;
        }
        Session::login($token, $user);
        Session::flash('success', $message);
        $this->redirect('/jobs');
    }

    private function profileError(ApiResult $result): void
    {
        if ($result->kind === 'unauthorized') {
            Session::logout($this->config);
            Session::start($this->config);
            Session::flash('error', 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
            $this->redirect('/login');
        }
        View::render('error.php', [
            'pageTitle' => 'Không thể tải hồ sơ công ty',
            'statusCode' => 503,
            'message' => 'Vui lòng thử lại sau.',
            'backUrl' => '/jobs',
            'backLabel' => 'Quay lại Tin tuyển dụng',
        ], 503);
    }

    public function handleLogout(): void
    {
        Session::logout($this->config);
        Session::start($this->config);
        Session::flash('info', 'Bạn đã đăng xuất.');
        $this->redirect('/login');
    }

    private function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }
}
