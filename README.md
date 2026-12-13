# 🌐 Management Tools - IP Address (IPAM)

![PHP](https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-11-003545?logo=mariadb&logoColor=white) ![nginx](https://img.shields.io/badge/nginx-alpine-009639?logo=nginx&logoColor=white) ![Docker](https://img.shields.io/badge/Docker-Compose-2496ed?logo=docker&logoColor=white) ![License](https://img.shields.io/badge/license-MIT-green)

Self-hosted IPv4/IPv6 address management: add a subnet and get every address automatically, check **online/offline** with one click, bulk-import notes, and run it for several organizations — with role-based access, two-factor authentication and a full audit trail. No framework and no icon library: plain PHP + vanilla JS, one `docker compose up` away.

🇮🇩 [Baca dalam Bahasa Indonesia](README.id.md)

## ✨ Features
- 📊 **Dashboard** — subnets, addresses, usage %, active / down %, donut chart, per-subnet usage bars, latest activity
- 🌐 **Manage IP** — subnet list first; open a subnet to manage the addresses inside it
  - Add a subnet (e.g. `10.1.1.0/24` → network + hosts 1–254 + broadcast); IPv4 `/16–/32`, IPv6 `/112–/128`
  - CRUD for IPv4 / IPv6, inline note editing, client-side search & paging (no page reload)
  - **⟳ Sync** — ICMP ping, only for the subnet you are in → `online` / `offline`
  - **⇪ Bulk import / update** from separator-delimited text
- 🛡️ **Roles** — dynamic role & permission matrix (👁 view / ✍ edit per menu + extra permissions), enforced on the server
- 👥 **Users** — CRUD, per-organization user lists, *force password change*, *force 2FA* (admin-controlled checkboxes)
- 🔑 **2FA (TOTP)** — Google/Microsoft Authenticator, Authy, 1Password…; QR generated in the browser, recovery codes, replay protection, lock-out after 5 failures
- 🏢 **Organizations** — separate data and users per organization; `admin` is global
- 📜 **Audit log** — every important action, with filter & paging; automatic **log rotation**
- 🔒 **Password rotation** — optional expiry in days
- 🛠️ **Development menu** (opt-in) — upload source updates, full **backup (source + database)**, rollback, download — no SSH/scp needed
- ◐ Light / Dark theme (default light), responsive down to mobile (tables become cards)

## 🏗️ Architecture
```mermaid
flowchart LR
  B[Browser] --> N[nginx]
  N --> P[php-fpm 8.3]
  P --> M[(MariaDB 11)]
  P -- ICMP ping --> H[Hosts in your network]
```

## 🚀 Quick start
Requirements: Linux/macOS host (or WSL2) with **Docker + Docker Compose v2** and `bash`.

```bash
git clone this repo .git && cd mtid
cp .env.example .env        # optional: change port / app name / DB names
nano .env                 # change the sample passwords (CHANGE_ME_...)
bash setup.sh               # generates random secrets, prepares folders, starts the stack
```
Open **http://localhost:8080** and sign in as `admin` with the password printed by `setup.sh` (it is also stored in `.env`). You are asked to change it on first login.

> 🔐 **No credentials ship with this repository.** `setup.sh` fills `DB_PASS`, `DB_ROOT_PASS`, `ADMIN_PASS` and `APP_KEY` with random values the first time it runs. Never commit your `.env`.

## ⚙️ Configuration (`.env`)
| Variable | Default | Description |
|---|---|---|
| `APP_NAME` | `IP Address Management` | Name shown in the header and title |
| `HTTP_PORT` | `8080` | Host port for the web UI |
| `DEVELOPMENT` | `DISABLE` | `ENABLE` shows **System ▸ Development** (see below) |
| `DB_NAME`, `DB_USER` | `ipam` | Database name / user |
| `DB_PASS`, `DB_ROOT_PASS` | *random* | Database passwords (used when MariaDB is first initialised) |
| `ADMIN_PASS` | *random* | Initial password of the `admin` account (only used when the account is first created) |
| `APP_KEY` | *random* | Encrypts 2FA secrets. **Do not lose or change it** once users enrolled |

Everything else (ping timeout, log retention, password expiry, roles, organizations…) is stored in the database and changed from the UI. Changing `.env` later: `docker compose up -d`.

## 👤 Default roles
| Role | Access |
|---|---|
| `admin` | Everything, all organizations (locked, global account) |
| `operator` | Dashboard, Manage IP (edit + sync), Profile, own Audit Log |
| `user` | Dashboard, Manage IP (read-only), Profile |

Create more roles in **System ▸ Roles**; a new role starts with the `user` permissions.

## 📖 Using it
- **Manage IP →** pick a subnet → add / edit / delete addresses, edit notes inline, press **⟳ Sync** to refresh online/offline for the filtered rows of that subnet.
- **Bulk import** (inside a subnet): one line per IP — `IP<sep>note[<sep>online|offline]`; separator = comma, semicolon, tab or pipe. Existing IPs are updated, unknown ones can be created; lines starting with `#` are ignored; up to 5000 lines.
- **Configure** — ping timeout. **System ▸ Setting** — audit-log retention & password rotation.
- **Sync caveat:** pings run from the PHP container, so only networks routable from the Docker host are reachable. IPv6 needs IPv6 enabled in Docker.

## 🛠️ Development menu (update, backup, rollback)
Set `DEVELOPMENT=ENABLE` in `.env`, then `bash setup.sh` (or `docker compose up -d`). It stays hidden and returns 404 otherwise.
- **⬆️ Upload Update** — a `.zip` with the contents of `nginx/html` (allowed file types only, no hidden files). Preview → confirm with password (+2FA) → apply. No automatic backup.
- **♻ Backup & Rollback** — **💾 Backup** stores source **and** database in one zip (last 10 kept in `php/logs/deploy-backups/`). **Rollback**, **Download**, **Delete** per backup; a downloaded backup can be uploaded again through *Upload Update*. Every rollback first takes a safety snapshot.
- PHP must be able to write `nginx/html`: `sudo chown -R 82:82 nginx/html` (`setup.sh` tries this when enabled). Upload limit is 2 MB by default; raise it without rebuilding: `printf 'upload_max_filesize=16M\npost_max_size=16M\n' > nginx/html/.user.ini`.
- Only grant the `dev.deploy` permission to administrators you trust — it can run code on the server.

## 🔐 Security notes
- Prepared statements everywhere, CSRF tokens on every POST, output escaping, password policy, TOTP anti-replay & lock-out, secrets encrypted with `APP_KEY`.
- The app speaks plain HTTP. For anything beyond a trusted LAN put it behind a TLS-terminating reverse proxy (Caddy, Traefik, nginx…) and don't expose the DB port (it isn't published).
- Backups contain password hashes and encrypted 2FA secrets — store them safely.

