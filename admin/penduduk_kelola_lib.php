<?php

/**
 * penduduk_kelola_lib.php — tambah/ubah/hapus penduduk satu per satu, master pekerjaan, dan aturan hapus bertahap.
 *
 * Prinsip hapus bertahap (dari ujung ke akar): data yang masih dirujuk tidak boleh dihapus.
 *  - Penduduk yang terdaftar sebagai penerima manfaat langsung (penerima_alternatif) tidak dapat dihapus;
 *    keluarkan dulu dari Daftar Penerima. Penerima tersimpan lewat NIK atau No. KK + nama (bukan id penduduk),
 *    sehingga pengecekan dilakukan di aplikasi, tidak bisa oleh basis data.
 *  - Jenis pekerjaan di master tidak dapat dihapus selama dipakai penduduk atau disebut dalam aturan sasaran.
 * Butuh migrasi_04_master_pekerjaan.sql (kolom ref_pekerjaan.ditinjau).
 */

require_once __DIR__ . '/penduduk_lib.php';

/** Dilempar saat penghapusan ditolak karena data masih dirujuk. $daftar berisi uraian pihak yang merujuk. */
class PendTerkunci extends RuntimeException
{
    public array $daftar;

    public function __construct(string $pesan, array $daftar = [])
    {
        parent::__construct($pesan);
        $this->daftar = $daftar;
    }
}

// ============================================================ MASTER PEKERJAAN

/** Pastikan pekerjaan ada di master. Pekerjaan baru: dihitung (bawaan) tetapi ditandai belum ditinjau. Mengembalikan true bila baru. */
function pend_pastikan_pekerjaan(PDO $pdo, string $nama): bool
{
    $cek = $pdo->prepare('SELECT 1 FROM ref_pekerjaan WHERE nama = ?');
    $cek->execute([$nama]);
    if ($cek->fetchColumn()) {
        return false;
    }
    $pdo->prepare('INSERT INTO ref_pekerjaan (nama, hitung_mata_pencaharian, ditinjau) VALUES (?, 1, 0)')->execute([$nama]);
    return true;
}

/** Daftar master beserta jumlah penduduk (periode terpilih dan semua periode). Yang belum ditinjau tampil paling atas. */
function pend_master_pekerjaan(PDO $pdo, int $periodeId): array
{
    $q = $pdo->prepare(
        'SELECT r.nama, r.hitung_mata_pencaharian AS hitung, r.ditinjau,
                (SELECT COUNT(*) FROM penduduk p WHERE p.periode_id = ? AND p.pekerjaan = r.nama) AS jumlah,
                (SELECT COUNT(*) FROM penduduk p2 WHERE p2.pekerjaan = r.nama) AS jumlah_semua
         FROM ref_pekerjaan r ORDER BY r.ditinjau ASC, r.nama ASC'
    );
    $q->execute([$periodeId]);
    return $q->fetchAll();
}

/** Aturan sasaran yang menyebut pekerjaan tertentu: [kunci pekerjaan => ['A6 Pengadaan Sampan', ...]]. */
function pend_aturan_pekerjaan(PDO $pdo): array
{
    try {
        $q = $pdo->query(
            "SELECT s.nilai, a.kode, a.nama_program FROM sasaran_alternatif s JOIN alternatif a ON a.id = s.alternatif_id
             WHERE s.dimensi = 'PEKERJAAN' AND UPPER(s.nilai) <> 'BEKERJA' ORDER BY a.kode"
        );
    } catch (Throwable $e) {
        return [];
    }
    $hasil = [];
    foreach ($q->fetchAll() as $r) {
        $label = $r['kode'] . ' ' . $r['nama_program'];
        $k = pend_kunci_pekerjaan($r['nilai']);
        if (!in_array($label, $hasil[$k] ?? [], true)) {
            $hasil[$k][] = $label;
        }
    }
    return $hasil;
}

function pend_master_tambah(PDO $pdo, string $nama, int $hitung): void
{
    $nama = pend_up(pend_spasi($nama));
    if ($nama === '' || mb_strlen($nama) > 60) {
        throw new RuntimeException('Nama pekerjaan wajib diisi dan maksimal 60 karakter.');
    }
    $cek = $pdo->prepare('SELECT 1 FROM ref_pekerjaan WHERE nama = ?');
    $cek->execute([$nama]);
    if ($cek->fetchColumn()) {
        throw new RuntimeException('Pekerjaan "' . $nama . '" sudah ada di master.');
    }
    $pdo->prepare('INSERT INTO ref_pekerjaan (nama, hitung_mata_pencaharian, ditinjau) VALUES (?, ?, 1)')->execute([$nama, $hitung ? 1 : 0]);
}

