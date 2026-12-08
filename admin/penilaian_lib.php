<?php

/**
 * penilaian_lib.php — nilai sub kriteria yang dihitung otomatis (acuan: Simulasi_AHP_2_Bidang_individu_v9.xlsx).
 *
 *  - rasio_sasaran      : pembilang dari aturan sasaran + Data Penduduk (S1C1 terdampak, S1C2 penerima, S2C2 MP terbantu)
 *  - rasio_konstanta    : bila field_konstanta = total_usulan_bidang -> investasi alternatif / jumlah investasi seluruh
 *                         alternatif di bidang yang sama (S1C4)
 *  - biaya_per_penerima : (investasi / penerima) / biaya per penerima tertinggi di bidang yang sama (S2C4)
 *
 * Nilai-nilai ini bergantung pada alternatif lain (total dan maksimum bidang) serta aturan sasaran, sehingga
 * penilaian_sinkron_otomatis() menghitung ulang SEMUA alternatif di satu periode setiap kali dipanggil.
 * Panggil setelah penilaian disimpan, saat halaman penilaian dibuka, dan sebelum hasil.php menghitung ranking.
 */

require_once __DIR__ . '/sasaran_lib.php';

/** Sub kriteria yang nilainya diturunkan dari data lain (bukan hanya dari input satu alternatif). */
function penilaian_adalah_otomatis(array $sk): bool
{
    return $sk['tipe_input'] === 'rasio_sasaran'
        || $sk['tipe_input'] === 'biaya_per_penerima'
        || ($sk['tipe_input'] === 'rasio_konstanta' && ($sk['field_konstanta'] ?? '') === 'total_usulan_bidang');
}

/** Sub kriteria yang menyimpan nilai investasi sebagai pembilang input. */
function penilaian_menyimpan_investasi(array $sk): bool
{
    return $sk['tipe_input'] === 'biaya_per_penerima'
        || ($sk['tipe_input'] === 'rasio_konstanta' && ($sk['field_konstanta'] ?? '') === 'total_usulan_bidang');
}

/** Cocokkan hasil dengan rentang skala. Mengembalikan baris skala atau null. */
function penilaian_cocokkan_skala(float $hasil, array $skalas): ?array
{
    foreach ($skalas as $s) {
        $bawahOk = $s['batas_bawah'] === null || $hasil >= (float)$s['batas_bawah'];
        $atasOk = $s['batas_atas'] === null || $hasil < (float)$s['batas_atas'];
        if ($bawahOk && $atasOk) {
            return $s;
        }
    }
    return null;
}

/**
 * Kumpulkan konteks perhitungan satu periode.
 * Keluaran:
 *  alternatif[id]      baris alternatif
 *  sasaran[id]         hasil sasaran_hitung_alternatif
 *  ada_penduduk        bool
 *  investasi[id]       float|null  (dari baris penilaian yang menyimpan investasi)
 *  total_bidang[b]     jumlah investasi seluruh alternatif di bidang b
 *  bpp[id]             biaya per penerima (null bila belum dapat dihitung)
 *  maks_bpp[b]         biaya per penerima tertinggi di bidang b
 */
function penilaian_konteks(PDO $pdo, int $periodeId): array
{
    $q = $pdo->prepare('SELECT * FROM alternatif WHERE periode_id = ?');
    $q->execute([$periodeId]);
    $alternatif = [];
    foreach ($q->fetchAll() as $a) {
        $alternatif[(int)$a['id']] = $a;
    }

    $sas = sasaran_hitung_periode($pdo, $periodeId, array_values($alternatif));

    // Investasi tersimpan: pembilang pada sub kriteria yang menyimpan investasi (S1C4 / S2C4)
    $qi = $pdo->prepare(
        "SELECT pa.alternatif_id, pa.nilai_pembilang, sk.tipe_input, sk.field_konstanta
         FROM penilaian_alternatif pa
         JOIN sub_kriteria sk ON sk.id = pa.sub_kriteria_id
         WHERE pa.periode_id = ? AND pa.nilai_pembilang IS NOT NULL
         ORDER BY pa.id"
    );
    $qi->execute([$periodeId]);
    $investasi = array_fill_keys(array_keys($alternatif), null);
    foreach ($qi->fetchAll() as $r) {
        if (!penilaian_menyimpan_investasi($r)) {
            continue;
        }
        $id = (int)$r['alternatif_id'];
        if (array_key_exists($id, $investasi) && $investasi[$id] === null) {
            $investasi[$id] = (float)$r['nilai_pembilang'];
        }
    }

    $totalBidang = [];
    $bpp = [];
    $maksBpp = [];
    foreach ($alternatif as $id => $a) {
        $b = $a['bidang'];
        $totalBidang[$b] = ($totalBidang[$b] ?? 0.0) + ($investasi[$id] ?? 0.0);
        $penerima = (int)($sas['hasil'][$id]['penerima'] ?? 0);
        $bpp[$id] = ($investasi[$id] !== null && $penerima > 0) ? $investasi[$id] / $penerima : null;
        if ($bpp[$id] !== null) {
            $maksBpp[$b] = max($maksBpp[$b] ?? 0.0, $bpp[$id]);
        }
    }

    return [
        'alternatif' => $alternatif,
        'sasaran' => $sas['hasil'],
        'ada_penduduk' => $sas['ada_penduduk'],
        'investasi' => $investasi,
        'total_bidang' => $totalBidang,
        'bpp' => $bpp,
        'maks_bpp' => $maksBpp,
    ];
}

