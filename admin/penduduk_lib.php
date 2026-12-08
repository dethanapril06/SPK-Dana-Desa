<?php

/**
 * penduduk_lib.php — fungsi bantu impor Data Penduduk (tanpa library luar).
 * Impor .xlsx memakai ekstensi PHP zip + SimpleXML (aktif di XAMPP standar).
 * Impor .csv tidak butuh ekstensi tambahan.
 */

const PEND_MAKS_BARIS = 5000;

function pend_up(string $s): string
{
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

/** Rapikan spasi (termasuk spasi ganda dan NBSP). */
function pend_spasi($s): string
{
    $s = preg_replace('/[\x{00A0}\s]+/u', ' ', (string)$s);
    return trim((string)$s);
}

/** Huruf kolom Excel (A, B, ..., AA) menjadi indeks 0-based. */
function pend_kolom_ke_indeks(string $ref): int
{
    $huruf = preg_replace('/[^A-Z]/', '', strtoupper($ref));
    $n = 0;
    for ($i = 0, $l = strlen($huruf); $i < $l; $i++) {
        $n = $n * 26 + (ord($huruf[$i]) - 64);
    }
    return $n - 1;
}

/** Baca sheet pertama .xlsx. Hasil: array baris => ['no' => nomor baris Excel, 'sel' => [indeks kolom => teks]] */
function pend_baca_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini, atau unggah file CSV.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('File Excel tidak dapat dibuka. Pastikan formatnya .xlsx.');
    }
    $shared = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $sx = simplexml_load_string($ssXml);
        if ($sx !== false) {
            foreach ($sx->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string)$si->t;
                } else {
                    $t = '';
                    foreach ($si->r as $run) {
                        $t .= (string)$run->t;
                    }
                    $shared[] = $t;
                }
            }
        }
    }
    // Cari sheet pertama lewat workbook.xml + relasinya
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wbXml = $zip->getFromName('xl/workbook.xml');
    $relXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wbXml !== false && $relXml !== false) {
        $w = simplexml_load_string($wbXml);
        $rels = simplexml_load_string($relXml);
        if ($w !== false && $rels !== false) {
            $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = $w->xpath('//m:sheets/m:sheet');
            if ($sheets) {
                $attr = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rid = (string)$attr['id'];
                foreach ($rels->Relationship as $rel) {
                    if ((string)$rel['Id'] === $rid) {
                        $target = (string)$rel['Target'];
                        $sheetPath = ($target !== '' && $target[0] === '/') ? ltrim($target, '/') : 'xl/' . $target;
                    }
                }
            }
        }
    }
    $sheetXml = $zip->getFromName($sheetPath);
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException('Sheet pertama tidak ditemukan di file Excel.');
    }
    $sx = simplexml_load_string($sheetXml);
    if ($sx === false) {
        throw new RuntimeException('Isi sheet tidak dapat dibaca.');
    }
    $hasil = [];
    foreach ($sx->sheetData->row as $row) {
        $no = (int)$row['r'];
        $sel = [];
        foreach ($row->c as $c) {
            $idx = pend_kolom_ke_indeks((string)$c['r']);
            $tipe = (string)$c['t'];
            if ($tipe === 's') {
                $v = $shared[(int)$c->v] ?? '';
            } elseif ($tipe === 'inlineStr') {
                if (isset($c->is->t)) {
                    $v = (string)$c->is->t;
                } elseif (isset($c->is->r)) {
                    $v = '';
                    foreach ($c->is->r as $run) {
                        $v .= (string)$run->t;
                    }
                } else {
                    $v = '';
                }
            } else {
                $v = isset($c->v) ? (string)$c->v : '';
            }
            if ($v !== '') {
                // sel numerik ditandai agar NIK/NKK berformat angka bisa dikenali
                $sel[$idx] = ($tipe === '' || $tipe === 'n') ? ['n', $v] : ['t', $v];
            }
        }
        if ($sel) {
            $hasil[] = ['no' => $no, 'sel' => $sel];
        }
        if (count($hasil) > PEND_MAKS_BARIS + 20) {
            throw new RuntimeException('Jumlah baris melebihi batas ' . PEND_MAKS_BARIS . '.');
        }
    }
    return $hasil;
}

