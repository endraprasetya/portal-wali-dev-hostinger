# Portal Wali Dev — MariaDB (`u133242095_portal_dev`)

Staging **`portal-wali-dev`** mengacu pada app Next.js di `ui-dashboard-wali-murid`, data melalui API/shim yang sama dengan portal guru (`api/query.php` → `MysqlCrud`), **tanpa** mengubah produksi [`portal-wali.sdipalmadinahnogosari.sch.id`](https://portal-wali.sdipalmadinahnogosari.sch.id) (masih Supabase/Vercel).

| Dokumen | Isi |
|--------|-----|
| [01_AUDIT_UI_WALI.md](01_AUDIT_UI_WALI.md) | Halaman, auth, alur pelaporan, tabel Supabase |
| [02_GAP_MARIADB.md](02_GAP_MARIADB.md) | Perbedaan skema & perilaku vs live / MariaDB |
| [03_PR_PLAN_AND_FILES.md](03_PR_PLAN_AND_FILES.md) | Urutan PR, daftar file, checklist deploy |
| [04_TEST_SCENARIOS_231900.md](04_TEST_SCENARIOS_231900.md) | Uji baca/tulis akun siswa (tanpa hardcode password di repo) |
| [05_ROLLBACK.md](05_ROLLBACK.md) | Rollback staging saja |
| [06_HOSTINGER_MCP.md](06_HOSTINGER_MCP.md) | Upload Node vs PHP, keterbatasan MCP |

**API baru di repo ini (untuk wali, terpisah dari `login.php` guru):**

- `api/wali-login.php` — validasi `siswa.id_siswa` + `password_ortu`
- `api/wali-query.php` — CRUD MySQL; auth = cookie `wali_session` (HMAC, secret = `SESSION_SECRET` / `wali_session_secret`)
- `api/lib/wali_session.php` — verifikasi token sesi wali

**Subdomain staging:** `portal-wali-dev.sdipalmadinahnogosari.sch.id` — **belum** terdaftar di `hosting_websites_list` (per 2025-12-27). Buat sebagai subdomain addon ke situs utama di hPanel; **jangan** redeploy ke hostname produksi wali.