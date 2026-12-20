<?php

declare(strict_types=1);

final class ApiResult
{
    public function __construct(
        public readonly string $kind,
        public readonly int $statusCode,
        public readonly mixed $data,
        public readonly ?string $errorMessage = null,
    ) {
    }

    public function isOk(): bool
    {
        return $this->kind === 'ok';
    }
}

final class ApiClient
{
    public function __construct(private readonly Config $config)
    {
    }

    public function get(string $path, ?string $token = null): ApiResult
    {
        return $this->request('GET', $path, null, $token);
    }

    public function post(string $path, ?array $payload, ?string $token = null): ApiResult
    {
        return $this->request('POST', $path, $payload, $token);
    }

    public function put(string $path, array $payload, ?string $token = null): ApiResult
    {
        return $this->request('PUT', $path, $payload, $token);
    }

    public function patch(string $path, array $payload, ?string $token = null): ApiResult
    {
        return $this->request('PATCH', $path, $payload, $token);
    }

    public function delete(string $path, ?string $token = null): ApiResult
    {
        return $this->request('DELETE', $path, null, $token);
    }

    private function request(
        string $method,
        string $path,
        ?array $payload,
        ?string $token,
    ): ApiResult {
        $url = $this->config->apiBaseUrl . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        if ($ch === false) {
            return new ApiResult('network_error', 0, null, 'Không thể khởi tạo kết nối tới máy chủ API.');
        }

        $headers = ['Accept: application/json'];
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->config->apiConnectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->config->apiTimeoutSeconds,
            CURLOPT_HTTPHEADER => $headers,
        ];

        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                curl_close($ch);
                return new ApiResult('validation', 400, null, 'Dữ liệu gửi lên không hợp lệ.');
            }
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_HTTPHEADER] = $headers;
            $options[CURLOPT_POSTFIELDS] = $encoded;
        }

        curl_setopt_array($ch, $options);
        $rawBody = curl_exec($ch);
        $curlErrNo = curl_errno($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrNo !== 0 || !is_string($rawBody)) {
            return new ApiResult(
                'network_error',
                0,
                null,
                'Không thể kết nối máy chủ dữ liệu. Vui lòng thử lại sau.'
            );
        }

        $decoded = $rawBody === '' ? null : json_decode($rawBody, true);
        if ($statusCode >= 200 && $statusCode < 300) {
            if ($rawBody !== '' && json_last_error() !== JSON_ERROR_NONE) {
                return new ApiResult('server_error', $statusCode, null, 'Phản hồi không hợp lệ. Vui lòng thử lại sau.');
            }
            return new ApiResult('ok', $statusCode, $decoded);
        }

        // API details may include submitted values. Only render local messages.
        [$kind, $message] = match ($statusCode) {
            401 => ['unauthorized', 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'],
            403 => ['forbidden', 'Bạn không có quyền truy cập mục này.'],
            404 => ['not_found', 'Không tìm thấy dữ liệu yêu cầu.'],
            400, 422 => ['validation', 'Dữ liệu chưa hợp lệ. Vui lòng kiểm tra lại.'],
            409 => ['conflict', 'Dữ liệu đã thay đổi. Vui lòng tải lại trang và thử lại.'],
            default => ['server_error', 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.'],
        };
        return new ApiResult($kind, $statusCode, $decoded, $message);
    }
}
