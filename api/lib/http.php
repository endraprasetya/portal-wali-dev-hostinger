<?php
declare(strict_types=1);

final class PortalHttp
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(
        private readonly int $timeoutSeconds = 55,
    ) {
    }

    /** @return array{status:int, body:string, headers:array<string,string>} */
    public function request(
        string $url,
        string $method = 'GET',
        ?string $body = null,
        array $headers = [],
        bool $followRedirects = false,
    ): array {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('cURL tidak dapat diinisialisasi.');
        }

        $headerLines = $headers;
        if ($this->cookies !== []) {
            $headerLines[] = 'Cookie: ' . $this->cookieHeader();
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_MAXREDIRS => $followRedirects ? 8 : 0,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_HEADER => true,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Permintaan HTTP gagal: ' . $err);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headerBlock = substr($raw, 0, $headerSize);
        $bodyOut = substr($raw, $headerSize);

        $this->absorbSetCookie($headerBlock);

        return [
            'status' => $status,
            'body' => $bodyOut,
            'headers' => self::parseHeaders($headerBlock),
        ];
    }

    private function cookieHeader(): string
    {
        $parts = [];
        foreach ($this->cookies as $name => $value) {
            $parts[] = $name . '=' . $value;
        }
        return implode('; ', $parts);
    }

    private function absorbSetCookie(string $headerBlock): void
    {
        foreach (preg_split("/\r\n|\n|\r/", $headerBlock) ?: [] as $line) {
            if (!preg_match('/^\s*set-cookie:\s*/i', $line)) {
                continue;
            }
            $value = trim((string) preg_replace('/^\s*set-cookie:\s*/i', '', $line));
            $pair = explode(';', $value)[0] ?? '';
            $eq = strpos($pair, '=');
            if ($eq === false || $eq <= 0) {
                continue;
            }
            $name = trim(substr($pair, 0, $eq));
            $cookieVal = trim(substr($pair, $eq + 1));
            if ($name === '' || $cookieVal === '') {
                unset($this->cookies[$name]);
                continue;
            }
            if (stripos($value, 'max-age=0') !== false) {
                unset($this->cookies[$name]);
                continue;
            }
            $this->cookies[$name] = $cookieVal;
        }
    }

    public function xsrfToken(): string
    {
        $raw = $this->cookies['XSRF-TOKEN'] ?? '';
        if ($raw === '') {
            return '';
        }
        return urldecode($raw);
    }

    public function hasCookie(string $name): bool
    {
        return isset($this->cookies[$name]);
    }

    public function getCookieValue(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function setCookie(string $name, string $value): void
    {
        if ($value === '') {
            unset($this->cookies[$name]);
            return;
        }
        $this->cookies[$name] = $value;
    }

    /** String untuk header `Cookie:` pada permintaan berikutnya. */
    public function exportCookieHeader(): string
    {
        return $this->cookieHeader();
    }

    /** @return array<string, string> */
    private static function parseHeaders(string $block): array
    {
        $out = [];
        foreach (preg_split("/\r\n|\n|\r/", $block) ?: [] as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $out[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
        }
        return $out;
    }
}