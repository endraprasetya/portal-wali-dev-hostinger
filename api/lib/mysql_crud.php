<?php
declare(strict_types=1);

require_once __DIR__ . '/json.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/image_compress.php';
require_once __DIR__ . '/storage_media.php';

final class MysqlCrud
{
    public const ACTIONS = ['select', 'insert', 'update', 'delete', 'upsert', 'storage_upload'];

    public static function isCrudAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /** @param array<string, mixed> $payload */
    public static function respond(array $payload): never
    {
        try {
            $action = (string) ($payload['action'] ?? '');
            if ($action === 'storage_upload') {
                self::unggah($payload);
            }
            $data = self::handle($payload);
            if (!empty($payload['count'])) {
                portal_json(['data' => null, 'count' => $data]);
            }
            portal_json_data($data);
        } catch (Throwable $e) {
            portal_json_error(self::pesan($e->getMessage()), 400);
        }
    }

    /** @param array<string, mixed> $payload */
    private static function handle(array $payload): mixed
    {
        $action = (string) ($payload['action'] ?? '');
        $table = self::ident((string) ($payload['table'] ?? ''));
        $pdo = self::pdo();
        $where = self::where($payload['filters'] ?? []);
        $limit = max(0, (int) ($payload['limit'] ?? 5000));
        $offset = max(0, (int) ($payload['offset'] ?? 0));

        if ($action === 'select') {
            if (!empty($payload['count'])) {
                $sql = "SELECT COUNT(*) FROM {$table} {$where['sql']}";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($where['params']);
                return (int) $stmt->fetchColumn();
            }
            $cols = self::kolom((string) ($payload['columns'] ?? '*'));
            $order = self::order($payload['order'] ?? []);
            $sql = "SELECT {$cols} FROM {$table} {$where['sql']} {$order}";
            if ($limit > 0) {
                $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($where['params']);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($action === 'insert' || $action === 'upsert') {
            $baris = self::baris($payload['values'] ?? null);
            if ($baris === []) {
                return [];
            }
            $hasil = [];
            foreach ($baris as $row) {
                $hasil[] = self::simpan($pdo, $table, $row, $action === 'upsert' ? (string) ($payload['onConflict'] ?? '') : '');
            }
            return $hasil;
        }

        if ($action === 'update') {
            $nilai = $payload['values'] ?? null;
            if (!is_array($nilai)) {
                throw new RuntimeException('Data pembaruan kosong.');
            }
            $set = [];
            $params = [];
            foreach ($nilai as $kolom => $isi) {
                if (!is_string($kolom)) {
                    continue;
                }
                $set[] = self::ident($kolom) . ' = ?';
                $params[] = self::nilai($isi);
            }
            if ($set === []) {
                throw new RuntimeException('Tidak ada kolom yang diperbarui.');
            }
            $sql = "UPDATE {$table} SET " . implode(', ', $set) . ' ' . $where['sql'];
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($params, $where['params']));
            $cols = self::kolom((string) ($payload['columns'] ?? '*'));
            $baca = $pdo->prepare("SELECT {$cols} FROM {$table} {$where['sql']} LIMIT 200");
            $baca->execute($where['params']);
            return $baca->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($action === 'delete') {
            $sql = "DELETE FROM {$table} {$where['sql']}";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($where['params']);
            return [];
        }

        throw new RuntimeException('Aksi data tidak dikenali.');
    }

    /** @param array<string, mixed> $row */
    private static function simpan(PDO $pdo, string $table, array $row, string $konflik): array
    {
        $kolom = [];
        $tanda = [];
        $params = [];
        foreach ($row as $nama => $isi) {
            if (!is_string($nama)) {
                continue;
            }
            $kolom[] = self::ident($nama);
            $tanda[] = '?';
            $params[] = self::nilai($isi);
        }
        if ($kolom === []) {
            throw new RuntimeException('Baris simpan kosong.');
        }
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $kolom) . ') VALUES (' . implode(', ', $tanda) . ')';
        if ($konflik !== '') {
            $kunci = array_map('trim', explode(',', $konflik));
            $ubah = [];
            foreach (array_keys($row) as $nama) {
                if (in_array($nama, $kunci, true)) {
                    continue;
                }
                $id = self::ident((string) $nama);
                $ubah[] = "{$id} = VALUES({$id})";
            }
            if ($ubah !== []) {
                $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $ubah);
            }
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $id = $pdo->lastInsertId();
        if ($id !== '' && $id !== '0' && !isset($row['id'])) {
            $row['id'] = $id;
        }
        return $row;
    }

    /** @param array<string, mixed> $payload */
    private static function unggah(array $payload): never
    {
        $bucket = (string) ($payload['bucket'] ?? '');
        $path = (string) ($payload['path'] ?? '');
        $isi = (string) ($payload['content_base64'] ?? '');
        $contentType = (string) ($payload['content_type'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $bucket)) {
            throw new RuntimeException('Nama folder unggahan tidak valid.');
        }
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
            throw new RuntimeException('Lokasi berkas tidak valid.');
        }
        $mentah = base64_decode($isi, true);
        if ($mentah === false) {
            throw new RuntimeException('Isi berkas tidak dapat dibaca.');
        }
        if (strlen($mentah) > 8 * 1024 * 1024) {
            throw new RuntimeException('Berkas melebihi 8 MB.');
        }

        $presensiTerproteksi = in_array($bucket, ['absensi-guru-bantu', 'izin-guru-bantu'], true);
        $simpan = $mentah;
        $pathSimpan = $path;

        if ($presensiTerproteksi && str_starts_with(strtolower($contentType), 'image/')) {
            $kompres = portal_compress_presensi_image($mentah, $contentType);
            $simpan = $kompres['bytes'];
            $pathSimpan = preg_replace('/\.(jpe?g|png|webp)$/i', '', $path) . '.' . $kompres['ext'];
        }

        if ($presensiTerproteksi) {
            $akar = portal_storage_private_root() . '/' . $bucket;
        } else {
            $akar = dirname(__DIR__) . '/uploads/' . $bucket;
        }
        $tujuan = $akar . '/' . $pathSimpan;
        $folder = dirname($tujuan);
        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new RuntimeException('Folder unggahan belum dapat dibuat di server.');
        }
        if (is_file($tujuan) && empty($payload['upsert'])) {
            throw new RuntimeException('Berkas sudah ada.');
        }
        if (file_put_contents($tujuan, $simpan) === false) {
            throw new RuntimeException('Berkas gagal disimpan di Hostinger.');
        }

