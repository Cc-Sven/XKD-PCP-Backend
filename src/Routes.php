<?php
namespace XkdPcp;

use XkdPcp\Controller\AppController;
use XkdPcp\Controller\AuthController;
use XkdPcp\Controller\FileController;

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

        // 应用接口（Task 4）
        Router::register('GET', '/api/bootstrap', fn($p, $post, $server) => AppController::bootstrap($post, $server));
        Router::register('GET', '/api/tasks', fn($p, $post, $server) => AppController::listTasks($post, $server));
        Router::register('POST', '/api/tasks', fn($p, $post, $server) => AppController::createTask($post, $server));
        Router::register('PATCH', '/api/tasks/:id', fn($p, $post, $server) => AppController::updateTask($p, $post, $server));
        Router::register('DELETE', '/api/tasks/:id', fn($p, $post, $server) => AppController::deleteTask($p, $server));
        Router::register('PUT', '/api/modules/:name', fn($p, $post, $server) => AppController::setModule($p, $post, $server));
        Router::register('GET', '/api/settings', fn($p, $post, $server) => AppController::getSettings($post, $server));
        Router::register('PATCH', '/api/settings', fn($p, $post, $server) => AppController::updateSettings($post, $server));

        // 文件接口（Task 5）
        Router::register('GET', '/api/files', fn($p, $post, $server) => FileController::list($post, $server));
        Router::register('POST', '/api/files', fn($p, $post, $server) => FileController::create($post, $server));
        Router::register('POST', '/api/files/upload', fn($p, $post, $server, $files) => FileController::upload($post, $server, $files));
        Router::register('PATCH', '/api/files/:id', fn($p, $post, $server) => FileController::update($p, $post, $server));
        Router::register('DELETE', '/api/files/:id', fn($p, $post, $server) => FileController::delete($p, $server));
        Router::register('GET', '/api/files/:id/download', fn($p, $post, $server) => FileController::download($p, $server));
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