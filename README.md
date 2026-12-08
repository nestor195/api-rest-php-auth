# API REST de tareas con login y tokens (PHP + MySQL)

API REST en PHP 8.1+ puro (sin frameworks ni Composer) con MySQL. Registro, login con
**JWT de acceso de corta duración** y **refresh tokens con rotación**, y un CRUD de tareas
donde cada usuario solo ve las suyas.

Proyecto de portfolio. Código simple y legible, pensado para mostrar cómo se arma una API segura desde cero.

## Qué incluye

- Registro y login con `password_hash` / `password_verify` (bcrypt/argon2 según el servidor).
- Access token JWT HS256 (15 min por defecto), implementado a mano, sin librerías.
- Refresh token aleatorio, guardado **hasheado** (SHA-256) en la base. Rotación en cada uso y
  detección de reutilización: si se usa un token ya revocado, se revocan todas las sesiones del usuario.
- Límite de intentos de login fallidos (5 cada 15 minutos por email + IP).
- Consultas con PDO y sentencias preparadas (sin SQL armado con datos del usuario).
- Validación de entrada con errores 422 por campo, respuestas JSON consistentes, CORS configurable.
- Paginación, filtro por estado y búsqueda de texto en `/tasks`.
- Script de prueba de punta a punta (`tests/smoke.sh`).

## Instalación

Requisitos: PHP 8.1+ con `pdo_mysql`, y MySQL/MariaDB.

```bash
git clone https://github.com/nestor195/api-rest-php-auth.git
cd api-rest-php-auth
mysql -u root -p < sql/schema.sql
cp .env.example .env        # editá credenciales y JWT_SECRET
php -S localhost:8000 -t public
```

Generar un secreto: `php -r "echo bin2hex(random_bytes(32));"`

Probar: `bash tests/smoke.sh`

## Endpoints

| Método | Ruta | Auth | Descripción |
|---|---|---|---|
| POST | `/auth/register` | no | Crea usuario y devuelve tokens |
| POST | `/auth/login` | no | Devuelve tokens |
| POST | `/auth/refresh` | no | Cambia un refresh token por un par nuevo |
| POST | `/auth/logout` | no | Revoca el refresh token enviado |
| GET | `/auth/me` | Bearer | Datos del usuario actual |
| GET | `/tasks` | Bearer | Lista (`?status=`, `?q=`, `?page=`, `?per_page=`) |
| POST | `/tasks` | Bearer | Crea tarea |
| GET | `/tasks/{id}` | Bearer | Detalle |
| PUT/PATCH | `/tasks/{id}` | Bearer | Actualiza |
| DELETE | `/tasks/{id}` | Bearer | Borra (204) |

Estados de tarea: `pendiente`, `en_progreso`, `hecha`.

## Ejemplos con curl y respuestas esperadas

Los valores (ids, tokens, fechas) son de ejemplo. Los tokens reales son más largos.

### Registro: `POST /auth/register` (201)

```bash
curl -X POST localhost:8000/auth/register -H 'Content-Type: application/json' \
  -d '{"name":"Ana","email":"ana@example.com","password":"clave12345"}'
```

```json
{
  "user": { "id": 1, "name": "Ana", "email": "ana@example.com" },
  "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOjEs...",
  "refresh_token": "9f2c1b7a4e0d...64 caracteres hexadecimales",
  "token_type": "Bearer",
  "expires_in": 900
}
```

### Login: `POST /auth/login` (200)

```bash
curl -X POST localhost:8000/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"ana@example.com","password":"clave12345"}'
```

Devuelve el mismo formato que el registro (`user`, `access_token`, `refresh_token`, `token_type`, `expires_in`).

### Renovar sesión: `POST /auth/refresh` (200)

```bash
curl -X POST localhost:8000/auth/refresh -H 'Content-Type: application/json' \
  -d '{"refresh_token":"REFRESH"}'
```

```json
{
  "access_token": "eyJhbGciOiJIUzI1NiIs...",
  "refresh_token": "b41d8e03c7a9...nuevo, el anterior queda revocado",
  "token_type": "Bearer",
  "expires_in": 900
}
```

