<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/../bootstrap.php';

final class AmpssClient
{
    private static ?self $instance = null;
    private ?PortalHttp $http = null;

    private const UA =
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public static function shared(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function dasar(): string
    {
        return rtrim(portal_cfg('AMPSS_BASE_URL', 'https://ampss.net') ?? 'https://ampss.net', '/');
    }

    private function nonaktif(): bool
    {
        $nilai = strtolower(trim(portal_cfg('AMPSS_NONAKTIF', '0') ?? '0'));
        return !in_array($nilai, ['0', 'false', 'off', 'no'], true);
    }

    private function pesanNonaktif(): string
    {
        return 'Data pembayaran dan Tagihan siswa dalam perbaikan. Mohon maaf atas ketidaknyamanan ini. Jazaakumullohu khoiron katsiron.';
    }

    private function pastikanLogin(): PortalHttp
    {
        if ($this->nonaktif()) {
            throw new RuntimeException($this->pesanNonaktif());
        }
        if ($this->http !== null && $this->http->hasCookie('laravel_session')) {
            return $this->http;
        }
        $http = new PortalHttp(20);
        $dasar = $this->dasar();
        $res = $this->ikutiRedirect($http, $dasar . '/login', 'GET', null, $dasar . '/login');
        if (!preg_match('/name="_token"\s+value="([^"]+)"/', $res['body'], $tokenM)) {
            throw new RuntimeException('Halaman masuk AMPSS tidak menyediakan token keamanan.');
        }
        $body = http_build_query([
            '_token' => $tokenM[1],
            'username' => portal_cfg_wajib('AMPSS_USERNAME'),
            'password' => portal_cfg_wajib('AMPSS_PASSWORD'),
            'remember' => '1',
        ]);
        $masuk = $this->ikutiRedirect(
            $http,
            $dasar . '/login',
            'POST',
            $body,
            $dasar . '/login',
            ['Content-Type: application/x-www-form-urlencoded', 'Accept: text/html'],
        );
        if (!$http->hasCookie('laravel_session')) {
            throw new RuntimeException('Login admin AMPSS ditolak atau sesi tidak terbentuk.');
        }
        if (str_contains($masuk['body'], 'name="username"') && str_contains($masuk['body'], 'name="password"')) {
            throw new RuntimeException('Login admin AMPSS ditolak.');
        }
        $this->http = $http;
        return $http;
    }

    public function ambilHtml(string $jalur, int $percobaan = 0): string
    {
        if ($this->nonaktif()) {
            throw new RuntimeException($this->pesanNonaktif());
        }
        $http = $this->pastikanLogin();
        $dasar = $this->dasar();
        $url = str_starts_with($jalur, 'http') ? $jalur : $dasar . (str_starts_with($jalur, '/') ? $jalur : '/' . $jalur);
        $res = $this->ikutiRedirect($http, $url, 'GET', null, $dasar . '/filter');
        if (str_contains($res['body'], 'name="username"') && str_contains($res['body'], 'Masukkan username')) {
            $this->http = null;
            if ($percobaan >= 1) {
                throw new RuntimeException('Sesi AMPSS kedaluwarsa dan login ulang tidak berhasil. Modul lain tetap dapat dipakai.');
            }
            return $this->ambilHtml($jalur, $percobaan + 1);
        }
        if ($res['status'] >= 400) {
            throw new RuntimeException('AMPSS menolak permintaan (' . $res['status'] . ').');
        }
        return $res['body'];
    }

    /** @return array{status:int, body:string, headers:array<string,string>} */
    private function ikutiRedirect(
        PortalHttp $http,
        string $url,
        string $method,
        ?string $body,
        string $referer,
        array $extraHeaders = [],
        int $kedalaman = 0,
    ): array {
        $headers = array_merge([
            'User-Agent: ' . self::UA,
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: id-ID,id;q=0.9,en;q=0.8',
            'Origin: ' . $this->dasar(),
            'Referer: ' . $referer,
        ], $extraHeaders);
        $xsrf = $http->xsrfToken();
        if ($xsrf !== '') {
            $headers[] = 'X-XSRF-TOKEN: ' . $xsrf;
        }
        $res = $http->request($url, $method, $body, $headers, false);
        if ($kedalaman < 5 && $res['status'] >= 300 && $res['status'] < 400) {
            $loc = $res['headers']['location'] ?? '';
            if ($loc !== '' && !str_contains(strtolower($loc), '/login')) {
                $next = str_starts_with($loc, 'http') ? $loc : $this->dasar() . (str_starts_with($loc, '/') ? $loc : '/' . $loc);
                return $this->ikutiRedirect($http, $next, 'GET', null, $url, [], $kedalaman + 1);
            }
        }
        return $res;
    }
}