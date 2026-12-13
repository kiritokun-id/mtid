#!/usr/bin/env bash
# IPAM setup: membuat .env (rahasia acak), menyiapkan folder & izin, lalu menjalankan Docker Compose.
set -eu
cd "$(dirname "$0")"

say(){ printf '\033[1;36m[ipam]\033[0m %s\n' "$*"; }
warn(){ printf '\033[1;33m[warn]\033[0m %s\n' "$*"; }
die(){ printf '\033[1;31m[error]\033[0m %s\n' "$*" >&2; exit 1; }

# --- cek Docker ---
command -v docker >/dev/null 2>&1 || die "Docker belum terpasang: https://docs.docker.com/engine/install/"
if docker compose version >/dev/null 2>&1; then DC="docker compose"
elif command -v docker-compose >/dev/null 2>&1; then DC="docker-compose"
else die "Docker Compose belum tersedia."; fi

# --- .env ---
[ -f .env ] || { cp .env.example .env; say ".env dibuat dari .env.example"; }
get_env(){ grep -m1 "^$1=" .env | cut -d= -f2- || true; }
set_env(){ if grep -q "^$1=" .env; then awk -v k="$1" -v v="$2" 'BEGIN{FS=OFS="="} $1==k{print k"="v;next}{print}' .env > .env.tmp && mv .env.tmp .env; else printf '%s=%s\n' "$1" "$2" >> .env; fi; }
empty(){ v="$(get_env "$1")"; [ -z "$v" ] || [ "$v" = "CHANGE_ME" ]; }
rand_alnum(){ head -c 256 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "$1"; }

GEN_ADMIN=""
if empty DB_PASS;      then set_env DB_PASS "$(rand_alnum 28)"; say "DB_PASS dibuat acak"; fi
if empty DB_ROOT_PASS; then set_env DB_ROOT_PASS "$(rand_alnum 28)"; say "DB_ROOT_PASS dibuat acak"; fi
if empty APP_KEY;      then set_env APP_KEY "$(head -c 48 /dev/urandom | od -An -tx1 | tr -d ' \n')"; say "APP_KEY dibuat acak"; fi
if empty ADMIN_PASS; then
  # memenuhi kebijakan password: huruf besar, kecil, angka, karakter spesial, min 8, tidak mengandung 'admin'
  while :; do GEN_ADMIN="$(rand_alnum 16)Aa7_"; case "$(printf '%s' "$GEN_ADMIN" | tr 'A-Z' 'a-z')" in *admin*) ;; *) break;; esac; done
  set_env ADMIN_PASS "$GEN_ADMIN"; say "ADMIN_PASS dibuat acak"
fi
chmod 600 .env 2>/dev/null || true

# --- folder & izin ---
mkdir -p mariadb/data mariadb/logs php/logs nginx/logs
priv(){ "$@" 2>/dev/null || sudo "$@" 2>/dev/null || return 1; }
priv chown -R 999:999 mariadb/data mariadb/logs || warn "Tidak bisa chown mariadb/data (butuh root). Jalankan: sudo chown -R 999:999 mariadb/data mariadb/logs"
priv chmod -R a+rwX php/logs nginx/logs || warn "Tidak bisa mengatur izin folder log."
if [ "$(get_env DEVELOPMENT | tr 'a-z' 'A-Z')" = "ENABLE" ]; then
  priv chown -R 82:82 nginx/html || warn "Menu Development butuh PHP bisa menulis ke nginx/html: sudo chown -R 82:82 nginx/html"
fi

# --- jalankan ---
say "Menjalankan Docker Compose (build pertama bisa beberapa menit)..."
$DC up -d --build

PORT="$(get_env HTTP_PORT)"; PORT="${PORT:-8080}"
echo
say "Selesai. Buka: http://localhost:${PORT}"
if [ -n "$GEN_ADMIN" ]; then
  echo "      Login : admin"
  echo "      Pass  : $GEN_ADMIN"
  warn "Password ini hanya ditampilkan sekali (juga tersimpan di .env). Anda wajib menggantinya saat login pertama."
else
  say "Akun admin dibuat dari ADMIN_PASS di .env saat start pertama; setelah itu password dikelola dari aplikasi."
fi
warn "Simpan file .env dengan aman & jangan di-commit ke Git. APP_KEY tidak boleh hilang/berubah."
