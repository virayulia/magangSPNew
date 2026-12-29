#!/usr/bin/env bash
# ==============================================================================
# Script Deployment & Setup Otomasi Cron Job magangSP (CloudPanel / VPS)
# PT Semen Padang - Sistem Informasi Magang & Penelitian
# ==============================================================================

set -euo pipefail

# Warna untuk output terminal
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m' # No Color

echo -e "${YELLOW}===================================================================${NC}"
echo -e "${YELLOW}           Memulai Deployment & Aktivasi Cron Job magangSP         ${NC}"
echo -e "${YELLOW}===================================================================${NC}"

# 1. Tentukan Direktori Proyek, User Target & Deteksi PHP Binary
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$PROJECT_DIR"
TARGET_USER="magangsp"
CURRENT_USER="$(id -un)"
echo -e "-> Direktori Proyek: ${GREEN}$PROJECT_DIR${NC} (Runner: $CURRENT_USER, Target User: $TARGET_USER)"

run_as_target() {
    if [ "$CURRENT_USER" = "root" ]; then
        su -s /bin/bash "$TARGET_USER" -c "$*"
    else
        bash -c "$*"
    fi
}

if command -v php8.4 &> /dev/null; then
    PHP_BIN="$(command -v php8.4)"
elif command -v php8.3 &> /dev/null; then
    PHP_BIN="$(command -v php8.3)"
elif command -v php &> /dev/null; then
    PHP_BIN="$(command -v php)"
else
    echo -e "${RED}[ERROR] PHP CLI tidak ditemukan di server!${NC}"
    exit 1
fi
echo -e "-> Menggunakan PHP CLI: ${GREEN}$PHP_BIN${NC} ($($PHP_BIN -r 'echo PHP_VERSION;'))"

# 2. Git Pull Aman (Hanya jika working tree bersih & bukan mode --cron-only)
if [ "${1:-}" != "--cron-only" ] && [ -d ".git" ]; then
    echo -e "\n-> Memeriksa status Git repository..."
    if [ -n "$(run_as_target "git -C '$PROJECT_DIR' status --porcelain" 2>/dev/null || true)" ]; then
        echo -e "${YELLOW}[WARN] Working tree memiliki perubahan lokal — git pull dilewati agar hardening/perubahan lokal tidak tertimpa.${NC}"
    else
        CURRENT_BRANCH="$(run_as_target "git -C '$PROJECT_DIR' rev-parse --abbrev-ref HEAD" 2>/dev/null || echo "main")"
        run_as_target "git -C '$PROJECT_DIR' pull --ff-only origin '$CURRENT_BRANCH'" || \
        run_as_target "git -C '$PROJECT_DIR' pull --ff-only origin main" || \
        echo -e "${YELLOW}Peringatan: Git pull dilewati atau branch berbeda.${NC}"
    fi
fi

# 3. Update Composer Dependencies (Lewati jika --cron-only)
if [ "${1:-}" != "--cron-only" ] && [ -f "composer.json" ]; then
    echo -e "\n-> Mengoptimasi dependencies dengan Composer..."
    if command -v composer &> /dev/null; then
        COMPOSER_BIN="$(command -v composer)"
        run_as_target "cd '$PROJECT_DIR' && '$PHP_BIN' '$COMPOSER_BIN' install --no-dev --optimize-autoloader --no-interaction"
    elif [ -f "composer.phar" ]; then
        run_as_target "cd '$PROJECT_DIR' && '$PHP_BIN' composer.phar install --no-dev --optimize-autoloader --no-interaction"
    else
        echo -e "${YELLOW}Composer tidak ditemukan di PATH, melewati composer install.${NC}"
    fi
    rm -f vendor/composer/platform_check.php
fi

# 4. Pastikan Direktori Writable & Permissions Aman (Tanpa +x pada file upload!)
echo -e "\n-> Menyesuaikan hak akses direktori writable, upload, dan .env..."
mkdir -p writable/cache writable/logs writable/session writable/uploads public/uploads scripts

if [ "$CURRENT_USER" = "root" ]; then
    chown -R "$TARGET_USER:$TARGET_USER" writable/ public/uploads/ scripts/
    [ -f ".env" ] && chown "$TARGET_USER:$TARGET_USER" .env
fi

find writable/ -type d -exec chmod 770 {} +
find writable/ -type f -exec chmod 660 {} +
find public/uploads/ -type d -exec chmod 750 {} +
find public/uploads/ -type f -exec chmod 640 {} +
[ -f ".env" ] && chmod 600 .env
chmod 750 spark scripts/run-cron.sh

# 5. Jalankan Migrasi Database (idempoten, termasuk tabel email_queue) & Bersihkan Cache
echo -e "\n-> Menjalankan migrasi database & membersihkan cache sistem..."
run_as_target "cd '$PROJECT_DIR' && '$PHP_BIN' spark migrate" || true
run_as_target "cd '$PROJECT_DIR' && '$PHP_BIN' spark cache:clear" || true

