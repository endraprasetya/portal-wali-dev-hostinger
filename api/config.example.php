<?php
declare(strict_types=1);

/**
 * Salin file ini menjadi `config.local.php` di folder `api/` pada Hostinger
 * (mis. `public_html/dev-guru/api/config.local.php`), lalu isi kredensial nyata.
 * Jangan commit `config.local.php` — file itu ada di `.gitignore`.
 *
 * AMPSS_* dan SIDIA_* hanya dibaca di server PHP, tidak pernah ke bundle Next.js.
 */

return [
    // Zona waktu PHP & sesi MySQL (+07:00 WIB) diatur otomatis di bootstrap.php + lib/db.php.

    // --- Portal / MySQL Hostinger ---
    // PHP di Hostinger (satu akun): gunakan `localhost` + user/sandi dari hPanel → MySQL.
    // `db_try_localhost_first` = 1 → lib/db.php mencoba localhost & 127.0.0.1 sebelum host remote.
    'db_host' => 'localhost',
    'db_host_fallback' => 'srv1864.hstgr.io',
    'db_try_localhost_first' => '1',
    'db_name' => 'u133242095_portal_dev',
    'db_user' => '',
    'db_pass' => '',
    // 'db_port' => '3306',
    // 'db_socket' => '/var/run/mysqld/mysqld.sock',

    /** Sesi Bearer setelah POST login.php (buat tabel otomatis atau jalankan api/sql/auth_sessions.sql). */
    'auth_sessions_table' => 'auth_sessions',
    'auth_token_column' => 'token',
    'auth_expires_column' => 'expires_at',
    'auth_user_column' => 'target_id',
    /** Lama sesi portal (jam); default 12 agar tidak menggantung terlalu lama. */
    'auth_session_ttl_hours' => '12',

    /**
     * Portal Wali (Next): sama dengan SESSION_SECRET di env Node (min. 32 karakter).
     * Dipakai api/lib/wali_session.php untuk verifikasi cookie wali_session.
     */
    // 'wali_session_secret' => '',

    /**
     * Kunci HMAC untuk URL foto presensi (media.php). Opsional; jika kosong dihitung dari db_user|db_pass.
     * 'public_api_base' → mis. https://dev-guru.sdipalmadinahnogosari.sch.id/api (tanpa slash akhir).
     */
    // 'storage_hmac_key' => '',
    // 'public_api_base' => 'https://dev-guru.sdipalmadinahnogosari.sch.id/api',

    // --- AMPSS (akun admin di ampss.net) ---
    // '1' = nonaktif. '0' = AMPSS aktif.
    'AMPSS_NONAKTIF' => '0',
    'AMPSS_BASE_URL' => 'https://ampss.net',
    'AMPSS_USERNAME' => '',
    'AMPSS_PASSWORD' => '',
    'AMPSS_SCHOOL_ID' => '23',
    'AMPSS_TAPEL' => '2627',

    // --- SIDIA / SITQAM ---
    'SIDIA_BASE_URL' => 'https://pptqalmadinah.com/sitqam',
    'SIDIA_PUTRA_USERNAME' => '',
    'SIDIA_PUTRA_PASSWORD' => '',
    'SIDIA_PUTRI_USERNAME' => '',
    'SIDIA_PUTRI_PASSWORD' => '',
    'SIDIA_LOGIN_PATH' => '/auth/chekingdata',

    // Portal Wali (Node) di subdomain lain — daftar origin yang boleh memanggil API browser (jika perlu)
    'cors_allowed_origins' => [
        'https://portal-wali-dev.sdipalmadinahnogosari.sch.id',
    ],
];