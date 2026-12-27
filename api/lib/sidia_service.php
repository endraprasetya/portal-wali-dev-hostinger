<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/../bootstrap.php';

final class SidiaService
{
    private const UMUR_SESI = 25 * 60;

    private const UA =
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    /** @var array<string, array{http:PortalHttp, cookie:string, at:int}> */
    private static array $sesi = [];

    private static function dasar(): string
    {
        return rtrim(portal_cfg('SIDIA_BASE_URL', 'https://pptqalmadinah.com/sitqam') ?? '', '/');
    }

    private static function kredensial(string $kelompok): array
    {
        if ($kelompok === 'Putra') {
            return [
                trim(portal_cfg_wajib('SIDIA_PUTRA_USERNAME')),
                trim(portal_cfg_wajib('SIDIA_PUTRA_PASSWORD')),
            ];
        }
        return [
            trim(portal_cfg_wajib('SIDIA_PUTRI_USERNAME')),
            trim(portal_cfg_wajib('SIDIA_PUTRI_PASSWORD')),
        ];
    }

  private static function headerBrowser(string $dasar, bool $json = false): array
    {
        $headers = [
            'User-Agent: ' . self::UA,
            'Accept-Language: id-ID,id;q=0.9,en;q=0.8',
            'Referer: ' . $dasar . '/',
            'Origin: ' . $dasar,
        ];
        if ($json) {
            $headers[] = 'Accept: application/json, text/javascript, */*; q=0.01';
            $headers[] = 'Content-Type: application/x-www-form-urlencoded; charset=UTF-8';
            $headers[] = 'X-Requested-With: XMLHttpRequest';
        } else {
            $headers[] = 'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';
        }
        return $headers;
    }

    /** @return array<string, mixed>|null */
    private static function decodeJsonBody(string $body): ?array
    {
        $teks = trim($body);
        if ($teks === '') {
            return null;
        }
        // BOM UTF-8
        if (str_starts_with($teks, "\xEF\xBB\xBF")) {
            $teks = substr($teks, 3);
        }
        $json = json_decode($teks, true);
        if (is_array($json)) {
            return $json;
        }
        if (preg_match('/\{[\s\S]*\}/', $teks, $m)) {
            $json = json_decode($m[0], true);
            if (is_array($json)) {
                return $json;
            }
        }
        return null;
    }

    /** Sama seperti `lib/sidia-absensi.ts`: `if (!json?.result)`. */
    private static function loginSukses(array $json): bool
    {
        $hasil = $json['result'] ?? null;
        if ($hasil === false || $hasil === 0 || $hasil === '0') {
            return false;
        }
        if (is_string($hasil) && strtolower(trim($hasil)) === 'false') {
            return false;
        }
        if (!empty($hasil)) {
            return true;
        }
        $url = trim((string) ($json['url'] ?? ''));
        return $url !== '';
    }

