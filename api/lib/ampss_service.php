<?php
declare(strict_types=1);

require_once __DIR__ . '/ampss_client.php';
require_once __DIR__ . '/ampss_urai.php';
require_once __DIR__ . '/syarat_asas.php';

final class AmpssService
{
  /** @var array<string, array{at:int, data:array, rincian:array<string, array>}> */
    private static array $cache = [];

    private static function kanonUnit(?string $unit): ?string
    {
        $u = strtolower(trim((string) $unit));
        if ($u === '') {
            return null;
        }
        if (str_contains($u, 'kartasura')) {
            return 'Kartasura';
        }
        if (str_contains($u, 'nogosari')) {
            return 'Nogosari';
        }
        return trim((string) $unit);
    }

    private static function sekolahAktif(): array
    {
        $id = trim(portal_cfg('AMPSS_SCHOOL_ID', '23') ?? '23');
        $nama = AmpssUrai::SEKOLAH_AMPSS[$id] ?? '';
        if ($nama === '') {
            throw new RuntimeException('Kode sekolah AMPSS tidak dikenali.');
        }
        return ['id' => $id, 'nama' => $nama];
    }

    private static function sekolahDariUnit(?string $unit): ?array
    {
        if ($unit === null || trim($unit) === '') {
            return self::sekolahAktif();
        }
        $kunci = self::kanonUnit($unit);
        if ($kunci === null) {
            return null;
        }
        $id = AmpssUrai::ID_SEKOLAH_AMPSS_UNIT[$kunci] ?? '';
        $nama = $id !== '' ? (AmpssUrai::SEKOLAH_AMPSS[$id] ?? '') : '';
        if ($id === '' || $nama === '') {
            return null;
        }
        return ['id' => $id, 'nama' => $nama];
    }

    private static function ampssNonaktif(): bool
    {
        $nilai = strtolower(trim(portal_cfg('AMPSS_NONAKTIF', '0') ?? '0'));
        return !in_array($nilai, ['0', 'false', 'off', 'no'], true);
    }

    private static function pesanNonaktif(): string
    {
        return 'Data pembayaran dan Tagihan siswa dalam perbaikan. Mohon maaf atas ketidaknyamanan ini. Jazaakumullohu khoiron katsiron.';
    }

    public static function muatRekapKeuangan(bool $segar, ?string $unit): array
    {
        if (self::ampssNonaktif()) {
            $sekolah = self::sekolahDariUnit($unit);
            if ($sekolah === null) {
                $nama = self::kanonUnit($unit) ?? (trim((string) $unit) ?: 'unit ini');
                return self::rekapKosong($nama, self::pesanNonaktif());
            }
            return self::rekapKosong($sekolah['nama'], self::pesanNonaktif());
        }
        $sekolah = self::sekolahDariUnit($unit);
        if ($sekolah === null) {
            $nama = self::kanonUnit($unit) ?? (trim((string) $unit) ?: 'unit ini');
            return self::rekapKosong($nama, "Data tagihan AMPSS untuk unit {$nama} belum tersedia.");
        }
        $ada = self::$cache[$sekolah['id']] ?? null;
        if (!$segar && $ada !== null && time() - $ada['at'] < 300) {
            return $ada['data'];
        }
        $data = self::bangun($sekolah);
        return $data;
    }

    public static function muatRekapSyaratAsas(bool $segar, ?string $unit): array
    {
        $rekap = self::muatRekapKeuangan($segar, $unit);
        $sekolah = self::sekolahDariUnit($unit) ?? self::sekolahAktif();
        $peta = self::$cache[$sekolah['id']]['rincian'] ?? [];
        $siswa = [];
        foreach ($rekap['siswa'] as $baris) {
            if (empty($baris['aktif'])) {
                continue;
            }
            $rincian = $peta[$baris['nis']] ?? [];
            $siswa[] = SyaratAsasPhp::evaluasi($baris, $rincian);
        }
        usort($siswa, fn ($a, $b) => strcmp($a['kelas'], $b['kelas']) ?: strcmp($a['nama'], $b['nama']));
        return [
            'sekolah' => $rekap['sekolah'],
            'tapel' => $rekap['tapel'],
            'diambilPada' => $rekap['diambilPada'],
            'batasBulan' => SyaratAsasPhp::BATAS_BULAN,
            'labelBatas' => SyaratAsasPhp::LABEL_BATAS,
            'siswa' => $siswa,
        ];
    }

