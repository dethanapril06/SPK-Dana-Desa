<?php

/**
 * sasaran_lib.php — aturan sasaran alternatif dan perhitungan penerima / terdampak / MP.
 * Mengikuti sheet Sasaran, Data PD/Data PM dan KK Penerima pada Simulasi_AHP_2_Bidang_individu_v9.xlsx.
 * Dipakai oleh alternatif.php, penilaian.php, dan hasil.php.
 *
 * Aturan: baris dengan dimensi sama = ATAU; antar-dimensi = DAN. Peran/dimensi tanpa aturan = seluruh penduduk.
 * PEKERJAAN bernilai 'BEKERJA' = semua pekerjaan kecuali yang ref_pekerjaan.hitung_mata_pencaharian = 0.
 * UMUR_MIN / UMUR_MAX dihitung terhadap tanggal acuan periode (umur penuh dalam tahun).
 *
 * Jenis penerima (alternatif.jenis_penerima):
 *  - WILAYAH / KELOMPOK : penerima = penduduk yang cocok aturan PENERIMA.
 *  - KUOTA              : jumlah penerima = alternatif.kuota_penerima (dari RAB); aturan MP menentukan kelompok
 *                         tempat penerima dipilih. Selama daftar penerima (tabel penerima_alternatif) belum lengkap,
 *                         KK penerima dan terdampak DIPERKIRAKAN. Bila daftar sudah lengkap (jumlah >= kuota), terdampak
 *                         dihitung PASTI: penerima -> KK masing-masing -> seluruh anggota KK tersebut.
 */

require_once __DIR__ . '/penduduk_lib.php';

const SASARAN_DIMENSI = ['DUSUN', 'RT', 'RW', 'PEKERJAAN', 'JENIS_KELAMIN', 'PENDIDIKAN', 'UMUR_MIN', 'UMUR_MAX'];
const SASARAN_PERAN = ['PENERIMA', 'MP'];

/** Pembulatan ke bilangan bulat seperti ROUND() di Excel (setengah menjauhi nol). */
function sasaran_bulat(float $x): int
{
    return (int)round($x, 0, PHP_ROUND_HALF_UP);
}

/** Normalkan nilai aturan sesuai dimensinya. Mengembalikan [nilai | null, pesan galat | null]. */
function sasaran_normalkan_nilai(string $dimensi, string $nilai): array
{
    $nilai = pend_up(pend_spasi($nilai));
    if ($nilai === '') {
        return [null, 'nilai kosong'];
    }
    switch ($dimensi) {
        case 'RT':
        case 'RW':
            [$v, $err] = pend_rtrw($nilai);
            return $err === null && $v !== null ? [$v, null] : [null, $dimensi . ' harus angka maksimal 3 digit'];
        case 'JENIS_KELAMIN':
            if (in_array($nilai, ['L', 'LAKI-LAKI', 'LAKI LAKI'], true)) {
                return ['L', null];
            }
            if (in_array($nilai, ['P', 'PEREMPUAN'], true)) {
                return ['P', null];
            }
            return [null, 'jenis kelamin harus L atau P'];
        case 'UMUR_MIN':
        case 'UMUR_MAX':
            if (!preg_match('/^\d{1,3}$/', $nilai)) {
                return [null, $dimensi . ' harus angka bulat 0-999'];
            }
            return [(string)(int)$nilai, null];
        case 'DUSUN':
        case 'PEKERJAAN':
        case 'PENDIDIKAN':
            return [mb_substr($nilai, 0, 100), null];
    }
    return [null, 'dimensi tidak dikenal'];
}

/** Himpunan nama pekerjaan yang TIDAK dihitung sebagai mata pencaharian (kunci sudah dinormalkan). */
function sasaran_muat_nonwork(PDO $pdo): array
{
    $hasil = [];
    foreach ($pdo->query('SELECT nama FROM ref_pekerjaan WHERE hitung_mata_pencaharian = 0')->fetchAll(PDO::FETCH_COLUMN) as $n) {
        $hasil[pend_kunci_pekerjaan((string)$n)] = true;
    }
    return $hasil;
}

