<?php
declare(strict_types=1);

final class AuthController
{
    private const MAX_ATTEMPTS = 5;      // intentos fallidos
    private const WINDOW_MINUTES = 15;   // ventana de bloqueo

    public function register(Request $req, array $p): void
    {
        $in = $req->json();
        $name = trim((string) ($in['name'] ?? ''));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Obligatorio, hasta 100 caracteres.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = 'Email inválido.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Mínimo 8 caracteres.';
        }
        if ($errors) {
            throw new HttpException(422, 'Datos inválidos.', $errors);
        }

        $pdo = Database::pdo();
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            throw new HttpException(409, 'Ya existe un usuario con ese email.');
        }

        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) $pdo->lastInsertId();

        Response::json(['user' => ['id' => $id, 'name' => $name, 'email' => $email]] + Auth::issueTokens($id), 201);
    }

    public function login(Request $req, array $p): void
    {
        $in = $req->json();
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        $pdo = Database::pdo();

        // Límite de intentos fallidos por email + IP
        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ?
             AND created_at > (NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $count->execute([$email, $req->ip()]);
        if ((int) $count->fetchColumn() >= self::MAX_ATTEMPTS) {
            throw new HttpException(429, 'Demasiados intentos. Probá de nuevo en unos minutos.');
        }

        $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, $req->ip()]);
            throw new HttpException(401, 'Email o contraseña incorrectos.');
        }

        $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $req->ip()]);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        $uid = (int) $user['id'];
        Response::json(
            ['user' => ['id' => $uid, 'name' => $user['name'], 'email' => $user['email']]] + Auth::issueTokens($uid)
        );
    }

    /** Rotación: el refresh token usado se revoca y se entrega uno nuevo. */
    public function refresh(Request $req, array $p): void
    {
        $token = (string) ($req->json()['refresh_token'] ?? '');
        if ($token === '') {
            throw new HttpException(422, 'Falta refresh_token.');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id, user_id, expires_at, revoked_at FROM refresh_tokens WHERE token_hash = ?');
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();

        if (!$row || $row['revoked_at'] !== null || strtotime($row['expires_at']) < time()) {
            // Si un token ya revocado se vuelve a usar, se asume robo y se revocan todos los del usuario.
            if ($row && $row['revoked_at'] !== null) {
                $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL')
                    ->execute([$row['user_id']]);
            }
            throw new HttpException(401, 'Refresh token inválido o vencido.');
        }

        $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE id = ?')->execute([$row['id']]);
        Response::json(Auth::issueTokens((int) $row['user_id']));
    }

    public function logout(Request $req, array $p): void
    {
        $token = (string) ($req->json()['refresh_token'] ?? '');
        if ($token !== '') {
            Database::pdo()
                ->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL')
                ->execute([hash('sha256', $token)]);
        }
        Response::json(null, 204);
    }

    public function me(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $stmt = Database::pdo()->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        if (!$user) {
            throw new HttpException(401, 'Usuario inexistente.');
        }
        Response::json(['user' => $user]);
    }
}