    public static function muatDetailTunggakan(string $nis, ?string $unit): ?array
    {
        if (self::ampssNonaktif()) {
            return null;
        }
        if (!preg_match('/^\d{3,12}$/', $nis)) {
            return null;
        }
        $sekolah = self::sekolahDariUnit($unit);
        if ($sekolah === null) {
            return null;
        }
        $rekap = self::muatRekapKeuangan(false, $unit);
        $siswa = null;
        foreach ($rekap['siswa'] as $baris) {
            if ($baris['nis'] === $nis || self::cocokNis($nis, $baris['nis'])) {
                $siswa = $baris;
                break;
            }
        }
        if ($siswa === null) {
            return null;
        }
        $peta = self::$cache[$sekolah['id']]['rincian'][$siswa['nis']] ?? [];
        return self::susunDetail($siswa, false, $peta);
    }

    /** @param string[] $daftarNis */
    public static function muatTunggakanWali(array $daftarNis, ?string $unit): array
    {
        if (self::ampssNonaktif()) {
            return [];
        }
        $unik = [];
        foreach ($daftarNis as $nis) {
            $angka = preg_replace('/\D/', '', (string) $nis) ?? '';
            if (strlen($angka) >= 3) {
                $unik[$angka] = true;
            }
        }
        if ($unik === []) {
            return [];
        }
        $rekap = self::muatRekapKeuangan(false, $unit);
        $sekolah = self::sekolahDariUnit($unit) ?? self::sekolahAktif();
        $peta = self::$cache[$sekolah['id']]['rincian'] ?? [];
        $hasil = [];
        $sudah = [];
        foreach ($rekap['siswa'] as $siswa) {
            $ok = false;
            foreach (array_keys($unik) as $kunci) {
                if (self::cocokNis($kunci, $siswa['nis'])) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok || isset($sudah[$siswa['nis']])) {
                continue;
            }
            $sudah[$siswa['nis']] = true;
            $hasil[] = self::susunDetail($siswa, true, $peta[$siswa['nis']] ?? []);
        }
        return $hasil;
    }

    public static function muatKasirTagihan(string $nis, ?string $unit): array
    {
        $detail = self::muatDetailTunggakan($nis, $unit);
        if ($detail === null) {
            return ['rincian' => []];
        }
        return ['rincian' => $detail['rincian'] ?? []];
    }

