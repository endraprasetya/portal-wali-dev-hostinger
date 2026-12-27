# 04 — Skenario uji akun siswa `231900`

**Kredensial uji:** simpan hanya di password manager / env lokal — **jangan** commit ke repo. (Username = ID siswa `231900`; password ortu sesuai yang diberikan sekolah untuk staging/live.)

## Prasyarat

1. Staging `portal-wali-dev` terdeploy; `api/config.local.php` mengarah ke `u133242095_portal_dev`.
2. `SESSION_SECRET` identik di Next env dan `wali_session_secret` di PHP.
3. Baris `siswa` untuk `id_siswa = '231900'` ada di MariaDB (bandingkan nama/kelas/unit/nis dengan live).

## Login & identitas

| # | Langkah | Harapan (selaras live) |
|---|---------|-------------------------|
| L1 | Buka `/login`, masuk ID + password | Redirect `/`, tidak ada error koneksi |
| L2 | Cookie `wali_session` httpOnly ter-set | Ada di DevTools → Application |
| L3 | Profil/header | Nama singkat, kelas, unit sama dengan live |
| L4 | Logout → login lagi | Sesi bersih |

## Modul baca (bandingkan side-by-side dengan tab live)

| # | Modul | Cek kelengkapan |
|---|--------|----------------|
| R1 | Beranda | Ringkasan tahfidz/qiroah/jurnal; banner keringanan; AMPSS ringkas |
| R2 | Tahfidz | Jumlah setoran, entri terbaru, riwayat halaman 1 |
| R3 | Qiroah | Setoran + hasil ujian / rekapan |
| R4 | Jurnal | Mapel, materi, tugas, link lampiran |
| R5 | Absensi | Rekap bulan berjalan (hadir/izin/sakit/alpha) |
| R6 | Tertib | Saldo bulan, daftar poin, peringkat kelas (tanpa realtime = refresh manual) |
| R7 | Keuangan | Tagihan & riwayat AMPSS (boleh nonaktif jika `AMPSS_NONAKTIF=1`) |
| R8 | Keringanan | Daftar pengajuan by NIS; status label UI (Pending→menunggu) |
| R9 | Pengaduan | Riwayat (submit opsional di staging) |

## Tulis terbatas (staging saja)

| # | Aksi | Verifikasi |
|---|------|------------|
| W1 | Konfirmasi 1 tugas tahfidz (jika ada `Belum`) | Kolom `konfirmasi_ortu` berubah; bisa revert manual DB |
| W2 | Konfirmasi setoran qiroah (jika ada) | `status_setoran` |
| W3 | Draft pengajuan keringanan (batal di UI) | Tidak wajib submit |

## SQL spot-check (phpMyAdmin, read-only)

```sql
SELECT id_siswa, nama_siswa, kelas, unit, nis FROM siswa WHERE id_siswa = '231900' LIMIT 1;

SELECT status_persetujuan, COUNT(*) FROM tabel_pengajuan_keringanan
WHERE nis = (SELECT nis FROM siswa WHERE id_siswa = '231900' LIMIT 1)
GROUP BY status_persetujuan;

SELECT COUNT(*) FROM setoran_tahfidz WHERE id_siswa = '231900';
SELECT COUNT(*) FROM jurnal_pembelajaran WHERE kelas = (
  SELECT kelas FROM siswa WHERE id_siswa = '231900' LIMIT 1
);
```

## Regresi live

Setelah uji staging, buka **hanya** [portal-wali produksi](https://portal-wali.sdipalmadinahnogosari.sch.id) dengan akun yang sama — pastikan tidak ada perubahan data di Postgres (staging hanya baca/tulis MariaDB dev).