## 🧰 Troubleshooting
| Problem | Fix |
|---|---|
| MariaDB doesn't start / permission denied | `sudo chown -R 999:999 mariadb/data mariadb/logs` |
| Everything shows *offline* after Sync | Target not reachable from the Docker host, or ICMP blocked |
| 2FA code rejected | Check the clocks of the server and phone (NTP) |
| Forgot the admin password | `docker compose exec php php -r 'require "/var/www/html/inc.php"; q("UPDATE users SET pass=?,must_change=1 WHERE username=\"admin\"",[password_hash("TempPassw0rd_123",PASSWORD_DEFAULT)]);'` then log in and change it |
| Admin lost the authenticator | `docker compose exec mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -e "DELETE FROM user_2fa WHERE user_id=1; UPDATE users SET tfa_req=0 WHERE id=1"'` |
| Logs | `nginx/logs`, `php/logs`, `mariadb/logs` |

## 🗂️ Project structure
```
.
├── docker-compose.yml  .env.example  setup.sh  LICENSE
├── php/Dockerfile                # php-fpm 8.3 + pdo_mysql + ping
├── mariadb/{init.sql,my.cnf,data/,logs/}
└── nginx/
    ├── default.conf
    └── html/                     # the application (bind-mounted, update without rebuilding)
        ├── inc.php  schema.sql   # core helpers, RBAC, 2FA, auto-migration
        ├── index.php dashboard.php ips.php configure.php profile.php …
        └── assets/{style.css,theme.js,qr.js}
```
Upgrading: overwrite `nginx/html/` (or use the Development menu); the schema migrates automatically on the next request.

### 📸 Screenshots
![Dashboard IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/dashboard.bmp)
![Role IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/role.bmp)
![Theme IPAM](https://github.com/kiritokun-id/idmt-ip-address-management-tools/blob/main/darktheme.png)

## 🗺️ Roadmap
Subnet utilisation alerts · scheduled sync · CSV export · login rate limiting · "remember this device" · WebAuthn.

## 🤝 Contributing
Issues and pull requests are welcome. Please keep the project's style: no framework, no icon library, prepared statements only, every business query scoped by `org_id`, every write guarded by `need_perm()`/`can()` on the server.

## 📄 License
MIT — see [LICENSE](LICENSE). The QR generator `nginx/html/assets/qr.js` is [`qrcode-generator`](https://github.com/kazuhikoarase/qrcode-generator) (MIT), bundled locally so 2FA secrets never leave your server.
