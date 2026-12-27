# 01 — Audit `ui-dashboard-wali-murid`

Sumber: `C:\Users\USER\Downloads\Website\ui-dashboard-wali-murid` (Next 16, App Router, **server-only** + beberapa **client** Supabase).

Live referensi: [portal-wali.sdipalmadinahnogosari.sch.id](https://portal-wali.sdipalmadinahnogosari.sch.id) — login **ID siswa** + kata sandi ortu (bukan akun `users` portal guru).

---

## Rute & modul

| Rute | Halaman / fokus | Muat data utama |
|------|------------------|-----------------|
| `/login` | Form ID siswa + password | `auth-actions` → Supabase `siswa` |
| `/` | Beranda: ringkasan tahfidz/qiroah/jurnal, keringanan, AMPSS, ujian, artikel statis | `muatPortal`, `pengajuan-keringanan`, `ampss`, `materi-hafalan-asas` |
| `/tahfidz` | Riwayat & konfirmasi tugas tahfidz | `queries`, `tahfidz-actions` |
| `/qiroah` | Setoran & konfirmasi qiroah | `queries`, `qiroah-actions`, `rekapan-qiroah-wali` |
| `/jurnal` | Jurnal & tugas rumah | `queries` |
| `/absensi` | Absensi bulanan (+ panel klien) | `queries`, `absensi-panel` (browser) |
| `/tertib` | Poin tertib & peringkat kelas (+ realtime) | `queries`, `tertib-panel` (browser) |
| `/keuangan` | AMPSS tagihan/riwayat | `ampss` (scrape ampss.net, **bukan** Supabase) |
| `/profil` | Data diri wali/anak | `data-diri`, `data-diri-actions` |
| `/pengumuman` | Pengumuman | `pengumuman` (statis/config) |
| `/pengaduan` | Form + riwayat pengaduan | `pengaduan-wali`, storage Supabase |
| `/artikel`, `/artikel/[slug]` | Artikel beranda | `data/articles.ts` + fetch statis |
| `/pemeliharaan` | Layar maintenance | env `NEXT_PUBLIC_MAINTENANCE_MODE` |

**Navigasi:** `components/dashboard/site-header.tsx` + `portal-kerangka.tsx`.

**Guard:** `proxy.ts` (middleware) — cookie `wali_session`, redirect ke `/login`.

---

## Auth & identitas

1. **Login:** `lib/auth-actions.ts` → `getSupabase().from('siswa').select('id_siswa, password_ortu').eq('id_siswa', …).maybeSingle()` + `safeEqual` plaintext/`password_ortu`.
2. **Sesi:** `lib/session.ts` + `lib/session-token.ts` — cookie httpOnly `wali_session`, payload HMAC-SHA256 (`SESSION_SECRET` ≥ 32 char), TTL 7 hari, field `id` = `id_siswa`.
3. **Siswa uji `231900`:** pola ID valid (`student-id.ts`: `[A-Za-z0-9_-]{1,64}`); identitas data = `id_siswa` di semua query `.eq('id_siswa', …)` + `nis` untuk keringanan/AMPSS.

Tidak memakai `api/login.php` portal guru atau tabel `users` untuk login wali.

---

## Alur pelaporan (wali)

| Domain | Alur | Tulis data |
|--------|------|------------|
| **Tahfidz** | Baca `setoran_tahfidz`; wali konfirmasi tugas (`konfirmasi_ortu`) | `tahfidz-actions` UPDATE |
| **Qiroah** | Baca `setoran_qiroah`, `rekapan`, `pengajuan` (jadwal ujian) | `qiroah-actions` UPDATE `status_setoran` |
| **Jurnal** | Baca `jurnal_pembelajaran` per kelas/unit, tugas & link | read-only |
| **Absensi** | Turunan jurnal + logika `absensi-siswa-logic` | read (panel klien re-query jurnal) |
| **Tertib** | `tertib_point` per bulan; saldo & peringkat kelas | read (+ **realtime** postgres_changes di klien) |
| **Keuangan** | Login scrape AMPSS per NIS/username siswa | eksternal |
| **Keringanan** | `tabel_pengajuan_keringanan` by NIS; status snake_case di UI | INSERT/UPDATE + field wali (nama, WA, cicilan) |
| **Pengaduan** | `pengaduan_wali_murid` + **storage** bucket lampiran | INSERT + upload storage |
| **Profil** | `data_diri_siswa` + sinkron nama ke `siswa` | UPDATE |

---

## Ketergantungan Supabase JS

### Server (`lib/supabase.ts` → `getSupabase()`)

Tabel yang dipanggil (`.from(...)`):

| Tabel | Pemakaian utama |
|-------|------------------|
| `siswa` | Login, profil, isolasi unit |
| `data_diri_siswa` | Profil wali |
| `setoran_tahfidz` | Tahfidz + notifikasi |
| `setoran_qiroah` | Qiroah |
| `jurnal_pembelajaran` | Jurnal, absensi, notifikasi |
| `tertib_point` | Tertib |
| `pengajuan` | Jadwal/info ujian qiroah |
| `rekapan` | Hasil ujian qiroah |
| `materi_ujian_tahfidz` | Materi ASAS |
| `tabel_pengajuan_keringanan` | Keringanan |
| `pengaduan_wali_murid` | Pengaduan |

**Operator:** `.eq`, `.in`, `.ilike`, `.or` (via `isolasi-kueri`), `.order`, `.limit`, `.range`, `count: 'exact', head: true`, `.select(...).single()` / `.maybeSingle()`, `.insert` / `.update`.

**Realtime / RPC:** hanya `tertib-panel.tsx` → `.channel(...).on('postgres_changes', …)` — **tidak ada** `.rpc(` di repo wali.

### Klien (`lib/supabase-browser.ts`)

- `tertib-panel.tsx` — query + realtime
- `absensi-panel.tsx` — query jurnal/siswa
- `pengaduan-wali-storage.ts` — `storage.from(bucket).upload`

Membutuhkan `NEXT_PUBLIC_SUPABASE_URL` + `NEXT_PUBLIC_SUPABASE_ANON_KEY` (langsung ke Supabase dari browser).

---

## Non-Supabase

- **AMPSS:** `lib/ampss.ts` — fetch ampss.net (`AMPSS_PASSWORD` env server; default di kode untuk dev — **jangan** commit production secret).
- **Artikel:** `data/articles.ts` lokal.
- **Pengumuman / pengingat:** sebagian config/statis (`lib/pengumuman.ts`, `pengingat-*`).

---

## WIB

- UI: `lib/waktu-wib-banner.ts`, `jadwal-banner-wib-client.ts`, format di `lib/format.ts`.
- Setelah pindah DB: setara guru — PHP `bootstrap.php` + `portal_waktu_mysql()`; Next `TZ=Asia/Jakarta` pada Node hosting.