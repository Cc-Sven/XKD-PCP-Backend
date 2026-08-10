<?php
namespace XkdPcp;

use XkdPcp\Controller\AuthController;

/** 路由注册中心：所有 API 路由在此集中登记，便于维护与对照文档 */
final class Routes {
    public static function register(): void {
        // 健康检查（Task 1）
        Router::register('GET', '/api/health', fn() => self::health());

        // 认证五端点（Task 3）
        Router::register('POST', '/api/auth/code', fn($p, $post) => AuthController::code($post));
        Router::register('POST', '/api/auth/register', fn($p, $post) => AuthController::register($post));
        Router::register('POST', '/api/auth/login', fn($p, $post) => AuthController::login($post));
        Router::register('POST', '/api/auth/refresh', fn($p, $post) => AuthController::refresh($post));
        Router::register('POST', '/api/auth/logout', fn($p, $post) => AuthController::logout($post));
    }

    private static function health(): array {
        $db = 'error';
        try {
            Db::pdo()->query('SELECT 1');
            $db = 'mysql';
        } catch (\Throwable) {
            // 数据库不可用时 health 仍返回 200，仅 db 字段标记 error
        }
        return Router::json(200, [
            'status' => 'ok',
            'service' => 'xkd-pcp-backend',
            'version' => '0.1.0',
            'db' => $db,
            'uptimeSeconds' => (int) round(microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? time())),
            'now' => gmdate('c'),
        ]);
    }
}