#!/usr/bin/env bash
# Prueba rápida de punta a punta contra el servidor local.
# Uso: php -S localhost:8000 -t public   (en otra terminal)  y luego: bash tests/smoke.sh
BASE="${1:-http://localhost:8000}"
EMAIL="demo$RANDOM@example.com"
ok(){ echo "OK   $1"; }; fail(){ echo "FALLA $1 (HTTP $2)"; exit 1; }
req(){ curl -s -o /tmp/smoke.out -w '%{http_code}' "$@"; }
js(){ python3 -c "import json,sys;print(json.load(open('/tmp/smoke.out'))$1)"; }

c=$(req -X POST "$BASE/auth/register" -H 'Content-Type: application/json' -d "{\"name\":\"Demo\",\"email\":\"$EMAIL\",\"password\":\"clave12345\"}")
[ "$c" = 201 ] && ok "registro" || fail "registro" "$c"
ACCESS=$(js "['access_token']"); REFRESH=$(js "['refresh_token']")

c=$(req "$BASE/tasks"); [ "$c" = 401 ] && ok "sin token -> 401" || fail "sin token" "$c"

c=$(req -X POST "$BASE/tasks" -H "Authorization: Bearer $ACCESS" -H 'Content-Type: application/json' -d '{"title":"Primera tarea","due_date":"2026-12-31"}')
[ "$c" = 201 ] && ok "crear tarea" || fail "crear tarea" "$c"
ID=$(js "['data']['id']")

c=$(req -X PATCH "$BASE/tasks/$ID" -H "Authorization: Bearer $ACCESS" -H 'Content-Type: application/json' -d '{"status":"hecha"}')
[ "$c" = 200 ] && ok "actualizar estado" || fail "actualizar" "$c"

c=$(req "$BASE/tasks?status=hecha" -H "Authorization: Bearer $ACCESS"); [ "$c" = 200 ] && ok "filtrar" || fail "filtrar" "$c"

c=$(req -X POST "$BASE/tasks" -H "Authorization: Bearer $ACCESS" -H 'Content-Type: application/json' -d '{"title":""}')
[ "$c" = 422 ] && ok "validación -> 422" || fail "validación" "$c"

c=$(req -X POST "$BASE/auth/refresh" -H 'Content-Type: application/json' -d "{\"refresh_token\":\"$REFRESH\"}")
[ "$c" = 200 ] && ok "refresh" || fail "refresh" "$c"
c=$(req -X POST "$BASE/auth/refresh" -H 'Content-Type: application/json' -d "{\"refresh_token\":\"$REFRESH\"}")
[ "$c" = 401 ] && ok "refresh reutilizado -> 401" || fail "reuso refresh" "$c"

c=$(req -X DELETE "$BASE/tasks/$ID" -H "Authorization: Bearer $ACCESS"); [ "$c" = 204 ] && ok "borrar" || fail "borrar" "$c"
c=$(req -X POST "$BASE/auth/login" -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"mala\"}")
[ "$c" = 401 ] && ok "login incorrecto -> 401" || fail "login malo" "$c"
echo "Todo bien."