/** Baca CSV (UTF-8 atau Windows-1252; pemisah koma, titik koma, atau tab). */
function pend_baca_csv(string $path): array
{
    $isi = file_get_contents($path);
    if ($isi === false) {
        throw new RuntimeException('File CSV tidak dapat dibaca.');
    }
    if (substr($isi, 0, 3) === "\xEF\xBB\xBF") {
        $isi = substr($isi, 3);
    }
    if (function_exists('mb_check_encoding') && !mb_check_encoding($isi, 'UTF-8')) {
        $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
    }
    $baris1 = strtok($isi, "\n");
    $pemisah = ',';
    $maks = -1;
    foreach ([',', ';', "\t"] as $p) {
        $n = substr_count((string)$baris1, $p);
        if ($n > $maks) {
            $maks = $n;
            $pemisah = $p;
        }
    }
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $isi);
    rewind($fp);
    $hasil = [];
    $no = 0;
    while (($f = fgetcsv($fp, 0, $pemisah, '"', '\\')) !== false) {
        $no++;
        $sel = [];
        foreach ($f as $i => $v) {
            $v = (string)$v;
            if (trim($v) !== '') {
                $sel[$i] = ['t', $v];
            }
        }
        if ($sel) {
            $hasil[] = ['no' => $no, 'sel' => $sel];
        }
        if (count($hasil) > PEND_MAKS_BARIS + 20) {
            fclose($fp);
            throw new RuntimeException('Jumlah baris melebihi batas ' . PEND_MAKS_BARIS . '.');
        }
    }
    fclose($fp);
    return $hasil;
}

/** Cari baris judul dan petakan kolom. Mendukung judul satu baris (CSV) atau dua baris (ALAMAT: DUSUN/RT/RW). */
function pend_peta_kolom(array $baris): array
{
    $aturan = [
        'nik'           => '/KEPENDUDUKAN|\(NIK\)|^NIK$/',
        'no_kk'         => '/KARTU KELUARGA|NKK|^NO\.? ?KK$/',
        'nama'          => '/^NAMA/',
        'tempat_lahir'  => '/TEMPAT LAHIR/',
        'tanggal_lahir' => '/TANGGAL LAHIR|TGL\.? ?LAHIR/',
        'jenis_kelamin' => '/JENIS KELAMIN/',
        'dusun'         => '/^DUSUN$/',
        'rt'            => '/^RT$/',
        'rw'            => '/^RW$/',
        'pekerjaan'     => '/PEKERJAAN/',
        'pendidikan'    => '/PENDIDIKAN/',
    ];
    $idxJudul = null;
    foreach ($baris as $i => $b) {
        if ($i > 10) {
            break;
        }
        $ada = [];
        foreach ($b['sel'] as $col => $cell) {
            $ada[] = pend_up(pend_spasi($cell[1]));
        }
        $gabung = implode('|', $ada);
        if (preg_match('/(^|\|)NAMA/', $gabung) && preg_match('/KARTU KELUARGA|NKK/', $gabung)) {
            $idxJudul = $i;
            break;
        }
    }
    if ($idxJudul === null) {
        throw new RuntimeException('Baris judul tidak ditemukan. Pastikan ada kolom NAMA dan NOMOR KARTU KELUARGA (NKK).');
    }
    $peta = [];
    $labelKolom = function (array $b) {
        $o = [];
        foreach ($b['sel'] as $col => $cell) {
            $o[$col] = pend_up(pend_spasi($cell[1]));
        }
        return $o;
    };
    $judul1 = $labelKolom($baris[$idxJudul]);
    $petakan = function (array $labels) use ($aturan, &$peta) {
        foreach ($labels as $col => $lab) {
            foreach ($aturan as $kunci => $pola) {
                if (!isset($peta[$kunci]) && preg_match($pola, $lab)) {
                    $peta[$kunci] = $col;
                    break;
                }
            }
        }
    };
    $petakan($judul1);
    $akhirJudul = $idxJudul;
    if ((!isset($peta['dusun']) || !isset($peta['rt']) || !isset($peta['rw'])) && isset($baris[$idxJudul + 1])) {
        $judul2 = $labelKolom($baris[$idxJudul + 1]);
        $petakan($judul2);
        $akhirJudul = $idxJudul + 1;
    }
    $wajib = [
        'nama' => 'NAMA',
        'no_kk' => 'NOMOR KARTU KELUARGA (NKK)',
        'nik' => 'NOMOR INDUK KEPENDUDUKAN (NIK)',
        'tempat_lahir' => 'TEMPAT LAHIR',
        'tanggal_lahir' => 'TANGGAL LAHIR',
        'jenis_kelamin' => 'JENIS KELAMIN (L/P)',
        'dusun' => 'DUSUN',
        'rt' => 'RT',
        'rw' => 'RW',
        'pekerjaan' => 'PEKERJAAN',
        'pendidikan' => 'PENDIDIKAN',
    ];
    $hilang = [];
    foreach ($wajib as $k => $label) {
        if (!isset($peta[$k])) {
            $hilang[] = $label;
        }
    }
    if ($hilang) {
        throw new RuntimeException('Kolom berikut tidak ditemukan: ' . implode(', ', $hilang) . '.');
    }
    return ['peta' => $peta, 'data_mulai' => $akhirJudul + 1];
}