/** Seluruh penduduk satu periode, siap dicocokkan. Umur null bila tanggal lahir kosong. */
function sasaran_muat_penduduk(PDO $pdo, int $periodeId, string $tglAcuan): array
{
    $q = $pdo->prepare(
        'SELECT id, no_kk, nik, nama, dusun, rt, rw, pekerjaan, pendidikan, jenis_kelamin,
                CASE WHEN tanggal_lahir IS NULL THEN NULL ELSE TIMESTAMPDIFF(YEAR, tanggal_lahir, ?) END AS umur
         FROM penduduk WHERE periode_id = ?'
    );
    $q->execute([$tglAcuan, $periodeId]);
    $hasil = [];
    foreach ($q->fetchAll() as $r) {
        $hasil[] = [
            'id' => (int)$r['id'],
            'nik' => (string)($r['nik'] ?? ''),
            'nama' => (string)$r['nama'],
            'pekerjaan' => (string)$r['pekerjaan'],
            'nkk' => (string)$r['no_kk'],
            'dusun' => (string)$r['dusun'],
            'rt' => (string)($r['rt'] ?? ''),
            'rw' => (string)($r['rw'] ?? ''),
            'pek_kunci' => pend_kunci_pekerjaan((string)$r['pekerjaan']),
            'pendidikan' => (string)($r['pendidikan'] ?? ''),
            'jk' => (string)$r['jenis_kelamin'],
            'umur' => $r['umur'] === null ? null : (int)$r['umur'],
        ];
    }
    return $hasil;
}

/** Aturan sasaran: [alternatif_id][peran][dimensi] => [nilai, ...] */
function sasaran_muat_aturan(PDO $pdo, array $alternatifIds): array
{
    if (!$alternatifIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($alternatifIds), '?'));
    $q = $pdo->prepare("SELECT alternatif_id, peran, dimensi, nilai FROM sasaran_alternatif WHERE alternatif_id IN ($in) ORDER BY id");
    $q->execute(array_values($alternatifIds));
    $hasil = [];
    foreach ($q->fetchAll() as $r) {
        if ($r['dimensi'] === 'SEMUA') {
            continue; // hanya penanda dokumentasi
        }
        $hasil[(int)$r['alternatif_id']][$r['peran']][$r['dimensi']][] = (string)$r['nilai'];
    }
    return $hasil;
}

/** Penerima manfaat langsung yang sudah didaftar (alternatif KUOTA): [alternatif_id => [['no_kk','nik','nama'], ...]] */
function sasaran_muat_penerima(PDO $pdo, array $alternatifIds): array
{
    if (!$alternatifIds) {
        return [];
    }
    try {
        $in = implode(',', array_fill(0, count($alternatifIds), '?'));
        $q = $pdo->prepare("SELECT alternatif_id, no_kk, nik, nama FROM penerima_alternatif WHERE alternatif_id IN ($in) ORDER BY id");
        $q->execute(array_values($alternatifIds));
    } catch (Throwable $e) {
        return []; // tabel belum dibuat (migrasi_03 belum dijalankan): daftar penerima dianggap kosong
    }
    $hasil = [];
    foreach ($q->fetchAll() as $r) {
        $hasil[(int)$r['alternatif_id']][] = [
            'no_kk' => (string)$r['no_kk'],
            'nik' => (string)($r['nik'] ?? ''),
            'nama' => (string)$r['nama'],
        ];
    }
    return $hasil;
}

function sasaran_kunci_nama(string $nkk, string $nama): string
{
    return $nkk . '|' . pend_up(pend_spasi($nama));
}

/**
 * Cocokkan daftar penerima dengan Data Penduduk saat ini (utamakan NIK, cadangan: no KK + nama).
 * Data penduduk bisa diimpor ulang (id berubah), karena itu penerima disimpan lewat NIK / no KK + nama, bukan id.
 * @return array [indeks penduduk atau null untuk tiap baris daftar, jumlah yang tidak ditemukan]
 */
function sasaran_cocokkan_penerima(array $penduduk, array $daftar): array
{
    $byNik = [];
    $byKkNama = [];
    foreach ($penduduk as $i => $p) {
        if ($p['nik'] !== '') {
            $byNik[$p['nik']] = $i;
        }
        $byKkNama[sasaran_kunci_nama($p['nkk'], $p['nama'])] = $i;
    }
    $hasil = [];
    $tidak = 0;
    foreach ($daftar as $row) {
        $i = null;
        if ($row['nik'] !== '' && isset($byNik[$row['nik']])) {
            $i = $byNik[$row['nik']];
        } else {
            $kunci = sasaran_kunci_nama($row['no_kk'], $row['nama']);
            if (isset($byKkNama[$kunci])) {
                $i = $byKkNama[$kunci];
            }
        }
        if ($i === null) {
            $tidak++;
        }
        $hasil[] = $i;
    }
    return [$hasil, $tidak];
}

