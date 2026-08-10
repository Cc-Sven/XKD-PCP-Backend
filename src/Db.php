<?php
namespace XkdPcp;

use PDO;

final class Db {
    private static ?PDO $pdo = null;

    /** PDO 单例：连接 MySQL（库名来自 .env），异常向上抛出由调用方处理 */
    public static function pdo(): PDO {
        if (self::$pdo === null) {
            self::$pdo = new PDO(
                'mysql:host=' . Config::get('db_host') . ';port=' . Config::get('db_port') . ';dbname=' . Config::get('db_name') . ';charset=utf8mb4',
                Config::get('db_user'),
                Config::get('db_pass'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    // UPDATE 时返回匹配行数，避免同值更新被误判为 0 行
                    PDO::MYSQL_ATTR_FOUND_ROWS => true,
                ]
            );
        }
        return self::$pdo;
    }
}
