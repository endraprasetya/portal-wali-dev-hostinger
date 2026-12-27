<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

final class AmpssUrai
{
    private const BULAN = [
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    ];

    public const SEKOLAH_AMPSS = [
        '11' => 'KBIP Al Madinah Kartasura',
        '12' => 'TKIP Al Madinah Kartasura',
        '13' => 'SDIP Al Madinah Kartasura',
        '14' => 'SMPIP Al Madinah Kartasura',
        '21' => 'KBIP Al Madinah Nogosari',
        '22' => 'TKIP Al Madinah Nogosari',
        '23' => 'SDIP Al Madinah Nogosari',
        '24' => 'SMPIP Al Madinah Nogosari',
        '25' => 'MA Al Madinah Nogosari',
        '26' => 'Tahfizh Al Madinah Nogosari',
    ];

    public const ID_SEKOLAH_AMPSS_UNIT = [
        'Nogosari' => '23',
        'Kartasura' => '13',
    ];

    private const ITEM_TETAP = [
        'BPL010' => 'Buku Paket Semester 1',
        'BPL020' => 'Buku Paket Semester 2',
        'BPL030' => 'Buku Modul TKA',
        'PSB000' => 'Pendaftaran Siswa Baru',
        'EVT002' => 'Penilaian Akhir Semester 1',
    ];

