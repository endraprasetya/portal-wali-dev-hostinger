# 03 — Rencana PR & daftar file

Clone kerja disarankan: salin `ui-dashboard-wali-murid` → repo deploy (mis. `portal-wali-hostinger-main`) atau branch `portal-wali-dev`. Jangan commit `.env` / password uji.

## PR-1 — Infrastruktur API wali (repo `portal-guru-hostinger-main` atau shared `api/`)

| File | Aksi |
|------|------|
| `api/lib/wali_session.php` | Baru — verifikasi cookie HMAC |
| `api/wali-login.php` | Baru — POST JSON login siswa |
| `api/wali-query.php` | Baru — CRUD + auth wali |
| `api/config.example.php` | Tambah `wali_session_secret` |
| `migration-scripts/portal-wali-dev-alignment/*` | Dokumentasi (ini) |

Deploy PHP ke **`public_html/portal-wali-dev/api/`** (atau shared `dev-guru/api` sementara untuk uji — hindari produksi).

## PR-2 — Shim server Supabase → MySQL

Di fork app wali:

| File | Aksi |
|------|------|
| `lib/supabase.ts` | Ganti isi: delegasi ke `POST {API}/wali-query.php` + forward cookie `wali_session` dari `cookies()` |
| `lib/auth-actions.ts` | Login via `POST {API}/wali-login.php`, lalu `createSession()` seperti sekarang |
| `lib/hostinger-wali-api.ts` | Baru — `WALI_API_BASE`, helper fetch |
| `.env.example` | `WALI_API_BASE`, `SESSION_SECRET`, `TZ=Asia/Jakarta`; hapus Supabase publik untuk staging |

Salin/adaptasi **`lib/supabase.ts` shim** dari `portal-guru-hostinger-main` (PembangunKueri) — pastikan action JSON sama dengan `MysqlCrud`.

## PR-3 — Mapping data & keringanan

| File | Catatan |
|------|---------|
| `lib/pengajuan-keringanan.ts` | Tetap pakai `normalisasiStatusPengajuan`; uji INSERT field wali |
| `lib/pengajuan-keringanan-tampilan.ts` | Tanpa ubah kontrak UI |
| `lib/isolasi-kueri.ts` | Verifikasi `.or` / `ilike` di shim |

## PR-4 — Hilangkan Supabase browser (parity tertib/absensi/pengaduan)

| File | Aksi |
|------|------|
| `components/dashboard/tertib-panel.tsx` | Pindah muat data ke server atau Route Handler `app/api/tertib/route.ts`; hapus realtime → tombol segarkan / polling |
| `components/dashboard/absensi-panel.tsx` | Sama — server fetch |
| `lib/pengaduan-wali-storage.ts` | Upload ke `api/wali-upload.php` atau media guru (PR terpisah) |

## PR-5 — Deploy Node `portal-wali-dev`

| Item | Detail |
|------|--------|
| Hostinger | Website type **nodejs**; root = fork Next; env production |
| `next.config` | `TZ`, `WALI_API_BASE=https://portal-wali-dev.../api` |
| Build | `pnpm build` / `hostinger deploy` dengan `message` deploy |

## PR-6 — Verifikasi akun uji

Ikuti [04_TEST_SCENARIOS_231900.md](04_TEST_SCENARIOS_231900.md); bandingkan dengan live tanpa mengubah data produksi.