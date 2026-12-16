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
        if (Session::isAuthenticated()) {
            $this->redirect('/jobs');
        }

        View::render('auth/login.php', [
            'pageTitle' => 'Đăng nhập nhà tuyển dụng',
            'email' => '',
            'error' => null,
        ]);
    }

    public function handleLogin(): void
    {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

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
            $error = $result->kind === 'unauthorized'
                ? 'Email hoặc mật khẩu không đúng.'
                : ($result->errorMessage ?? 'Không thể đăng nhập lúc này.');
            $status = $result->kind === 'unauthorized' ? 401 : 503;

            View::render('auth/login.php', [
                'pageTitle' => 'Đăng nhập nhà tuyển dụng',
                'email' => $email,
                'error' => $error,
            ], $status);
            return;
        }

        $data = is_array($result->data) ? $result->data : [];
        $token = isset($data['access_token']) && is_string($data['access_token'])
            ? $data['access_token']
            : '';
        $user = isset($data['user']) && is_array($data['user']) ? $data['user'] : [];

        if ($token === '') {
            View::render('auth/login.php', [
                'pageTitle' => 'Đăng nhập nhà tuyển dụng',
                'email' => $email,
                'error' => 'Phản hồi đăng nhập từ máy chủ không hợp lệ.',
            ], 502);
            return;
        }

        Session::login($token, $user);
        Session::flash('success', 'Đăng nhập thành công.');
        $this->redirect('/jobs');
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
