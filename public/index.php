<?php
// 自动加载 src/ 下的类文件（约定：一个文件一个类，文件名即类名，命名空间 XkdPcp）
spl_autoload_register(function (string $class): void {
    $prefix = 'XkdPcp\\';
    if (str_starts_with($class, $prefix)) {
        $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = dirname(__DIR__) . '/src/' . $rel . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

\XkdPcp\Routes::register();

// 仅当被 HTTP 直接访问时才输出（tests/run.php require 时不输出）
if (PHP_SAPI !== 'cli') {
    // CORS：Web 端（vite 开发服务器）跨域访问需要
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $post = $_POST;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true) && stripos($ct, 'application/json') !== false) {
        // JSON body 解析（复用 M5 授权中心经验）
        $raw = file_get_contents('php://input');
        $parsed = json_decode($raw, true);
        if (is_array($parsed)) {
            $post = $parsed;
        }
    }
    try {
        [$status, $headers, $body] = \XkdPcp\Router::dispatch($method, $path, $_SERVER, $post, $_FILES);
    } catch (\Throwable $e) {
        // 避免裸异常泄漏；CLI 测试不受影响
        [$status, $headers, $body] = [500, ['Content-Type' => 'application/json'], json_encode(['error' => 'INTERNAL'], JSON_UNESCAPED_UNICODE)];
    }
    http_response_code($status);
    foreach ($headers as $k => $v) {
        header("$k: $v");
    }
    echo $body;
}