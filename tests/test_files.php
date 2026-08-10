<?php
// 文件接口集成测试：元数据 CRUD + 上传/下载 + 白名单拦截（走真实 MySQL + 临时文件）
use XkdPcp\Db;
use XkdPcp\Router;

// 注册独立测试用户
$email = 'f' . time() . '@xkd.local';
$password = 'Passw0rd!';
[$status, , $body] = Router::dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => $password, 'code' => '123456']);
$reg = json_decode($body, true);
assert_true($status === 201, '文件测试：注册测试用户');
$server = ['HTTP_AUTHORIZATION' => 'Bearer ' . $reg['accessToken']];
$userId = $reg['id'];

// 1. 列表：新用户含 1 条种子文件
[$status, , $body] = Router::dispatch('GET', '/api/files', $server, []);
$files = json_decode($body, true)['files'] ?? [];
assert_true($status === 200 && count($files) === 1, 'GET /files 返回 1 条种子文件');
assert_true(!array_key_exists('path', $files[0]), '文件列表不含 path 字段');

// 2. 元数据创建
[$status, , $body] = Router::dispatch('POST', '/api/files', $server, ['title' => '测试文档.md', 'category' => '测试', 'size' => '1.2 KB', 'author' => 'test', 'tags' => ['测试']]);
$created = json_decode($body, true);
assert_true($status === 201, 'POST /files 返回 201');
assert_true(!array_key_exists('path', $created), '创建响应不含 path 字段');
assert_true(str_starts_with($created['id'] ?? '', 'doc-'), '文件 id 以 doc- 开头');
$metaId = $created['id'];

// 3. 更新
[$status, , $body] = Router::dispatch('PATCH', '/api/files/' . $metaId, $server, ['title' => '测试文档改.md']);
$updated = json_decode($body, true);
assert_true($status === 200 && $updated['title'] === '测试文档改.md', 'PATCH 更新文件元数据成功');
assert_true(!array_key_exists('path', $updated), '更新响应不含 path 字段');

// 4. 上传（模拟 multipart）
$tmp = tempnam(sys_get_temp_dir(), 'xkd_up');
file_put_contents($tmp, 'hello xkd upload');
$uploadFiles = ['file' => ['name' => '规范文档.pdf', 'type' => 'application/pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]];
[$status, , $body] = Router::dispatch('POST', '/api/files/upload', $server, ['title' => '测试上传', 'category' => '测试'], $uploadFiles);
$uploaded = json_decode($body, true);
assert_true($status === 201, '上传返回 201');
assert_true(($uploaded['title'] ?? '') === '测试上传', '上传标题正确');
assert_true(str_contains($uploaded['size'] ?? '', 'KB'), '上传大小格式化正确');
assert_true(!array_key_exists('path', $uploaded), '上传响应不含 path 字段');
$upId = $uploaded['id'];

// 5. 列表含 3 条（种子 + 元数据 + 上传），均无 path
[$status, , $body] = Router::dispatch('GET', '/api/files', $server, []);
$files = json_decode($body, true)['files'] ?? [];
assert_true(count($files) === 3, 'GET /files 返回 3 条');
foreach ($files as $f) {
    assert_true(!array_key_exists('path', $f), '列表所有记录不含 path');
}

// 6. 下载：内容一致 + 附件头
[$status, $headers, $body] = Router::dispatch('GET', '/api/files/' . $upId . '/download', $server, []);
assert_true($status === 200, '下载返回 200');
assert_true($body === 'hello xkd upload', '下载内容与上传一致');
assert_true(str_contains($headers['Content-Disposition'] ?? '', 'attachment; filename*=UTF-8'), '下载返回 attachment 响应头');

// 7. 非法扩展名拦截
$tmpBad = tempnam(sys_get_temp_dir(), 'xkd_bad');
file_put_contents($tmpBad, 'evil');
$badFiles = ['file' => ['name' => '病毒.exe', 'type' => 'application/x-msdownload', 'tmp_name' => $tmpBad, 'error' => UPLOAD_ERR_OK, 'size' => 4]];
[$status, , $body] = Router::dispatch('POST', '/api/files/upload', $server, [], $badFiles);
assert_true($status === 500 && strpos($body, 'UPLOAD_FAILED') !== false, '非法扩展名返回 UPLOAD_FAILED');

// 8. 删除上传文件：元数据 + 物理文件
$rec = \XkdPcp\Store::findFile($upId, $userId);
assert_true($rec !== null && $rec['path'] !== '', '上传文件物理路径已记录');
$abs = \XkdPcp\Upload::absPath($rec['path']);
assert_true(file_exists($abs), '上传物理文件已落盘');
[$status, , $body] = Router::dispatch('DELETE', '/api/files/' . $upId, $server, []);
assert_true($status === 200 && strpos($body, '"ok":true') !== false, 'DELETE 上传文件成功');
assert_true(!file_exists($abs), '删除后物理文件已移除');

// 9. 删除不存在文件
[$status, , $body] = Router::dispatch('DELETE', '/api/files/not-exist', $server, []);
assert_true($status === 404 && strpos($body, 'NOT_FOUND') !== false, '删除不存在文件返回 404');

// 清理：测试用户 + 残留临时文件
$stmt = Db::pdo()->prepare('DELETE FROM users WHERE id = ?');
$stmt->execute([$userId]);
@unlink($tmp);
@unlink($tmpBad);
echo "文件接口测试全部通过\n";