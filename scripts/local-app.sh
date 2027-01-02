#!/usr/bin/env bash
# Run LovinceTracker as an app on this computer. It runs only when you start it: nothing starts at login.
#
#   scripts/local-app.sh install    build, add the services and the "LovinceTracker" launcher, then start it
#   scripts/local-app.sh update     rebuild after code changes (restarts it only if it was running)
#   scripts/local-app.sh open       start LovinceTracker if needed and open its window (what the launcher runs)
#   scripts/local-app.sh start      start the server, scheduler and queue worker without a window
#   scripts/local-app.sh stop       stop all of them
#   scripts/local-app.sh status     show service state
#   scripts/local-app.sh logs       follow the app's logs
#   scripts/local-app.sh autostart on|off   also open LovinceTracker when you log in (off by default)
#   scripts/local-app.sh uninstall  stop and remove the services and launcher (keeps your data)
#
# Everything runs as your user (systemd --user): no sudo, listening on 127.0.0.1 only.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
API="$ROOT/apps/api"
PORT="${FOCUS_PORT:-8765}"
URL="http://localhost:$PORT"
UNIT_DIR="$HOME/.config/systemd/user"
DESKTOP_FILE="$HOME/.local/share/applications/focus.desktop"
AUTOSTART_FILE="${XDG_CONFIG_HOME:-$HOME/.config}/autostart/focus.desktop"
BROWSER_PROFILE="${XDG_DATA_HOME:-$HOME/.local/share}/lovincetracker/browser"
APP_UNIT="focus-app.service"
SCHEDULER_UNIT="focus-scheduler.service"
QUEUE_UNIT="focus-queue.service"
LIVE_UNIT="focus-live.service"
LIVE_PORT=8766
CACHE="$API/bootstrap/cache"
PROD_ENV=(
    APP_ENV=production
    APP_DEBUG=false
    "APP_URL=$URL"
    LOG_LEVEL=info
    "REVERB_PORT=$LIVE_PORT"
    "REVERB_SERVER_PORT=$LIVE_PORT"
    "APP_CONFIG_CACHE=$CACHE/installed-config.php"
    "APP_ROUTES_CACHE=$CACHE/installed-routes.php"
    "APP_EVENTS_CACHE=$CACHE/installed-events.php"
)
OPCACHE=(-d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.memory_consumption=192 -d opcache.interned_strings_buffer=16 -d opcache.max_accelerated_files=30000)

say() { printf '\033[1;32m▸\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31m✗\033[0m %s\n' "$*" >&2; exit 1; }

require() {
    for cmd in php composer node pnpm systemctl; do
        command -v "$cmd" >/dev/null || fail "$cmd is required but not installed."
    done
    php -m | grep -qi pdo_sqlite || fail "PHP's SQLite driver is missing: sudo apt install php8.4-sqlite3"
    [ -f "$API/.env" ] || fail "apps/api/.env is missing — follow the setup steps in README.md first."
}

prod_env() {
    env "${PROD_ENV[@]}" "$@"
}

env_lines() {
    printf 'Environment=%s\n' "${PROD_ENV[@]}"
}

build() {
    say "Installing dependencies"
    (cd "$ROOT" && pnpm install --frozen-lockfile)
    (cd "$API" && composer install --no-interaction --quiet --optimize-autoloader)

    say "Updating the database"
    (cd "$API" && prod_env php artisan migrate --force)

    say "Building the app"
    (cd "$ROOT" && pnpm build)

    say "Caching config, routes and events"
    (cd "$API" && prod_env php artisan config:cache && prod_env php artisan route:cache && prod_env php artisan event:cache)

    say "Checking the setup"
    (cd "$API" && prod_env php artisan focus:doctor) || fail "Fix the items above, then run this again."
}

write_units() {
    local php
    php="$(command -v php)"
    mkdir -p "$UNIT_DIR"

    cat >"$UNIT_DIR/$APP_UNIT" <<UNIT
[Unit]
Description=LovinceTracker productivity app ($URL)
After=network.target
Wants=$SCHEDULER_UNIT $QUEUE_UNIT $LIVE_UNIT

[Service]
WorkingDirectory=$API/public
$(env_lines)
Environment=PHP_CLI_SERVER_WORKERS=4
ExecStart=$php -d expose_php=0 ${OPCACHE[*]} -S 127.0.0.1:$PORT $API/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
Restart=on-failure
SuccessExitStatus=143
RestartSec=3

[Install]
WantedBy=default.target
UNIT

    cat >"$UNIT_DIR/$SCHEDULER_UNIT" <<UNIT
[Unit]
Description=LovinceTracker scheduler (saves the daily report at 23:55)
After=$APP_UNIT
PartOf=$APP_UNIT

[Service]
WorkingDirectory=$API
$(env_lines)
ExecStartPre=$php artisan focus:daily-report --missing=7
ExecStartPre=$php artisan focus:journal-draft --missing=7
ExecStart=$php artisan schedule:work
Restart=on-failure
SuccessExitStatus=143
RestartSec=10

[Install]
WantedBy=default.target
UNIT

    cat >"$UNIT_DIR/$QUEUE_UNIT" <<UNIT
[Unit]
Description=LovinceTracker queue worker (runs background jobs such as the nightly reports)
After=$APP_UNIT
PartOf=$APP_UNIT

[Service]
WorkingDirectory=$API
$(env_lines)
ExecStart=$php ${OPCACHE[*]} artisan queue:work --tries=3 --sleep=3 --max-time=3600 --memory=192
Restart=always
SuccessExitStatus=143
RestartSec=5

[Install]
WantedBy=default.target
UNIT

    cat >"$UNIT_DIR/$LIVE_UNIT" <<UNIT
[Unit]
Description=LovinceTracker live updates (socket server on port $LIVE_PORT)
After=$APP_UNIT
PartOf=$APP_UNIT

[Service]
WorkingDirectory=$API
$(env_lines)
ExecStart=$php ${OPCACHE[*]} artisan reverb:start --host=127.0.0.1 --port=$LIVE_PORT
Restart=always
SuccessExitStatus=143
RestartSec=5

[Install]
WantedBy=default.target
UNIT
}

