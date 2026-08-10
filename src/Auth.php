<?php
namespace XkdPcp;

/** 鉴权：从 server 数组中解析 Bearer access token，返回 [userId, email] */
final class Auth {
    public static function requireUser(array $server): array {
        $header = $server['HTTP_AUTHORIZATION'] ?? $server['Authorization'] ?? '';
        if (!str_starts_with($header, 'Bearer ')) {
            throw new ApiException('UNAUTHORIZED', 401);
        }
        $payload = Jwt::verify(substr($header, 7), 'access');
        if ($payload === null || !isset($payload['sub'])) {
            throw new ApiException('UNAUTHORIZED', 401);
        }
        return [(string) $payload['sub'], (string) ($payload['email'] ?? '')];
    }
}