/**
 * Ubah penanda "dihitung sebagai mata pencaharian" dan tandai sudah ditinjau.
 * Data Desa semua periode yang memuat pekerjaan ini disinkronkan. Mengembalikan jumlah periode yang disinkronkan.
 */
function pend_master_set(PDO $pdo, string $nama, int $hitung): int
{
    $up = $pdo->prepare('UPDATE ref_pekerjaan SET hitung_mata_pencaharian = ?, ditinjau = 1 WHERE nama = ?');
    $up->execute([$hitung ? 1 : 0, $nama]);
    $per = $pdo->prepare('SELECT DISTINCT periode_id FROM penduduk WHERE pekerjaan = ?');
    $per->execute([$nama]);
    $n = 0;
    foreach ($per->fetchAll(PDO::FETCH_COLUMN) as $pid) {
        pend_sinkron_data_desa($pdo, (int)$pid);
        $n++;
    }
    return $n;
}

/** Hapus pekerjaan dari master. Ditolak bila dipakai penduduk (periode mana pun) atau aturan sasaran. */
function pend_master_hapus(PDO $pdo, string $nama): void
{
    $c = $pdo->prepare('SELECT COUNT(*) FROM penduduk WHERE pekerjaan = ?');
    $c->execute([$nama]);
    $jml = (int)$c->fetchColumn();
    $alasan = [];
    if ($jml > 0) {
        $alasan[] = $jml . ' penduduk memakai pekerjaan ini';
    }
    foreach (pend_aturan_pekerjaan($pdo)[pend_kunci_pekerjaan($nama)] ?? [] as $a) {
        $alasan[] = 'disebut pada aturan sasaran ' . $a;
    }
    if ($alasan) {
        throw new PendTerkunci('Pekerjaan "' . $nama . '" tidak dapat dihapus: ' . implode('; ', $alasan) . '. Ubah atau hapus data yang merujuknya terlebih dahulu.', $alasan);
    }
    $pdo->prepare('DELETE FROM ref_pekerjaan WHERE nama = ?')->execute([$nama]);
}

// ============================================================ PENERIMA (KETERGANTUNGAN)

/** Peta penerima untuk lencana di tabel: ['nik' => [nik => [kode...]], 'kknama' => ["no_kk|NAMA" => [kode...]]]. */
function pend_peta_penerima(PDO $pdo, int $periodeId): array
{
    $peta = ['nik' => [], 'kknama' => []];
    try {
        $q = $pdo->prepare(
            "SELECT pa.nik, pa.no_kk, pa.nama, a.kode FROM penerima_alternatif pa JOIN alternatif a ON a.id = pa.alternatif_id WHERE a.periode_id = ? AND a.jenis_penerima = 'KUOTA'"
        );
        $q->execute([$periodeId]);
    } catch (Throwable $e) {
        return $peta;
    }
    foreach ($q->fetchAll() as $r) {
        if ($r['nik'] !== null && $r['nik'] !== '') {
            $peta['nik'][$r['nik']][] = $r['kode'];
        }
        $peta['kknama'][$r['no_kk'] . '|' . pend_up(pend_spasi($r['nama']))][] = $r['kode'];
    }
    return $peta;
}

/** Kode alternatif tempat seseorang terdaftar sebagai penerima, berdasarkan peta di atas. */
function pend_kode_penerima(array $peta, array $orang): array
{
    $kode = [];
    if (!empty($orang['nik']) && isset($peta['nik'][$orang['nik']])) {
        $kode = array_merge($kode, $peta['nik'][$orang['nik']]);
    }
    $k = $orang['no_kk'] . '|' . pend_up(pend_spasi($orang['nama']));
    if (isset($peta['kknama'][$k])) {
        $kode = array_merge($kode, $peta['kknama'][$k]);
    }
    return array_values(array_unique($kode));
}

