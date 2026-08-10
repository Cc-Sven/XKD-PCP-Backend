<?php
namespace XkdPcp\Controller;

use XkdPcp\ApiException;
use XkdPcp\Auth;
use XkdPcp\Jwt;
use XkdPcp\Mail;
use XkdPcp\Router;
use XkdPcp\Store;

/** 认证五端点：验证码 / 注册 / 登录 / 刷新 / 登出（契约与 Node 版一致） */
final class AuthController {
    private const EMAIL_RE = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/';

    public static function code(array $post): array {
        $email = self::normalizeEmail($post['email'] ?? '');
        if (!preg_match(self::EMAIL_RE, $email)) {
            throw new ApiException('INVALID_EMAIL');
        }
        $code = Mail::issueCode($email);
        return Router::json(200, ['ok' => true, 'devCode' => $code]);
    }

    public static function register(array $post): array {
        $email = self::normalizeEmail($post['email'] ?? '');
        $password = (string) ($post['password'] ?? '');
        $code = (string) ($post['code'] ?? '');
        if (!preg_match(self::EMAIL_RE, $email)) {
            throw new ApiException('INVALID_EMAIL');
        }
        if (strlen($password) < 6) {
            throw new ApiException('WEAK_PASSWORD');
        }
        if (!Mail::verifyCode($email, $code)) {
            throw new ApiException('INVALID_CODE');
        }
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $user = Store::createUser($email, $passwordHash); // EMAIL_EXISTS 由 Store 抛出
        return self::tokensResponse(201, $user);
    }

    public static function login(array $post): array {
        $email = self::normalizeEmail($post['email'] ?? '');
        $password = (string) ($post['password'] ?? '');
        $user = Store::findUserByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            // 统一错误码，防用户枚举
            throw new ApiException('INVALID_CREDENTIALS', 401);
        }
        return self::tokensResponse(200, $user);
    }

    public static function refresh(array $post): array {
        $refreshToken = (string) ($post['refreshToken'] ?? '');
        if ($refreshToken === '') {
            throw new ApiException('MISSING_TOKEN');
        }
        $payload = Jwt::verify($refreshToken, 'refresh');
        if ($payload === null || !isset($payload['sub'])) {
            throw new ApiException('INVALID_TOKEN', 401);
        }
        $stored = Store::findRefreshToken($refreshToken);
        if (!$stored || $stored['user_id'] !== $payload['sub']) {
            throw new ApiException('INVALID_TOKEN', 401);
        }
        $user = Store::findUserById($payload['sub']);
        if (!$user) {
            throw new ApiException('INVALID_TOKEN', 401);
        }
        // refresh 轮换：吊销旧 token 后签发新 token
        $nextRefresh = Jwt::sign($user['id'], $user['email'], 'refresh', Jwt::REFRESH_TTL);
        Store::revokeRefreshToken($refreshToken);
        Store::saveRefreshToken($nextRefresh, $user['id'], time() + Jwt::REFRESH_TTL);
        return Router::json(200, self::tokensBody($user, $nextRefresh));
    }

    public static function logout(array $post): array {
        $refreshToken = (string) ($post['refreshToken'] ?? '');
        if ($refreshToken !== '') {
            Store::revokeRefreshToken($refreshToken);
        }
        return Router::json(200, ['ok' => true]);
    }

    /** 注册/登录共用：签发双 token + refresh 入库 */
    private static function tokensResponse(int $status, array $user): array {
        $refreshToken = Jwt::sign($user['id'], $user['email'], 'refresh', Jwt::REFRESH_TTL);
        Store::saveRefreshToken($refreshToken, $user['id'], time() + Jwt::REFRESH_TTL);
        return Router::json($status, self::tokensBody($user, $refreshToken));
    }

    private static function tokensBody(array $user, string $refreshToken): array {
        return [
            'id' => $user['id'],
            'email' => $user['email'],
            'accessToken' => Jwt::sign($user['id'], $user['email'], 'access', Jwt::ACCESS_TTL),
            'refreshToken' => $refreshToken,
        ];
    }

    private static function normalizeEmail(mixed $value): string {
        return strtolower(trim((string) $value));
    }
}