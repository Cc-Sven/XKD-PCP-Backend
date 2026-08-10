<?php
namespace XkdPcp;

/** 邮箱验证码：dev 模式固定 123456；同时支持随机码落表（生产预留） */
final class Mail {
    private const CODE_TTL = 600;      // 10 分钟有效
    private const MAX_ATTEMPTS = 5;    // 最多尝试 5 次

    public static function devCode(): string {
        return Config::get('dev_code') ?: '123456';
    }

    /** 签发验证码：写入 email_codes 表并返回（dev 模式返回固定码） */
    public static function issueCode(string $email): string {
        $code = self::devCode();
        $stmt = Db::pdo()->prepare(
            'INSERT INTO email_codes (email, code, expires_at, attempts) VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE code = VALUES(code), expires_at = VALUES(expires_at), attempts = 0'
        );
        $stmt->execute([$email, $code, date('Y-m-d H:i:s', time() + self::CODE_TTL)]);
        return $code;
    }

    /** 校验验证码：dev 固定码直接通过；否则查表（10 分钟 / 5 次上限 / 用后删除） */
    public static function verifyCode(string $email, string $code): bool {
        if ($code === self::devCode()) {
            return true;
        }
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM email_codes WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        if (strtotime($row['expires_at']) < time() || (int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            $pdo->prepare('DELETE FROM email_codes WHERE email = ?')->execute([$email]);
            return false;
        }
        if (!hash_equals($row['code'], $code)) {
            $pdo->prepare('UPDATE email_codes SET attempts = attempts + 1 WHERE email = ?')->execute([$email]);
            return false;
        }
        $pdo->prepare('DELETE FROM email_codes WHERE email = ?')->execute([$email]);
        return true;
    }
}