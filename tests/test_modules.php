<?php
// 应用接口集成测试：bootstrap / tasks CRUD / modules PUT / settings（走真实 MySQL）
use XkdPcp\Db;
use XkdPcp\Router;

// 注册独立测试用户，避免污染 demo 数据
$email = 'm' . time() . '@xkd.local';
$password = 'Passw0rd!';
[$status, , $body] = Router::dispatch('POST', '/api/auth/register', [], ['email' => $email, 'password' => $password, 'code' => '123456']);
$reg = json_decode($body, true);
assert_true($status === 201, '模块测试：注册测试用户');
$server = ['HTTP_AUTHORIZATION' => 'Bearer ' . $reg['accessToken']];

// 1. bootstrap 水合 7 大模块
[$status, , $body] = Router::dispatch('GET', '/api/bootstrap', $server, []);
$boot = json_decode($body, true);
assert_true($status === 200, 'bootstrap 返回 200');
$mods = $boot['modules'] ?? [];
foreach (['tasks', 'schedules', 'projects', 'files', 'knowledge', 'team', 'settings'] as $name) {
    assert_true(array_key_exists($name, $mods), "bootstrap 包含模块 $name");
}
assert_true(count($mods['tasks']) === 4, 'bootstrap tasks 含 4 条种子任务');
assert_true(count($mods['files']) === 1, 'bootstrap files 含 1 条种子文件');

// 2. 无 token → UNAUTHORIZED
[$status, , $body] = Router::dispatch('GET', '/api/bootstrap', [], []);
assert_true($status === 401 && strpos($body, 'UNAUTHORIZED') !== false, '无 token 访问 bootstrap 返回 UNAUTHORIZED');

// 3. tasks 列表
[$status, , $body] = Router::dispatch('GET', '/api/tasks', $server, []);
$tasks = json_decode($body, true)['tasks'] ?? [];
assert_true($status === 200 && count($tasks) === 4, 'GET /tasks 返回 4 条');

// 4. 新建任务
$newTask = ['title' => 'M1 PHP 后端联调', 'priority' => '高', 'project' => 'XKD-PCP 2.0'];
[$status, , $body] = Router::dispatch('POST', '/api/tasks', $server, $newTask);
$task = json_decode($body, true);
assert_true($status === 201, 'POST /tasks 返回 201');
assert_true(str_starts_with($task['id'] ?? '', 'XKD-'), '新建任务 id 以 XKD- 开头');
assert_true(($task['status'] ?? '') === '进行中', '新建任务默认状态进行中');
$taskId = $task['id'];

// 5. 更新任务
[$status, , $body] = Router::dispatch('PATCH', '/api/tasks/' . $taskId, $server, ['status' => '已完成', 'priority' => '中']);
$updated = json_decode($body, true);
assert_true($status === 200 && $updated['status'] === '已完成' && $updated['priority'] === '中', 'PATCH 更新任务成功');
assert_true($updated['title'] === 'M1 PHP 后端联调', 'PATCH 保留未更新字段');

// 6. 删除任务
[$status, , $body] = Router::dispatch('DELETE', '/api/tasks/' . $taskId, $server, []);
assert_true($status === 200 && strpos($body, '"ok":true') !== false, 'DELETE 任务成功');
[$status, , $body] = Router::dispatch('PATCH', '/api/tasks/not-exist-id', $server, ['status' => 'x']);
assert_true($status === 404 && strpos($body, 'NOT_FOUND') !== false, '更新不存在任务返回 404');

// 7. modules PUT：白名单外报错、白名单内生效
[$status, , $body] = Router::dispatch('PUT', '/api/modules/bad-name', $server, []);
assert_true($status === 400 && strpos($body, 'INVALID_MODULE') !== false, '模块白名单外返回 INVALID_MODULE');
$newKnowledge = [['id' => 'k1', 'title' => 'PHP 后端知识库', 'views' => '99', 'category' => '后端', 'author' => 'test', 'body' => '测试知识条目']];
[$status, , $body] = Router::dispatch('PUT', '/api/modules/knowledge', $server, $newKnowledge);
assert_true($status === 200 && strpos($body, '"ok":true') !== false, 'PUT /modules/knowledge 成功');
[$status, , $body] = Router::dispatch('GET', '/api/bootstrap', $server, []);
$boot = json_decode($body, true);
assert_true(($boot['modules']['knowledge'][0]['title'] ?? '') === 'PHP 后端知识库', 'bootstrap 反映 knowledge 更新');

// 8. settings
[$status, , $body] = Router::dispatch('GET', '/api/settings', $server, []);
$settings = json_decode($body, true)['settings'] ?? [];
assert_true($status === 200 && ($settings['theme'] ?? '') === 'system', 'GET /settings 返回默认主题 system');
[$status, , $body] = Router::dispatch('PATCH', '/api/settings', $server, ['theme' => 'light', 'confetti' => false]);
$settings = json_decode($body, true)['settings'] ?? [];
assert_true($status === 200 && $settings['theme'] === 'light' && $settings['confetti'] === false, 'PATCH /settings 合并更新成功');
assert_true(in_array('产品研发中心', $settings['workspaces'] ?? [], true), 'PATCH /settings 保留未更新字段');

// 清理测试用户
$stmt = Db::pdo()->prepare('DELETE FROM users WHERE id = ?');
$stmt->execute([$reg['id']]);
echo "应用接口测试全部通过\n";