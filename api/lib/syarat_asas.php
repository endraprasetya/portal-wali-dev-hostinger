<?php
declare(strict_types=1);

require_once __DIR__ . '/ampss_urai.php';

final class SyaratAsasPhp
{
    public const BATAS_BULAN = '2026-11';
    public const LABEL_BATAS = 'November 2026';
    private const BATAS_PSB_PUTRI = 2_400_000;
    private const BATAS_PSB_PUTRA = 2_312_000;

    public static function evaluasi(array $siswa, array $rincian): array
    {
        $relevan = array_values(array_filter($rincian, fn (array $item) =>
            ($item['jumlah'] ?? 0) > 0 && !self::dikecualikan($item['kode'], $item['item'] ?? ''),
        ));
        $itemBelum = [];

        $syahriah = array_filter($relevan, fn ($i) => self::adalahSyahriah($i['kode'], $i['item']) && self::dalamBatas($i));
        if ($syahriah !== []) {
            $itemBelum[] = 'SPP/Syahriah s.d. ' . self::LABEL_BATAS;
        }
        $asas = array_filter($relevan, fn ($i) => strtoupper($i['kode']) === 'EVT002');
        if ($asas !== []) {
            $itemBelum[] = 'Biaya ASAS I';
        }
        $catering = array_filter($relevan, fn ($i) => str_starts_with(strtoupper($i['kode']), 'KTR') && self::dalamBatas($i));
        if ($catering !== []) {
            $itemBelum[] = 'Catering s.d. ' . self::LABEL_BATAS;
        }
        $ekskul = array_filter($relevan, fn ($i) => str_starts_with(strtoupper($i['kode']), 'E') && !str_starts_with(strtoupper($i['kode']), 'EVT'));
        if ($ekskul !== []) {
            $itemBelum[] = 'Ekstrakurikuler';
        }
        $psb = array_filter($relevan, fn ($i) => str_starts_with(strtoupper($i['kode']), 'PSB'));
        if ($psb !== []) {
            $sisa = array_sum(array_map(fn ($i) => max(0, (int) ($i['jumlah'] ?? 0)), $psb));
            $jenjang = self::nomorJenjang($siswa['kelas'] ?? '');
            if ($jenjang === 1 && $sisa >= (self::jenisPutri($siswa['kelas'] ?? '') ? self::BATAS_PSB_PUTRI : self::BATAS_PSB_PUTRA)) {
                $itemBelum[] = 'PSB/daftar ulang belum 60%';
            } elseif ($jenjang !== 1 && $sisa > 0) {
                $itemBelum[] = 'PSB belum lunas';
            }
        }

        $lunas = $itemBelum === [];
        return [
            'nis' => $siswa['nis'],
            'nama' => $siswa['nama'],
            'kelas' => $siswa['kelas'],
            'aktif' => (bool) ($siswa['aktif'] ?? true),
            'yatim' => $siswa['yatim'] ?? false,
            'lunas' => $lunas,
            'status' => $lunas ? 'Lunas Syarat ASAS' : 'Belum Lunas Syarat ASAS',
            'itemBelum' => array_values($itemBelum),
            'keterangan' => $lunas ? '—' : implode('; ', $itemBelum),
        ];
    }

    private static function dikecualikan(string $kode, string $item): bool
    {
        $k = strtoupper(trim($kode));
        if (str_starts_with($k, 'BPL') || $k === 'L25003' || $k === 'L26003') {
            return true;
        }
        return str_contains(strtolower($item), 'buku') || str_contains(strtolower($item), 'tka');
    }

    private static function adalahSyahriah(string $kode, string $item): bool
    {
        return str_starts_with(strtoupper($kode), 'SYA') || preg_match('/\b(spp|syahriah)\b/i', $item);
    }

    private static function dalamBatas(array $item): bool
    {
        $periode = AmpssUrai::periodeBulanTagihan($item['tapel'], $item['kode'], $item['item'] ?? null);
        if ($periode === null) {
            return true;
        }
        return $periode['kunci'] <= self::BATAS_BULAN;
    }

    private static function nomorJenjang(string $kelas): ?int
    {
        if (preg_match('/^(\d{1,2})(?!\d)/', trim($kelas), $m)) {
            $n = (int) $m[1];
            return ($n >= 1 && $n <= 12) ? $n : null;
        }
        if (preg_match('/(?:kelas|kls)\s*(\d{1,2})\b/i', $kelas, $m)) {
            $n = (int) $m[1];
            return ($n >= 1 && $n <= 12) ? $n : null;
        }
        return null;
    }

    private static function jenisPutri(string $kelas): bool
    {
        $k = strtolower(preg_replace('/\s+/', '', $kelas) ?? '');
        return str_contains($k, 'putri') || preg_match('/[cd]$/', $k) === 1;
    }
}