/** Siapkan aturan satu peran agar pencocokan cepat. */
function sasaran_siapkan(array $aturanPeran): array
{
    $s = ['himpunan' => [], 'bekerja' => false, 'pek' => [], 'umin' => 0, 'umax' => 999, 'ada_umur' => false];
    foreach (['DUSUN', 'RT', 'RW', 'JENIS_KELAMIN', 'PENDIDIKAN'] as $d) {
        if (!empty($aturanPeran[$d])) {
            $s['himpunan'][$d] = array_flip(array_map('strval', $aturanPeran[$d]));
        }
    }
    if (!empty($aturanPeran['PEKERJAAN'])) {
        foreach ($aturanPeran['PEKERJAAN'] as $v) {
            if (pend_up(pend_spasi($v)) === 'BEKERJA') {
                $s['bekerja'] = true;
            } else {
                $s['pek'][pend_kunci_pekerjaan($v)] = true;
            }
        }
        $s['ada_pekerjaan'] = true;
    }
    if (!empty($aturanPeran['UMUR_MIN'])) {
        $s['umin'] = array_sum(array_map('intval', $aturanPeran['UMUR_MIN'])); // sama dengan SUMIFS di Excel
        $s['ada_umur'] = true;
    }
    if (!empty($aturanPeran['UMUR_MAX'])) {
        $s['umax'] = array_sum(array_map('intval', $aturanPeran['UMUR_MAX']));
        $s['ada_umur'] = true;
    }
    return $s;
}

/** Apakah satu penduduk memenuhi aturan (hasil sasaran_siapkan). */
function sasaran_cocok(array $p, array $s, array $nonwork): bool
{
    $peta = ['DUSUN' => 'dusun', 'RT' => 'rt', 'RW' => 'rw', 'JENIS_KELAMIN' => 'jk', 'PENDIDIKAN' => 'pendidikan'];
    foreach ($peta as $dim => $kolom) {
        if (isset($s['himpunan'][$dim]) && !isset($s['himpunan'][$dim][$p[$kolom]])) {
            return false;
        }
    }
    if (!empty($s['ada_pekerjaan'])) {
        $ok = isset($s['pek'][$p['pek_kunci']]) || ($s['bekerja'] && !isset($nonwork[$p['pek_kunci']]));
        if (!$ok) {
            return false;
        }
    }
    if ($s['ada_umur']) {
        if ($p['umur'] === null || $p['umur'] < $s['umin'] || $p['umur'] > $s['umax']) {
            return false;
        }
    }
    return true;
}

/**
 * Hitung satu alternatif.
 * @param array $alt     baris tabel alternatif (butuh jenis_penerima, kuota_penerima)
 * @param array $aturan  [peran][dimensi] => [nilai...] untuk alternatif ini
 * @param array $daftarPenerima penerima yang sudah didaftar (hanya dipakai untuk jenis KUOTA)
 * @return array penerima, kk_penerima, terdampak, populasi_mp, mp_terbantu, orang_aturan, metode, mode (PASTI|PERKIRAAN), terdaftar, cek[]
 */
