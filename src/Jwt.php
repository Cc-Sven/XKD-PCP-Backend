<?php
namespace XkdPcp;

/** JWT（HMAC-SHA256）：零依赖手写签发/验签，与 Node 版 jsonwebtoken 语义对齐 */
final class Jwt {
    public const ACCESS_TTL = 900;      // access 15 分钟
    public const REFRESH_TTL = 2592000; // refresh 30 天

    /** 签发 token：type = access | refresh，分别使用独立密钥；jti 保证同一秒内签发唯一 */
    public static function sign(string $subject, string $email, string $type, int $ttlSeconds): string {
        $now = time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'sub' => $subject,
            'email' => $email,
            'type' => $type,
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
            'jti' => bin2hex(random_bytes(8)),
        ];
        $h = self::b64(json_encode($header, JSON_UNESCAPED_SLASHES));
        $p = self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $sig = self::b64(hash_hmac('sha256', "$h.$p", self::secret($type), true));
        return "$h.$p.$sig";
    }

    /** 验签并校验类型与有效期；失败返回 null */
    public static function verify(string $token, string $type): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$h, $p, $sig] = $parts;
        $expected = self::b64(hash_hmac('sha256', "$h.$p", self::secret($type), true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $payload = json_decode(self::unb64($p), true);
        if (!is_array($payload)) {
            return null;
        }
        if (($payload['type'] ?? '') !== $type || (int) ($payload['exp'] ?? 0) < time()) {
            return null;
        }
        return $payload;
    }

    private static function secret(string $type): string {
        return Config::get($type === 'refresh' ? 'jwt_refresh_secret' : 'jwt_access_secret') ?: 'dev-secret';
    }

    private static function b64(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $b64): string {
        $raw = base64_decode(strtr($b64, '-_', '+/'));
        return $raw === false ? '' : $raw;
    }
}