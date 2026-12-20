<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Config.php';
require_once __DIR__ . '/../src/Session.php';
require_once __DIR__ . '/../src/ApiClient.php';
require_once __DIR__ . '/../src/CsvExporter.php';
require_once __DIR__ . '/../src/EmailDraft.php';
require_once __DIR__ . '/../src/View.php';
require_once __DIR__ . '/../src/AuthController.php';
require_once __DIR__ . '/../src/JobsController.php';
require_once __DIR__ . '/../src/ApplicationsController.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$config = new Config();
Session::start($config);
$api = new ApiClient($config);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = is_string($path) && $path !== '' ? rtrim($path, '/') : '/';
if ($path === '') {
    $path = '/';
}

if ($method === 'POST') {
    $submittedCsrf = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null;
    if (!Session::verifyCsrf($submittedCsrf)) {
        View::render('error.php', [
            'pageTitle' => 'Yêu cầu không hợp lệ',
            'statusCode' => 403,
            'message' => 'Mã bảo mật phiên (CSRF) không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.',
            'backUrl' => Session::isAuthenticated() ? '/jobs' : '/login',
            'backLabel' => Session::isAuthenticated() ? 'Quay lại Tin tuyển dụng' : 'Quay lại đăng nhập',
        ], 403);
        exit;
    }
}

$auth = new AuthController($api, $config);
$jobs = new JobsController($api, $config);
$applications = new ApplicationsController($api, $config);

if ($path === '/' && $method === 'GET') {
    header('Location: ' . (Session::isAuthenticated() ? '/jobs' : '/login'), true, 303);
    exit;
}

if (($path === '/login' || $path === '/register') && Session::isAuthenticated()) {
    header('Location: /jobs', true, 303);
    exit;
}

if ($path === '/login') {
    if ($method === 'GET') {
        $auth->showLogin();
        exit;
    }
    if ($method === 'POST') {
        $auth->handleLogin();
        exit;
    }
}

if ($path === '/register' && in_array($method, ['GET', 'POST'], true)) {
    $auth->register($method === 'POST');
    exit;
}

if ($path === '/company' && in_array($method, ['GET', 'POST'], true)) {
    $auth->company($method === 'POST');
    exit;
}

if ($path === '/notifications' && $method === 'GET') {
    $applications->notifications();
    exit;
}

if ($path === '/logout' && $method === 'POST') {
    $auth->handleLogout();
    exit;
}

if ($path === '/jobs' && $method === 'GET') {
    $jobs->index();
    exit;
}

if ($path === '/jobs/new') {
    if ($method === 'GET') {
        $jobs->createForm();
        exit;
    }
    if ($method === 'POST') {
        $jobs->create();
        exit;
    }
}

if (preg_match('#^/jobs/(\d+)/edit$#', $path, $matches)) {
    $jobId = (int) $matches[1];
    if ($method === 'GET') {
        $jobs->editForm($jobId);
        exit;
    }
    if ($method === 'POST') {
        $jobs->update($jobId);
        exit;
    }
}

if (preg_match('#^/jobs/(\d+)/status$#', $path, $matches) && $method === 'POST') {
    $jobs->toggleStatus((int) $matches[1]);
    exit;
}

if (preg_match('#^/jobs/(\d+)$#', $path, $matches) && $method === 'GET') {
    $applications->workspace((int) $matches[1], null);
    exit;
}

if (preg_match('#^/jobs/(\d+)/matches(?:/(\d+))?$#', $path, $matches) && $method === 'GET') {
    $applications->workspace((int) $matches[1], isset($matches[2]) ? (int) $matches[2] : null, 'matches');
    exit;
}

if (preg_match('#^/jobs/(\d+)/shortlist(?:/(\d+))?$#', $path, $matches)) {
    $jobId = (int) $matches[1];
    if ($method === 'GET') {
        $applications->workspace($jobId, isset($matches[2]) ? (int) $matches[2] : null, 'shortlist');
        exit;
    }
    if ($method === 'POST' && !isset($matches[2])) {
        $applications->toggleShortlist($jobId);
        exit;
    }
}

if (preg_match('#^/jobs/(\d+)/shortlist/(\d+)/delete$#', $path, $matches) && $method === 'POST') {
    $applications->deleteSavedState((int) $matches[1], (int) $matches[2]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/notes$#', $path, $matches) && $method === 'POST') {
    $applications->savePrivateNote((int) $matches[1]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/invitations$#', $path, $matches)) {
    if ($method === 'GET') {
        $applications->workspace((int) $matches[1], null, 'invitations');
        exit;
    }
    if ($method === 'POST') {
        $applications->invite((int) $matches[1]);
        exit;
    }
}

if (preg_match('#^/jobs/(\d+)/invitations/(\d+)/withdraw$#', $path, $matches) && $method === 'POST') {
    $applications->withdraw((int) $matches[1], (int) $matches[2]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/applications/export\.csv$#', $path, $matches) && $method === 'GET') {
    $applications->exportCsv((int) $matches[1]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/applications/(\d+)/email$#', $path, $matches) && $method === 'GET') {
    $applications->emailDraft((int) $matches[1], (int) $matches[2]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/applications/(\d+)$#', $path, $matches) && $method === 'GET') {
    $applications->workspace((int) $matches[1], (int) $matches[2]);
    exit;
}

if (preg_match('#^/jobs/(\d+)/applications/(\d+)/status$#', $path, $matches) && $method === 'POST') {
    $applications->updateStatus((int) $matches[1], (int) $matches[2]);
    exit;
}

View::render('error.php', [
    'pageTitle' => 'Không tìm thấy trang',
    'statusCode' => 404,
    'message' => 'Đường dẫn bạn truy cập không tồn tại.',
    'backUrl' => Session::isAuthenticated() ? '/jobs' : '/login',
    'backLabel' => Session::isAuthenticated() ? 'Quay lại Tin tuyển dụng' : 'Đăng nhập',
], 404);
