<?php
// 认证五端点集成测试（走真实 MySQL）。用法: php tests/run.php
use XkdPcp\ApiException;
use XkdPcp\Auth;
use XkdPcp\Router;

function dispatch(string $method, string $path, array $server = [], array $post = []): array {
    return Router::dispatch($method, $path, $server, $post);
}

function body_json(array $resp): array {
    $data = json_decode($resp[2], true);
    if (!is_array($data)) {
        throw new RuntimeException("响应不是合法 JSON: {$resp[2]}");
    }
    return $data;
}

// 唯一邮箱，避免多次运行冲突
$email = 't' . time() . '@xkd.local';
$password = 'Passw0rd!';

// 1. 请求验证码
[$status, , $body] = dispatch('POST', '/api/auth/code', [], ['email' => $email]);
$data = body_json([$status, [], $body]);
assert_true($status === 200, 'auth/code 返回 200');
assert_true(($data['ok'] ?? false) === true, 'auth/code 返回 ok=true');
assert_true(isset($data['devCode']) && $data['devCode'] === '123456', 'auth/code 返回 devCode=123456');

// 2. 参数校验
[$status, , $body] = dispatch('POST', '/api/auth/register', [], ['email' => 'bad', 'password' => $password, 'code' => '123456']);
assert_true($status === 400 && strpos($body, 'INVALID_EMAIL') !== false, '无效邮箱返回 INVALID_EMAIL');

[$status, , $body] = dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => '123', 'code' => '123456']);
assert_true($status === 400 && strpos($body, 'WEAK_PASSWORD') !== false, '弱密码返回 WEAK_PASSWORD');

[$status, , $body] = dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => $password, 'code' => '000000']);
assert_true($status === 400 && strpos($body, 'INVALID_CODE') !== false, '错误验证码返回 INVALID_CODE');

// 3. 注册成功
[$status, , $body] = dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => $password, 'code' => '123456']);
$reg = body_json([$status, [], $body]);
assert_true($status === 201, 'register 返回 201');
assert_true(isset($reg['accessToken']) && isset($reg['refreshToken']), 'register 返回双 token');
assert_true(($reg['email'] ?? '') === $email, 'register 返回 email 一致');

// 4. 重复注册
[$status, , $body] = dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => $password, 'code' => '123456']);
assert_true($status === 409 && strpos($body, 'EMAIL_EXISTS') !== false, '重复注册返回 EMAIL_EXISTS');

// 5. 登录
[$status, , $body] = dispatch('POST', '/api/auth/login', [], ['email' => $email, 'password' => $password]);
$login = body_json([$status, [], $body]);
assert_true($status === 200 && isset($login['accessToken']), 'login 返回 200 + accessToken');

[$status, , $body] = dispatch('POST', '/api/auth/login', [], ['email' => $email, 'password' => 'wrong-pass']);
assert_true($status === 401 && strpos($body, 'INVALID_CREDENTIALS') !== false, '错误密码返回 INVALID_CREDENTIALS');

// 6. 刷新（轮换）
[$status, , $body] = dispatch('POST', '/api/auth/refresh', [], ['refreshToken' => $login['refreshToken']]);
$refreshed = body_json([$status, [], $body]);
assert_true($status === 200 && isset($refreshed['accessToken']), 'refresh 返回 200');
assert_true($refreshed['refreshToken'] !== $login['refreshToken'], 'refresh 轮换新 token');

// 7. 中间件鉴权：无 token / 无效 token → UNAUTHORIZED
try {
    Auth::requireUser([]);
    throw new RuntimeException('FAIL: 无 token 应抛出 UNAUTHORIZED');
} catch (ApiException $ex) {
    assert_true($ex->getMessage() === 'UNAUTHORIZED' && $ex->status === 401, '无 token 返回 UNAUTHORIZED');
}
try {
    Auth::requireUser(['HTTP_AUTHORIZATION' => 'Bearer bad.token.here']);
    throw new RuntimeException('FAIL: 无效 token 应抛出 UNAUTHORIZED');
} catch (ApiException $ex) {
    assert_true($ex->getMessage() === 'UNAUTHORIZED' && $ex->status === 401, '无效 token 返回 UNAUTHORIZED');
}

// 8. 登出后旧 refresh 失效
[$status, , $body] = dispatch('POST', '/api/auth/logout', [], ['refreshToken' => $refreshed['refreshToken']]);
assert_true($status === 200 && strpos($body, '"ok":true') !== false, 'logout 返回 ok=true');
[$status, , $body] = dispatch('POST', '/api/auth/refresh', [], ['refreshToken' => $refreshed['refreshToken']]);
assert_true($status === 401 && strpos($body, 'INVALID_TOKEN') !== false, '登出后刷新返回 INVALID_TOKEN');

echo "认证测试全部通过\n";
// 清理测试用户（级联删除模块/token/文件）
$stmt = \XkdPcp\Db::pdo()->prepare('DELETE FROM users WHERE id = ?');
$stmt->execute([$reg['id']]);
