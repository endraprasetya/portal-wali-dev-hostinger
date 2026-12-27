<?php
declare(strict_types=1);

require_once __DIR__ . '/json.php';
require_once __DIR__ . '/ampss_service.php';
require_once __DIR__ . '/sidia_service.php';

final class IntegrationRouter
{
    public const ACTIONS = [
        'ampss_kepsek_rekap',
        'ampss_kepsek_syarat_asas',
        'ampss_kepsek_detail',
        'ampss_portal_wali',
        'ampss_kasir_tagihan',
        'sidia_absensi_harian',
        'sidia_absensi_bulanan',
    ];

    public static function isIntegrationAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /** @param array<string, mixed> $payload */
    public static function respond(string $action, array $payload): never
    {
        try {
            $data = self::handle($action, $payload);
            portal_json_data($data);
        } catch (Throwable $e) {
            portal_json_error($e->getMessage(), 502);
        }
    }

    /** @param array<string, mixed> $payload */
    public static function handle(string $action, array $payload): mixed
    {
        switch ($action) {
            case 'ampss_kepsek_rekap':
                $segar = self::boolVal($payload['segar'] ?? false);
                $unit = self::strOrNull($payload['unit'] ?? null);
                return AmpssService::muatRekapKeuangan($segar, $unit);

            case 'ampss_kepsek_syarat_asas':
                $segar = self::boolVal($payload['segar'] ?? false);
                $unit = self::strOrNull($payload['unit'] ?? null);
                return AmpssService::muatRekapSyaratAsas($segar, $unit);

            case 'ampss_kepsek_detail':
                $nis = trim((string) ($payload['nis'] ?? ''));
                $unit = self::strOrNull($payload['unit'] ?? null);
                $detail = AmpssService::muatDetailTunggakan($nis, $unit);
                if ($detail === null) {
                    throw new RuntimeException('Detail tunggakan tidak ditemukan.');
                }
                return $detail;

            case 'ampss_portal_wali':
                $daftar = $payload['nis'] ?? [];
                if (!is_array($daftar)) {
                    $daftar = [$daftar];
                }
                $unit = self::strOrNull($payload['unit'] ?? null);
                return AmpssService::muatTunggakanWali(array_map('strval', $daftar), $unit);

            case 'ampss_kasir_tagihan':
                $nis = trim((string) ($payload['nis'] ?? ''));
                $unit = self::strOrNull($payload['unit'] ?? null);
                return AmpssService::muatKasirTagihan($nis, $unit);

            case 'sidia_absensi_harian':
                $tanggal = trim((string) ($payload['tanggal'] ?? ''));
                return SidiaService::muatRekapHarian($tanggal);

            case 'sidia_absensi_bulanan':
                $tahun = (int) ($payload['tahun'] ?? 0);
                $bulan = (int) ($payload['bulan'] ?? 0);
                return SidiaService::muatRekapBulanan($tahun, $bulan);

            default:
                throw new RuntimeException('Aksi integrasi tidak dikenali.');
        }
    }

    private static function boolVal(mixed $v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        $s = strtolower(trim((string) $v));
        return $s === '1' || $s === 'true' || $s === 'yes' || $s === 'segar';
    }

    private static function strOrNull(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        return trim((string) $v);
    }
}