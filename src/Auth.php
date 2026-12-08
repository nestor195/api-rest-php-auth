<?php
declare(strict_types=1);

/** Emisión y validación de tokens. Access token: JWT corto. Refresh token: aleatorio, guardado hasheado. */
final class Auth
{
    public static function accessTtl(): int
    {
        return (int) Config::get('ACCESS_TTL', '900');
    }

    public static function secret(): string
    {
        $s = Config::get('JWT_SECRET');
        if (strlen($s) < 16) {
            throw new RuntimeException('JWT_SECRET no configurado (mínimo 16 caracteres).');
        }
        return $s;
    }

    /** @return array{access_token:string,refresh_token:string,token_type:string,expires_in:int} */
    public static function issueTokens(int $userId): array
    {
        $now = time();
        $access = Jwt::encode(['sub' => $userId, 'iat' => $now, 'exp' => $now + self::accessTtl()], self::secret());

        $refresh = bin2hex(random_bytes(32));
        $ttl = (int) Config::get('REFRESH_TTL', '604800');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO refresh_tokens (rt_user_id, rt_token_hash, rt_expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$userId, hash('sha256', $refresh), date('Y-m-d H:i:s', $now + $ttl)]);

        return [
            'access_token' => $access,
            'refresh_token' => $refresh,
            'token_type' => 'Bearer',
            'expires_in' => self::accessTtl(),
        ];
    }

    /** Devuelve el id de usuario autenticado o corta con 401. */
    public static function requireUser(Request $req): int
    {
        $token = $req->bearerToken();
        $payload = $token ? Jwt::decode($token, self::secret()) : null;
        if (!$payload || !isset($payload['sub'])) {
            throw new HttpException(401, 'Token inválido o vencido.');
        }
        return (int) $payload['sub'];
    }
}
