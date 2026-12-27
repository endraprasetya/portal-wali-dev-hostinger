-- Spot-check akun uji (read-only)
SELECT id_siswa, nama_siswa, kelas, unit, nis, CHAR_LENGTH(password_ortu) AS len_pass_ortu
FROM siswa WHERE id_siswa = '231900' LIMIT 1;