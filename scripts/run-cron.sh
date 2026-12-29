#!/usr/bin/env bash
# ==============================================================================
# Wrapper Eksekusi Cron Job magangSP (Flock + Timeout + Syslog + Status Telemetry)
# ==============================================================================
set -uo pipefail

export TZ="Asia/Jakarta"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
TARGET_USER="magangsp"

# Pastikan selalu berjalan sebagai user magangsp agar kepemilikan file/log tidak rusak
if [ "$(id -un)" = "root" ]; then
    exec su -s /bin/bash "$TARGET_USER" -c "exec $(printf '%q ' "$0" "$@")"
fi

JOB_NAME="${1:-all}"
shift || true

# Sanitasi nama job untuk nama file lock
SAFE_JOB="$(echo "$JOB_NAME" | tr -cd 'a-zA-Z0-9_-')"
[ -z "$SAFE_JOB" ] && SAFE_JOB="all"

LOCK_DIR="$PROJECT_DIR/writable/cache"
LOG_DIR="$PROJECT_DIR/writable/logs"
LOCK_FILE="$LOCK_DIR/cron-${SAFE_JOB}.lock"
CRON_LOG="$LOG_DIR/cron.log"
TIMEOUT_SECONDS="${CRON_TIMEOUT_SECONDS:-900}"

mkdir -p "$LOCK_DIR" "$LOG_DIR"

if [ -x "/usr/bin/php8.4" ]; then
    PHP_BIN="/usr/bin/php8.4"
elif command -v php8.4 >/dev/null 2>&1; then
    PHP_BIN="$(command -v php8.4)"
elif command -v php8.3 >/dev/null 2>&1; then
    PHP_BIN="$(command -v php8.3)"
else
    PHP_BIN="$(command -v php)"
fi

log_syslog() {
    local level="$1"
    local msg="$2"
    if command -v logger >/dev/null 2>&1; then
        logger -p "user.${level}" -t "magangsp-cron" "$msg" || true
    fi
}

cd "$PROJECT_DIR" || exit 1

START_TS="$(date +%s)"
START_ISO="$(date '+%Y-%m-%d %H:%M:%S %Z')"

exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    MSG="[$START_ISO] [SKIP-LOCKED] job=${SAFE_JOB} masih berjalan di proses lain (lock: $LOCK_FILE)"
    echo "$MSG" >> "$CRON_LOG"
    log_syslog "warning" "SKIP-LOCKED job=${SAFE_JOB}"
    exit 0
fi

log_syslog "info" "START job=${SAFE_JOB} args=$*"

timeout --signal=TERM --kill-after=30 "$TIMEOUT_SECONDS" \
    "$PHP_BIN" "$PROJECT_DIR/spark" cron:run "$JOB_NAME" "$@" >> "$CRON_LOG" 2>&1
RC=$?

END_TS="$(date +%s)"
DURATION="$((END_TS - START_TS))"
END_ISO="$(date '+%Y-%m-%d %H:%M:%S %Z')"

if [ "$RC" -eq 0 ]; then
    log_syslog "info" "OK job=${SAFE_JOB} duration=${DURATION}s exit=${RC}"
elif [ "$RC" -eq 124 ]; then
    echo "[$END_ISO] [TIMEOUT] job=${SAFE_JOB} melebihi batas ${TIMEOUT_SECONDS}s" >> "$CRON_LOG"
    log_syslog "err" "TIMEOUT job=${SAFE_JOB} duration=${DURATION}s limit=${TIMEOUT_SECONDS}s"
else
    echo "[$END_ISO] [ERROR] job=${SAFE_JOB} gagal dengan exit_code=${RC} (${DURATION}s)" >> "$CRON_LOG"
    log_syslog "err" "FAILED job=${SAFE_JOB} duration=${DURATION}s exit=${RC}"
fi

exit "$RC"
