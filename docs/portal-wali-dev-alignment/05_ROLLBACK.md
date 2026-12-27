# 05 — Rollback (staging only)

## portal-wali-dev (Node)

1. hPanel → website **portal-wali-dev** → deployment sebelumnya / backup file.
2. Kembalikan env ke revision sebelumnya (`WALI_API_BASE`, `SESSION_SECRET`).
3. Atau nonaktifkan situs (`is_enabled`) jika perlu isolasi cepat.

## API PHP (`public_html/.../api/`)

1. Hapus atau rename `wali-login.php`, `wali-query.php`, `lib/wali_session.php` jika rollback penuh.
2. Restore dari `*.bak-*` jika dibuat via File Manager.
3. **`login.php` / `query.php` guru** tidak perlu diubah untuk wali — jangan restore versi lama kecuali rusak.

## Database

- Staging memakai `u133242095_portal_dev` — rollback data **hanya** dari backup SQL Anda; tidak ada auto-backup MCP.
- Uji tulis (konfirmasi tugas) — revert baris manual jika perlu.

## DNS

- Hapus record **portal-wali-dev** jika experiment selesai; **jangan** ubah record **portal-wali** produksi.

## Produksi

- **portal-wali.sdipalmadinahnogosari.sch.id** tidak disentuh oleh paket ini — tidak ada langkah rollback produksi.