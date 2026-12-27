# 06 — Hostinger MCP (portal-wali-dev)

## Temuan akun (2025-12-27)

- Website terdaftar: `dev-guru.*`, `sdipalmadinahnogosari.sch.id`, `almadinahnogosari.com`.
- **`portal-wali-dev` / `portal-wali` tidak muncul** di `hosting_websites_list` — buat subdomain + folder di hPanel dulu.

## Portal Wali = Next SSR (bukan static export)

- Live & `ui-dashboard-wali-murid` membutuhkan **Node.js** (`server actions`, `cookies()`, middleware).
- Deploy: **nodejs** website + `hostinger deploy` / Git; folder `api/` PHP bisa di **subdomain yang sama** (`/api` proxy) atau sibling path.

## MCP tulis

| Kebutuhan | Tool MCP | Catatan |
|-----------|----------|---------|
| Baca file server | `hosting_files_read` | OK (`user-hostinger`) |
| Edit PHP kecil | `hosting_files_edit` | OK |
| Upload batch / shell `cp` | `hosting_files_upload`, `hosting_shell_run` | Butuh `execute-destructive` — **sering tidak tersedia** di namespace `user-hostinger` |
| Deploy Next penuh | `hosting_deploy` (plugin) / CLI `hostinger up` | Konfirmasi domain; overwrite site |

**Manual jika MCP upload gagal:**

1. PHP: upload `api/wali-*.php`, `api/lib/wali_session.php`, + `config.local.php` via File Manager.
2. Next: `hostinger auth login` lalu deploy dari folder build (user approve install CLI).
3. Jangan upload `out/` zip mentah sebagai pengganti Node app.

## WIB

- PHP: sudah di `api/bootstrap.php` + `lib/db.php` (dev-guru).
- Node staging: set `TZ=Asia/Jakarta` di env Hostinger Node.js.

## Produksi

- Jangan deploy ke hostname **portal-wali** produksi dari repo staging ini.