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
        $exists = $pdo->prepare('SELECT u_id FROM users WHERE u_email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            throw new HttpException(409, 'Ya existe un usuario con ese email.');
        }

        $stmt = $pdo->prepare('INSERT INTO users (u_name, u_email, u_password_hash) VALUES (?, ?, ?)');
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
            'SELECT COUNT(*) FROM login_attempts WHERE la_email = ? AND la_ip = ?
             AND la_created_at > (NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $count->execute([$email, $req->ip()]);
        if ((int) $count->fetchColumn() >= self::MAX_ATTEMPTS) {
            throw new HttpException(429, 'Demasiados intentos. Probá de nuevo en unos minutos.');
        }

        $stmt = $pdo->prepare('SELECT u_id AS id, u_name AS name, u_email AS email, u_password_hash AS password_hash FROM users WHERE u_email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $pdo->prepare('INSERT INTO login_attempts (la_email, la_ip) VALUES (?, ?)')->execute([$email, $req->ip()]);
            throw new HttpException(401, 'Email o contraseña incorrectos.');
        }

        $pdo->prepare('DELETE FROM login_attempts WHERE la_email = ? AND la_ip = ?')->execute([$email, $req->ip()]);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET u_password_hash = ? WHERE u_id = ?')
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
        $stmt = $pdo->prepare('SELECT rt_id AS id, rt_user_id AS user_id, rt_expires_at AS expires_at, rt_revoked_at AS revoked_at FROM refresh_tokens WHERE rt_token_hash = ?');
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();

        if (!$row || $row['revoked_at'] !== null || strtotime($row['expires_at']) < time()) {
            // Si un token ya revocado se vuelve a usar, se asume robo y se revocan todos los del usuario.
            if ($row && $row['revoked_at'] !== null) {
                $pdo->prepare('UPDATE refresh_tokens SET rt_revoked_at = NOW() WHERE rt_user_id = ? AND rt_revoked_at IS NULL')
                    ->execute([$row['user_id']]);
            }
            throw new HttpException(401, 'Refresh token inválido o vencido.');
        }

        $pdo->prepare('UPDATE refresh_tokens SET rt_revoked_at = NOW() WHERE rt_id = ?')->execute([$row['id']]);
        Response::json(Auth::issueTokens((int) $row['user_id']));
    }

    public function logout(Request $req, array $p): void
    {
        $token = (string) ($req->json()['refresh_token'] ?? '');
        if ($token !== '') {
            Database::pdo()
                ->prepare('UPDATE refresh_tokens SET rt_revoked_at = NOW() WHERE rt_token_hash = ? AND rt_revoked_at IS NULL')
                ->execute([hash('sha256', $token)]);
        }
        Response::json(null, 204);
    }

    public function me(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $stmt = Database::pdo()->prepare('SELECT u_id AS id, u_name AS name, u_email AS email, u_created_at AS created_at FROM users WHERE u_id = ?');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        if (!$user) {
            throw new HttpException(401, 'Usuario inexistente.');
        }
        Response::json(['user' => $user]);
    }
}