browser_cmd() {
    for browser in brave-browser google-chrome chromium chromium-browser microsoft-edge; do
        if command -v "$browser" >/dev/null; then
            echo "$browser --user-data-dir=$BROWSER_PROFILE --no-first-run --no-default-browser-check --app=$URL --class=LovinceTracker"
            return
        fi
    done
    echo "xdg-open $URL"
}

write_launcher() {
    local exec="$ROOT/scripts/local-app.sh open"
    mkdir -p "$(dirname "$DESKTOP_FILE")"
    cat >"$DESKTOP_FILE" <<DESKTOP
[Desktop Entry]
Type=Application
Name=LovinceTracker
Comment=Tasks, goals, blockers, journal and daily reports
Exec=$exec
Icon=$API/public/icons/icon-512.png
Categories=Office;ProjectManagement;
StartupWMClass=LovinceTracker
Terminal=false
DESKTOP
    command -v update-desktop-database >/dev/null && update-desktop-database "$(dirname "$DESKTOP_FILE")" 2>/dev/null || true
}

write_autostart() {
    mkdir -p "$(dirname "$AUTOSTART_FILE")"
    cat >"$AUTOSTART_FILE" <<DESKTOP
[Desktop Entry]
Type=Application
Name=LovinceTracker
Comment=Open LovinceTracker when you log in
Exec=$ROOT/scripts/local-app.sh open
Icon=$API/public/icons/icon-512.png
Terminal=false
X-GNOME-Autostart-enabled=true
X-GNOME-Autostart-Delay=3
DESKTOP
}

running() { systemctl --user is-active --quiet "$APP_UNIT"; }

start_app() {
    running || systemctl --user start "$APP_UNIT"
    wait_until_up
}

register_units() {
    write_units
    systemctl --user daemon-reload
    systemctl --user disable "$APP_UNIT" "$QUEUE_UNIT" "$LIVE_UNIT" >/dev/null 2>&1 || true
    systemctl --user enable "$SCHEDULER_UNIT" >/dev/null 2>&1 || true
}

wait_until_up() {
    for _ in $(seq 1 30); do
        curl -fsS -o /dev/null "$URL/up" 2>/dev/null && return 0
        sleep 0.5
    done
    fail "LovinceTracker did not start. Check: scripts/local-app.sh logs"
}

case "${1:-}" in
    install)
        require
        build
        register_units
        write_launcher
        if [ "${FOCUS_AUTOSTART:-0}" = "1" ]; then
            write_autostart
        else
            rm -f "$AUTOSTART_FILE"
        fi
        start_app
        say "LovinceTracker is running at $URL"
        say "From now on, open it from your app menu (\"LovinceTracker\") — that starts it. Stop it with: pnpm app:stop"
        ;;
    update)
        require
        build
        was_running=0
        running && was_running=1
        register_units
        write_launcher
        if [ "$was_running" = 1 ]; then
            systemctl --user restart "$APP_UNIT"
            wait_until_up
            say "Updated and restarted — $URL"
        else
            say "Updated. Open LovinceTracker from your app menu to start it."
        fi
        ;;
    start)
        start_app
        say "LovinceTracker is running at $URL (stop: pnpm app:stop)"
        ;;
    stop)
        systemctl --user stop "$APP_UNIT" "$SCHEDULER_UNIT" "$QUEUE_UNIT" "$LIVE_UNIT"
        say "LovinceTracker is stopped. Open it from your app menu to start it again."
        ;;
    status)
        systemctl --user --no-pager status "$APP_UNIT" "$SCHEDULER_UNIT" "$QUEUE_UNIT" "$LIVE_UNIT" || true
        ;;
    logs)
        journalctl --user -u "$APP_UNIT" -u "$SCHEDULER_UNIT" -u "$QUEUE_UNIT" -u "$LIVE_UNIT" -f &
        tail -n 50 -F "$API"/storage/logs/laravel-*.log
        ;;
    open)
        start_app
        nohup $(browser_cmd) >/dev/null 2>&1 &
        ;;
    autostart)
        case "${2:-}" in
            on) write_autostart && say "LovinceTracker will start and open when you log in." ;;
            off) rm -f "$AUTOSTART_FILE" && say "LovinceTracker won't start at login; open it from your app menu." ;;
            *) fail "Use: scripts/local-app.sh autostart on|off" ;;
        esac
        ;;
    uninstall)
        systemctl --user disable --now "$APP_UNIT" "$SCHEDULER_UNIT" "$QUEUE_UNIT" "$LIVE_UNIT" 2>/dev/null || true
        rm -f "$UNIT_DIR/$APP_UNIT" "$UNIT_DIR/$SCHEDULER_UNIT" "$UNIT_DIR/$QUEUE_UNIT" "$UNIT_DIR/$LIVE_UNIT" "$DESKTOP_FILE" "$AUTOSTART_FILE"
        systemctl --user daemon-reload
        say "Removed the services and launcher. Your data in apps/api/database is untouched."
        ;;
    *)
        sed -n '2,12p' "$0" | sed 's/^# \{0,1\}//'
        exit 1
        ;;
esac
