<?php
declare(strict_types=1);

/** CRUD de tareas. Cada usuario solo ve y modifica las suyas. */
final class TaskController
{
    private const STATUSES = ['pendiente', 'en_progreso', 'hecha'];

    public function index(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $page = max(1, (int) ($req->query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($req->query['per_page'] ?? 20)));

        $where = ['t_user_id = ?'];
        $args = [$uid];
        if (isset($req->query['status'])) {
            if (!in_array($req->query['status'], self::STATUSES, true)) {
                throw new HttpException(422, 'status inválido.', ['allowed' => self::STATUSES]);
            }
            $where[] = 't_status = ?';
            $args[] = $req->query['status'];
        }
        if (!empty($req->query['q'])) {
            $where[] = '(t_title LIKE ? OR t_description LIKE ?)';
            $like = '%' . addcslashes((string) $req->query['q'], '%_\\') . '%';
            array_push($args, $like, $like);
        }
        $cond = implode(' AND ', $where);
        $pdo = Database::pdo();

        $total = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE $cond");
        $total->execute($args);
        $total = (int) $total->fetchColumn();

        // LIMIT/OFFSET son enteros ya saneados arriba.
        $offset = ($page - 1) * $perPage;
        $stmt = $pdo->prepare("SELECT t_id AS id, t_user_id AS user_id, t_title AS title, t_description AS description, t_status AS status, t_due_date AS due_date, t_created_at AS created_at, t_updated_at AS updated_at FROM tasks WHERE $cond ORDER BY t_id DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute($args);

        Response::json([
            'data' => $stmt->fetchAll(),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function show(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        Response::json(['data' => $this->find((int) $p['id'], $uid)]);
    }

    public function create(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $d = $this->validate($req->json(), true);
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO tasks (t_user_id, t_title, t_description, t_status, t_due_date) VALUES (?, ?, ?, ?, ?)'
        )->execute([$uid, $d['title'], $d['description'] ?? null, $d['status'] ?? 'pendiente', $d['due_date'] ?? null]);

        Response::json(['data' => $this->find((int) $pdo->lastInsertId(), $uid)], 201);
    }

    public function update(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $id = (int) $p['id'];
        $this->find($id, $uid);
        $d = $this->validate($req->json(), false);
        if (!$d) {
            throw new HttpException(422, 'No hay campos para actualizar.');
        }
        $sets = [];
        $args = [];
        foreach ($d as $col => $val) { // $col viene de una lista blanca en validate(); la columna real lleva prefijo t_
            $sets[] = "t_$col = ?";
            $args[] = $val;
        }
        $args[] = $id;
        $args[] = $uid;
        Database::pdo()->prepare('UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE t_id = ? AND t_user_id = ?')
            ->execute($args);

        Response::json(['data' => $this->find($id, $uid)]);
    }

    public function delete(Request $req, array $p): void
    {
        $uid = Auth::requireUser($req);
        $id = (int) $p['id'];
        $this->find($id, $uid);
        Database::pdo()->prepare('DELETE FROM tasks WHERE t_id = ? AND t_user_id = ?')->execute([$id, $uid]);
        Response::json(null, 204);
    }

    private function find(int $id, int $uid): array
    {
        $stmt = Database::pdo()->prepare('SELECT t_id AS id, t_user_id AS user_id, t_title AS title, t_description AS description, t_status AS status, t_due_date AS due_date, t_created_at AS created_at, t_updated_at AS updated_at FROM tasks WHERE t_id = ? AND t_user_id = ?');
        $stmt->execute([$id, $uid]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new HttpException(404, 'Tarea no encontrada.');
        }
        return $row;
    }

    private function validate(array $in, bool $isCreate): array
    {
        $out = [];
        $errors = [];

        if (array_key_exists('title', $in) || $isCreate) {
            $t = trim((string) ($in['title'] ?? ''));
            if ($t === '' || mb_strlen($t) > 200) {
                $errors['title'] = 'Obligatorio, hasta 200 caracteres.';
            }
            $out['title'] = $t;
        }
        if (array_key_exists('description', $in)) {
            $out['description'] = $in['description'] === null ? null : trim((string) $in['description']);
        }
        if (array_key_exists('status', $in)) {
            if (!in_array($in['status'], self::STATUSES, true)) {
                $errors['status'] = 'Valores permitidos: ' . implode(', ', self::STATUSES) . '.';
            }
            $out['status'] = $in['status'];
        }
        if (array_key_exists('due_date', $in)) {
            if ($in['due_date'] !== null) {
                $dt = DateTime::createFromFormat('!Y-m-d', (string) $in['due_date']);
                if (!$dt || $dt->format('Y-m-d') !== $in['due_date']) {
                    $errors['due_date'] = 'Formato AAAA-MM-DD.';
                }
            }
            $out['due_date'] = $in['due_date'];
        }
        if ($errors) {
            throw new HttpException(422, 'Datos inválidos.', $errors);
        }
        return $out;
    }
}