/** Excel serial -> Y-m-d */
function pend_serial_ke_tanggal(float $n): ?string
{
    if ($n < 1 || $n > 80000) {
        return null;
    }
    return gmdate('Y-m-d', (int)round(($n - 25569) * 86400));
}

/** Kembalikan [tanggal Y-m-d | null, pesan kendala | null] */
function pend_parse_tanggal(string $s): array
{
    $s = pend_spasi($s);
    if ($s === '') {
        return [null, null];
    }
    $iso = null;
    if (is_numeric($s) && strpos($s, '-') === false) {
        $iso = pend_serial_ke_tanggal((float)$s);
    } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $s, $m)) {
        $iso = checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
    } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
        $iso = checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    } elseif (preg_match('/^(\d{1,2}) ([A-Za-z]+) (\d{4})$/', $s, $m)) {
        $bulan = [
            'JANUARI' => 1,
            'FEBRUARI' => 2,
            'MARET' => 3,
            'APRIL' => 4,
            'MEI' => 5,
            'JUNI' => 6,
            'JULI' => 7,
            'AGUSTUS' => 8,
            'SEPTEMBER' => 9,
            'OKTOBER' => 10,
            'NOVEMBER' => 11,
            'DESEMBER' => 12
        ];
        $b = $bulan[pend_up($m[2])] ?? 0;
        $iso = ($b && checkdate($b, (int)$m[1], (int)$m[3])) ? sprintf('%04d-%02d-%02d', $m[3], $b, $m[1]) : null;
    }
    if ($iso === null) {
        return [null, 'format tanggal tidak dikenali: ' . $s];
    }
    $tahun = (int)substr($iso, 0, 4);
    if ($tahun < 1900 || $iso > date('Y-m-d')) {
        return [null, 'tanggal tidak masuk akal: ' . $iso];
    }
    return [$iso, null];
}

function pend_rtrw($v): array
{
    $v = pend_spasi($v);
    if ($v === '') {
        return [null, null];
    }
    if (preg_match('/^\d{1,3}$/', $v)) {
        return [str_pad($v, 3, '0', STR_PAD_LEFT), null];
    }
    return [null, 'harus angka maksimal 3 digit: ' . $v];
}

