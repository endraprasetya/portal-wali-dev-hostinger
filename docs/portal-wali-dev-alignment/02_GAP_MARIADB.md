# 02 — Gap MariaDB vs UI Supabase / live

Database staging: **`u133242095_portal_dev`** (sama dengan dev-guru).

## Arsitektur live vs dev target

| Aspek | Live `portal-wali.*` | Target `portal-wali-dev` |
|-------|----------------------|---------------------------|
| Hosting | Vercel (SSR) + Supabase Postgres | Hostinger **Node.js** + PHP `api/` |
| Login | Supabase `siswa.password_ortu` | `api/wali-login.php` + cookie `wali_session` (tetap) |
| Read/write DB | Supabase JS langsung | `api/wali-query.php` + shim `getSupabase()` server |
| Browser DB | Anon key → Supabase | **Harus dihapus/dialihkan** (tertib, absensi, upload) |

## Skema & mapping penting

### `tabel_pengajuan_keringanan.status_persetujuan`

| Live UI (normalisasi di `pengajuan-keringanan-tampilan.ts`) | Nilai di MariaDB (reconcile) |
|-------------------------------------------------------------|-------------------------------|
| `menunggu_persetujuan` | `Pending` (+ alias pending di normalizer) |
| `disetujui` | `Disetujui` |
| `ditolak` | `Ditolak` |

UI **sudah** memetakan `Pending` → menunggu; tidak perlu ubah ENUM DB jika normalizer tetap dipakai.

Kolom wali (live): `nama_wali_murid`, `no_wa_aktif`, `alasan_belum_lunas`, `nominal_cicilan_pasca_asas`, `nominal_cicilan_angka`, `rencana_penyelesaian` — harus ada di MariaDB (post-reconcile).

### `nis` / `id_siswa`

- Login & query inti: **`id_siswa`** (string, mis. `231900`).
- Keringanan: `nisUntukKeringanan()` — angka dari kolom `nis` atau digit dari `id_siswa`.
- Pastikan baris `siswa` untuk akun uji punya `nis` konsisten dengan live.

### JSON / teks

- Jurnal: kolom link/tugas sering JSON string — parsing aman di `queries.ts` / `format.ts` (ikuti pola guru jika `JSON.parse` gagal).
- `setting.nilai` (jika dipakai wali nanti) — hanya di MariaDB yang sudah JSON-valid.

### Tabel risiko

| Fitur | Risiko di MariaDB |
|-------|-------------------|
| `pengaduan_wali_murid` + storage | Perlu bucket → `api/media` atau upload Hostinger; tidak ada Supabase Storage |
| Tertib realtime | Tidak ada postgres_changes → polling atau Server-Sent / refresh manual |
| `pengajuan` vs nama tabel | UI pakai `pengajuan` (ujian qiroah); pastikan ada di dev DB |
| Count head | Shim `MysqlCrud` harus dukung `count` seperti guru |

## Produksi tidak disentuh

- DNS / deploy **portal-wali.sdipalmadinahnogosari.sch.id** — out of scope.
- Subdomain baru: **`portal-wali-dev.sdipalmadinahnogosari.sch.id`** (folder mis. `public_html/portal-wali-dev`).