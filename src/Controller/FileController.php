<?php
namespace XkdPcp\Controller;

use XkdPcp\ApiException;
use XkdPcp\Auth;
use XkdPcp\Router;
use XkdPcp\Store;
use XkdPcp\Upload;

/** 文件接口：元数据 CRUD + multipart 上传 + 下载（契约与 Node 版一致） */
final class FileController {
    public static function list(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        return Router::json(200, ['files' => Store::listFilesApi($userId)]);
    }

    public static function create(array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $rec = Store::createFile($userId, $post);
        return Router::json(201, Store::stripPath($rec));
    }

    public static function update(array $params, array $post, array $server): array {
        [$userId] = Auth::requireUser($server);
        $rec = Store::updateFile($userId, (string) $params['id'], $post);
        if ($rec === null) {
            throw new ApiException('NOT_FOUND', 404);
        }
        return Router::json(200, Store::stripPath($rec));
    }

    public static function delete(array $params, array $server): array {
        [$userId] = Auth::requireUser($server);
        $rec = Store::findFile((string) $params['id'], $userId);
        if (!$rec) {
            throw new ApiException('NOT_FOUND', 404);
        }
        Store::deleteFile($userId, (string) $params['id']);
        Upload::remove($rec['path']);
        return Router::json(200, ['ok' => true]);
    }

    public static function upload(array $post, array $server, array $files): array {
        [$userId, $email] = Auth::requireUser($server);
        $file = $files['file'] ?? null;
        if (!is_array($file)) {
            throw new ApiException('NO_FILE', 400);
        }
        $file['title'] = (string) ($post['title'] ?? '');
        $file['category'] = (string) ($post['category'] ?? '');
        $file['author'] = $email;
        $meta = Upload::handle($userId, $file);
        $rec = Store::createFile($userId, $meta);
        return Router::json(201, Store::stripPath($rec));
    }

    public static function download(array $params, array $server): array {
        [$userId] = Auth::requireUser($server);
        $rec = Store::findFile((string) $params['id'], $userId);
        if (!$rec || $rec['path'] === '') {
            throw new ApiException('NOT_FOUND', 404);
        }
        $abs = Upload::absPath($rec['path']);
        if (!is_file($abs)) {
            throw new ApiException('NOT_FOUND', 404);
        }
        $name = rawurlencode($rec['title'] ?: 'download');
        return [
            200,
            [
                'Content-Type' => $rec['mime_type'] !== '' ? $rec['mime_type'] : 'application/octet-stream',
                'Content-Disposition' => "attachment; filename*=UTF-8''$name",
            ],
            file_get_contents($abs),
        ];
    }
}