    private static function bangun(array $sekolah): array
    {
        $client = AmpssClient::shared();
        $tapel = trim(portal_cfg('AMPSS_TAPEL', '2627') ?? '2627');
        $encTap = rawurlencode($tapel);
        $encSchool = rawurlencode($sekolah['id']);

        $rombelHtml = $client->ambilHtml("/rombongan_belajar?r_tapel={$encTap}&r_school={$encSchool}&r_kelas=");
        $belumHtml = $client->ambilHtml('/belum_terbayar?school_2=' . $encSchool);
        $siswaHtml = '';
        try {
            $siswaHtml = $client->ambilHtml('/siswa');
        } catch (Throwable) {
            $siswaHtml = '';
        }
        $laporanHtml = '';
        try {
            $laporanHtml = $client->ambilHtml('/report_bank');
        } catch (Throwable) {
            $laporanHtml = '';
        }
        $psbHtml = $client->ambilHtml('/psb');

        if (!str_contains($rombelHtml, $sekolah['nama'])) {
            throw new RuntimeException("Rombel {$sekolah['nama']} tidak ditemukan di AMPSS.");
        }
        if (!str_contains($belumHtml, $sekolah['nama'])) {
            throw new RuntimeException("Daftar tagihan {$sekolah['nama']} tidak ditemukan di AMPSS.");
        }

        $rombel = AmpssUrai::uraiRombel($rombelHtml);
        $nisRombel = array_map(fn ($s) => $s['nis'], $rombel['siswa']);
        $psb = AmpssUrai::saringPsbSekolah(AmpssUrai::uraiPsb($psbHtml), $sekolah['id'], $nisRombel);
        $tagihan = AmpssUrai::saringTagihanAktif(AmpssUrai::gabungTagihanPsb(AmpssUrai::uraiBelumTerbayar($belumHtml), $psb));
        $tapelPakai = $rombel['tapel'] !== '' ? $rombel['tapel'] : $tapel;
        $direktori = $siswaHtml !== '' ? AmpssUrai::uraiDirektoriSiswa($siswaHtml) : [];
        $penerimaan = $laporanHtml !== '' ? AmpssUrai::uraiPenerimaan($laporanHtml, $sekolah['nama']) : ['total' => 0, 'perItem' => []];
        $susunan = self::susunSiswa($rombel['siswa'], $direktori, $tagihan);

        $aktif = array_values(array_filter($susunan['siswa'], fn ($b) => !empty($b['aktif'])));
        $menunggak = array_values(array_filter($susunan['siswa'], fn ($b) => ($b['status'] ?? '') === 'Menunggak'));

        $hasil = [
            'sekolah' => $sekolah['nama'],
            'sekolahId' => $sekolah['id'],
            'tapel' => $tapelPakai,
            'diambilPada' => portal_waktu_iso(),
            'piutang' => array_sum(array_map(fn ($b) => (int) $b['tunggakan'], $menunggak)),
            'penerimaanHariIni' => (int) $penerimaan['total'],
            'siswaAktif' => count($aktif),
            'siswaLunas' => count(array_filter($aktif, fn ($b) => ($b['status'] ?? '') === 'Lunas')),
            'siswaMenunggak' => count($menunggak),
            'diLuarRombel' => count(array_filter($menunggak, fn ($b) => empty($b['aktif']))),
            'penerimaanPerItem' => $penerimaan['perItem'],
            'piutangPerJenis' => AmpssUrai::jumlahkanPos(array_map(
                fn ($b) => [AmpssUrai::jenisItem($b['kode'], AmpssUrai::namaItem($b['kode'])), $b['jumlah']],
                $tagihan,
            )),
            'piutangPerTapel' => AmpssUrai::jumlahkanPos(array_map(
                fn ($b) => [AmpssUrai::labelTapel($b['tapel']), $b['jumlah']],
                $tagihan,
            )),
            'perKelas' => self::rekapKelas($susunan['siswa']),
            'siswa' => $susunan['siswa'],
            'periodeTagihan' => AmpssUrai::labelPeriodeBerjalan($tapelPakai),
            'rekapan' => AmpssUrai::susunRekapanTagihan($rombel['siswa'], $direktori, $tagihan, $tapelPakai),
        ];

        self::$cache[$sekolah['id']] = [
            'at' => time(),
            'data' => $hasil,
            'rincian' => $susunan['rincian'],
        ];
        return $hasil;
    }

