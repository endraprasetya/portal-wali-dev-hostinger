# Portal Wali (dev / Hostinger)

Staging Portal Wali Murid — UI dari baseline `ui-dashboard-wali-murid`, data lewat API PHP (`wali-login.php`, `wali-query.php`) ke MariaDB `u133242095_portal_dev`. Bukan produksi `portal-wali.sdipalmadinahnogosari.sch.id`.

## Setup lokal

```bash
pnpm install
cp .env.example .env.local
# isi SESSION_SECRET (≥32 karakter), WALI_API_BASE, AMPSS_PASSWORD jika AMPSS aktif
pnpm dev
```

PHP `api/` membutuhkan `api/config.local.php` (salin dari `api/config.example.php`) — **jangan** di-commit.

## Build Hostinger

Skrip `build` memakai **Webpack** (`next build --webpack`), bukan Turbopack default Next 16 — diperlukan karena `app/globals.css` (Tailwind v4 + PostCSS). Jika hPanel menjalankan `next build` mentah, override ke `npm run build` atau `npx next build --webpack`. Detail: [docs/HOSTINGER_BUILD.md](docs/HOSTINGER_BUILD.md).

## Git & GitHub

```bash
cd portal-wali-dev-hostinger
git init
git add .
git commit -m "Initial staging portal wali dev (Hostinger MySQL shim)"
git branch -M main
git remote add origin https://github.com/endraprasetya/portal-wali-dev-hostinger.git
git push -u origin main
```

## Dokumen alignment

Lihat `docs/portal-wali-dev-alignment/` (audit, gap MariaDB, skenario uji, rollback).