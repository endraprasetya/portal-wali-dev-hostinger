# API PHP Portal Wali → `dev-guru/api`

Portal **Node** (`portal-wali-dev.*`) tidak menjalankan PHP. Semua panggilan `wali-login.php` / `wali-query.php` harus ke site PHP:

**`WALI_API_BASE=https://dev-guru.sdipalmadinahnogosari.sch.id/api`**

## Unggah file (File Manager / FTP)

Ke folder: `domains/sdipalmadinahnogosari.sch.id/public_html/dev-guru/api/`

| File lokal repo | Tujuan server |
|-----------------|---------------|
| `api/wali-login.php` | `dev-guru/api/wali-login.php` |
| `api/wali-query.php` | `dev-guru/api/wali-query.php` |
| `api/lib/wali_session.php` | `dev-guru/api/lib/wali_session.php` |

## `config.local.php` (dev-guru)

- `wali_session_secret` — **sama** dengan `SESSION_SECRET` di env Node portal-wali-dev (≥32 karakter).
- `cors_allow_origin` — `https://portal-wali-dev.sdipalmadinahnogosari.sch.id` (sudah diset lewat MCP).

## Verifikasi (tanpa password di chat)

```bash
curl -sS -X POST "https://dev-guru.sdipalmadinahnogosari.sch.id/api/wali-login.php" \
  -H "Content-Type: application/json" \
  -d '{"id_siswa":"231900","password":"SALAH"}'
```

Harapan: JSON `401` (bukan HTML). Password benar → `{"ok":true,"id_siswa":"231900"}` lalu login di UI dev.