# 5b. Restart Supervisor Email Queue Worker (jika tersedia & dijalankan sebagai root)
if [ "$CURRENT_USER" = "root" ] && command -v supervisorctl >/dev/null 2>&1; then
    if [ -f "/etc/supervisor/conf.d/magangsp-mail-worker.conf" ]; then
        echo -e "\n-> Memuat ulang Supervisor worker antrian email (magangsp-mail-worker)..."
        supervisorctl reread >/dev/null 2>&1 || true
        supervisorctl update >/dev/null 2>&1 || true
        supervisorctl restart magangsp-mail-worker:* >/dev/null 2>&1 || true
    fi
fi

# 6. Setup / Update Crontab User Target (magangsp) Secara Otomatis
echo -e "\n-> Mengonfigurasi Crontab Jadwal (User: $TARGET_USER, TZ=Asia/Jakarta)..."

CRON_LOG="$PROJECT_DIR/writable/logs/cron.log"
CRON_WRAPPER="$PROJECT_DIR/scripts/run-cron.sh"
touch "$CRON_LOG"
[ "$CURRENT_USER" = "root" ] && chown "$TARGET_USER:$TARGET_USER" "$CRON_LOG"
chmod 660 "$CRON_LOG"

CRON_START="# >>> magangsp-cron-cloudpanel >>>"
CRON_END="# <<< magangsp-cron-cloudpanel <<<"

# Jadwal sesuai SLA aplikasi (Timezone Asia/Jakarta):
# 07:00 -> auto-tolak
# 09:00 -> remind-pembimbing
# 09:10 -> remind-unit
# 10:00 -> remind-laporan
# 14:00 -> email-akhir
# 16:00 -> remind-berkas
CRON_ENTRIES="$CRON_START
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
TZ=Asia/Jakarta
0 7 * * * $CRON_WRAPPER auto-tolak
0 9 * * * $CRON_WRAPPER remind-pembimbing
10 9 * * * $CRON_WRAPPER remind-unit
0 10 * * * $CRON_WRAPPER remind-laporan
0 14 * * * $CRON_WRAPPER email-akhir
0 16 * * * $CRON_WRAPPER remind-berkas
$CRON_END"

if [ "$CURRENT_USER" = "root" ]; then
    EXISTING_CRON="$(crontab -u "$TARGET_USER" -l 2>/dev/null || true)"
else
    EXISTING_CRON="$(crontab -l 2>/dev/null || true)"
fi

CLEANED_CRON="$(printf '%s\n' "$EXISTING_CRON" | sed "/^$CRON_START$/,/^$CRON_END$/d" | sed '/^[[:space:]]*$/d')"

if [ -n "$CLEANED_CRON" ]; then
    NEW_CRONTAB="${CLEANED_CRON}"$'\n'"${CRON_ENTRIES}"
else
    NEW_CRONTAB="${CRON_ENTRIES}"
fi

if [ "$CURRENT_USER" = "root" ]; then
    printf '%s\n' "$NEW_CRONTAB" | crontab -u "$TARGET_USER" -
else
    printf '%s\n' "$NEW_CRONTAB" | crontab -
fi

echo -e "${GREEN}[OK] Crontab user '$TARGET_USER' berhasil diaktifkan dan diperbarui!${NC}"

echo -e "\n${YELLOW}===================================================================${NC}"
echo -e "${GREEN}             Deployment Selesai & Cron Job Berhasil Aktif!        ${NC}"
echo -e "${YELLOW}===================================================================${NC}"
echo -e "Daftar Cron Aktif (User: ${GREEN}$TARGET_USER${NC}, TZ=Asia/Jakarta):"
echo -e "1. [07:00] Auto Tolak Tidak Konfirmasi        (auto-tolak)"
echo -e "2. [09:00] Reminder Penetapan Pembimbing Unit (remind-pembimbing)"
echo -e "3. [09:10] Reminder Pimpinan Unit H-3 Masuk   (remind-unit)"
echo -e "4. [10:00] Reminder Upload Laporan & Absensi  (remind-laporan)"
echo -e "5. [14:00] Email Akhir Program & Feedback     (email-akhir)"
echo -e "6. [16:00] Reminder Lengkapi Berkas BPJS TK   (remind-berkas)"
echo -e "\nMonitoring:"
echo -e "  - Status JSON : ${GREEN}$PHP_BIN spark cron:run --status${NC}"
echo -e "  - Dry-Run Tes : ${GREEN}$PHP_BIN spark cron:run all --dry-run${NC}"
echo -e "  - Log File    : ${GREEN}$CRON_LOG${NC}"
echo -e "  - Journald    : ${GREEN}journalctl -t magangsp-cron -n 50${NC}"
echo -e "${YELLOW}===================================================================${NC}\n"