function sasaran_hitung_alternatif(array $penduduk, array $nkkUkuran, array $alt, array $aturan, array $nonwork, array $daftarPenerima = []): array
{
    $jenis = $alt['jenis_penerima'] ?? 'WILAYAH';
    $sPen = sasaran_siapkan($aturan['PENERIMA'] ?? []);
    $sMp = sasaran_siapkan($aturan['MP'] ?? []);
    $cek = [];

    $mp = [];
    foreach ($penduduk as $i => $p) {
        if (sasaran_cocok($p, $sMp, $nonwork)) {
            $mp[$i] = true;
        }
    }
    $populasiMp = count($mp);

    if ($jenis === 'KUOTA') {
        $kuota = (int)($alt['kuota_penerima'] ?? 0);
        $terdaftar = count($daftarPenerima);

        // Daftar penerima sudah lengkap: telusuri penerima -> KK -> seluruh anggota KK (hitungan pasti)
        if ($terdaftar > 0 && $terdaftar >= $kuota) {
            [$idx, $tidakDitemukan] = sasaran_cocokkan_penerima($penduduk, $daftarPenerima);
            $kkSet = [];
            $mpTerbantu = 0;
            foreach ($daftarPenerima as $k => $row) {
                if ($idx[$k] !== null) {
                    $nkk = $penduduk[$idx[$k]]['nkk'];
                    if (isset($nkkUkuran[$nkk])) {
                        $kkSet[$nkk] = true;
                    }
                    if (isset($mp[$idx[$k]])) {
                        $mpTerbantu++;
                    }
                }
            }
            $terdampak = 0;
            foreach ($kkSet as $nkk => $_) {
                $terdampak += $nkkUkuran[$nkk];
            }
            if ($tidakDitemukan > 0) {
                $cek[] = $tidakDitemukan . ' penerima terdaftar tidak ditemukan di Data Penduduk (data diimpor ulang?). Perbarui Daftar Penerima.';
            }
            if ($kuota > 0 && $terdaftar > $kuota) {
                $cek[] = 'Penerima terdaftar (' . $terdaftar . ') melebihi kuota (' . $kuota . ').';
            }
            if ($mpTerbantu < $terdaftar) {
                $cek[] = ($terdaftar - $mpTerbantu) . ' penerima berada di luar kelompok sasaran MP.';
            }
            return [
                'penerima' => $terdaftar,
                'kk_penerima' => count($kkSet),
                'terdampak' => $terdampak,
                'populasi_mp' => $populasiMp,
                'mp_terbantu' => $mpTerbantu,
                'orang_aturan' => $populasiMp,
                'metode' => 'Pasti: ' . $terdaftar . ' penerima terdaftar -> ' . count($kkSet) . ' KK -> seluruh anggota KK',
                'mode' => 'PASTI',
                'terdaftar' => $terdaftar,
                'cek' => $cek,
            ];
        }

        $F = $populasiMp;
        $kkPool = [];
        $jumlahUkuran = 0;
        foreach ($mp as $i => $_) {
            $nkk = $penduduk[$i]['nkk'];
            $kkPool[$nkk] = true;
            $jumlahUkuran += $nkkUkuran[$nkk];
        }
        $G = count($kkPool);
        $H = 0;
        foreach ($kkPool as $nkk => $_) {
            $H += $nkkUkuran[$nkk];
        }
        $I = $F > 0 ? $jumlahUkuran / $F : 0.0;
        $penerima = $kuota;
        $kkPenerima = $F > 0 ? sasaran_bulat(min($kuota, $F) * $G / $F) : 0;
        $terdampak = sasaran_bulat(min($kuota * $I, $H));
        $mpTerbantu = $kuota;
        if ($kuota <= 0) {
            $cek[] = 'Kuota penerima belum diisi.';
        }
        if ($terdaftar > 0) {
            $cek[] = 'Daftar penerima baru ' . $terdaftar . ' dari kuota ' . $kuota . '; terdampak masih perkiraan sampai daftar lengkap.';
        }
        if ($kuota > $populasiMp) {
            $cek[] = 'Kuota penerima melebihi populasi kelompok sasaran (' . $populasiMp . ').';
        }
        if ($kuota > $terdampak) {
            $cek[] = 'Kuota penerima melebihi perkiraan warga terdampak.';
        }
        return [
            'penerima' => $penerima,
            'kk_penerima' => $kkPenerima,
            'terdampak' => $terdampak,
            'populasi_mp' => $populasiMp,
            'mp_terbantu' => $mpTerbantu,
            'orang_aturan' => $F,
            'metode' => 'Perkiraan: penerima × rata-rata ukuran KK anggota kelompok (maks. seluruh anggota KK kelompok)',
            'mode' => 'PERKIRAAN',
            'terdaftar' => $terdaftar,
            'cek' => $cek,
        ];
    }

    $penerimaIdx = [];
    $kkPenerima = [];
    $mpTerbantu = 0;
    foreach ($penduduk as $i => $p) {
        if (sasaran_cocok($p, $sPen, $nonwork)) {
            $penerimaIdx[$i] = true;
            $kkPenerima[$p['nkk']] = true;
            if (isset($mp[$i])) {
                $mpTerbantu++;
            }
        }
    }
    $terdampak = 0;
    foreach ($kkPenerima as $nkk => $_) {
        $terdampak += $nkkUkuran[$nkk];
    }
    $penerima = count($penerimaIdx);
    if ($penerima === 0) {
        $cek[] = 'Tidak ada penduduk yang cocok dengan aturan penerima.';
    }
    if ($penerima > $terdampak) {
        $cek[] = 'Penerima melebihi warga terdampak.';
    }
    if ($mpTerbantu > $populasiMp) {
        $cek[] = 'Penerima MP melebihi populasi MP.';
    }
    return [
        'penerima' => $penerima,
        'kk_penerima' => count($kkPenerima),
        'terdampak' => $terdampak,
        'populasi_mp' => $populasiMp,
        'mp_terbantu' => $mpTerbantu,
        'orang_aturan' => $penerima,
        'metode' => 'Pasti: seluruh anggota KK dari penerima',
        'mode' => 'PASTI',
        'terdaftar' => 0,
        'cek' => $cek,
    ];
}