/**
 * Bersihkan dan validasi seluruh baris data.
 * Hasil: ['rows' => [...], 'issues' => [[level, kode, baris, pesan]], 'ringkas' => [...]]
 */
function pend_proses(array $baris, array $info): array
{
    $peta = $info['peta'];
    $rows = [];
    $issues = [];
    $tambah = function (string $level, string $kode, int $no, string $pesan) use (&$issues) {
        $issues[] = [$level, $kode, $no, $pesan];
    };
    $ambil = function (array $sel, string $k) use ($peta): array {
        $c = $sel[$peta[$k]] ?? null;
        return $c === null ? ['t', ''] : [$c[0], (string)$c[1]];
    };
    $nikPernah = [];
    $kkDusun = [];
    foreach ($baris as $i => $b) {
        if ($i < $info['data_mulai']) {
            continue;
        }
        $no = $b['no'];
        $sel = $b['sel'];
        [, $nama] = $ambil($sel, 'nama');
        [$tNkk, $nkk] = $ambil($sel, 'no_kk');
        $nama = pend_up(pend_spasi($nama));
        $nkk = preg_replace('/[\s\'`]/u', '', $nkk);
        if ($nama === '' && $nkk === '') {
            continue; // baris kosong / hanya nomor urut
        }
        if (mb_strlen($nama) > 150) {
            $tambah('error', 'E_NAMA_PANJANG', $no, 'nama lebih dari 150 karakter');
        }
        if ($nama === '') {
            $tambah('error', 'E_NAMA_KOSONG', $no, 'nama kosong');
        }
        // NKK
        if ($nkk === '') {
            $tambah('error', 'E_NKK_KOSONG', $no, 'nomor KK kosong');
        } elseif ($tNkk === 'n' && preg_match('/[eE]/', $nkk)) {
            $tambah('error', 'E_NKK_ANGKA', $no, 'nomor KK tersimpan sebagai angka di Excel; ubah kolom menjadi format Teks');
        } elseif (strlen($nkk) > 20) {
            $tambah('error', 'E_NKK_PANJANG', $no, 'nomor KK lebih dari 20 karakter');
        } elseif (!preg_match('/^\d{16}$/', $nkk)) {
            $tambah('warning', 'W_NKK_16', $no, 'nomor KK bukan 16 digit angka: ' . $nkk);
        }
        // NIK (boleh kosong)
        [$tNik, $nik] = $ambil($sel, 'nik');
        $nik = preg_replace('/[\s\'`]/u', '', $nik);
        if ($nik === '') {
            $nik = null;
            $tambah('info', 'I_NIK_KOSONG', $no, 'NIK kosong');
        } elseif ($tNik === 'n' && preg_match('/[eE]/', $nik)) {
            $tambah('error', 'E_NIK_ANGKA', $no, 'NIK tersimpan sebagai angka di Excel; ubah kolom menjadi format Teks');
            $nik = null;
        } elseif (!preg_match('/^\d+$/', $nik)) {
            $tambah('error', 'E_NIK_FORMAT', $no, 'NIK hanya boleh angka: ' . $nik);
            $nik = null;
        } elseif (strlen($nik) > 16) {
            $tambah('error', 'E_NIK_PANJANG', $no, 'NIK lebih dari 16 digit: ' . $nik);
            $nik = null;
        } else {
            if (strlen($nik) !== 16) {
                $tambah('warning', 'W_NIK_16', $no, 'NIK bukan 16 digit: ' . $nik);
            }
            if (isset($nikPernah[$nik])) {
                $tambah('error', 'E_NIK_GANDA', $no, 'NIK ganda dengan baris ' . $nikPernah[$nik] . ': ' . $nik);
            } else {
                $nikPernah[$nik] = $no;
            }
        }
        // Tempat dan tanggal lahir
        $tempat = pend_up(pend_spasi($ambil($sel, 'tempat_lahir')[1]));
        if ($tempat === '') {
            $tempat = null;
            $tambah('warning', 'W_TEMPAT_KOSONG', $no, 'tempat lahir kosong');
        }
        [$tglTipe, $tglRaw] = $ambil($sel, 'tanggal_lahir');
        [$tgl, $pesanTgl] = pend_parse_tanggal($tglRaw);
        if ($tglRaw === '') {
            $tambah('warning', 'W_TGL_KOSONG', $no, 'tanggal lahir kosong (umur tidak dapat dihitung)');
        } elseif ($pesanTgl !== null) {
            $tambah('warning', 'W_TGL_INVALID', $no, $pesanTgl);
        }
        // Jenis kelamin
        $jkRaw = pend_up(pend_spasi($ambil($sel, 'jenis_kelamin')[1]));
        $jk = null;
        if (in_array($jkRaw, ['L', 'LAKI-LAKI', 'LAKI LAKI', 'LK', 'M'], true)) {
            $jk = 'L';
        } elseif (in_array($jkRaw, ['P', 'PEREMPUAN', 'PR', 'F'], true)) {
            $jk = 'P';
        } else {
            $tambah('error', 'E_JK', $no, 'jenis kelamin harus L atau P: ' . ($jkRaw === '' ? '(kosong)' : $jkRaw));
        }
        // Wilayah
        $dusun = pend_up(pend_spasi($ambil($sel, 'dusun')[1]));
        if ($dusun === '') {
            $tambah('error', 'E_DUSUN_KOSONG', $no, 'dusun kosong');
        }
        [$rt, $pRt] = pend_rtrw($ambil($sel, 'rt')[1]);
        [$rw, $pRw] = pend_rtrw($ambil($sel, 'rw')[1]);
        if ($pRt !== null) {
            $tambah('error', 'E_RTRW', $no, 'RT ' . $pRt);
        } elseif ($rt === null) {
            $tambah('warning', 'W_RT_KOSONG', $no, 'RT kosong');
        }
        if ($pRw !== null) {
            $tambah('error', 'E_RTRW', $no, 'RW ' . $pRw);
        } elseif ($rw === null) {
            $tambah('warning', 'W_RW_KOSONG', $no, 'RW kosong');
        }
        // Pekerjaan dan pendidikan
        $pekerjaan = pend_up(pend_spasi($ambil($sel, 'pekerjaan')[1]));
        if ($pekerjaan === '') {
            $tambah('error', 'E_PEKERJAAN_KOSONG', $no, 'pekerjaan kosong');
        } elseif (mb_strlen($pekerjaan) > 60) {
            $tambah('error', 'E_PEKERJAAN_PANJANG', $no, 'pekerjaan lebih dari 60 karakter');
        }
        $pendidikan = pend_up(pend_spasi($ambil($sel, 'pendidikan')[1]));
        if ($pendidikan === '') {
            $pendidikan = null;
            $tambah('warning', 'W_PENDIDIKAN_KOSONG', $no, 'pendidikan kosong');
        }
        if ($nkk !== '' && $dusun !== '') {
            $kkDusun[$nkk][$dusun] = $no;
        }
        $rows[] = [
            'no_baris' => $no,
            'no_kk' => $nkk,
            'nik' => $nik,
            'nama' => $nama,
            'tempat_lahir' => $tempat,
            'tanggal_lahir' => $tgl,
            'jenis_kelamin' => $jk,
            'dusun' => $dusun,
            'rt' => $rt,
            'rw' => $rw,
            'pekerjaan' => $pekerjaan,
            'pendidikan' => $pendidikan,
        ];
    }
    foreach ($kkDusun as $nkk => $ds) {
        if (count($ds) > 1) {
            $tambah('warning', 'W_KK_LINTAS_DUSUN', (int)min($ds), 'KK ' . $nkk . ' tercatat di lebih dari satu dusun: ' . implode(', ', array_keys($ds)));
        }
    }
    // Ringkasan
    $ringkas = [
        'total' => count($rows),
        'kk' => count(array_unique(array_column($rows, 'no_kk'))),
        'nik_kosong' => count(array_filter($rows, fn($r) => $r['nik'] === null)),
        'laki' => count(array_filter($rows, fn($r) => $r['jenis_kelamin'] === 'L')),
        'perempuan' => count(array_filter($rows, fn($r) => $r['jenis_kelamin'] === 'P')),
        'dusun' => array_count_values(array_column($rows, 'dusun')),
        'pekerjaan' => array_count_values(array_column($rows, 'pekerjaan')),
        'pendidikan' => array_count_values(array_map(fn($r) => $r['pendidikan'] ?? '(KOSONG)', $rows)),
    ];
    arsort($ringkas['pekerjaan']);
    arsort($ringkas['dusun']);
    if (count($rows) === 0) {
        $tambah('error', 'E_KOSONG', 0, 'tidak ada baris data yang terbaca');
    }
    return ['rows' => $rows, 'issues' => $issues, 'ringkas' => $ringkas];
}