        $publicUrl = null;
        if ($presensiTerproteksi) {
            $publicUrl = portal_storage_signed_url($bucket, $pathSimpan);
        }
        portal_json_data(['path' => $pathSimpan, 'publicUrl' => $publicUrl]);
    }

    private static function pdo(): PDO
    {
        return portal_db_pdo();
    }

    private static function ident(string $nama): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $nama)) {
            throw new RuntimeException('Nama tabel atau kolom tidak valid.');
        }
        return '`' . $nama . '`';
    }

    private static function kolom(string $daftar): string
    {
        $daftar = trim($daftar);
        if ($daftar === '' || $daftar === '*') {
            return '*';
        }
        $bagian = array_map('trim', explode(',', $daftar));
        $aman = [];
        foreach ($bagian as $kolom) {
            if ($kolom === '' || $kolom === '*') {
                continue;
            }
            $aman[] = self::ident($kolom);
        }
        return $aman === [] ? '*' : implode(', ', $aman);
    }

    /** @param mixed $order */
    private static function order(mixed $order): string
    {
        if (!is_array($order) || $order === []) {
            return '';
        }
        $daftar = isset($order['col']) ? [$order] : $order;
        $sql = [];
        foreach ($daftar as $item) {
            if (!is_array($item) || !isset($item['col'])) {
                continue;
            }
            $arah = !isset($item['asc']) || $item['asc'] ? 'ASC' : 'DESC';
            $sql[] = self::ident((string) $item['col']) . ' ' . $arah;
        }
        return $sql === [] ? '' : 'ORDER BY ' . implode(', ', $sql);
    }

    /**
     * @param mixed $filters
     * @return array{sql:string, params:array<int, mixed>}
     */
    private static function where(mixed $filters): array
    {
        if (!is_array($filters) || $filters === []) {
            return ['sql' => '', 'params' => []];
        }
        $sql = [];
        $params = [];
        foreach ($filters as $filter) {
            $satu = self::satuFilter($filter);
            if ($satu === null) {
                continue;
            }
            $sql[] = $satu['sql'];
            array_push($params, ...$satu['params']);
        }
        if ($sql === []) {
            return ['sql' => '', 'params' => []];
        }
        return ['sql' => 'WHERE ' . implode(' AND ', $sql), 'params' => $params];
    }

    /**
     * @param mixed $filter
     * @return array{sql:string, params:array<int, mixed>}|null
     */
    private static function satuFilter(mixed $filter): ?array
    {
        if (is_array($filter) && (($filter['op'] ?? '') === 'or') && is_array($filter['parts'] ?? null)) {
            $atau = [];
            $params = [];
            foreach ($filter['parts'] as $bagian) {
                $satu = self::perbandingan($bagian);
                if ($satu === null) {
                    continue;
                }
                $atau[] = $satu['sql'];
                array_push($params, ...$satu['params']);
            }
            if ($atau === []) {
                return null;
            }
            return ['sql' => '(' . implode(' OR ', $atau) . ')', 'params' => $params];
        }
        return self::perbandingan($filter);
    }

    /**
     * @param mixed $filter
     * @return array{sql:string, params:array<int, mixed>}|null
     */
    private static function perbandingan(mixed $filter): ?array
    {
        if (!is_array($filter) || count($filter) < 3 || !is_string($filter[0] ?? null)) {
            return null;
        }
        $kolom = self::ident((string) $filter[0]);
        $op = strtolower((string) $filter[1]);
        $nilai = $filter[2];
        if ($op === 'not' && is_array($nilai)) {
            $dalam = self::perbandingan([$filter[0], $nilai[0] ?? '', $nilai[1] ?? null]);
            if ($dalam === null) {
                return null;
            }
            return ['sql' => 'NOT (' . $dalam['sql'] . ')', 'params' => $dalam['params']];
        }
        if ($op === 'is') {
            $kosong = $nilai === null || $nilai === 'null';
            return ['sql' => $kolom . ($kosong ? ' IS NULL' : ' IS NOT NULL'), 'params' => []];
        }
        if ($op === 'in') {
            $daftar = is_array($nilai) ? array_values($nilai) : [];
            if ($daftar === []) {
                return ['sql' => '0 = 1', 'params' => []];
            }
            $tanda = implode(', ', array_fill(0, count($daftar), '?'));
            return ['sql' => "{$kolom} IN ({$tanda})", 'params' => array_map([self::class, 'nilai'], $daftar)];
        }
        $sqlOp = match ($op) {
            '=', 'eq' => '=',
            '!=', '<>', 'neq' => '<>',
            '>' , 'gt' => '>',
            '>=', 'gte' => '>=',
            '<' , 'lt' => '<',
            '<=', 'lte' => '<=',
            'like' => 'LIKE',
            'ilike' => 'LIKE',
            default => throw new RuntimeException('Operator filter tidak dikenali.'),
        };
        if ($op === 'ilike') {
            return ['sql' => "LOWER({$kolom}) LIKE LOWER(?)", 'params' => [self::nilai($nilai)]];
        }
        return ['sql' => "{$kolom} {$sqlOp} ?", 'params' => [self::nilai($nilai)]];
    }

    /** @return array<int, array<string, mixed>> */
    private static function baris(mixed $nilai): array
    {
        if (!is_array($nilai)) {
            return [];
        }
        if ($nilai === []) {
            return [];
        }
        $assoc = array_keys($nilai) !== range(0, count($nilai) - 1);
        $daftar = $assoc ? [$nilai] : $nilai;
        $hasil = [];
        foreach ($daftar as $row) {
            if (is_array($row)) {
                $hasil[] = $row;
            }
        }
        return $hasil;
    }

    private static function nilai(mixed $isi): mixed
    {
        if (is_array($isi) || is_object($isi)) {
            return json_encode($isi, JSON_UNESCAPED_UNICODE);
        }
        return $isi;
    }

    private static function pesan(string $pesan): string
    {
        if (preg_match("/Unknown column '([^']+)'/", $pesan, $m)) {
            return "Unknown column '{$m[1]}'";
        }
        return $pesan;
    }
}