/**
 * Hitung seluruh alternatif satu periode.
 * Mengembalikan ['ada_penduduk' => bool, 'total_penduduk' => int, 'hasil' => [alternatif_id => array hasil]]
 */
function sasaran_hitung_periode(PDO $pdo, int $periodeId, ?array $alternatifList = null): array
{
    $per = $pdo->prepare('SELECT tahun, tanggal_acuan FROM periode WHERE id = ?');
    $per->execute([$periodeId]);
    $p = $per->fetch();
    $tglAcuan = ($p['tanggal_acuan'] ?? null) ?: (($p['tahun'] ?? date('Y')) . '-12-31');

    if ($alternatifList === null) {
        $q = $pdo->prepare('SELECT * FROM alternatif WHERE periode_id = ?');
        $q->execute([$periodeId]);
        $alternatifList = $q->fetchAll();
    }
    $penduduk = sasaran_muat_penduduk($pdo, $periodeId, $tglAcuan);
    if (!$penduduk) {
        return ['ada_penduduk' => false, 'total_penduduk' => 0, 'hasil' => []];
    }
    $nkkUkuran = [];
    foreach ($penduduk as $x) {
        $nkkUkuran[$x['nkk']] = ($nkkUkuran[$x['nkk']] ?? 0) + 1;
    }
    $nonwork = sasaran_muat_nonwork($pdo);
    $idAlt = array_map('intval', array_column($alternatifList, 'id'));
    $aturan = sasaran_muat_aturan($pdo, $idAlt);
    $penerimaDaftar = sasaran_muat_penerima($pdo, $idAlt);
    $hasil = [];
    foreach ($alternatifList as $alt) {
        $id = (int)$alt['id'];
        $hasil[$id] = sasaran_hitung_alternatif($penduduk, $nkkUkuran, $alt, $aturan[$id] ?? [], $nonwork, $penerimaDaftar[$id] ?? []);
    }
    return ['ada_penduduk' => true, 'total_penduduk' => count($penduduk), 'hasil' => $hasil];
}