/** Baca file unggahan (xlsx atau csv) lalu proses. */
function pend_periksa_file(string $tmpPath, string $namaAsli): array
{
    $ext = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        $baris = pend_baca_xlsx($tmpPath);
    } elseif ($ext === 'csv') {
        $baris = pend_baca_csv($tmpPath);
    } else {
        throw new RuntimeException('Format file harus .xlsx atau .csv.');
    }
    $info = pend_peta_kolom($baris);
    return pend_proses($baris, $info);
}

/** Kelompokkan isu per kode: [kode => [level, pesan umum, jumlah, contoh baris]] */
function pend_kelompok_isu(array $issues): array
{
    $g = [];
    foreach ($issues as [$level, $kode, $no, $pesan]) {
        if (!isset($g[$kode])) {
            $g[$kode] = ['level' => $level, 'kode' => $kode, 'jumlah' => 0, 'contoh' => []];
        }
        $g[$kode]['jumlah']++;
        if (count($g[$kode]['contoh']) < 8) {
            $g[$kode]['contoh'][] = ['baris' => $no, 'pesan' => $pesan];
        }
    }
    $urut = ['error' => 0, 'warning' => 1, 'info' => 2];
    uasort($g, fn($a, $b) => [$urut[$a['level']], $a['kode']] <=> [$urut[$b['level']], $b['kode']]);
    return $g;
}

