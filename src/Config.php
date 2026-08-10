<?php
namespace XkdPcp;

final class Config {
    private static array $cache = [];

    /** 读取 .env 中 [app] 段的配置项；未设置时返回空字符串 */
    public static function get(string $key): string {
        if (self::$cache === []) {
            $envFile = dirname(__DIR__) . '/.env';
            self::$cache = is_file($envFile) ? (parse_ini_file($envFile, true) ?: [])['app'] ?? [] : [];
        }
        return self::$cache[$key] ?? '';
    }
}