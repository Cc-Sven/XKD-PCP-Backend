<?php
namespace XkdPcp;

use PDO;

/** 数据访问层：用户 / refresh token / 验证码 / 模块 JSON / 文件元数据 */
final class Store {
    /** 生成 UUID v4 */
    public static function uuid(): string {
        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)),
            bin2hex(random_bytes(2)), bin2hex(random_bytes(6))
        );
    }

    public static function jsonEncode(mixed $data): string {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ---------- 用户 ----------

    public static function findUserByEmail(string $email): ?array {
        $stmt = Db::pdo()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findUserById(string $id): ?array {
        $stmt = Db::pdo()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** 创建用户并初始化 6 大 JSON 模块（与 Node 版一致：新用户自带演示数据） */
    public static function createUser(string $email, string $passwordHash): array {
        $pdo = Db::pdo();
        $id = self::uuid();
        $stmt = $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (?, ?, ?)');
        try {
            $stmt->execute([$id, $email, $passwordHash]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('EMAIL_EXISTS', 409);
            }
            throw $e;
        }
        $stmt = $pdo->prepare('INSERT INTO user_modules (user_id, module_name, data) VALUES (?, ?, ?)');
        foreach (Seed::buildSeedModules() as $name => $data) {
            $stmt->execute([$id, $name, self::jsonEncode($data)]);
        }
        // 新用户自带种子文件元数据（与 Node 版一致）
        foreach (Seed::seedFiles() as $rec) {
            self::createFile($id, $rec);
        }
        return ['id' => $id, 'email' => $email, 'password_hash' => $passwordHash];
    }

    // ---------- refresh token ----------

    public static function saveRefreshToken(string $token, string $userId, int $expiresAtTs): void {
        $stmt = Db::pdo()->prepare('INSERT INTO refresh_tokens (token, user_id, expires_at) VALUES (?, ?, ?)');
        $stmt->execute([$token, $userId, date('Y-m-d H:i:s', $expiresAtTs)]);
    }

    public static function findRefreshToken(string $token): ?array {
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM refresh_tokens WHERE token = ?');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if (strtotime($row['expires_at']) < time()) {
            self::revokeRefreshToken($token);
            return null;
        }
        return $row;
    }

    public static function revokeRefreshToken(string $token): void {
        $stmt = Db::pdo()->prepare('DELETE FROM refresh_tokens WHERE token = ?');
        $stmt->execute([$token]);
    }

    // ---------- 模块 JSON ----------

    public static function getModule(string $userId, string $name): mixed {
        $stmt = Db::pdo()->prepare('SELECT data FROM user_modules WHERE user_id = ? AND module_name = ?');
        $stmt->execute([$userId, $name]);
        $data = $stmt->fetchColumn();
        return $data === false ? null : json_decode($data, true);
    }

    public static function setModule(string $userId, string $name, mixed $data): void {
        $stmt = Db::pdo()->prepare(
            'INSERT INTO user_modules (user_id, module_name, data) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data)'
        );
        $stmt->execute([$userId, $name, self::jsonEncode($data)]);
    }

    /** bootstrap 水合：6 个 JSON 模块 + files（权威存储于 files_meta） */
    public static function getBootstrap(string $userId): array {
        $modules = [];
        $stmt = Db::pdo()->prepare('SELECT module_name, data FROM user_modules WHERE user_id = ?');
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $row) {
            $modules[$row['module_name']] = json_decode($row['data'], true);
        }
        $modules['files'] = self::listFilesApi($userId);
        return $modules;
    }

    // ---------- tasks（存于 user_modules['tasks'] JSON，与 Node 版一致） ----------

    public static function listTasks(string $userId): array {
        $tasks = self::getModule($userId, 'tasks');
        return is_array($tasks) ? $tasks : [];
    }

    public static function createTask(string $userId, array $data): array {
        $tasks = self::listTasks($userId);
        $task = array_merge(['id' => 'XKD-' . time(), 'status' => '进行中'], $data);
        array_unshift($tasks, $task);
        self::setModule($userId, 'tasks', $tasks);
        return $task;
    }

    public static function updateTask(string $userId, string $taskId, array $updates): ?array {
        $tasks = self::listTasks($userId);
        foreach ($tasks as $i => $task) {
            if (($task['id'] ?? null) === $taskId) {
                $tasks[$i] = array_merge($task, $updates);
                self::setModule($userId, 'tasks', $tasks);
                return $tasks[$i];
            }
        }
        return null;
    }

    public static function deleteTask(string $userId, string $taskId): bool {
        $tasks = self::listTasks($userId);
        $before = count($tasks);
        $tasks = array_values(array_filter($tasks, fn($task) => ($task['id'] ?? null) !== $taskId));
        if (count($tasks) === $before) {
            return false;
        }
        self::setModule($userId, 'tasks', $tasks);
        return true;
    }

    // ---------- settings（存于 user_modules['settings'] JSON） ----------

    public static function getSettings(string $userId): array {
        $settings = self::getModule($userId, 'settings');
        return is_array($settings) ? $settings : [];
    }

    public static function updateSettings(string $userId, array $patch): array {
        $merged = array_merge(self::getSettings($userId), $patch);
        self::setModule($userId, 'settings', $merged);
        return $merged;
    }

    // ---------- files（权威存储于 files_meta 表，便于 phpMyAdmin 可视化与批处理） ----------

    /** API 视图：不含 path 字段（与 Node 版 stripPath 一致）；兼容 DB 行与控制器返回值 */
    public static function stripPath(array $row): array {
        $tagsRaw = $row['tags'] ?? null;
        $tags = is_array($tagsRaw) ? $tagsRaw : (is_string($tagsRaw) && $tagsRaw !== '' ? (json_decode($tagsRaw, true) ?: []) : []);
        $api = [
            'id' => $row['id'],
            'title' => $row['title'],
            'category' => $row['category'],
            'size' => $row['size'],
            'author' => $row['author'],
            'updatedAt' => $row['updated_at'] ?? $row['updatedAt'] ?? '',
            'tags' => $tags,
        ];
        $mime = $row['mime_type'] ?? $row['mimeType'] ?? '';
        if ($mime !== '') {
            $api['mimeType'] = $mime;
        }
        return $api;
    }

    public static function listFilesApi(string $userId): array {
        $stmt = Db::pdo()->prepare('SELECT * FROM files_meta WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return array_map(fn($row) => self::stripPath($row), $stmt->fetchAll());
    }

    /** 原始文件记录（含 path 列，供上传/下载与 files 模块整体替换使用） */
    public static function listFilesRaw(string $userId): array {
        $stmt = Db::pdo()->prepare('SELECT * FROM files_meta WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function findFile(string $fileId, string $userId): ?array {
        $stmt = Db::pdo()->prepare('SELECT * FROM files_meta WHERE id = ? AND user_id = ?');
        $stmt->execute([$fileId, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function createFile(string $userId, array $data): array {
        $id = (string) ($data['id'] ?? 'doc-' . time());
        $rec = [
            'id' => $id,
            'title' => (string) ($data['title'] ?? '未命名文件'),
            'category' => (string) ($data['category'] ?? ''),
            'size' => (string) ($data['size'] ?? ''),
            'author' => (string) ($data['author'] ?? ''),
            'updatedAt' => (string) ($data['updatedAt'] ?? date('Y-m-d H:i')),
            'tags' => $data['tags'] ?? [],
            'path' => (string) ($data['path'] ?? ''),
            'mimeType' => (string) ($data['mimeType'] ?? ''),
        ];
        $stmt = Db::pdo()->prepare(
            'INSERT INTO files_meta (id, user_id, title, category, size, author, updated_at, tags, mime_type, path)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $id, $userId, $rec['title'], $rec['category'], $rec['size'], $rec['author'],
            $rec['updatedAt'], self::jsonEncode($rec['tags']), $rec['mimeType'], $rec['path'],
        ]);
        return $rec;
    }

    public static function updateFile(string $userId, string $fileId, array $updates): ?array {
        $rec = self::findFile($fileId, $userId);
        if (!$rec) {
            return null;
        }
        $rec = [
            'id' => $rec['id'],
            'title' => (string) ($updates['title'] ?? $rec['title']),
            'category' => (string) ($updates['category'] ?? $rec['category']),
            'size' => (string) ($updates['size'] ?? $rec['size']),
            'author' => (string) ($updates['author'] ?? $rec['author']),
            'updatedAt' => (string) ($updates['updatedAt'] ?? $rec['updated_at']),
            'tags' => $updates['tags'] ?? (json_decode($rec['tags'], true) ?: []),
            'path' => (string) ($updates['path'] ?? $rec['path']),
            'mimeType' => (string) ($updates['mimeType'] ?? $rec['mime_type']),
        ];
        $stmt = Db::pdo()->prepare(
            'UPDATE files_meta SET title = ?, category = ?, size = ?, author = ?, updated_at = ?, tags = ?, mime_type = ?, path = ?
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([
            $rec['title'], $rec['category'], $rec['size'], $rec['author'], $rec['updatedAt'],
            self::jsonEncode($rec['tags']), $rec['mimeType'], $rec['path'], $fileId, $userId,
        ]);
        return $rec;
    }

    public static function deleteFile(string $userId, string $fileId): bool {
        $stmt = Db::pdo()->prepare('DELETE FROM files_meta WHERE id = ? AND user_id = ?');
        $stmt->execute([$fileId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /** PUT /modules/files：用传入数组整体替换 files_meta（保留已有上传记录的物理路径） */
    public static function replaceFilesFromModule(string $userId, array $records): void {
        $pdo = Db::pdo();
        $existingPaths = [];
        foreach (self::listFilesRaw($userId) as $row) {
            $existingPaths[$row['id']] = $row['path'];
        }
        $pdo->prepare('DELETE FROM files_meta WHERE user_id = ?')->execute([$userId]);
        $stmt = $pdo->prepare(
            'INSERT INTO files_meta (id, user_id, title, category, size, author, updated_at, tags, mime_type, path)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($records as $rec) {
            if (!is_array($rec) || !isset($rec['id'])) {
                continue;
            }
            $id = (string) $rec['id'];
            $stmt->execute([
                $id, $userId,
                (string) ($rec['title'] ?? '未命名文件'),
                (string) ($rec['category'] ?? ''),
                (string) ($rec['size'] ?? ''),
                (string) ($rec['author'] ?? ''),
                (string) ($rec['updatedAt'] ?? date('Y-m-d H:i')),
                self::jsonEncode($rec['tags'] ?? []),
                (string) ($rec['mimeType'] ?? ''),
                $existingPaths[$id] ?? (string) ($rec['path'] ?? ''),
            ]);
        }
    }
}