/**
 * Nilai otomatis satu alternatif x satu sub kriteria.
 * @return array|null [pembilang, penyebut, hasil] atau null bila belum dapat dihitung
 */
function penilaian_hitung_otomatis(array $sk, int $altId, array $ctx, array $dataDesa): ?array
{
    $alt = $ctx['alternatif'][$altId] ?? null;
    if (!$alt) {
        return null;
    }
    $bidang = $alt['bidang'];
    $persen = ($sk['satuan'] ?? '') === '%';
    $kali = $persen ? 100.0 : 1.0;

    if ($sk['tipe_input'] === 'rasio_sasaran') {
        $h = $ctx['sasaran'][$altId] ?? null;
        $metrik = $sk['metrik_sasaran'] ?? null;
        if (!$h || !in_array($metrik, ['terdampak', 'penerima', 'mp_terbantu'], true)) {
            return null;
        }
        $pembilang = (float)$h[$metrik];
        $konst = $sk['field_konstanta'] ?? '';
        if ($konst === 'populasi_mp') {
            $penyebut = (float)$h['populasi_mp'];
            $rasio = $penyebut > 0 ? min($pembilang / $penyebut, 1.0) : 0.0; // maksimum 100% seperti Excel
        } elseif ($konst === 'jumlah_penduduk' || $konst === 'jumlah_kk') {
            $penyebut = (float)($dataDesa[$konst] ?? 0);
            if ($penyebut <= 0) {
                return null;
            }
            $rasio = $pembilang / $penyebut;
        } else {
            return null;
        }
        return [$pembilang, $penyebut, $rasio * $kali];
    }

    if ($sk['tipe_input'] === 'rasio_konstanta' && ($sk['field_konstanta'] ?? '') === 'total_usulan_bidang') {
        $inv = $ctx['investasi'][$altId] ?? null;
        $total = (float)($ctx['total_bidang'][$bidang] ?? 0);
        if ($inv === null || $total <= 0) {
            return null;
        }
        return [$inv, $total, $inv / $total * $kali];
    }

    if ($sk['tipe_input'] === 'biaya_per_penerima') {
        $inv = $ctx['investasi'][$altId] ?? null;
        $bpp = $ctx['bpp'][$altId] ?? null;
        $maks = (float)($ctx['maks_bpp'][$bidang] ?? 0);
        $penerima = (int)($ctx['sasaran'][$altId]['penerima'] ?? 0);
        if ($inv === null || $bpp === null || $maks <= 0 || $penerima <= 0) {
            return null;
        }
        return [$inv, (float)$penerima, $bpp / $maks * $kali];
    }

    return null;
}

/**
 * Hitung ulang dan simpan seluruh nilai otomatis untuk semua alternatif satu periode.
 * Baris yang tidak dapat dihitung: baris rasio_sasaran dihapus (data usang); baris penyimpan investasi
 * dipertahankan tetapi hasil dan skalanya dikosongkan.
 * @param bool $butuhKonteks false bila pemanggil tidak memakai konteks (hasil.php); jalur cepat periode lama tidak memuat penduduk
 * @return array ['diperbarui' => int, 'peringatan' => string[], 'konteks' => array hasil penilaian_konteks()]
 */