### Cerrar sesión: `POST /auth/logout` (204, sin cuerpo)

```bash
curl -X POST localhost:8000/auth/logout -H 'Content-Type: application/json' \
  -d '{"refresh_token":"REFRESH"}'
```

### Usuario actual: `GET /auth/me` (200)

```bash
curl localhost:8000/auth/me -H "Authorization: Bearer TOKEN"
```

```json
{
  "user": { "id": 1, "name": "Ana", "email": "ana@example.com", "created_at": "2026-12-08 10:15:00" }
}
```

### Crear tarea: `POST /tasks` (201)

```bash
curl -X POST localhost:8000/tasks -H "Authorization: Bearer TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"title":"Preparar presupuesto","due_date":"2026-12-31"}'
```

```json
{
  "data": {
    "id": 1,
    "user_id": 1,
    "title": "Preparar presupuesto",
    "description": null,
    "status": "pendiente",
    "due_date": "2026-12-31",
    "created_at": "2026-12-08 10:20:00",
    "updated_at": "2026-12-08 10:20:00"
  }
}
```

### Listar tareas: `GET /tasks` (200)

```bash
curl "localhost:8000/tasks?status=pendiente&page=1&per_page=20" -H "Authorization: Bearer TOKEN"
```

```json
{
  "data": [
    {
      "id": 1,
      "user_id": 1,
      "title": "Preparar presupuesto",
      "description": null,
      "status": "pendiente",
      "due_date": "2026-12-31",
      "created_at": "2026-12-08 10:20:00",
      "updated_at": "2026-12-08 10:20:00"
    }
  ],
  "meta": { "page": 1, "per_page": 20, "total": 1, "pages": 1 }
}
```

### Detalle, actualizar y borrar

- `GET /tasks/1` (200): `{ "data": { ...la tarea... } }`
- `PATCH /tasks/1` (200) con `{"status":"hecha"}`: devuelve la tarea actualizada, igual que arriba pero con `"status": "hecha"`.
- `DELETE /tasks/1` (204): sin cuerpo.

## Errores

Todos tienen la forma `{"error": "mensaje"}`, y los de validación suman `details` con el detalle por campo.

| Código | Cuándo | Ejemplo de respuesta |
|---|---|---|
| 400 | Cuerpo que no es un JSON válido | `{"error":"El cuerpo debe ser un JSON válido (objeto)."}` |
| 401 | Sin token, token inválido o vencido, login incorrecto, refresh inválido | `{"error":"Token inválido o vencido."}` |
| 404 | Ruta o tarea inexistente (o de otro usuario) | `{"error":"Tarea no encontrada."}` |
| 405 | Método no permitido para esa ruta | `{"error":"Método no permitido."}` |
| 409 | Email ya registrado | `{"error":"Ya existe un usuario con ese email."}` |
| 422 | Datos inválidos | `{"error":"Datos inválidos.","details":{"title":"Obligatorio, hasta 200 caracteres."}}` |
| 429 | Más de 5 intentos de login fallidos en 15 minutos | `{"error":"Demasiados intentos. Probá de nuevo en unos minutos."}` |
| 500 | Error interno | `{"error":"Error interno del servidor."}` |

## Convención de base de datos

Cada columna lleva el prefijo de su tabla: `users` (`u_id`, `u_name`, `u_email`...), `refresh_tokens` (`rt_id`, `rt_user_id`, `rt_token_hash`, `rt_expires_at`...), `login_attempts` (`la_*`) y `tasks` (`t_id`, `t_user_id`, `t_title`...). Las respuestas JSON de la API siguen usando nombres simples (`id`, `name`, `title`), la traducción se hace con alias en las consultas SQL.

## Estructura

```
public/index.php         punto de entrada y rutas
src/                     Router, Request/Response, Jwt, Auth, controladores
sql/schema.sql           tablas
tests/smoke.sh           prueba de punta a punta
```

## Para producción

Esto es una demo. Antes de usarla en serio: servir solo por HTTPS, fijar `CORS_ORIGIN` al dominio real,
usar un `JWT_SECRET` propio y rotarlo si se filtra, limitar intentos también a nivel servidor web y
agregar registro de auditoría.

## Licencia

MIT