/** Pilihan nilai yang ada di Data Penduduk periode ini untuk dropdown aturan. */
function sasaran_pilihan_nilai(PDO $pdo, int $periodeId): array
{
    $ambil = function (string $kolom) use ($pdo, $periodeId): array {
        $q = $pdo->prepare("SELECT DISTINCT $kolom FROM penduduk WHERE periode_id = ? AND $kolom IS NOT NULL AND $kolom <> '' ORDER BY $kolom");
        $q->execute([$periodeId]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    };
    return [
        'DUSUN' => $ambil('dusun'),
        'RT' => $ambil('rt'),
        'RW' => $ambil('rw'),
        'PEKERJAAN' => array_merge(['BEKERJA'], $ambil('pekerjaan')),
        'JENIS_KELAMIN' => ['L', 'P'],
        'PENDIDIKAN' => $ambil('pendidikan'),
    ];
}


// ============================================================================
// Daftar penerima manfaat langsung (alternatif KUOTA)
// ============================================================================

/** Penduduk, ukuran KK, dan himpunan indeks penduduk yang memenuhi aturan MP satu alternatif. */
function sasaran_konteks_alternatif(PDO $pdo, int $periodeId, int $altId): array
{
    $per = $pdo->prepare('SELECT tahun, tanggal_acuan FROM periode WHERE id = ?');
    $per->execute([$periodeId]);
    $periode = $per->fetch();
    $tglAcuan = ($periode['tanggal_acuan'] ?? null) ?: (($periode['tahun'] ?? date('Y')) . '-12-31');

    $penduduk = sasaran_muat_penduduk($pdo, $periodeId, $tglAcuan);
    $nkkUkuran = [];
    foreach ($penduduk as $x) {
        $nkkUkuran[$x['nkk']] = ($nkkUkuran[$x['nkk']] ?? 0) + 1;
    }
    $aturan = sasaran_muat_aturan($pdo, [$altId])[$altId] ?? [];
    $sMp = sasaran_siapkan($aturan['MP'] ?? []);
    $nonwork = sasaran_muat_nonwork($pdo);
    $mp = [];
    foreach ($penduduk as $i => $orang) {
        if (sasaran_cocok($orang, $sMp, $nonwork)) {
            $mp[$i] = true;
        }
    }
    return [$penduduk, $nkkUkuran, $mp];
}

function sasaran_ringkas_penduduk(array $p, array $nkkUkuran, bool $dalamMp): array
{
    return [
        'id' => $p['id'],
        'nama' => $p['nama'],
        'nik' => $p['nik'],
        'no_kk' => $p['nkk'],
        'dusun' => $p['dusun'],
        'rt' => $p['rt'],
        'rw' => $p['rw'],
        'pekerjaan' => $p['pekerjaan'],
        'umur' => $p['umur'],
        'ukuran_kk' => $nkkUkuran[$p['nkk']] ?? 1,
        'dalam_mp' => $dalamMp,
    ];
}

/** Cari calon penerima. Bawaan: hanya yang termasuk kelompok sasaran MP alternatif tersebut. */
function sasaran_kandidat(PDO $pdo, int $periodeId, int $altId, string $q, bool $semua, int $limit = 60): array
{
    [$penduduk, $nkkUkuran, $mp] = sasaran_konteks_alternatif($pdo, $periodeId, $altId);
    $qU = mb_strtoupper(trim($q));
    $hasil = [];
    foreach ($penduduk as $i => $p) {
        $dalam = isset($mp[$i]);
        if (!$semua && !$dalam) {
            continue;
        }
        if ($qU !== '') {
            $cocok = mb_strpos(mb_strtoupper($p['nama']), $qU) !== false
                || ($p['nik'] !== '' && strpos($p['nik'], $qU) !== false)
                || strpos($p['nkk'], $qU) !== false;
            if (!$cocok) {
                continue;
            }
        }
        $hasil[] = sasaran_ringkas_penduduk($p, $nkkUkuran, $dalam);
    }
    usort($hasil, fn($a, $b) => [$a['dusun'], $a['rt'], $a['nama']] <=> [$b['dusun'], $b['rt'], $b['nama']]);
    return ['total' => count($hasil), 'rows' => array_slice($hasil, 0, $limit)];
}

/** Penerima yang sudah terdaftar, dicocokkan dengan Data Penduduk saat ini. */
function sasaran_penerima_terdaftar(PDO $pdo, int $periodeId, int $altId): array
{
    [$penduduk, $nkkUkuran, $mp] = sasaran_konteks_alternatif($pdo, $periodeId, $altId);
    $daftar = sasaran_muat_penerima($pdo, [$altId])[$altId] ?? [];
    [$idx, $tidak] = sasaran_cocokkan_penerima($penduduk, $daftar);
    $rows = [];
    foreach ($idx as $i) {
        if ($i !== null) {
            $rows[] = sasaran_ringkas_penduduk($penduduk[$i], $nkkUkuran, isset($mp[$i]));
        }
    }
    return ['rows' => $rows, 'tidak_ditemukan' => $tidak];
}

/**
 * Baca berkas impor penerima (.xlsx sheet pertama atau .csv) dengan kolom NAMA dan NIK.
 * Judul kolom dicari otomatis di 15 baris pertama; tanpa judul, kolom 1 = nama dan kolom 2 = NIK.
 * @return array daftar ['no' => nomor baris di berkas, 'nama' => huruf besar, 'nik' => angka atau '', 'masalah' => string|null]
 */
function sasaran_baca_berkas_penerima(string $tmpPath, string $namaAsli): array
{
    $ext = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        $baris = pend_baca_xlsx($tmpPath);
    } elseif ($ext === 'csv') {
        $baris = pend_baca_csv($tmpPath);
    } else {
        throw new RuntimeException('Format berkas harus .xlsx atau .csv.');
    }

    $kolNama = null;
    $kolNik = null;
    $mulai = 0;
    foreach (array_slice($baris, 0, 15, true) as $i => $b) {
        $n = null;
        $k = null;
        foreach ($b['sel'] as $idx => $c) {
            $t = pend_up(pend_spasi((string)$c[1]));
            if (mb_strlen($t) > 50) {
                continue;
            }
            if ($n === null && preg_match('/^NAMA\b/u', $t)) {
                $n = $idx;
            }
            if ($k === null && preg_match('/\bNIK\b|INDUK/u', $t)) {
                $k = $idx;
            }
        }
        if ($n !== null) {
            $kolNama = $n;
            $kolNik = $k;
            $mulai = $i + 1;
            break;
        }
    }
    if ($kolNama === null) {
        $kolNama = 0;
        $kolNik = 1;
        $mulai = 0;
    }

    $rows = [];
    foreach ($baris as $i => $b) {
        if ($i < $mulai) {
            continue;
        }
        $sel = $b['sel'];
        $nama = pend_up(pend_spasi((string)($sel[$kolNama][1] ?? '')));
        $nik = $kolNik !== null ? preg_replace('/[\s\'`]/u', '', (string)($sel[$kolNik][1] ?? '')) : '';
        $masalah = null;
        if ($nik !== '' && !preg_match('/^\d+$/', $nik)) {
            $masalah = preg_match('/[eE]/', $nik)
                ? 'NIK berubah menjadi angka ilmiah di Excel; format kolom NIK sebagai Teks'
                : 'NIK hanya boleh angka';
            $nik = '';
        } elseif ($nik !== '' && strlen($nik) !== 16) {
            $masalah = 'NIK bukan 16 digit';
        }
        if ($nama === '' && $nik === '' && $masalah === null) {
            continue;
        }
        $rows[] = ['no' => (int)$b['no'], 'nama' => $nama, 'nik' => $nik, 'masalah' => $masalah];
    }
    if (!$rows) {
        throw new RuntimeException('Tidak ada data nama atau NIK yang terbaca. Pastikan kolom berjudul NAMA dan NIK.');
    }
    return $rows;
}

