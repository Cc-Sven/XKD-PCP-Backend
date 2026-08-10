<?php
namespace XkdPcp\Controller;

use XkdPcp\ApiException;
use XkdPcp\Auth;
use XkdPcp\Router;
use XkdPcp\Store;

/** 应用接口：bootstrap / tasks CRUD / modules PUT / settings（契约与 Node 版一致） */
final class AppController {
    private const ALLOWED_MODULES = ['tasks', 'files', 'schedules', 'projects', 'knowledge', 'team', 'settings'];

    public static function bootstrap(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        return Router::json(200, ['modules' => Store::getBootstrap($userId)]);
    }

    // ---------- tasks ----------

    public static function listTasks(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        return Router::json(200, ['tasks' => Store::listTasks($userId)]);
    }

    public static function createTask(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $task = Store::createTask($userId, $post);
        return Router::json(201, $task);
    }

    public static function updateTask(array $params, array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $task = Store::updateTask($userId, (string) $params['id'], $post);
        if ($task === null) {
            throw new ApiException('NOT_FOUND', 404);
        }
        return Router::json(200, $task);
    }

    public static function deleteTask(array $params, array $server): array {
        [$userId] = Auth::requireUser($server);
        if (!Store::deleteTask($userId, (string) $params['id'])) {
            throw new ApiException('NOT_FOUND', 404);
        }
        return Router::json(200, ['ok' => true]);
    }

    // ---------- modules ----------

    public static function setModule(array $params, array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $name = (string) $params['name'];
        if (!in_array($name, self::ALLOWED_MODULES, true)) {
            throw new ApiException('INVALID_MODULE');
        }
        if ($name === 'files') {
            // files 模块权威存储在 files_meta：整体替换（保留已有上传记录的物理路径）
            Store::replaceFilesFromModule($userId, $post);
        } else {
            Store::setModule($userId, $name, $post);
        }
        return Router::json(200, ['ok' => true]);
    }

    // ---------- settings ----------

    public static function getSettings(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        return Router::json(200, ['settings' => Store::getSettings($userId)]);
    }

    public static function updateSettings(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $settings = Store::updateSettings($userId, $post);
        return Router::json(200, ['settings' => $settings]);
    }
}