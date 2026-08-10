<?php
namespace XkdPcp;

final class Router {
    private static array $routes = [];

    /** 注册路由：method + 模式（:param 表示路径参数） */
    public static function register(string $method, string $pattern, callable $handler): void {
        self::$routes[strtoupper($method)][$pattern] = $handler;
    }

    /** 分发请求：返回 [status, headers, body] */
    public static function dispatch(string $method, string $path, array $server, array $post): array {
        $method = strtoupper($method);
        foreach (self::$routes[$method] ?? [] as $pattern => $handler) {
            $params = self::match($pattern, $path);
            if ($params !== null) {
                return $handler($params, $post, $server);
            }
        }
        return self::json(404, ['error' => 'NOT_FOUND']);
    }

    /** 路径匹配：模式与请求路径逐段比对，:xxx 捕获任意一段 */
    private static function match(string $pattern, string $path): ?array {
        $pSegs = explode('/', trim($pattern, '/'));
        $aSegs = explode('/', trim($path, '/'));
        if (count($pSegs) !== count($aSegs)) {
            return null;
        }
        $params = [];
        foreach ($pSegs as $i => $seg) {
            if (str_starts_with($seg, ':')) {
                $params[substr($seg, 1)] = rawurldecode($aSegs[$i]);
            } elseif ($seg !== $aSegs[$i]) {
                return null;
            }
        }
        return $params;
    }

    /** JSON 响应快捷方式 */
    public static function json(int $status, array $data): array {
        return [
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }
}