    /**
     * POST login persis seperti fetch Node: usn/pss, tanpa header tambahan.
     *
     * @return array{status:int, body:string, header:string, cookie:string|null}
     */
    private static function postLoginSidia(string $url, string $usn, string $pss): array
    {
        $post = 'usn=' . rawurlencode($usn) . '&pss=' . rawurlencode($pss);
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('cURL tidak dapat diinisialisasi untuk SIDIA.');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_HTTPHEADER => [
                'User-Agent: ' . self::UA,
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '',
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("Koneksi SIDIA gagal: {$err}");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $header = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        $sessionVal = null;
        if (preg_match_all('/set-cookie:\s*([^;\s]+)=([^;\r\n]+)/i', $header, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if (strcasecmp($m[1], 'ci_session') === 0) {
                    $sessionVal = trim($m[2]);
                    break;
                }
            }
        }

        return [
            'status' => $status,
            'body' => $body,
            'header' => $header,
            'cookie' => $sessionVal !== null && $sessionVal !== '' ? 'ci_session=' . $sessionVal : null,
        ];
    }

    private static function ringkasBody(string $body, int $max = 140): string
    {
        $teks = trim(preg_replace('/\s+/', ' ', $body) ?? '');
        if ($teks === '') {
            return '(kosong)';
        }
        if (strlen($teks) > $max) {
            return substr($teks, 0, $max) . '…';
        }
        return $teks;
    }

    private static function login(string $kelompok): string
    {
        $ada = self::$sesi[$kelompok] ?? null;
        if ($ada !== null && time() - $ada['at'] < self::UMUR_SESI) {
            return $ada['cookie'];
        }

        [$usn, $pss] = self::kredensial($kelompok);
        $dasar = self::dasar();
        $pathLogin = trim(portal_cfg('SIDIA_LOGIN_PATH', '/auth/chekingdata') ?? '/auth/chekingdata');
        if (!str_starts_with($pathLogin, '/')) {
            $pathLogin = '/' . $pathLogin;
        }
        $urlLogin = $dasar . $pathLogin;

        $res = self::postLoginSidia($urlLogin, $usn, $pss);
        $json = self::decodeJsonBody($res['body']);

        if ($res['status'] >= 400) {
            throw new RuntimeException(
                "Login SIDIA ({$kelompok}) HTTP {$res['status']} @ {$urlLogin} — "
                . self::ringkasBody($res['body']),
            );
        }
        if ($json === null) {
            throw new RuntimeException(
                "Login SIDIA ({$kelompok}) respons bukan JSON @ {$urlLogin} — "
                . self::ringkasBody($res['body']),
            );
        }
        if (!self::loginSukses($json)) {
            $status = trim((string) ($json['status'] ?? $json['message'] ?? ''));
            $hasil = $json['result'] ?? null;
            $tipeHasil = is_object($hasil) ? 'object' : gettype($hasil);
            $ringkasHasil = is_scalar($hasil) ? (string) $hasil : json_encode($hasil);
            throw new RuntimeException(
                "Login SIDIA ({$kelompok}) ditolak"
                . ($status !== '' ? " — {$status}" : '')
                . " [result={$ringkasHasil}; tipe={$tipeHasil}; url={$urlLogin}]",
            );
        }

        $cookieStr = $res['cookie'];
        if ($cookieStr === null || $cookieStr === '') {
            throw new RuntimeException(
                "Login SIDIA ({$kelompok}) sukses (result OK) tetapi header Set-Cookie ci_session tidak ada @ {$urlLogin}.",
            );
        }

        $http = new PortalHttp(20);
        if (preg_match('/ci_session=([^;]+)/', $cookieStr, $cm)) {
            $http->setCookie('ci_session', $cm[1]);
        }

        self::$sesi[$kelompok] = ['http' => $http, 'cookie' => $cookieStr, 'at' => time()];
        return $cookieStr;
    }

    private static function ambilBarisRentang(string $kelompok, string $dari, string $sampai): array
    {
        self::login($kelompok);
        $entry = self::$sesi[$kelompok];
        $http = $entry['http'];
        $dasar = self::dasar();
        $url = $dasar . '/laporan_api/absensi_guru/get_data';
        $panjang = 2500;
        $semua = [];
        $sudah = [];
        $start = 0;
        $sudahUlang = false;
        for ($halaman = 0; $halaman < 12; $halaman++) {
            $body = http_build_query([
                'ds' => $dari,
                'de' => $sampai,
                'draw' => (string) ($halaman + 1),
                'start' => (string) $start,
                'length' => (string) $panjang,
            ]);
            $res = $http->request(
                $url,
                'POST',
                $body,
                self::headerBrowser($dasar, true),
            );
            $json = self::decodeJsonBody($res['body']);
            $sesiMati = $res['status'] === 401
                || $res['status'] === 403
                || (is_string($res['body']) && str_contains($res['body'], 'chekingdata'));
            if ($halaman === 0 && $sesiMati && !$sudahUlang) {
                unset(self::$sesi[$kelompok]);
                self::login($kelompok);
                $entry = self::$sesi[$kelompok];
                $http = $entry['http'];
                $sudahUlang = true;
                $halaman--;
                continue;
            }
            if ($res['status'] >= 400 || $json === null || !isset($json['data']) || !is_array($json['data'])) {
                $cuplikan = strlen($res['body']) > 120 ? substr(trim($res['body']), 0, 120) . '…' : trim($res['body']);
                throw new RuntimeException(
                    "Data presensi SIDIA ({$kelompok}) belum dapat dibaca (HTTP {$res['status']})"
                    . ($cuplikan !== '' ? " — {$cuplikan}" : '') . '.',
                );
            }
            $baru = 0;
            foreach ($json['data'] as $row) {
                $kunci = json_encode(is_array($row) ? array_slice($row, 0, 6) : $row);
                if (isset($sudah[$kunci])) {
                    continue;
                }
                $sudah[$kunci] = true;
                $semua[] = $row;
                $baru++;
            }
            $total = (int) ($json['recordsFiltered'] ?? $json['recordsTotal'] ?? 0);
            $start += count($json['data']);
            if ($baru === 0 || count($json['data']) < $panjang || ($total > 0 && $start >= $total)) {
                break;
            }
        }
        return $semua;
    }

    public static function muatRekapHarian(string $tanggal): array
    {
        $tgl = substr($tanggal, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
            throw new RuntimeException('Format tanggal SIDIA tidak valid (YYYY-MM-DD).');
        }
        $catatan = [];
        $baris = [];
        foreach (['Putra', 'Putri'] as $kelompok) {
            try {
                $mentah = self::ambilBarisRentang($kelompok, $tgl, $tgl);
                $baris = array_merge($baris, self::gabungBaris($mentah, $tgl, $kelompok, $tgl));
            } catch (Throwable $e) {
                $catatan[] = $e->getMessage();
            }
        }
        if ($baris === [] && $catatan !== []) {
            throw new RuntimeException(implode(' | ', $catatan));
        }
        return [
            'tanggal' => $tgl,
            'diambilPada' => portal_waktu_iso(),
            'catatan' => $catatan,
            'ringkas' => self::hitungRingkas($baris),
            'baris' => $baris,
        ];
    }

    public static function muatRekapBulanan(int $tahun, int $bulan): array
    {
        if ($tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            throw new RuntimeException('Bulan atau tahun rekap presensi tidak valid.');
        }
        $jumlahHari = (int) (new DateTimeImmutable("{$tahun}-{$bulan}-01"))->format('t');
        $mm = str_pad((string) $bulan, 2, '0', STR_PAD_LEFT);
        $dari = "{$tahun}-{$mm}-01";
        $sampai = "{$tahun}-{$mm}-" . str_pad((string) $jumlahHari, 2, '0', STR_PAD_LEFT);
        $catatan = [];
        $harian = [];
        foreach (['Putra', 'Putri'] as $kelompok) {
            try {
                $mentah = self::ambilBarisRentang($kelompok, $dari, $sampai);
                $harian = array_merge($harian, self::gabungBaris($mentah, $dari, $kelompok, $sampai));
            } catch (Throwable $e) {
                $catatan[] = $e->getMessage();
            }
        }
        if ($harian === [] && $catatan !== []) {
            throw new RuntimeException(implode(' ', $catatan));
        }
        $namaBulan = [
            '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $map = [];
        foreach ($harian as $item) {
            $hari = substr($item['tanggal'], 8, 2);
            if ($hari === '') {
                continue;
            }
            $kunci = $item['kelompok'] . '|' . strtolower(preg_replace('/\s+/', ' ', trim($item['namaGuru'])) ?? '');
            if (!isset($map[$kunci])) {
                $map[$kunci] = [
                    'kelompok' => $item['kelompok'],
                    'lembaga' => $item['lembaga'] ?: $item['kelompok'],
                    'namaGuru' => $item['namaGuru'],
                    'hari' => [],
                ];
            }
            $map[$kunci]['hari'][$hari] = [
                'status' => $item['status'],
                'ketepatan' => $item['ketepatan'],
                'jamMasuk' => $item['jamMasuk'] ?? null,
                'jamPulang' => $item['jamPulang'] ?? null,
            ];
        }
        $baris = array_values($map);
        usort($baris, fn ($a, $b) => strcmp($a['kelompok'], $b['kelompok']) ?: strcmp($a['lembaga'], $b['lembaga']) ?: strcmp($a['namaGuru'], $b['namaGuru']));
        $lembaga = array_values(array_unique(array_filter(array_map(fn ($b) => $b['lembaga'], $baris))));
        sort($lembaga);
        return [
            'tahun' => $tahun,
            'bulan' => $bulan,
            'jumlahHari' => $jumlahHari,
            'labelBulan' => $namaBulan[$bulan] . " {$tahun}",
            'diambilPada' => portal_waktu_iso(),
            'catatan' => $catatan,
            'lembaga' => $lembaga,
            'baris' => $baris,
        ];
    }

    private static function gabungBaris(array $baris, string $dari, string $sumber, string $sampai): array
    {
        $map = [];
        foreach ($baris as $row) {
            if (!is_array($row) || count($row) < 6) {
                continue;
            }
            $lembaga = trim((string) $row[1]);
            $namaGuru = trim((string) $row[2]);
            $tanggalHtml = (string) $row[3];
            $tipe = strtoupper(trim((string) $row[4]));
            $ketepatanHtml = (string) $row[5];
            $fotoHtml = (string) ($row[6] ?? '');
            $parsed = self::parseTanggal($tanggalHtml);
            $tgl = $parsed['tanggal'];
            $jam = $parsed['jam'];
            if ($tgl === '') {
                if ($dari !== $sampai) {
                    continue;
                }
            } elseif ($tgl < $dari || $tgl > $sampai) {
                continue;
            }
            $tanggalPakai = $tgl !== '' ? $tgl : $dari;
            $kelompok = preg_match('/\(PUTRI\)/i', $lembaga) ? 'Putri' : 'Putra';
            $kunci = "{$tanggalPakai}|{$kelompok}|" . strtolower(preg_replace('/\s+/', ' ', $namaGuru) ?? '');
            if (!isset($map[$kunci])) {
                $map[$kunci] = [
                    'tanggal' => $tanggalPakai,
                    'kelompok' => $kelompok,
                    'lembaga' => $lembaga,
                    'namaGuru' => $namaGuru,
                    'status' => 'Tidak Masuk',
                    'ketepatan' => '—',
                    'keterangan' => [],
                    'jamMasuk' => null,
                    'jamPulang' => null,
                    'fotoMasukUrl' => null,
                    'fotoPulangUrl' => null,
                    'sumberAkun' => $sumber,
                    'adaIn' => false,
                ];
            }
            $item = &$map[$kunci];
            $ketTeks = trim(strip_tags($ketepatanHtml));
            if ($ketTeks !== '') {
                $item['keterangan'][$ketTeks] = true;
            }
            $foto = self::urlGambar($fotoHtml);
            if ($tipe === 'IZIN') {
                $item['status'] = 'Izin';
                $item['ketepatan'] = '—';
                continue;
            }
            if ($tipe === 'IN') {
                $item['status'] = 'Masuk';
                $item['adaIn'] = true;
                if ($item['jamMasuk'] === null || ($jam !== '' && strcmp($jam, $item['jamMasuk']) < 0)) {
                    $item['jamMasuk'] = $jam !== '' ? $jam : $item['jamMasuk'];
                    $item['ketepatan'] = self::klasifikasiKetepatan($ketTeks);
                    if ($foto !== null) {
                        $item['fotoMasukUrl'] = $foto;
                    }
                }
                continue;
            }
            if ($tipe === 'OUT') {
                if ($item['status'] === 'Tidak Masuk' && !$item['adaIn']) {
                    $item['status'] = 'Masuk';
                }
                if ($item['jamPulang'] === null || ($jam !== '' && strcmp($jam, (string) $item['jamPulang']) > 0)) {
                    $item['jamPulang'] = $jam !== '' ? $jam : $item['jamPulang'];
                    if ($foto !== null) {
                        $item['fotoPulangUrl'] = $foto;
                    }
                }
            }
            unset($item);
        }
        $hasil = [];
        foreach ($map as $item) {
            if ($item['status'] === 'Tidak Masuk' && $item['adaIn']) {
                $item['status'] = 'Masuk';
            }
            $ketepatan = $item['status'] === 'Masuk' ? $item['ketepatan'] : '—';
            $hasil[] = [
                'tanggal' => $item['tanggal'],
                'kelompok' => $item['kelompok'],
                'lembaga' => $item['lembaga'],
                'namaGuru' => $item['namaGuru'],
                'status' => $item['status'],
                'ketepatan' => $ketepatan,
                'jamMasuk' => $item['jamMasuk'],
                'jamPulang' => $item['jamPulang'],
                'keterangan' => $item['keterangan'] === [] ? '—' : implode(' · ', array_keys($item['keterangan'])),
                'fotoUrl' => $item['fotoMasukUrl'],
                'fotoPulangUrl' => $item['fotoPulangUrl'],
                'sumberAkun' => $item['sumberAkun'],
            ];
        }
        usort($hasil, fn ($a, $b) => strcmp($a['kelompok'], $b['kelompok']) ?: strcmp($a['namaGuru'], $b['namaGuru']));
        return $hasil;
    }

    private static function hitungRingkas(array $baris): array
    {
        $hitung = fn (string $k, string $v) => count(array_filter($baris, fn ($i) => ($i[$k] ?? '') === $v));
        return [
            'total' => count($baris),
            'masuk' => $hitung('status', 'Masuk'),
            'izin' => $hitung('status', 'Izin'),
            'tidakMasuk' => $hitung('status', 'Tidak Masuk'),
            'terlambat' => $hitung('ketepatan', 'Terlambat'),
            'tepatWaktu' => $hitung('ketepatan', 'Tepat Waktu'),
            'awalWaktu' => $hitung('ketepatan', 'Awal Waktu'),
        ];
    }

    private static function parseTanggal(string $html): array
    {
        $jam = '';
        if (preg_match('/JAM:\s*([\d:]+)/i', $html, $jm)) {
            $jam = trim($jm[1]);
        }
        $teks = trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '');
        if (!preg_match('/(\d{1,2})\s+([A-Za-z]+),?\s*(\d{4})/', $teks, $m)) {
            return ['tanggal' => '', 'jam' => $jam];
        }
        $peta = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12];
        $bulan = $peta[strtolower(substr($m[2], 0, 3))] ?? null;
        if ($bulan === null) {
            return ['tanggal' => '', 'jam' => $jam];
        }
        return [
            'tanggal' => sprintf('%04d-%02d-%02d', (int) $m[3], $bulan, (int) $m[1]),
            'jam' => $jam,
        ];
    }

    private static function urlGambar(string $html): ?string
    {
        if (preg_match('/src="([^"]+)"/i', $html, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    private static function klasifikasiKetepatan(string $teks): string
    {
        $t = strtolower($teks);
        if ($t === '') {
            return 'Tepat Waktu';
        }
        if (str_contains($t, 'telat') || str_contains($t, 'terlambat')) {
            return 'Terlambat';
        }
        if (str_contains($t, 'awal') || str_contains($t, 'cepat') || str_contains($t, 'early')) {
            return 'Awal Waktu';
        }
        if (str_contains($t, 'tepat')) {
            return 'Tepat Waktu';
        }
        return '—';
    }
}