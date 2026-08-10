<?php
namespace XkdPcp;

/** 文件上传：扩展名白名单 + 物理存储 + 元数据生成（与 Node 版语义一致） */
final class Upload {
    private const ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'md', 'txt', 'zip'];

    public static function allowedExt(string $ext): bool {
        return in_array(strtolower(ltrim($ext, '.')), self::ALLOWED_EXT, true);
    }

    public static function humanSize(int $bytes): string {
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return number_format($bytes / 1024 / 1024, 1) . ' MB';
    }

    /** 上传根目录：相对路径按仓库根目录解析（兼容 CLI 与 phpStudy 站点两种运行方式） */
    public static function root(): string {
        $dir = Config::get('upload_dir') ?: 'storage/uploads';
        if (!preg_match('/^[A-Za-z]:[\\\\\/]/', $dir) && !str_starts_with($dir, '/')) {
            $dir = dirname(__DIR__) . '/' . $dir;
        }
        return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $dir), DIRECTORY_SEPARATOR);
    }

    public static function absPath(string $relPath): string {
        return self::root() . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $relPath), DIRECTORY_SEPARATOR);
    }

    /**
     * 处理上传：$file 为 $_FILES 条目，返回元数据（含 path，供入库）
     * @throws ApiException NO_FILE / UPLOAD_FAILED
     */
    public static function handle(string $userId, array $file): array {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new ApiException('NO_FILE', 400);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new ApiException('UPLOAD_FAILED', 500);
        }
        $originalName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!self::allowedExt($ext)) {
            throw new ApiException('UPLOAD_FAILED', 500);
        }
        $id = 'doc-' . time() . '-file';
        $relPath = $userId . DIRECTORY_SEPARATOR . $id . '.' . $ext;
        $absDir = self::root() . DIRECTORY_SEPARATOR . $userId;
        if (!is_dir($absDir) && !mkdir($absDir, 0777, true) && !is_dir($absDir)) {
            throw new ApiException('UPLOAD_FAILED', 500);
        }
        $absPath = self::absPath($relPath);
        $moved = move_uploaded_file((string) $file['tmp_name'], $absPath);
        if (!$moved) {
            // 测试场景无真实 multipart 时用 rename 兜底
            $moved = @rename((string) $file['tmp_name'], $absPath);
        }
        if (!$moved) {
            throw new ApiException('UPLOAD_FAILED', 500);
        }
        $size = (int) ($file['size'] ?? filesize($absPath));
        return [
            'id' => $id,
            'title' => ($file['title'] ?? '') !== '' ? (string) $file['title'] : ($originalName !== '' ? $originalName : '未命名文件'),
            'category' => ($file['category'] ?? '') !== '' ? (string) $file['category'] : '上传文件',
            'size' => self::humanSize($size),
            'author' => (string) ($file['author'] ?? ''),
            'updatedAt' => date('Y-m-d H:i'),
            'tags' => ['上传'],
            'path' => $relPath,
            'mimeType' => (string) ($file['type'] ?? 'application/octet-stream'),
        ];
    }

    /** 删除物理文件（忽略不存在） */
    public static function remove(string $relPath): void {
        if ($relPath === '') {
            return;
        }
        $abs = self::absPath($relPath);
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}