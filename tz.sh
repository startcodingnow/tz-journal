#!/usr/bin/env bash
#
# tz.sh — the one script to start and stop the TZ Journal sandbox.
#
#   ./tz.sh           Toggle:
#                       app running -> full stop: containers + Docker engine,
#                                      nothing Docker-related left in the
#                                      process list, data kept.
#                       app stopped -> asks how to start:
#                                       1) with existing data (default)
#                                       2) fresh — clean tables, installer runs
#                                          (DELETES ALL DATA, typed confirm)
#   ./tz.sh status     Only show the current state, change nothing.
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

APP_URL="http://localhost:8080"
DOCKER=(docker)

engine_active() {
    [ "$(systemctl is-active docker.service 2>/dev/null || true)" = "active" ]
}

# Resolve how to talk to the Docker daemon: plain `docker` (docker group)
# or, as a fallback, `sudo docker`.
pick_docker_cmd() {
    DOCKER=(docker)
    if docker info >/dev/null 2>&1; then
        return 0
    fi
    if sudo docker info >/dev/null 2>&1; then
        DOCKER=(sudo docker)
        return 0
    fi
    return 1
}

app_running() {
    engine_active || return 1
    pick_docker_cmd || return 1
    "${DOCKER[@]}" compose ps --services 2>/dev/null | grep -qx web
}

show_status() {
    if engine_active; then
        echo "Docker engine : running"
        if app_running; then
            echo "App           : running  ->  ${APP_URL}"
        else
            echo "App           : stopped"
        fi
    else
        echo "Docker engine : stopped"
        echo "App           : stopped"
    fi
}

wait_for_app() {
    local i
    for i in $(seq 1 60); do
        if curl -s -o /dev/null --max-time 2 "${APP_URL}/login"; then
            return 0
        fi
        printf '.'
        sleep 2
    done
    return 1
}

# ---------------------------------------------------------------------

if [ "${1:-}" = "status" ]; then
    show_status
    exit 0
fi

if [ "${1:-}" != "" ]; then
    echo "Usage: $0 [status]"
    exit 1
fi

# ============================== STOP ==============================

if app_running; then
    echo "App is running — stopping it completely."
    echo ""
    echo "1/2  Halting the containers..."
    "${DOCKER[@]}" compose stop

    echo "2/2  Stopping the Docker engine (docker.socket, docker.service, containerd)..."
    sudo systemctl stop docker.socket docker.service containerd

    sleep 1
    if pgrep -x dockerd >/dev/null 2>&1 || pgrep -x containerd >/dev/null 2>&1; then
        echo ""
        echo "WARNING: Docker processes are still visible:"
        pgrep -ax dockerd 2>/dev/null || true
        pgrep -ax containerd 2>/dev/null || true
        exit 1
    fi

    echo ""
    echo "Stopped. No Docker-related processes remain — your data is safe."
    echo "Start again any time with:  ./tz.sh"
    exit 0
fi

# ============================== START ==============================

echo "App is not running."
echo ""
echo "How should it start?"
echo "   1) with existing data (default — users, trades, accounts stay)"
echo "   2) fresh — clean tables, installer runs (DELETES ALL DATA)"
read -r -p "Choose [1/2]: " choice || true
choice="${choice:-1}"

FRESH=0
if [ "${choice,,}" = "2" ] || [ "${choice,,}" = "fresh" ]; then
    echo ""
    echo "WARNING: a fresh start deletes EVERY user, trade, import and account."
    read -r -p "Type 'fresh' to confirm: " confirm || true
    if [ "${confirm,,}" != "fresh" ]; then
        echo ""
        echo "Not confirmed — nothing was changed."
        exit 0
    fi
    FRESH=1
fi

echo ""

# 1/3 — Docker engine
if engine_active; then
    echo "1/3  Docker engine already running."
else
    echo "1/3  Starting the Docker engine..."
    sudo systemctl start docker.service
fi

if ! pick_docker_cmd; then
    echo ""
    echo "ERROR: cannot talk to the Docker daemon."
    echo "If this is a permissions problem: log out and back in once (docker group),"
    echo "then run ./tz.sh again."
    exit 1
fi

# 2/3 — containers
if [ "$FRESH" = "1" ]; then
    echo "2/3  Removing the database volume (clean tables)..."
    "${DOCKER[@]}" compose down -v --remove-orphans
fi

echo "2/3  Starting the containers..."
"${DOCKER[@]}" compose up -d

# 3/3 — wait until the app answers
printf '3/3  Waiting for the app'
if wait_for_app; then
    echo ""
    echo ""
    echo "App is up: ${APP_URL}"
    if [ "$FRESH" = "1" ]; then
        echo "Fresh instance — the installer will appear; create your admin login there,"
        echo "then import your NinjaTrader exports on the Import page."
    else
        echo "Your data is intact — log in as usual."
    fi
    echo "Stop any time with:  ./tz.sh"
else
    echo ""
    echo ""
    echo "The app did not respond within 2 minutes."
    echo "Check what happened with:  ${DOCKER[*]} compose logs web"
    exit 1
fi
