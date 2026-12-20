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

        $decoded = null;
        if ($rawBody !== '') {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new ApiResult(
                    'server_error',
                    $statusCode,
                    null,
                    'Máy chủ API trả về phản hồi không đúng định dạng.'
                );
            }
        }

        if ($statusCode >= 200 && $statusCode < 300) {
            return new ApiResult('ok', $statusCode, $decoded, null);
        }

        $detail = $this->extractDetail($decoded);

        if ($statusCode === 401) {
            return new ApiResult('unauthorized', 401, $decoded, $detail ?? 'Phiên đăng nhập không hợp lệ hoặc đã hết hạn.');
        }
        if ($statusCode === 403) {
            return new ApiResult('forbidden', 403, $decoded, $detail ?? 'Bạn không có quyền truy cập mục này.');
        }
        if ($statusCode === 404) {
            return new ApiResult('not_found', 404, $decoded, $detail ?? 'Không tìm thấy dữ liệu yêu cầu.');
        }
        if ($statusCode === 400 || $statusCode === 422) {
            return new ApiResult('validation', $statusCode, $decoded, $detail ?? 'Dữ liệu chưa hợp lệ. Vui lòng kiểm tra lại.');
        }

        return new ApiResult(
            'server_error',
            $statusCode,
            $decoded,
            $detail ?? 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.'
        );
    }

    private function extractDetail(mixed $decoded): ?string
    {
        if (!is_array($decoded) || !array_key_exists('detail', $decoded)) {
            return null;
        }

        $detail = $decoded['detail'];
        if (is_string($detail) && trim($detail) !== '') {
            return trim($detail);
        }

        if (is_array($detail)) {
            $messages = [];
            foreach ($detail as $item) {
                if (is_array($item) && isset($item['msg']) && is_string($item['msg'])) {
                    $field = '';
                    if (isset($item['loc']) && is_array($item['loc'])) {
                        $last = end($item['loc']);
                        if (is_string($last) && $last !== 'body') {
                            $field = $last . ': ';
                        }
                    }
                    $messages[] = $field . $item['msg'];
                }
            }
            if ($messages !== []) {
                return implode('; ', $messages);
            }
        }

        return null;
    }
}
