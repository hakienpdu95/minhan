#!/usr/bin/env bash
# Thử tải trên CSDL tạm minhan_load_test, chép từ CSDL đang dùng. Xem README.md.
#   run.sh up                dựng CSDL tạm, php-fpm và web server riêng ở cổng 8090
#   run.sh serve             chỉ bật lại php-fpm và web server
#   run.sh <kịch bản>        carry | confirm | summaries | close | views
#   run.sh down              tắt hai tiến trình đã bật và xóa CSDL tạm
set -euo pipefail
cd "$(dirname "$0")/../.."
ROOT=$PWD; DB=minhan_load_test; WORK=${WORK:-/tmp/minhan-load}; PHP_FPM=${PHP_FPM:-php-fpm8.5}; CADDY=${CADDY:-caddy}; K6=${K6:-k6}; WORKERS=${WORKERS:-20}
cfg() { php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo config($argv[1]);' "database.connections.mysql.$1"; }
export MYSQL_PWD; MYSQL_PWD=$(cfg password); SRC=${SRC:-$(cfg database)}; SQL=(-h"$(cfg host)" -P"$(cfg port)" -u"$(cfg username)")
[ "$SRC" != "$DB" ] || { echo "CSDL nguồn không được là CSDL thử tải"; exit 1; }
ENVS=(APP_ENV=staging APP_DEBUG=false APP_URL=http://127.0.0.1:8090 DB_DATABASE=$DB BROADCAST_CONNECTION=null MAIL_MAILER=array LOG_CHANNEL=single
      APP_CONFIG_CACHE=$WORK/config.php APP_ROUTES_CACHE=$WORK/routes.php APP_EVENTS_CACHE=$WORK/events.php SESSION_SECURE_COOKIE=false
      TURNSTILE_SITE_KEY= TURNSTILE_SECRET_KEY=) # bản thử chỉ nghe 127.0.0.1: k6 không giải được bước xác minh ở trang đăng nhập
q() { mysql "${SQL[@]}" "$DB" -Nse "$1"; }
stop() { for p in caddy fpm; do [ -f "$WORK/$p.pid" ] && kill "$(cat "$WORK/$p.pid")" 2>/dev/null && rm -f "$WORK/$p.pid"; done; true; }

case "${1:-}" in
up)
    mkdir -p "$WORK"; chmod 700 "$WORK"; stop
    PASS="Tai-$(head -c 12 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')-9x"; (umask 077; echo "$PASS" > "$WORK/pass")
    mysql "${SQL[@]}" -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    mysqldump "${SQL[@]}" --single-transaction --routines --triggers "$SRC" | mysql "${SQL[@]}" "$DB"
    HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT, ["cost" => 12]);' "$PASS")
    q "INSERT INTO users (id, name, email, password, status, created_at, updated_at) VALUES (UUID(), 'tai-goc', 'tai-goc@load.test', '$HASH', 'active', NOW(), NOW()); UPDATE users SET password = '$HASH' WHERE email = 'business_admin@demo.test'; DELETE FROM sessions; DELETE FROM cache"
    mysql "${SQL[@]}" "$DB" < tests/load/seed.sql
    DB_DATABASE=$DB php tests/load/identifiers.php
    "$ROOT/tests/load/run.sh" serve ;;
serve)
    stop
    env "${ENVS[@]}" php artisan config:cache -q; env "${ENVS[@]}" php artisan route:cache -q
    { echo "[global]"; echo "pid=$WORK/fpm.pid"; echo "error_log=$WORK/fpm.log"; echo "[load]"; echo "listen=$WORK/fpm.sock"; echo "pm=static"; echo "pm.max_children=$WORKERS"; echo "php_admin_value[memory_limit]=256M"; echo "php_admin_value[max_execution_time]=30"
      for e in "${ENVS[@]}"; do [ -z "${e#*=}" ] || echo "env[${e%%=*}]=\"${e#*=}\""; done; } > "$WORK/fpm.conf"
    printf '{\n admin off\n auto_https off\n}\nhttp://127.0.0.1:8090 {\n root * %s/public\n php_fastcgi unix/%s/fpm.sock {\n  read_timeout 120s\n }\n file_server\n}\n' "$ROOT" "$WORK" > "$WORK/Caddyfile"
    "$PHP_FPM" -y "$WORK/fpm.conf" -D
    setsid "$CADDY" run --config "$WORK/Caddyfile" --adapter caddyfile > "$WORK/caddy.log" 2>&1 < /dev/null & echo $! > "$WORK/caddy.pid"
    sleep 1; curl -sf -o /dev/null http://127.0.0.1:8090/login && echo 'Sẵn sàng ở http://127.0.0.1:8090' ;;
down)
    stop; rm -rf "${WORK:?}"/{config.php,routes.php,events.php,pass,fpm.sock}; mysql "${SQL[@]}" -e "DROP DATABASE IF EXISTS $DB" ;;
carry|confirm|summaries|close|views)
    WARDS=$(q "SELECT w.ward_code FROM users u JOIN (SELECT c.organization_id, MIN(l.ward_code) ward_code FROM consents c JOIN labor_profiles l ON l.person_id = c.person_id GROUP BY 1) w ON w.organization_id = u.organization_id WHERE u.email LIKE 'tai-b%' ORDER BY CAST(SUBSTRING(u.email, 6) AS UNSIGNED)" | paste -sd,)
    # Mỗi người dùng ảo một địa chỉ 127.0.1.x, nếu không giới hạn số lần đăng nhập theo IP sẽ chặn chính bài thử.
    LOAD_PASSWORD=$(cat "$WORK/pass") "$K6" run --quiet --no-usage-report --local-ips=127.0.1.1-127.0.1.200 -e LOAD_PASSWORD="$(cat "$WORK/pass")" -e SCENARIO="$1" -e WARDS="$WARDS" \
        -e PERIOD="$(q "SELECT id FROM reporting_periods WHERE code = 'TAI-2028'")" "${@:2}" tests/load/scenarios.js
    q "SELECT status, COUNT(*) FROM labor_profiles WHERE period_id = (SELECT id FROM reporting_periods WHERE code = 'TAI-2028') GROUP BY 1" ;;
*) sed -n 2,7p "$0"; exit 1 ;;
esac
