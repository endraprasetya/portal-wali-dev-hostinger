# API Hostinger — AMPSS & SIDIA

Frontend portal (export statis Next.js) memanggil **satu pintu**: `POST /api/query.php` dengan header `Authorization: Bearer <token>` dan body JSON berisi `action` (lihat `lib/hostinger-integrations.ts`).

Pesan **「Sesi tidak valid atau kedaluwarsa」** berarti validasi token **portal** gagal (401), *bukan* gagal login AMPSS/SIDIA. Setelah login portal benar, jika `action` integrasi belum di-handle di `query.php`, modul keuangan/presensi tetap error.

## 1. Unggah folder `api/` ke Hostinger

Salin isi folder `api/` dari repo ke `public_html/dev-guru/api/`, termasuk **`login.php`** terbaru dari repo (ganti yang lama jika hanya mengembalikan user tanpa menyimpan token di MySQL).

Struktur yang diunggah:

- `api/query.php`, `api/bootstrap.php`, `api/integration_hook.php`, `api/.htaccess`
- `api/config.local.php` (buat di server dari `config.example.php`, **jangan** dari repo contoh yang berisi sandi kosong saja)
- `api/lib/*` termasuk `lib/db.php`, `lib/mysql_crud.php`, `lib/auth.php`
- `api/uploads/` (folder kosong + `.htaccess`; legacy / bucket non-presensi)
- `api/var/private_storage/` + `.htaccess` (foto absensi & izin guru bantu — **Require all denied**)
- `api/media.php` (sajikan foto presensi lewat URL bertanda HMAC)

Pastikan PHP **8.1+** dan ekstensi **curl** + **GD** aktif (kompresi foto max 1024px, WebP/JPEG ~75%).

## 2. Isi kredensial (wajib)

Di server, buat file **`config.local.php`** (jangan di-commit):

```bash
cp config.example.php config.local.php
```

Edit `config.local.php` dan isi (minimal untuk portal + MySQL):

| Kunci | Keterangan |
|--------|------------|
| `db_host` | Untuk PHP di Hostinger: biasanya `localhost`. Untuk alat eksternal: `srv1864.hstgr.io` |
| `db_host_fallback` | Host cadangan jika koneksi pertama gagal (opsional) |
| `db_name` | Nama database, default acuan: `u133242095_portal_dev` |
| `db_user` | Pengguna MySQL dari panel Hostinger |
| `db_pass` | Sandi MySQL |
| `auth_sessions_table` / `auth_token_column` / `auth_expires_column` / `auth_user_column` | Default: `auth_sessions` / `token` / `expires_at` / `target_id` — tabel dibuat otomatis oleh `login.php` atau jalankan `api/sql/auth_sessions.sql` |
| `auth_session_ttl_hours` | Lama sesi portal (default `12` jam) |
| `AMPSS_BASE_URL` | Basis URL AMPSS (biasanya `https://ampss.net`) |
| `AMPSS_USERNAME` | Akun admin AMPSS |
| `AMPSS_PASSWORD` | Sandi admin AMPSS |
| `AMPSS_SCHOOL_ID` | ID sekolah default (mis. `23` = SDIP Nogosari) |
| `AMPSS_TAPEL` | Tahun pelajaran AMPSS (mis. `2627`) |
| `SIDIA_BASE_URL` | Basis SIDIA/SITQAM |
| `SIDIA_PUTRA_USERNAME` / `SIDIA_PUTRA_PASSWORD` | Login laporan Putra |
| `SIDIA_PUTRI_USERNAME` / `SIDIA_PUTRI_PASSWORD` | Login laporan Putri |

**Jangan** menaruh kredensial ini di `NEXT_PUBLIC_*` pada build frontend — hanya file PHP di server.

Opsional: setel variabel yang sama di **Hostinger → Advanced → Environment variables**; `bootstrap.php` juga membaca `getenv()`.

## 3. Sambungkan ke `query.php` yang sudah ada

Buka `query.php` di Hostinger. **Setelah** kode yang memverifikasi Bearer token (dan sebelum query MySQL), tambahkan:

```php
require_once __DIR__ . '/integration_hook.php';
if (portal_handle_integration_if_any($payload)) {
    exit;
}
```

Pastikan variabel `$payload` adalah array hasil `json_decode` body POST (sama seperti action CRUD lain).

Daftar `action` yang ditangani:

- `ampss_kepsek_rekap` — params: `unit?`, `segar?`
- `ampss_kepsek_syarat_asas` — params: `unit?`, `segar?`
- `ampss_kepsek_detail` — params: `nis`, `unit?`
- `ampss_portal_wali` — params: `nis` (array), `unit?`
- `ampss_kasir_tagihan` — params: `nis`, `unit?`
- `sidia_absensi_harian` — params: `tanggal` (`YYYY-MM-DD`)
- `sidia_absensi_bulanan` — params: `tahun`, `bulan`

Respons sukses: `{"data": ... }`. Gagal integrasi: HTTP 502 + `{"error":"..."}`.

## 4. Uji cepat

1. **Logout lalu login ulang** setelah deploy API baru → pastikan `hostinger_auth_token` tersimpan di localStorage (token lama tidak valid jika belum pernah tersimpan di tabel `auth_sessions`).
2. Dari browser DevTools atau curl (ganti `TOKEN`):

```bash
curl -X POST 'https://dev-guru.sdipalmadinahnogosari.sch.id/api/query.php' \
  -H 'Content-Type: application/json' \
  -H 'Authorization: Bearer TOKEN' \
  -d '{"action":"sidia_absensi_harian","tanggal":"2026-11-26"}'
```

Tanpa token valid: `{"error":"Sesi tidak valid atau kedaluwarsa"}` — itu normal.

## 5. SIDIA — login ditolak

Endpoint login SITQAM: `POST {SIDIA_BASE_URL}/auth/chekingdata` dengan field **`usn`** dan **`pss`** (sama seperti form web). Respons sukses: JSON `{"result":true,"status":"...","url":"..."}` + cookie **`ci_session`**.

Jika dashboard menampilkan misalnya `Login SIDIA (Putra) ditolak — Username salah!`:

1. Pastikan `SIDIA_PUTRA_*` / `SIDIA_PUTRI_*` di **`config.local.php`** sama persis dengan akun laporan di [SITQAM](https://pptqalmadinah.com/sitqam/) (tanpa spasi di awal/akhir).
2. `SIDIA_BASE_URL` harus berakhiran path instalasi, mis. `https://pptqalmadinah.com/sitqam` (tanpa slash akhir — sudah dinormalisasi).
3. Unggah ulang `api/lib/sidia_service.php` dan `api/lib/http.php` terbaru; kosongkan OPcache Hostinger jika perlu.

## 6. Login `Access denied` — baca `error_log`

Setiap gagal koneksi MySQL, `lib/db.php` menulis baris ke **error_log PHP** (bukan ke browser):

```
[portal-db] semua host gagal | config_lokal=ya file=.../config.local.php db=u133242095_portal_dev user=u133242095_portal_dev hosts_dicoba=[host=localhost ... ; host=127.0.0.1 ... ; host=srv1864.hstgr.io ...]
[portal-db] exception: SQLSTATE[HY000] [1045] Access denied for user '...'@'...'
```

**Hostinger:** hPanel → **Advanced** → **PHP Configuration** atau **Logs** → **error.log** (path bisa `~/logs/` atau `public_html/dev-guru/error_log`).

Contoh `config.local.php` yang benar untuk PHP di server yang sama:

```php
'db_host' => 'localhost',
'db_name' => 'u133242095_portal_dev',
'db_user' => 'u133242095_portal_dev',
'db_pass' => 'SANDI_DARI_PANEL',
```

Jika semua host di log tetap `1045`, sandi atau user MySQL di panel salah (bukan masalah host). Reset password database di hPanel lalu perbarui `config.local.php`.

**Jangan** simpan kredensial nyata di `api/config.php` lama — hapus isinya atau biarkan file shim dari repo yang hanya mem-forward ke `bootstrap.php`.

## 7. CORS

Jika situs statis dan API beda origin, set `cors_allow_origin` di `config.local.php` (mis. URL portal Anda). File `lib/cors.php` boleh dipanggil di awal `query.php` jika belum ada header CORS.

## Alur singkat

```mermaid
sequenceDiagram
  participant Browser
  participant query.php
  participant IntegrationRouter
  participant AMPSS
  participant SIDIA
  Browser->>query.php: POST action + Bearer
  query.php->>query.php: Validasi token portal
  query.php->>IntegrationRouter: portal_handle_integration_if_any
  IntegrationRouter->>AMPSS: Login sesi admin + scrape HTML
  IntegrationRouter->>SIDIA: Login ci_session + API get_data
  IntegrationRouter-->>Browser: JSON data
```