/** Baca teks tempelan: satu baris per orang, berisi nama, NIK, atau keduanya (dipisah tab, titik koma, atau koma). */
function sasaran_baca_teks_penerima(string $teks): array
{
    $rows = [];
    $no = 0;
    foreach (preg_split('/\R/u', $teks) as $baris) {
        $no++;
        $baris = trim($baris);
        if ($baris === '') {
            continue;
        }
        $nama = [];
        $nik = '';
        foreach (preg_split('/[\t;,]+/u', $baris) as $bag) {
            $bag = trim($bag);
            if ($bag === '') {
                continue;
            }
            $bersih = preg_replace('/[\s\'`]/u', '', $bag);
            if ($nik === '' && preg_match('/^\d{10,}$/', $bersih)) {
                $nik = $bersih;
            } else {
                $nama[] = $bag;
            }
        }
        $rows[] = ['no' => $no, 'nama' => pend_up(pend_spasi(implode(' ', $nama))), 'nik' => $nik, 'masalah' => null];
        if (count($rows) > PEND_MAKS_BARIS) {
            throw new RuntimeException('Jumlah baris melebihi batas ' . PEND_MAKS_BARIS . '.');
        }
    }
    if (!$rows) {
        throw new RuntimeException('Teks kosong.');
    }
    return $rows;
}

/**
 * Cocokkan baris impor (nama + NIK) dengan Data Penduduk dan nilai statusnya untuk alternatif ini.
 * Status: OK (cocok, dalam kelompok MP), LUAR_MP, PERIKSA (NIK dan nama tidak sejalan), SUDAH_ADA (sudah di daftar terpilih),
 *         DUPLIKAT (muncul lagi di berkas), TIDAK_DITEMUKAN, AMBIGU (nama kembar tanpa NIK).
 * @param array $baris       hasil sasaran_baca_*: nomor, nama, nik, masalah
 * @param array $idTerpilih  id penduduk yang sudah ada di daftar Penerima Terpilih
 * @return array ['rows' => [...], 'ringkas' => [status => jumlah]]
 */
