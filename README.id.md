# 🌐 Management Tools - IP Address (IPAM)

![PHP](https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-11-003545?logo=mariadb&logoColor=white) ![nginx](https://img.shields.io/badge/nginx-alpine-009639?logo=nginx&logoColor=white) ![Docker](https://img.shields.io/badge/Docker-Compose-2496ed?logo=docker&logoColor=white) ![License](https://img.shields.io/badge/license-MIT-green)

Manajemen IP address IPv4/IPv6 yang di-host sendiri: input subnet dan semua alamatnya terbuat otomatis, cek **online/offline** dengan sekali klik, import massal keterangan, dan bisa dipakai banyak organisasi — lengkap dengan role, autentikasi dua faktor, dan audit log. Tanpa framework dan tanpa library ikon: PHP murni + JS vanilla, cukup satu `docker compose up`.

🇬🇧 [Read in English](README.md)

## ✨ Fitur
- 📊 **Dashboard** — jumlah subnet, address, usage %, aktif / down %, grafik donut, bar usage per subnet, aktivitas terakhir
- 🌐 **Manage IP** — daftar subnet dulu; buka subnet untuk mengelola alamat di dalamnya
  - Tambah subnet (mis. `10.1.1.0/24` → network + host 1–254 + broadcast); IPv4 `/16–/32`, IPv6 `/112–/128`
  - CRUD IPv4 / IPv6, edit keterangan langsung di tabel, pencarian & paging di sisi klien (tanpa reload)
  - **⟳ Sync** — ping ICMP, hanya untuk subnet yang sedang dibuka → `online` / `offline`
  - **⇪ Import / update massal** dari teks dengan pemisah
- 🛡️ **Roles** — matriks role & izin dinamis (👁 lihat / ✍ ubah per menu + izin tambahan), diperiksa di server
- 👥 **User** — CRUD, daftar user terpisah per organisasi, *paksa ganti password*, *paksa 2FA* (checklist oleh admin)
- 🔑 **2FA (TOTP)** — Google/Microsoft Authenticator, Authy, 1Password…; QR dibuat di browser, kode pemulihan, anti-replay, kunci setelah 5 kali gagal
- 🏢 **Organisasi** — data dan user terpisah per organisasi; `admin` bersifat global
- 📜 **Audit log** — semua aksi penting, dengan filter & paging; **log rotate** otomatis
- 🔒 **Password rotation** — masa berlaku password (hari), opsional
- 🛠️ **Menu Development** (opsional) — unggah update source, **backup lengkap (source + database)**, rollback, download — tanpa SSH/scp
- ◐ Tema Light / Dark (default light), responsif sampai mobile (tabel jadi kartu)

## 🏗️ Arsitektur
```mermaid
flowchart LR
  B[Browser] --> N[nginx]
  N --> P[php-fpm 8.3]
  P --> M[(MariaDB 11)]
  P -- ping ICMP --> H[Host di jaringan Anda]
```

## 🚀 Mulai cepat
Syarat: host Linux/macOS (atau WSL2) dengan **Docker + Docker Compose v2** dan `bash`.

```bash
git clone this repo .git && cd mtid
cp .env.example .env        # optional: change port / app name / DB names
nano .env                 # change the sample passwords (CHANGE_ME_...)
bash setup.sh               # generates random secrets, prepares folders, starts the stack
```
Buka **http://localhost:8080** dan login sebagai `admin` dengan password yang ditampilkan `setup.sh` (juga tersimpan di `.env`). Anda diminta menggantinya saat login pertama.

> 🔐 **Repositori ini tidak membawa kredensial apa pun.** `setup.sh` mengisi `DB_PASS`, `DB_ROOT_PASS`, `ADMIN_PASS`, dan `APP_KEY` dengan nilai acak saat pertama dijalankan. Jangan pernah meng-commit `.env`.

## ⚙️ Konfigurasi (`.env`)
| Variabel | Default | Keterangan |
|---|---|---|
| `APP_NAME` | `IP Address Management` | Nama di header dan judul halaman |
| `HTTP_PORT` | `8080` | Port host untuk web UI |
| `DEVELOPMENT` | `DISABLE` | `ENABLE` menampilkan **System ▸ Development** (lihat di bawah) |
| `DB_NAME`, `DB_USER` | `ipam` | Nama database / user |
| `DB_PASS`, `DB_ROOT_PASS` | *acak* | Password database (dipakai saat MariaDB pertama diinisialisasi) |
| `ADMIN_PASS` | *acak* | Password awal akun `admin` (hanya dipakai saat akun pertama dibuat) |
| `APP_KEY` | *acak* | Mengenkripsi rahasia 2FA. **Jangan hilang/diubah** setelah ada user yang mendaftar 2FA |

Pengaturan lain (timeout ping, retensi log, masa berlaku password, role, organisasi…) disimpan di database dan diubah dari UI. Mengubah `.env` di kemudian hari: `docker compose up -d`.

## 👤 Role bawaan
| Role | Akses |
|---|---|
| `admin` | Semua fitur, semua organisasi (terkunci, akun global) |
| `operator` | Dashboard, Manage IP (ubah + sync), Profile, Audit Log milik sendiri |
| `user` | Dashboard, Manage IP (hanya lihat), Profile |

Role baru dibuat di **System ▸ Roles**; izin awalnya sama dengan `user`.

## 📖 Cara pakai
- **Manage IP →** pilih subnet → tambah / ubah / hapus alamat, edit keterangan langsung, tekan **⟳ Sync** untuk memperbarui online/offline baris yang terfilter di subnet itu.
- **Import massal** (di dalam subnet): satu baris per IP — `IP<pemisah>keterangan[<pemisah>online|offline]`; pemisah = koma, titik koma, tab, atau pipa. IP yang sudah ada diperbarui, yang belum ada bisa dibuat; baris berawalan `#` diabaikan; maks 5000 baris.
- **Configure** — timeout ping. **System ▸ Setting** — retensi audit log & rotasi password.
- **Catatan Sync:** ping dijalankan dari container PHP, jadi hanya jaringan yang bisa dirutekan dari host Docker yang terjangkau. IPv6 perlu diaktifkan di Docker.

## 🛠️ Menu Development (update, backup, rollback)
Set `DEVELOPMENT=ENABLE` di `.env`, lalu `bash setup.sh` (atau `docker compose up -d`). Jika tidak aktif, menu tersembunyi dan halamannya 404.
- **⬆️ Unggah Update** — `.zip` berisi isi `nginx/html` (hanya jenis file yang diizinkan, tanpa file tersembunyi). Pratinjau → konfirmasi password (+2FA) → terapkan. Tanpa backup otomatis.
- **♻ Backup & Rollback** — tombol **💾 Backup** menyimpan source **dan** database dalam satu zip (10 terakhir di `php/logs/deploy-backups/`). Per backup tersedia **Rollback**, **Download**, **Delete**; backup hasil download bisa diunggah lagi lewat *Unggah Update*. Setiap rollback lebih dulu membuat snapshot pengaman.
- PHP harus bisa menulis `nginx/html`: `sudo chown -R 82:82 nginx/html` (`setup.sh` mencobanya saat diaktifkan). Batas upload bawaan 2 MB; naikkan tanpa rebuild: `printf 'upload_max_filesize=16M\npost_max_size=16M\n' > nginx/html/.user.ini`.
- Berikan izin `dev.deploy` hanya kepada admin yang tepercaya — izin ini dapat menjalankan kode di server.

## 🔐 Catatan keamanan
- Prepared statement di mana-mana, token CSRF di setiap POST, escaping output, kebijakan password, anti-replay & kunci TOTP, rahasia dienkripsi dengan `APP_KEY`.
- Aplikasi berjalan di HTTP biasa. Di luar LAN tepercaya, taruh di belakang reverse proxy ber-TLS (Caddy, Traefik, nginx…); port database tidak dipublikasikan.
- Backup berisi hash password dan rahasia 2FA terenkripsi — simpan dengan aman.

## 🧰 Troubleshooting
| Masalah | Solusi |
|---|---|
| MariaDB tidak mau start / permission denied | `sudo chown -R 999:999 mariadb/data mariadb/logs` |
| Semua *offline* setelah Sync | Target tidak terjangkau dari host Docker, atau ICMP diblokir |
| Kode 2FA ditolak | Cek jam server dan HP (NTP) |
| Lupa password admin | `docker compose exec php php -r 'require "/var/www/html/inc.php"; q("UPDATE users SET pass=?,must_change=1 WHERE username=\"admin\"",[password_hash("TempPassw0rd_123",PASSWORD_DEFAULT)]);'` lalu login dan ganti |
| Admin kehilangan authenticator | `docker compose exec mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -e "DELETE FROM user_2fa WHERE user_id=1; UPDATE users SET tfa_req=0 WHERE id=1"'` |
| Log | `nginx/logs`, `php/logs`, `mariadb/logs` |

## 🗂️ Struktur proyek
```
.
├── docker-compose.yml  .env.example  setup.sh  LICENSE
├── php/Dockerfile                # php-fpm 8.3 + pdo_mysql + ping
├── mariadb/{init.sql,my.cnf,data/,logs/}
└── nginx/
    ├── default.conf
    └── html/                     # aplikasi (bind-mount, update tanpa rebuild)
        ├── inc.php  schema.sql   # helper inti, RBAC, 2FA, migrasi otomatis
        ├── index.php dashboard.php ips.php configure.php profile.php …
        └── assets/{style.css,theme.js,qr.js}
```
Upgrade: timpa `nginx/html/` (atau pakai menu Development); skema bermigrasi otomatis pada request berikutnya.

### 📸 Screenshots
![Dashboard IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/dashboard.bmp)
![Role IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/role.bmp)
![Theme IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/darktheme.png)

## 🗺️ Roadmap
Alert utilisasi subnet · sync terjadwal · ekspor CSV · pembatasan percobaan login · "ingat perangkat ini" · WebAuthn.

## 🤝 Kontribusi
Issue dan pull request disambut. Pertahankan gaya proyek: tanpa framework, tanpa library ikon, hanya prepared statement, setiap query bisnis dibatasi `org_id`, setiap aksi tulis dijaga `need_perm()`/`can()` di server.

## 📄 Lisensi
MIT — lihat [LICENSE](LICENSE). Generator QR `nginx/html/assets/qr.js` adalah [`qrcode-generator`](https://github.com/kazuhikoarase/qrcode-generator) (MIT), dibundel lokal agar rahasia 2FA tidak pernah keluar dari server Anda.