function pend_label_isu(string $kode): string
{
    static $l = [
        'E_NAMA_KOSONG' => 'Nama kosong',
        'E_NAMA_PANJANG' => 'Nama terlalu panjang',
        'E_NKK_KOSONG' => 'Nomor KK kosong',
        'E_NKK_ANGKA' => 'Nomor KK tersimpan sebagai angka',
        'E_NKK_PANJANG' => 'Nomor KK terlalu panjang',
        'E_NIK_ANGKA' => 'NIK tersimpan sebagai angka',
        'E_NIK_FORMAT' => 'NIK mengandung huruf/simbol',
        'E_NIK_PANJANG' => 'NIK lebih dari 16 digit',
        'E_NIK_GANDA' => 'NIK ganda',
        'E_JK' => 'Jenis kelamin tidak valid',
        'E_DUSUN_KOSONG' => 'Dusun kosong',
        'E_RTRW' => 'RT/RW tidak valid',
        'E_PEKERJAAN_KOSONG' => 'Pekerjaan kosong',
        'E_PEKERJAAN_PANJANG' => 'Pekerjaan terlalu panjang',
        'E_KOSONG' => 'Tidak ada data',
        'W_NKK_16' => 'Nomor KK bukan 16 digit',
        'W_NIK_16' => 'NIK bukan 16 digit',
        'W_TEMPAT_KOSONG' => 'Tempat lahir kosong',
        'W_TGL_KOSONG' => 'Tanggal lahir kosong',
        'W_TGL_INVALID' => 'Tanggal lahir tidak valid',
        'W_RT_KOSONG' => 'RT kosong',
        'W_RW_KOSONG' => 'RW kosong',
        'W_PENDIDIKAN_KOSONG' => 'Pendidikan kosong',
        'W_KK_LINTAS_DUSUN' => 'KK tercatat di lebih dari satu dusun',
        'I_NIK_KOSONG' => 'NIK kosong (diizinkan)',
    ];
    return $l[$kode] ?? $kode;
}