/** Alternatif (kode + nama) tempat seseorang menjadi penerima. */
function pend_penerima_orang(PDO $pdo, int $periodeId, array $o): array
{
    try {
        $q = $pdo->prepare(
            "SELECT DISTINCT a.kode, a.nama_program FROM penerima_alternatif pa JOIN alternatif a ON a.id = pa.alternatif_id
             WHERE a.periode_id = :pid AND a.jenis_penerima = 'KUOTA' AND ((:nik1 IS NOT NULL AND pa.nik = :nik2) OR (pa.no_kk = :kk AND UPPER(pa.nama) = :nama))
             ORDER BY a.kode"
        );
        $q->execute(['pid' => $periodeId, 'nik1' => $o['nik'] ?: null, 'nik2' => $o['nik'] ?: '', 'kk' => $o['no_kk'], 'nama' => pend_up(pend_spasi($o['nama']))]);
        return $q->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Jumlah penerima terdaftar per alternatif pada satu periode. */
function pend_ringkas_penerima(PDO $pdo, int $periodeId): array
{
    try {
        $q = $pdo->prepare(
            "SELECT a.kode, a.nama_program, COUNT(*) AS n FROM penerima_alternatif pa JOIN alternatif a ON a.id = pa.alternatif_id
             WHERE a.periode_id = ? AND a.jenis_penerima = 'KUOTA' GROUP BY a.id, a.kode, a.nama_program ORDER BY a.kode"
        );
        $q->execute([$periodeId]);
        return $q->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Penerima terdaftar yang tidak ditemukan lagi di Data Penduduk periode itu (mis. setelah impor ulang). */
function pend_penerima_tidak_ditemukan(PDO $pdo, int $periodeId): array
{
    try {
        $q = $pdo->prepare(
            "SELECT a.kode, pa.nama, pa.no_kk FROM penerima_alternatif pa JOIN alternatif a ON a.id = pa.alternatif_id
             WHERE a.periode_id = :pid AND a.jenis_penerima = 'KUOTA' AND NOT EXISTS (
               SELECT 1 FROM penduduk p WHERE p.periode_id = a.periode_id
                 AND ((pa.nik IS NOT NULL AND p.nik = pa.nik) OR (p.no_kk = pa.no_kk AND UPPER(p.nama) = UPPER(pa.nama))))
             ORDER BY a.kode, pa.nama"
        );
        $q->execute(['pid' => $periodeId]);
        return $q->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// ============================================================ VALIDASI & CRUD PENDUDUK

/**
 * Bersihkan dan validasi masukan satu orang (form tambah / ubah).
 * @return array [baris siap simpan | null, galat[], peringatan[]]
 */
function pend_bersihkan_input(array $in): array
{
    $galat = [];
    $peringatan = [];
    $nama = pend_up(pend_spasi($in['nama'] ?? ''));
    if ($nama === '') {
        $galat[] = 'Nama wajib diisi.';
    } elseif (mb_strlen($nama) > 150) {
        $galat[] = 'Nama maksimal 150 karakter.';
    }
    $nkk = preg_replace('/[\s\'`]/u', '', (string)($in['no_kk'] ?? ''));
    if ($nkk === '') {
        $galat[] = 'No. KK wajib diisi.';
    } elseif (!preg_match('/^\d+$/', $nkk)) {
        $galat[] = 'No. KK hanya boleh angka.';
    } elseif (strlen($nkk) > 20) {
        $galat[] = 'No. KK maksimal 20 digit.';
    } elseif (strlen($nkk) !== 16) {
        $peringatan[] = 'No. KK bukan 16 digit.';
    }
    $nik = preg_replace('/[\s\'`]/u', '', (string)($in['nik'] ?? ''));
    if ($nik === '') {
        $nik = null;
    } elseif (!preg_match('/^\d+$/', $nik)) {
        $galat[] = 'NIK hanya boleh angka.';
        $nik = null;
    } elseif (strlen($nik) > 16) {
        $galat[] = 'NIK maksimal 16 digit.';
        $nik = null;
    } elseif (strlen($nik) !== 16) {
        $peringatan[] = 'NIK bukan 16 digit.';
    }
    $tempat = pend_up(pend_spasi($in['tempat_lahir'] ?? ''));
    if (mb_strlen($tempat) > 60) {
        $galat[] = 'Tempat lahir maksimal 60 karakter.';
    }
    $tglRaw = trim((string)($in['tanggal_lahir'] ?? ''));
    $tgl = null;
    if ($tglRaw !== '') {
        [$tgl, $pesan] = pend_parse_tanggal($tglRaw);
        if ($pesan !== null || $tgl === null) {
            $galat[] = 'Tanggal lahir tidak valid.';
            $tgl = null;
        }
    }
    $jk = pend_up(pend_spasi($in['jenis_kelamin'] ?? ''));
    if (!in_array($jk, ['L', 'P'], true)) {
        $galat[] = 'Jenis kelamin harus L atau P.';
    }
    $dusun = pend_up(pend_spasi($in['dusun'] ?? ''));
    if ($dusun === '') {
        $galat[] = 'Dusun wajib diisi.';
    } elseif (mb_strlen($dusun) > 50) {
        $galat[] = 'Dusun maksimal 50 karakter.';
    }
    [$rt, $pRt] = pend_rtrw($in['rt'] ?? '');
    [$rw, $pRw] = pend_rtrw($in['rw'] ?? '');
    if ($pRt !== null) {
        $galat[] = 'RT ' . $pRt;
    }
    if ($pRw !== null) {
        $galat[] = 'RW ' . $pRw;
    }
    $pekerjaan = pend_up(pend_spasi($in['pekerjaan'] ?? ''));
    if (($in['pekerjaan'] ?? '') === '__baru__') {
        $pekerjaan = pend_up(pend_spasi($in['pekerjaan_baru'] ?? ''));
    }
    if ($pekerjaan === '') {
        $galat[] = 'Pekerjaan wajib diisi.';
    } elseif (mb_strlen($pekerjaan) > 60) {
        $galat[] = 'Pekerjaan maksimal 60 karakter.';
    }
    $pendidikan = pend_up(pend_spasi($in['pendidikan'] ?? ''));
    if ($pendidikan === '') {
        $pendidikan = null;
    } elseif (mb_strlen($pendidikan) > 40) {
        $galat[] = 'Pendidikan maksimal 40 karakter.';
    }
    if ($galat) {
        return [null, $galat, $peringatan];
    }
    return [[
        'no_kk' => $nkk,
        'nik' => $nik,
        'nama' => $nama,
        'tempat_lahir' => $tempat === '' ? null : $tempat,
        'tanggal_lahir' => $tgl,
        'jenis_kelamin' => $jk,
        'dusun' => $dusun,
        'rt' => $rt,
        'rw' => $rw,
        'pekerjaan' => $pekerjaan,
        'pendidikan' => $pendidikan,
    ], [], $peringatan];
}

function pend_ambil_orang(PDO $pdo, int $periodeId, int $id): ?array
{
    $q = $pdo->prepare('SELECT * FROM penduduk WHERE id = ? AND periode_id = ?');
    $q->execute([$id, $periodeId]);
    $r = $q->fetch();
    return $r ?: null;
}

/** Periksa duplikat NIK dan duplikat (No. KK + nama) dalam periode; lempar RuntimeException bila ada. */
function pend_cek_duplikat(PDO $pdo, int $periodeId, array $r, int $kecualiId = 0): void
{
    if ($r['nik'] !== null) {
        $q = $pdo->prepare('SELECT nama FROM penduduk WHERE periode_id = ? AND nik = ? AND id <> ? LIMIT 1');
        $q->execute([$periodeId, $r['nik'], $kecualiId]);
        if ($x = $q->fetchColumn()) {
            throw new RuntimeException('NIK ' . $r['nik'] . ' sudah dipakai oleh ' . $x . ' pada periode ini.');
        }
    }
    $q = $pdo->prepare('SELECT 1 FROM penduduk WHERE periode_id = ? AND no_kk = ? AND UPPER(nama) = ? AND id <> ? LIMIT 1');
    $q->execute([$periodeId, $r['no_kk'], $r['nama'], $kecualiId]);
    if ($q->fetchColumn()) {
        throw new RuntimeException('Sudah ada penduduk bernama ' . $r['nama'] . ' pada KK ' . $r['no_kk'] . ' di periode ini.');
    }
}

/** Tambah satu penduduk. Mengembalikan ['id' => int, 'pekerjaan_baru' => bool]. */
function pend_tambah_orang(PDO $pdo, int $periodeId, array $r): array
{
    pend_cek_duplikat($pdo, $periodeId, $r);
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO penduduk (periode_id, no_kk, nik, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, dusun, rt, rw, pekerjaan, pendidikan)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([$periodeId, $r['no_kk'], $r['nik'], $r['nama'], $r['tempat_lahir'], $r['tanggal_lahir'], $r['jenis_kelamin'], $r['dusun'], $r['rt'], $r['rw'], $r['pekerjaan'], $r['pendidikan']]);
        $id = (int)$pdo->lastInsertId();
        $baru = pend_pastikan_pekerjaan($pdo, $r['pekerjaan']);
        $pdo->commit();
        return ['id' => $id, 'pekerjaan_baru' => $baru];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Ubah satu penduduk. Bila NIK, No. KK, atau nama berubah, catatan penerima yang menunjuk orang ini ikut diperbarui
 * dalam transaksi yang sama. Mengembalikan ['penerima_diperbarui' => int, 'pekerjaan_baru' => bool].
 */
function pend_ubah_orang(PDO $pdo, int $periodeId, int $id, array $r): array
{
    $lama = pend_ambil_orang($pdo, $periodeId, $id);
    if (!$lama) {
        throw new RuntimeException('Data penduduk tidak ditemukan pada periode ini.');
    }
    pend_cek_duplikat($pdo, $periodeId, $r, $id);
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'UPDATE penduduk SET no_kk=?, nik=?, nama=?, tempat_lahir=?, tanggal_lahir=?, jenis_kelamin=?, dusun=?, rt=?, rw=?, pekerjaan=?, pendidikan=?
             WHERE id = ? AND periode_id = ?'
        )->execute([$r['no_kk'], $r['nik'], $r['nama'], $r['tempat_lahir'], $r['tanggal_lahir'], $r['jenis_kelamin'], $r['dusun'], $r['rt'], $r['rw'], $r['pekerjaan'], $r['pendidikan'], $id, $periodeId]);
        $n = 0;
        $berubah = $lama['nik'] !== $r['nik'] || $lama['no_kk'] !== $r['no_kk'] || pend_up($lama['nama']) !== $r['nama'];
        if ($berubah) {
            try {
                $u = $pdo->prepare(
                    'UPDATE penerima_alternatif pa JOIN alternatif a ON a.id = pa.alternatif_id
                     SET pa.no_kk = :nkk, pa.nik = :nik, pa.nama = :nama
                     WHERE a.periode_id = :pid AND ((:onik1 IS NOT NULL AND pa.nik = :onik2) OR (pa.no_kk = :okk AND UPPER(pa.nama) = :onama))'
                );
                $u->execute([
                    'nkk' => $r['no_kk'],
                    'nik' => $r['nik'],
                    'nama' => $r['nama'],
                    'pid' => $periodeId,
                    'onik1' => $lama['nik'] ?: null,
                    'onik2' => $lama['nik'] ?: '',
                    'okk' => $lama['no_kk'],
                    'onama' => pend_up(pend_spasi($lama['nama']))
                ]);
                $n = $u->rowCount();
            } catch (PDOException $e) {
                if (stripos($e->getMessage(), "doesn't exist") === false) {
                    throw $e; // tabel penerima_alternatif belum ada: abaikan; kesalahan lain diteruskan
                }
            }
        }
        $baru = pend_pastikan_pekerjaan($pdo, $r['pekerjaan']);
        $pdo->commit();
        return ['penerima_diperbarui' => $n, 'pekerjaan_baru' => $baru];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Hapus satu penduduk. Ditolak (PendTerkunci) bila orang itu masih menjadi penerima pada suatu alternatif. */
function pend_hapus_orang(PDO $pdo, int $periodeId, int $id): array
{
    $o = pend_ambil_orang($pdo, $periodeId, $id);
    if (!$o) {
        throw new RuntimeException('Data penduduk tidak ditemukan pada periode ini.');
    }
    $pakai = pend_penerima_orang($pdo, $periodeId, $o);
    if ($pakai) {
        $daftar = array_map(fn($a) => $a['kode'] . ' ' . $a['nama_program'], $pakai);
        throw new PendTerkunci(
            $o['nama'] . ' tidak dapat dihapus karena terdaftar sebagai penerima manfaat pada: ' . implode('; ', $daftar) .
                '. Keluarkan dulu dari Daftar Penerima alternatif tersebut.',
            $daftar
        );
    }
    $pdo->prepare('DELETE FROM penduduk WHERE id = ? AND periode_id = ?')->execute([$id, $periodeId]);
    return $o;
}