function penilaian_sinkron_otomatis(PDO $pdo, int $periodeId, bool $butuhKonteks = true): array
{
    $qs = $pdo->prepare(
        'SELECT sk.* FROM sub_kriteria sk JOIN kriteria k ON k.id = sk.kriteria_id WHERE k.periode_id = ? ORDER BY k.kode, sk.kode'
    );
    $qs->execute([$periodeId]);
    $subOtomatis = array_values(array_filter($qs->fetchAll(), 'penilaian_adalah_otomatis'));
    if (!$subOtomatis) {
        // Periode tanpa sub kriteria otomatis (mis. periode lama): tidak ada yang dihitung ulang
        return ['diperbarui' => 0, 'peringatan' => [], 'konteks' => $butuhKonteks ? penilaian_konteks($pdo, $periodeId) : null];
    }

    $skalaPerSub = [];
    $ids = array_column($subOtomatis, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $qk = $pdo->prepare("SELECT * FROM skala_sub_kriteria WHERE sub_kriteria_id IN ($in) ORDER BY sub_kriteria_id, nilai ASC");
    $qk->execute($ids);
    foreach ($qk->fetchAll() as $s) {
        $skalaPerSub[(int)$s['sub_kriteria_id']][] = $s;
    }

    $qd = $pdo->prepare('SELECT * FROM data_desa WHERE periode_id = ?');
    $qd->execute([$periodeId]);
    $dataDesa = $qd->fetch() ?: ['jumlah_penduduk' => 0, 'jumlah_kk' => 0];

    $ctx = penilaian_konteks($pdo, $periodeId);

    $upsert = $pdo->prepare(
        'INSERT INTO penilaian_alternatif (periode_id, alternatif_id, sub_kriteria_id, nilai_pembilang, nilai_penyebut, hasil_perhitungan, skala_id)
         VALUES (:pid, :aid, :skid, :np, :ns, :hp, :sid)
         ON DUPLICATE KEY UPDATE nilai_pembilang = VALUES(nilai_pembilang), nilai_penyebut = VALUES(nilai_penyebut),
                                 hasil_perhitungan = VALUES(hasil_perhitungan), skala_id = VALUES(skala_id)'
    );
    $kosongkan = $pdo->prepare(
        'UPDATE penilaian_alternatif SET nilai_penyebut = NULL, hasil_perhitungan = NULL, skala_id = NULL
         WHERE periode_id = ? AND alternatif_id = ? AND sub_kriteria_id = ?'
    );
    $hapus = $pdo->prepare('DELETE FROM penilaian_alternatif WHERE periode_id = ? AND alternatif_id = ? AND sub_kriteria_id = ?');

    $n = 0;
    $peringatan = [];
    $ownTransaksi = !$pdo->inTransaction();
    if ($ownTransaksi) {
        $pdo->beginTransaction();
    }
    try {
        foreach ($ctx['alternatif'] as $altId => $alt) {
            foreach ($subOtomatis as $sk) {
                $skid = (int)$sk['id'];
                $r = penilaian_hitung_otomatis($sk, (int)$altId, $ctx, $dataDesa);
                if ($r === null) {
                    if (penilaian_menyimpan_investasi($sk)) {
                        $kosongkan->execute([$periodeId, $altId, $skid]);
                        if (($ctx['investasi'][$altId] ?? null) !== null && $sk['tipe_input'] === 'biaya_per_penerima'
                            && (int)($ctx['sasaran'][$altId]['penerima'] ?? 0) <= 0
                        ) {
                            $peringatan[] = $alt['kode'] . ': ' . $sk['kode'] . ' belum dapat dihitung karena jumlah penerima 0. Periksa aturan sasaran.';
                        }
                    } else {
                        $hapus->execute([$periodeId, $altId, $skid]);
                    }
                    continue;
                }
                [$pembilang, $penyebut, $hasil] = $r;
                $skala = penilaian_cocokkan_skala($hasil, $skalaPerSub[$skid] ?? []);
                if ($skala === null) {
                    $peringatan[] = $alt['kode'] . ': ' . $sk['kode'] . ' hasil ' . round($hasil, 2) . ' tidak masuk rentang skala mana pun.';
                }
                $upsert->execute([
                    'pid' => $periodeId,
                    'aid' => $altId,
                    'skid' => $skid,
                    'np' => $pembilang,
                    'ns' => $penyebut,
                    'hp' => $hasil,
                    'sid' => $skala['id'] ?? null,
                ]);
                $n++;
            }
        }
        if ($ownTransaksi) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaksi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return ['diperbarui' => $n, 'peringatan' => $peringatan, 'konteks' => $ctx];
}