function pend_ada_error(array $issues): bool
{
    foreach ($issues as $i) {
        if ($i[0] === 'error') {
            return true;
        }
    }
    return false;
}

/** Ganti seluruh data penduduk satu periode dalam satu transaksi. */
function pend_simpan(PDO $pdo, int $periodeId, array $rows, string $namaFile, ?string $oleh): array
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM penduduk WHERE periode_id = ?')->execute([$periodeId]);
        $ins = $pdo->prepare(
            'INSERT INTO penduduk (periode_id, no_kk, nik, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, dusun, rt, rw, pekerjaan, pendidikan)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        foreach ($rows as $r) {
            $ins->execute([
                $periodeId,
                $r['no_kk'],
                $r['nik'],
                $r['nama'],
                $r['tempat_lahir'],
                $r['tanggal_lahir'],
                $r['jenis_kelamin'],
                $r['dusun'],
                $r['rt'],
                $r['rw'],
                $r['pekerjaan'],
                $r['pendidikan']
            ]);
        }
        $baru = $pdo->prepare(
            'SELECT DISTINCT p.pekerjaan FROM penduduk p LEFT JOIN ref_pekerjaan r ON r.nama = p.pekerjaan
             WHERE p.periode_id = ? AND r.nama IS NULL ORDER BY p.pekerjaan'
        );
        $baru->execute([$periodeId]);
        $pekerjaanBaru = $baru->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('INSERT IGNORE INTO ref_pekerjaan (nama, hitung_mata_pencaharian, ditinjau) SELECT DISTINCT pekerjaan, 1, 0 FROM penduduk WHERE periode_id = ?')->execute([$periodeId]);
        $kk = count(array_unique(array_column($rows, 'no_kk')));
        $nikKosong = count(array_filter($rows, fn($r) => $r['nik'] === null));
        $pdo->prepare('INSERT INTO penduduk_impor_log (periode_id, nama_file, jumlah_baris, jumlah_kk, nik_kosong, diimpor_oleh) VALUES (?,?,?,?,?,?)')
            ->execute([$periodeId, mb_substr($namaFile, 0, 200), count($rows), $kk, $nikKosong, $oleh]);
        $pdo->commit();
        return ['jumlah' => count($rows), 'kk' => $kk, 'nik_kosong' => $nikKosong, 'pekerjaan_baru' => $pekerjaanBaru];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function pend_mask_nik(?string $nik): string
{
    if ($nik === null || $nik === '') {
        return '';
    }
    return strlen($nik) > 8 ? substr($nik, 0, 4) . str_repeat('*', strlen($nik) - 8) . substr($nik, -4) : str_repeat('*', strlen($nik));
}


/** Kunci pencocokan nama pekerjaan: huruf besar tanpa spasi/simbol, dengan alias nama lama. */
function pend_kunci_pekerjaan(string $nama): string
{
    $k = preg_replace('/[^A-Z0-9]/', '', pend_up($nama));
    static $alias = ['PANDAIPERAKEMAS' => 'PENGRAJINPERAK', 'PANDAIPERAK' => 'PENGRAJINPERAK', 'PANDAIEMAS' => 'PENGRAJINPERAK'];
    return $alias[$k] ?? $k;
}

