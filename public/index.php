<?php
declare(strict_types=1);

require __DIR__ . '/../src/Config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/HttpException.php';
require __DIR__ . '/../src/Request.php';
require __DIR__ . '/../src/Response.php';
require __DIR__ . '/../src/Jwt.php';
require __DIR__ . '/../src/Router.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/AuthController.php';
require __DIR__ . '/../src/TaskController.php';

Config::load(__DIR__ . '/../.env');

header('Access-Control-Allow-Origin: ' . Config::get('CORS_ORIGIN', '*'));
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('X-Content-Type-Options: nosniff');

$req = Request::fromGlobals();
if ($req->method === 'OPTIONS') {
    Response::json(null, 204);
}

$auth = new AuthController();
$tasks = new TaskController();
$r = new Router();

$r->add('GET', '/', fn() => Response::json(['name' => 'API de tareas', 'version' => '1.0.0']));
$r->add('POST', '/auth/register', [$auth, 'register']);
$r->add('POST', '/auth/login', [$auth, 'login']);
$r->add('POST', '/auth/refresh', [$auth, 'refresh']);
$r->add('POST', '/auth/logout', [$auth, 'logout']);
$r->add('GET', '/auth/me', [$auth, 'me']);
$r->add('GET', '/tasks', [$tasks, 'index']);
$r->add('POST', '/tasks', [$tasks, 'create']);
$r->add('GET', '/tasks/{id}', [$tasks, 'show']);
$r->add('PUT', '/tasks/{id}', [$tasks, 'update']);
$r->add('PATCH', '/tasks/{id}', [$tasks, 'update']);
$r->add('DELETE', '/tasks/{id}', [$tasks, 'delete']);

try {
    $r->dispatch($req);
} catch (HttpException $e) {
    Response::error($e->status, $e->getMessage(), $e->details);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Response::error(500, 'Error interno del servidor.');
}
