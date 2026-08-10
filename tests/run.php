<?php
// 简易测试入口：加载被测文件并断言。用法: php tests/run.php
require __DIR__ . '/../public/index.php';

function assert_true(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: $msg");
    }
    echo "PASS: $msg\n";
}

// 健康检查：GET /api/health 应返回 200 + status=ok + service 正确
[$status, $headers, $body] = \XkdPcp\Router::dispatch('GET', '/api/health', [], []);
assert_true($status === 200, 'health 返回 200');
$data = json_decode($body, true);
assert_true(($data['status'] ?? '') === 'ok', 'health 返回 status=ok');
assert_true(($data['service'] ?? '') === 'xkd-pcp-backend', 'health 返回 service=xkd-pcp-backend');

// 认证五端点
require __DIR__ . '/test_auth.php';

// 应用接口（bootstrap / tasks / modules / settings）
require __DIR__ . '/test_modules.php';

// 文件接口（CRUD / 上传 / 下载）
require __DIR__ . '/test_files.php';

echo "全部测试通过\n";