    private static function susunSiswa(array $rombel, array $direktori, array $tagihan): array
    {
        $aktif = [];
        foreach ($rombel as $s) {
            $aktif[$s['nis']] = $s;
        }
        $perNis = [];
        foreach ($tagihan as $baris) {
            $perNis[$baris['nis']] ??= [];
            $perNis[$baris['nis']][] = AmpssUrai::rincianDariTagihan($baris);
        }
        $semuaNis = array_unique(array_merge(array_keys($aktif), array_keys($perNis)));
        $siswa = [];
        foreach ($semuaNis as $nis) {
            $rombelSiswa = $aktif[$nis] ?? null;
            $arsip = $direktori[$nis] ?? null;
            $detail = $perNis[$nis] ?? [];
            $tunggakan = array_sum(array_map(fn ($i) => (int) $i['jumlah'], $detail));
            $siswa[] = [
                'nis' => $nis,
                'nama' => $rombelSiswa['nama'] ?? $arsip['nama'] ?? "NIS {$nis}",
                'kelas' => $rombelSiswa['kelas'] ?? $arsip['kelas'] ?? '—',
                'tunggakan' => $tunggakan,
                'status' => $tunggakan > 0 ? 'Menunggak' : 'Lunas',
                'aktif' => $rombelSiswa !== null,
                'jumlahTagihan' => count($detail),
            ];
        }
        usort($siswa, fn ($a, $b) => $b['tunggakan'] <=> $a['tunggakan'] ?: strcmp($a['kelas'], $b['kelas']) ?: strcmp($a['nama'], $b['nama']));
        return ['siswa' => $siswa, 'rincian' => $perNis];
    }

    private static function rekapKelas(array $siswa): array
    {
        $peta = [];
        foreach ($siswa as $baris) {
            if (empty($baris['aktif'])) {
                continue;
            }
            $kelas = $baris['kelas'];
            $kini = $peta[$kelas] ?? ['kelas' => $kelas, 'siswa' => 0, 'menunggak' => 0, 'lunas' => 0, 'piutang' => 0];
            $kini['siswa']++;
            $kini['piutang'] += (int) $baris['tunggakan'];
            if (($baris['status'] ?? '') === 'Menunggak') {
                $kini['menunggak']++;
            } else {
                $kini['lunas']++;
            }
            $peta[$kelas] = $kini;
        }
        $out = array_values($peta);
        usort($out, fn ($a, $b) => $b['piutang'] <=> $a['piutang'] ?: strcmp($a['kelas'], $b['kelas']));
        return $out;
    }

    private static function rekapKosong(string $nama, string $catatan): array
    {
        return [
            'sekolah' => $nama,
            'sekolahId' => '',
            'tapel' => portal_cfg('AMPSS_TAPEL', '') ?? '',
            'diambilPada' => portal_waktu_iso(),
            'piutang' => 0,
            'penerimaanHariIni' => 0,
            'siswaAktif' => 0,
            'siswaLunas' => 0,
            'siswaMenunggak' => 0,
            'diLuarRombel' => 0,
            'penerimaanPerItem' => [],
            'piutangPerJenis' => [],
            'piutangPerTapel' => [],
            'perKelas' => [],
            'siswa' => [],
            'periodeTagihan' => '',
            'rekapan' => [],
            'catatan' => $catatan,
        ];
    }

    private static function susunDetail(array $siswa, bool $wali, array $rincian): array
    {
        $aktif = $wali ? AmpssUrai::saringRincianPortalWali($rincian) : $rincian;
        $tunggakan = array_sum(array_map(fn ($i) => (int) $i['jumlah'], $aktif));
        return [
            'nis' => $siswa['nis'],
            'nama' => $siswa['nama'],
            'kelas' => $siswa['kelas'],
            'tunggakan' => $tunggakan,
            'status' => $tunggakan > 0 ? 'Menunggak' : 'Lunas',
            'rincian' => array_values($aktif),
        ];
    }

    private static function cocokNis(string $kandidat, string $nisAmpss): bool
    {
        $a = preg_replace('/\D/', '', $kandidat) ?? '';
        $b = preg_replace('/\D/', '', $nisAmpss) ?? '';
        if (strlen($a) < 3 || strlen($b) < 3) {
            return false;
        }
        return $a === $b || str_ends_with($b, $a) || str_ends_with($a, $b);
    }
}