    public static function angkaAmpss(string $mentah): int
    {
        $teks = preg_replace('/\s/', '', $mentah) ?? '';
        $teks = preg_replace('/[^\d,.-]/', '', $teks) ?? '';
        if ($teks === '' || $teks === '-' || $teks === '.') {
            return 0;
        }
        if (str_contains($teks, ',')) {
            $nilai = (float) str_replace(',', '', $teks);
            return (int) round($nilai);
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $teks)) {
            return (int) str_replace('.', '', $teks);
        }
        $nilai = (float) $teks;
        return is_finite($nilai) ? (int) round($nilai) : 0;
    }

    public static function teksHtml(string $mentah): string
    {
        $teks = preg_replace('/<[^>]+>/', ' ', $mentah) ?? '';
        $teks = str_ireplace(['&nbsp;', '&amp;', '&quot;', '&#039;', '&apos;'], [' ', '&', '"', "'", "'"], $teks);
        $teks = preg_replace('/&#(\d+);/', '', $teks) ?? $teks;
        return trim(preg_replace('/\s+/', ' ', $teks) ?? '');
    }

    public static function labelTapel(string $kode): string
    {
        if (!preg_match('/^\d{4}$/', $kode)) {
            return $kode;
        }
        return '20' . substr($kode, 0, 2) . '/20' . substr($kode, 2);
    }

    public static function namaItem(string $kode): string
    {
        $bersih = strtoupper(trim($kode));
        if (isset(self::ITEM_TETAP[$bersih])) {
            return self::ITEM_TETAP[$bersih];
        }
        if (preg_match('/^SYA(\d{3})$/', $bersih, $m)) {
            return 'Syahriah ' . self::bulanKe($m[1]);
        }
        if (preg_match('/^KTR(\d{3})$/', $bersih, $m)) {
            return 'Katering ' . self::bulanKe($m[1]);
        }
        return trim($kode) !== '' ? trim($kode) : 'Tagihan';
    }

    public static function jenisItem(string $kode, string $nama): string
    {
        $k = strtoupper($kode);
        $n = strtolower($nama);
        if (str_starts_with($k, 'SYA') || str_starts_with($n, 'syahriah')) {
            return 'Syahriah';
        }
        if (str_starts_with($k, 'KTR') || str_starts_with($n, 'katering')) {
            return 'Katering';
        }
        if (str_starts_with($k, 'PSB')) {
            return 'PSB';
        }
        if (str_starts_with($k, 'EVT')) {
            return 'Penilaian & ujian';
        }
        return 'Lainnya';
    }

    public static function kelompokRekapan(string $kode, string $nama): string
    {
        $k = strtoupper($kode);
        if ($k === 'EVT002') {
            return 'ASAS';
        }
        return self::jenisItem($kode, $nama);
    }

    public static function tanggalJakarta(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }

    public static function kunciBulanBerjalan(): string
    {
        $b = self::tanggalJakarta();
        return $b->format('Y-m');
    }

    public static function periodeBulanTagihan(string $tapel, string $kode, ?string $item = null): ?array
    {
        $indeks = self::indeksBulanKode($kode);
        if ($indeks === null && $item !== null) {
            $indeks = self::indeksBulanDariNama($item);
        }
        if ($indeks === null) {
            return null;
        }
        return self::periodeDariIndeks($indeks, $tapel);
    }

    public static function tagihanJatuhTempo(array $baris): bool
    {
        $periode = self::periodeBulanTagihan($baris['tapel'], $baris['kode'], $baris['item'] ?? null);
        if ($periode === null) {
            return true;
        }
        return $periode['kunci'] <= self::kunciBulanBerjalan();
    }

    public static function saringTagihanAktif(array $tagihan): array
    {
        return array_values(array_filter(
            $tagihan,
            fn (array $b) => ($b['jumlah'] ?? 0) > 0 && self::tagihanJatuhTempo($b),
        ));
    }

    public static function saringRincianPortalWali(array $daftar): array
    {
        return array_values(array_filter($daftar, function (array $baris) {
            if (($baris['jumlah'] ?? 0) <= 0) {
                return false;
            }
            return self::tagihanJatuhTempo($baris);
        }));
    }

    public static function labelPeriodeBerjalan(string $tapel): string
    {
        $b = self::tanggalJakarta();
        $indeks = (int) $b->format('n') >= 7 ? (int) $b->format('n') - 7 : (int) $b->format('n') + 5;
        $nama = self::BULAN[$indeks] ?? $b->format('F');
        if (!preg_match('/^\d{4}$/', $tapel)) {
            return "sampai {$nama} " . $b->format('Y');
        }
        $tahunMulai = 2000 + (int) substr($tapel, 0, 2);
        return "Juli {$tahunMulai} – {$nama} " . $b->format('Y');
    }

    public static function uraiRombel(string $html): array
    {
        $ringkas = self::teksHtml($html);
        $tapel = '';
        if (preg_match('/Tahun Pelajaran\s*:\s*(\d{4})/', $ringkas, $m)) {
            $tapel = $m[1];
        }
        $siswa = [];
        foreach (self::barisTabel($html, 'datatables-buttons') as $kolom) {
            if (count($kolom) < 3 || !preg_match('/^\d+$/', $kolom[0])) {
                continue;
            }
            $siswa[] = ['nis' => $kolom[0], 'nama' => $kolom[1], 'kelas' => $kolom[2] ?: '—'];
        }
        return ['tapel' => $tapel, 'siswa' => $siswa];
    }

    public static function uraiBelumTerbayar(string $html): array
    {
        $hasil = [];
        foreach (self::barisTabel($html, 'datatables-buttons') as $kolom) {
            if (count($kolom) < 5 || !preg_match('/^\d+$/', $kolom[1])) {
                continue;
            }
            $hasil[] = [
                'nis' => $kolom[1],
                'tapel' => $kolom[2],
                'kode' => $kolom[3],
                'jumlah' => self::angkaAmpss($kolom[4]),
            ];
        }
        return $hasil;
    }

    public static function uraiPsb(string $html): array
    {
        $pos = strpos($html, 'id="psb_table"');
        $wilayah = $pos !== false ? substr($html, $pos) : $html;
        $hasil = [];
        foreach (self::barisTabel($wilayah, 'datatables') as $kolom) {
            if (count($kolom) < 6) {
                continue;
            }
            $tapel = $kolom[0];
            $nis = $kolom[1];
            if (!preg_match('/^\d{4}$/', $tapel) || !preg_match('/^\d{3,12}$/', $nis)) {
                continue;
            }
            $hasil[] = [
                'nis' => $nis,
                'nama' => $kolom[2] ?: "NIS {$nis}",
                'tapel' => $tapel,
                'tagihan' => self::angkaAmpss($kolom[3]),
                'bayar' => self::angkaAmpss($kolom[4]),
                'kurang' => self::angkaAmpss($kolom[5]),
            ];
        }
        return $hasil;
    }

  public static function saringPsbSekolah(array $baris, string $sekolahId, array $nisRombel = []): array
    {
        $aktif = array_fill_keys($nisRombel, true);
        return array_values(array_filter(
            $baris,
            fn (array $item) => str_starts_with($item['nis'], $sekolahId) || isset($aktif[$item['nis']]),
        ));
    }

    public static function gabungTagihanPsb(array $tagihan, array $psb): array
    {
        $tambahan = [];
        foreach ($psb as $baris) {
            if (($baris['kurang'] ?? 0) <= 0) {
                continue;
            }
            $tambahan[] = [
                'nis' => $baris['nis'],
                'tapel' => $baris['tapel'],
                'kode' => 'PSB000',
                'jumlah' => $baris['kurang'],
                'tagihanAwal' => $baris['tagihan'],
                'terbayar' => $baris['bayar'],
            ];
        }
        $nisPsb = [];
        foreach ($tambahan as $t) {
            $nisPsb[$t['nis']] = true;
        }
        $tanpa = array_values(array_filter($tagihan, function (array $b) use ($nisPsb) {
            return !(isset($nisPsb[$b['nis']]) && str_starts_with(strtoupper($b['kode']), 'PSB'));
        }));
        return array_merge($tanpa, $tambahan);
    }

    public static function uraiDirektoriSiswa(string $html): array
    {
        $peta = [];
        foreach (self::barisTabel($html, 'datatables-column-search-text-inputs') as $kolom) {
            if (count($kolom) < 4 || !preg_match('/^\d+$/', $kolom[1]) || $kolom[2] === '') {
                continue;
            }
            if (!isset($peta[$kolom[1]])) {
                $peta[$kolom[1]] = ['nama' => $kolom[2], 'kelas' => $kolom[3] ?: '—'];
            }
        }
        return $peta;
    }

    public static function uraiPenerimaan(string $html, string $sekolah): array
    {
        $aman = preg_quote($sekolah, '/');
        $total = 0;
        if (preg_match('/<td colspan="3">\s*' . $aman . '\s*<\/td>\s*<td[^>]*>\s*([^<]+?)\s*<\/td>/i', $html, $m)) {
            $total = self::angkaAmpss($m[1]);
        }
        return ['total' => $total, 'perItem' => []];
    }

    public static function rincianDariTagihan(array $baris): array
    {
        $out = [
            'tapel' => $baris['tapel'],
            'kode' => $baris['kode'],
            'item' => self::namaItem($baris['kode']),
            'jumlah' => $baris['jumlah'],
        ];
        if (isset($baris['tagihanAwal'])) {
            $out['tagihanAwal'] = $baris['tagihanAwal'];
        }
        if (isset($baris['terbayar'])) {
            $out['terbayar'] = $baris['terbayar'];
        }
        return $out;
    }

    public static function jumlahkanPos(array $pasangan): array
    {
        $peta = [];
        foreach ($pasangan as [$nama, $jumlah]) {
            $peta[$nama] = ($peta[$nama] ?? 0) + $jumlah;
        }
        $out = [];
        foreach ($peta as $nama => $jumlah) {
            if ($jumlah > 0) {
                $out[] = ['nama' => $nama, 'jumlah' => $jumlah];
            }
        }
        usort($out, fn ($a, $b) => $b['jumlah'] <=> $a['jumlah'] ?: strcmp($a['nama'], $b['nama']));
        return $out;
    }

    public static function susunRekapanTagihan(array $rombel, array $direktori, array $tagihan, string $tapelAktif): array
    {
        $aktif = [];
        foreach ($rombel as $s) {
            $aktif[$s['nis']] = $s;
        }
        $hasil = [];
        foreach ($tagihan as $baris) {
            if ($baris['jumlah'] <= 0 || !self::tagihanJatuhTempo($baris)) {
                continue;
            }
            $siswa = $aktif[$baris['nis']] ?? null;
            $arsip = $direktori[$baris['nis']] ?? null;
            $periode = self::periodeBulanTagihan($baris['tapel'], $baris['kode']);
            $item = self::namaItem($baris['kode']);
            $hasil[] = [
                'nis' => $baris['nis'],
                'nama' => $siswa['nama'] ?? $arsip['nama'] ?? "NIS {$baris['nis']}",
                'kelas' => $siswa['kelas'] ?? $arsip['kelas'] ?? '—',
                'tapel' => $baris['tapel'],
                'kunciBulan' => $periode['kunci'] ?? '9999-99',
                'bulan' => $periode['label'] ?? '',
                'jenis' => self::kelompokRekapan($baris['kode'], $item),
                'item' => $item,
                'kode' => $baris['kode'],
                'status' => 'Belum',
                'nominal' => $baris['jumlah'],
            ];
        }
        return $hasil;
    }

    private static function bulanKe(string $kode): string
    {
        $indeks = (int) $kode - 1;
        return self::BULAN[$indeks] ?? $kode;
    }

    private static function indeksBulanKode(string $kode): ?int
    {
        if (!preg_match('/(?:SYA|KTR)(\d{1,3})/i', trim($kode), $m)) {
            return null;
        }
        $nomor = (int) $m[1];
        if ($nomor < 1 || $nomor > 12) {
            return null;
        }
        return $nomor - 1;
    }

    private static function indeksBulanDariNama(?string $item): ?int
    {
        $rendah = strtolower(trim((string) $item));
        if ($rendah === '' || !preg_match('/syahriah|spp|katering/', $rendah)) {
            return null;
        }
        foreach (self::BULAN as $i => $nama) {
            if (preg_match('/\b' . preg_quote(strtolower($nama), '/') . '\b/i', $rendah)) {
                return $i;
            }
        }
        return null;
    }

    private static function tahunMulaiTapel(string $tapel): int
    {
        $angka = preg_replace('/\D/', '', $tapel) ?? '';
        if (strlen($angka) >= 4) {
            return 2000 + (int) substr($angka, 0, 2);
        }
        $b = self::tanggalJakarta();
        return (int) $b->format('n') >= 7 ? (int) $b->format('Y') : (int) $b->format('Y') - 1;
    }

    private static function periodeDariIndeks(int $indeks, string $tapel): array
    {
        $tahunMulai = self::tahunMulaiTapel($tapel);
        $tahun = $indeks <= 5 ? $tahunMulai : $tahunMulai + 1;
        $bulan = $indeks <= 5 ? 6 + $indeks : $indeks - 6;
        return [
            'kunci' => sprintf('%04d-%02d', $tahun, $bulan + 1),
            'label' => self::BULAN[$indeks] . " {$tahun}",
        ];
    }

    private static function barisTabel(string $html, string $id): array
    {
        $pos = strpos($html, 'id="' . $id . '"');
        if ($pos === false) {
            return [];
        }
        $buka = strpos($html, '<tbody', $pos);
        $tutup = strpos($html, '</tbody>', $buka !== false ? $buka : $pos);
        if ($buka === false || $tutup === false) {
            return [];
        }
        $badan = substr($html, $buka, $tutup - $buka);
        $baris = [];
        if (preg_match_all('/<tr[\s\S]*?<\/tr>/i', $badan, $matches)) {
            foreach ($matches[0] as $tr) {
                if (preg_match_all('/<td[^>]*>([\s\S]*?)<\/td>/i', $tr, $td)) {
                    $kolom = array_map(fn ($c) => self::teksHtml($c), $td[1]);
                    if ($kolom !== []) {
                        $baris[] = $kolom;
                    }
                }
            }
        }
        return $baris;
    }
}