function pend_judul_pekerjaan(string $nama): string
{
    if (mb_strlen($nama) <= 3) {
        return $nama; // singkatan seperti PNS
    }
    return mb_convert_case(mb_strtolower($nama, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

/**
 * Isi data_desa (jumlah penduduk, KK, pelaku ekonomi) dan rincian data_desa_pekerjaan dari tabel penduduk.
 * total_anggaran tidak disentuh. Baris data_desa_pekerjaan yang sudah ada dipertahankan (ID tetap, karena
 * dipakai penilaian_alternatif.pekerjaan_ids), dicocokkan lewat nama, dan jumlah pekerjaan yang tidak lagi ada
 * di Data Penduduk diset ke 0; pekerjaan baru ditambahkan.
 * Mengembalikan ['sinkron' => false] bila periode belum punya data penduduk.
 */
function pend_sinkron_data_desa(PDO $pdo, int $periodeId): array
{
    $q = $pdo->prepare(
        'SELECT p.pekerjaan, COUNT(*) n, COALESCE(r.hitung_mata_pencaharian, 1) hitung
         FROM penduduk p LEFT JOIN ref_pekerjaan r ON r.nama = p.pekerjaan
         WHERE p.periode_id = ? GROUP BY p.pekerjaan, r.hitung_mata_pencaharian'
    );
    $q->execute([$periodeId]);
    $grup = $q->fetchAll();
    if (!$grup) {
        return ['sinkron' => false];
    }
    $total = 0;
    $bekerja = 0;
    $perKunci = [];
    foreach ($grup as $g) {
        $total += (int)$g['n'];
        if ((int)$g['hitung'] === 1) {
            $bekerja += (int)$g['n'];
            $k = pend_kunci_pekerjaan($g['pekerjaan']);
            if (!isset($perKunci[$k])) {
                $perKunci[$k] = ['nama' => $g['pekerjaan'], 'n' => 0];
            }
            $perKunci[$k]['n'] += (int)$g['n'];
        }
    }
    $kkQ = $pdo->prepare('SELECT COUNT(DISTINCT no_kk) FROM penduduk WHERE periode_id = ?');
    $kkQ->execute([$periodeId]);
    $kk = (int)$kkQ->fetchColumn();

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO data_desa (periode_id, jumlah_penduduk, jumlah_kk, total_pelaku_ekonomi)
             VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE jumlah_penduduk = VALUES(jumlah_penduduk), jumlah_kk = VALUES(jumlah_kk),
                                     total_pelaku_ekonomi = VALUES(total_pelaku_ekonomi)'
        )->execute([$periodeId, $total, $kk, $bekerja]);

        $ex = $pdo->prepare('SELECT id, nama_pekerjaan FROM data_desa_pekerjaan WHERE periode_id = ?');
        $ex->execute([$periodeId]);
        $upd = $pdo->prepare('UPDATE data_desa_pekerjaan SET jumlah = ? WHERE id = ? AND periode_id = ?');
        $ins = $pdo->prepare('INSERT INTO data_desa_pekerjaan (periode_id, nama_pekerjaan, jumlah) VALUES (?,?,?)');
        $dipakai = [];
        $tidakCocok = [];
        foreach ($ex->fetchAll() as $row) {
            $k = pend_kunci_pekerjaan($row['nama_pekerjaan']);
            if (isset($perKunci[$k])) {
                $upd->execute([$perKunci[$k]['n'], $row['id'], $periodeId]);
                $dipakai[$k] = true;
            } else {
                $upd->execute([0, $row['id'], $periodeId]);
                $tidakCocok[] = $row['nama_pekerjaan'];
            }
        }
        $baru = [];
        foreach ($perKunci as $k => $v) {
            if (!isset($dipakai[$k])) {
                $ins->execute([$periodeId, mb_substr(pend_judul_pekerjaan($v['nama']), 0, 100), $v['n']]);
                $baru[] = $v['nama'];
            }
        }
        $pdo->commit();
        return [
            'sinkron' => true,
            'penduduk' => $total,
            'kk' => $kk,
            'bekerja' => $bekerja,
            'pekerjaan_baru' => $baru,
            'tidak_cocok' => $tidakCocok
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