function sasaran_periksa_impor(PDO $pdo, int $periodeId, int $altId, array $baris, array $idTerpilih): array
{
    [$penduduk, $nkkUkuran, $mp] = sasaran_konteks_alternatif($pdo, $periodeId, $altId);
    $byNik = [];
    $byNama = [];
    foreach ($penduduk as $i => $p) {
        if ($p['nik'] !== '') {
            $byNik[$p['nik']] = $i;
        }
        $byNama[pend_up(pend_spasi($p['nama']))][] = $i;
    }
    $terpilih = array_flip(array_map('intval', $idTerpilih));
    $dilihat = [];
    $ringkas = ['OK' => 0, 'LUAR_MP' => 0, 'PERIKSA' => 0, 'SUDAH_ADA' => 0, 'DUPLIKAT' => 0, 'TIDAK_DITEMUKAN' => 0, 'AMBIGU' => 0];
    $hasil = [];

    foreach (array_slice($baris, 0, PEND_MAKS_BARIS) as $b) {
        $no = (int)($b['no'] ?? 0);
        $nama = pend_up(pend_spasi((string)($b['nama'] ?? '')));
        $nikMentah = preg_replace('/[\s\'`]/u', '', (string)($b['nik'] ?? ''));
        $nik = preg_match('/^\d+$/', $nikMentah) ? $nikMentah : '';
        $catatan = [];
        if (!empty($b['masalah'])) {
            $catatan[] = (string)$b['masalah'];
        }

        $i = null;
        $via = '';
        $status = null;
        if ($nik !== '' && isset($byNik[$nik])) {
            $i = $byNik[$nik];
            $via = 'NIK';
        } else {
            $cocok = $nama !== '' ? ($byNama[$nama] ?? []) : [];
            if (count($cocok) === 1) {
                $i = $cocok[0];
                $via = 'NAMA';
                $catatan[] = $nik !== ''
                    ? 'NIK tidak ditemukan di Data Penduduk; dicocokkan lewat nama'
                    : 'dicocokkan lewat nama (NIK tidak diisi)';
            } elseif (count($cocok) > 1) {
                $status = 'AMBIGU';
                $catatan[] = count($cocok) . ' orang bernama sama; sertakan NIK';
            } else {
                $status = 'TIDAK_DITEMUKAN';
                $catatan[] = $nik !== '' ? 'NIK dan nama tidak ada di Data Penduduk' : 'nama tidak ada di Data Penduduk';
            }
        }

        $ringkasOrang = null;
        if ($status === null) {
            $p = $penduduk[$i];
            $ringkasOrang = sasaran_ringkas_penduduk($p, $nkkUkuran, isset($mp[$i]));
            if (isset($terpilih[$p['id']])) {
                $status = 'SUDAH_ADA';
            } elseif (isset($dilihat[$p['id']])) {
                $status = 'DUPLIKAT';
                $catatan[] = 'sama dengan baris ' . $dilihat[$p['id']] . ' di berkas';
            } else {
                $dilihat[$p['id']] = $no;
                $peringatan = false;
                if ($via === 'NIK' && $nama !== '' && $nama !== pend_up(pend_spasi($p['nama']))) {
                    $catatan[] = 'nama di berkas berbeda dari Data Penduduk (' . $p['nama'] . ')';
                    $peringatan = true;
                }
                if ($via === 'NAMA' && $nik !== '') {
                    $peringatan = true;
                }
                $status = $peringatan ? 'PERIKSA' : (isset($mp[$i]) ? 'OK' : 'LUAR_MP');
            }
        }
        $ringkas[$status]++;
        $hasil[] = [
            'no' => $no,
            'nama' => $nama,
            'nik' => $nik,
            'status' => $status,
            'via' => $via,
            'catatan' => implode('; ', $catatan),
            'penduduk' => $ringkasOrang,
        ];
    }
    return ['rows' => $hasil, 'ringkas' => $ringkas];
}

/** Simpan daftar penerima (mengganti daftar lama). Mengembalikan jumlah penerima tersimpan. */
function sasaran_simpan_penerima(PDO $pdo, int $periodeId, int $altId, array $pendudukIds): int
{
    $pendudukIds = array_values(array_unique(array_filter(array_map('intval', $pendudukIds))));
    $rows = [];
    if ($pendudukIds) {
        $in = implode(',', array_fill(0, count($pendudukIds), '?'));
        $q = $pdo->prepare("SELECT id, no_kk, nik, nama FROM penduduk WHERE periode_id = ? AND id IN ($in)");
        $q->execute(array_merge([$periodeId], $pendudukIds));
        $rows = $q->fetchAll();
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM penerima_alternatif WHERE alternatif_id = ?')->execute([$altId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO penerima_alternatif (alternatif_id, no_kk, nik, nama) VALUES (?,?,?,?)');
        foreach ($rows as $r) {
            $nik = ($r['nik'] === null || $r['nik'] === '') ? null : $r['nik'];
            $ins->execute([$altId, $r['no_kk'], $nik, $r['nama']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return count($rows);
}
