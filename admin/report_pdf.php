<?php
require_once '../helpers/auth_helper.php';
require_once '../config/database.php';
requireRole('admin');

// ======== TENTUKAN PERIODE (dari GET, fallback ke periode aktif) ========
$periode_id = null;
if (!empty($_GET['periode_id'])) {
    $periode_id = intval($_GET['periode_id']);
}

if (!empty($periode_id)) {
    $stmt = $pdo->prepare("SELECT * FROM periode WHERE id = ?");
    $stmt->execute([$periode_id]);
    $periode_aktif = $stmt->fetch();
} else {
    $periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();
}

if (!$periode_aktif) {
    die("<p style='font-family:sans-serif;padding:40px;text-align:center;'>Periode tidak ditemukan. <a href='hasil.php'>Kembali</a></p>");
}

$periode_id = $periode_aktif['id'];
$nama_periode = $periode_aktif['nama'];

// ======== FETCH DATA (HANYA UNTUK PERIODE TERPILIH) ========
$stmt_krit = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_krit->execute([$periode_id]);
$kriteria_list = $stmt_krit->fetchAll();

// Ambil Alternatif Dipisah Berdasarkan Bidang (urut numerik kode seperti A1, A2, ..., A10)
$stmt_alt_pem = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pembangunan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_alt_pem->execute([$periode_id]);
$alternatif_pembangunan = $stmt_alt_pem->fetchAll();

$stmt_alt_per = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pemberdayaan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_alt_per->execute([$periode_id]);
$alternatif_pemberdayaan = $stmt_alt_per->fetchAll();

$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama, k.bobot as kriteria_bobot
    FROM sub_kriteria sk JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ?
    ORDER BY k.kode ASC, sk.kode ASC
");
$stmt_sub->execute([$periode_id]);
$sub_kriteria_all = $stmt_sub->fetchAll();

$sub_per_kriteria = [];
foreach ($sub_kriteria_all as $sk) {
    $sub_per_kriteria[$sk['kriteria_id']][] = $sk;
}

// Mengambil hasil perankingan tersimpan dipisah per bidang
$stmt_hasil_pem = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program FROM hasil h
    JOIN alternatif a ON h.alternatif_id = a.id 
    WHERE h.periode_id = ? AND a.bidang = 'pembangunan'
    ORDER BY h.ranking ASC
");
$stmt_hasil_pem->execute([$periode_id]);
$hasil_pembangunan = $stmt_hasil_pem->fetchAll();

$stmt_hasil_per = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program FROM hasil h
    JOIN alternatif a ON h.alternatif_id = a.id 
    WHERE h.periode_id = ? AND a.bidang = 'pemberdayaan'
    ORDER BY h.ranking ASC
");
$stmt_hasil_per->execute([$periode_id]);
$hasil_pemberdayaan = $stmt_hasil_per->fetchAll();

$hasil_pem_map = [];
foreach ($hasil_pembangunan as $hp) {
    $hasil_pem_map[(int)$hp['alternatif_id']] = (float)$hp['nilai_akhir'];
}
$hasil_per_map = [];
foreach ($hasil_pemberdayaan as $hp) {
    $hasil_per_map[(int)$hp['alternatif_id']] = (float)$hp['nilai_akhir'];
}

if (empty($hasil_pembangunan) && empty($hasil_pemberdayaan)) {
    die("<p style='font-family:sans-serif;padding:40px;text-align:center;'>Belum ada data hasil pada periode <b>" . htmlspecialchars($nama_periode) . "</b>. Silakan hitung terlebih dahulu di menu <a href='hasil.php?periode_id=" . $periode_id . "'>Hasil & Ranking</a>.</p>");
}

// Ambil penilaian raw untuk kalkulasi Priority Vector masing-masing bidang
$stmt_penilaian = $pdo->prepare("
    SELECT pa.alternatif_id, pa.sub_kriteria_id, ss.nilai
    FROM penilaian_alternatif pa JOIN skala_sub_kriteria ss ON pa.skala_id = ss.id
    WHERE pa.periode_id = ?
");
$stmt_penilaian->execute([$periode_id]);
$penilaian_raw = $stmt_penilaian->fetchAll();

$nilai_map = [];
foreach ($penilaian_raw as $p) {
    $nilai_map[$p['alternatif_id']][$p['sub_kriteria_id']] = floatval($p['nilai']);
}

// FUNGSI HITUNG PRIORITY VECTOR UNTUK KUMPULAN ALTERNATIF SPESIFIK
function hitungPriorityVectorBidang($alternatif_list, $sub_kriteria_all, $nilai_map)
{
    $n_alt = count($alternatif_list);
    $detail_per_sub = [];
    if ($n_alt == 0) return $detail_per_sub;

    foreach ($sub_kriteria_all as $sk) {
        $sk_id  = $sk['id'];
        $values = [];
        foreach ($alternatif_list as $a) {
            $values[] = isset($nilai_map[$a['id']][$sk_id]) ? floatval($nilai_map[$a['id']][$sk_id]) : 1;
        }
        $terbalik = (($sk['arah'] ?? 'normal') === 'terbalik');
        $matrix  = [];
        $col_sum = array_fill(0, $n_alt, 0);
        for ($i = 0; $i < $n_alt; $i++) {
            for ($j = 0; $j < $n_alt; $j++) {
                if ($values[$i] > 0 && $values[$j] > 0) {
                    $matrix[$i][$j] = $terbalik
                        ? $values[$j] / $values[$i]
                        : $values[$i] / $values[$j];
                } else {
                    $matrix[$i][$j] = 1;
                }
                $col_sum[$j] += $matrix[$i][$j];
            }
        }
        $priority = array_fill(0, $n_alt, 0);
        for ($i = 0; $i < $n_alt; $i++) {
            for ($j = 0; $j < $n_alt; $j++) {
                $priority[$i] += ($col_sum[$j] > 0) ? $matrix[$i][$j] / $col_sum[$j] : 0;
            }
            $priority[$i] /= $n_alt;
        }
        $detail_per_sub[$sk_id] = ['priority' => $priority];
    }
    return $detail_per_sub;
}

$detail_pem = hitungPriorityVectorBidang($alternatif_pembangunan, $sub_kriteria_all, $nilai_map);
$detail_per = hitungPriorityVectorBidang($alternatif_pemberdayaan, $sub_kriteria_all, $nilai_map);

$tanggal_cetak = date('d/m/Y H:i');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Laporan Hasil & Ranking 2 Bidang – SPK Dana Desa</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            color: #111;
            background: #eee;
        }

        /* ===== TOOLBAR (tidak tercetak) ===== */
        .toolbar {
            background: #333;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .btn-print {
            background: #fff;
            color: #333;
            border: none;
            padding: 7px 20px;
            border-radius: 4px;
            font-size: 10pt;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-back {
            color: #ccc;
            text-decoration: none;
            margin-right: 12px;
            font-size: 10pt;
        }

        /* ===== HALAMAN ===== */
        .page {
            max-width: 960px;
            margin: 20px auto;
            background: #fff;
            padding: 30px 35px;
        }

        /* ===== KOP ===== */
        .kop {
            border-bottom: 2px solid #111;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .kop h1 {
            font-size: 13pt;
            font-weight: 700;
            text-transform: uppercase;
        }

        .kop p {
            font-size: 8.5pt;
            color: #444;
            margin-top: 2px;
        }

        .report-title {
            text-align: center;
            margin-bottom: 14px;
        }

        .report-title h2 {
            font-size: 12pt;
            font-weight: 700;
            text-transform: uppercase;
        }

        .report-title .sub {
            font-size: 8.5pt;
            color: #555;
            margin-top: 3px;
        }

        .divider {
            border: none;
            border-top: 1px solid #bbb;
            margin: 12px 0;
        }

        /* ===== SECTION TITLE ===== */
        .section-title {
            font-size: 9.5pt;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            border-bottom: 1.5px solid #333;
            padding-bottom: 3px;
            margin: 18px 0 8px;
        }

        /* ===== TABLES ===== */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            margin-bottom: 12px;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 5px 7px;
            vertical-align: middle;
        }

        th {
            background: #ffffff;
            color: #000000;
            font-weight: 600;
            text-align: center;
        }

        td.center {
            text-align: center;
        }

        td.right {
            text-align: right;
        }

        tr.rank-1 td {
            font-weight: 700;
            background-color: #f9f9f9;
        }

        .tbl-small th,
        .tbl-small td {
            font-size: 8pt;
            padding: 4px 5px;
        }

        /* ===== REKOMENDASI ===== */
        .rekomen {
            border: 1px solid #999;
            border-left: 3px solid #000000;
            padding: 8px 12px;
            font-size: 8.5pt;
            margin-bottom: 14px;
            background-color: #f9f9f9;
        }

        /* ===== FOOTER ===== */
        .footer-note {
            border-top: 1px solid #bbb;
            margin-top: 24px;
            padding-top: 8px;
            font-size: 8pt;
            color: #777;
            display: flex;
            justify-content: space-between;
        }

        @media print {
            body {
                background: #fff;
            }

            .toolbar {
                display: none !important;
            }

            .page {
                margin: 0;
                padding: 10mm 12mm;
                max-width: 100%;
                box-shadow: none;
            }

            @page {
                size: A4 landscape;
                margin: 10mm 12mm;
            }

            .page-break {
                page-break-before: always;
            }
        }
    </style>
</head>

<body>

    <!-- Toolbar -->
    <div class="toolbar">
        <span>Pratinjau Laporan PDF (2 Bidang) &nbsp;|&nbsp; SPK Prioritas Program Desa</span>
        <div>
            <a href="hasil.php?periode_id=<?= $periode_id ?>" class="btn-back">&#8592; Kembali</a>
            <button class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="page">

        <!-- Kop -->
        <div class="kop">
            <h1>Sistem Pendukung Keputusan - Prioritas Program Pembangunan Desa</h1>
            <p>Prioritas Program Pelaksanaan Pembangunan Desa & Pemberdayaan Masyarakat Menggunakan Metode Analytical Hierarchy Process (AHP)</p>
        </div>

        <div class="report-title">
            <h2>Laporan Hasil Perhitungan &amp; Ranking 2 Bidang</h2>
            <div class="sub">Periode: <b><?= htmlspecialchars($nama_periode) ?></b> &nbsp;|&nbsp; Dicetak: <?= $tanggal_cetak ?> &nbsp;|&nbsp; Oleh: <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?></div>
        </div>

        <!-- Info -->
        <table style="width:auto; border:none; margin-bottom:12px;">
            <tr>
                <td style="border:none; color:#555; padding:2px 8px 2px 0;">Jumlah Kriteria:</td>
                <td style="border:none; font-weight:600; padding:2px 15px 2px 0;"><?= count($kriteria_list) ?></td>
                <td style="border:none; color:#555; padding:2px 8px 2px 0;">Sub Kriteria:</td>
                <td style="border:none; font-weight:600; padding:2px 15px 2px 0;"><?= count($sub_kriteria_all) ?></td>
                <td style="border:none; color:#555; padding:2px 8px 2px 0;">Prog. Pembangunan:</td>
                <td style="border:none; font-weight:600; padding:2px 15px 2px 0;"><?= count($alternatif_pembangunan) ?></td>
                <td style="border:none; color:#555; padding:2px 8px 2px 0;">Prog. Pemberdayaan:</td>
                <td style="border:none; font-weight:600; padding:2px 0;"><?= count($alternatif_pemberdayaan) ?></td>
            </tr>
        </table>

        <hr class="divider">

        <!-- ===== SECTION 1: BIDANG PELAKSANAAN PEMBANGUNAN DESA ===== -->
        <div class="section-title">1. Prioritas Bidang Pelaksanaan Pembangunan Desa</div>

        <table>
            <thead>
                <tr>
                    <th style="width:55px">Ranking</th>
                    <th style="width:75px">Kode</th>
                    <th>Nama Program Pembangunan Desa</th>
                    <th style="width:110px">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($hasil_pembangunan)): ?>
                    <?php foreach ($hasil_pembangunan as $h): ?>
                        <tr class="<?= $h['ranking'] == 1 ? 'rank-1' : '' ?>">
                            <td class="center"><?= $h['ranking'] == 1 ? '★ 1' : $h['ranking'] ?></td>
                            <td class="center"><?= htmlspecialchars($h['kode']) ?></td>
                            <td><?= htmlspecialchars($h['nama_program']) ?></td>
                            <td class="center"><?= number_format($h['nilai_akhir'], 6) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="center">Tidak ada data hasil pembangunan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($hasil_pembangunan)): ?>
            <div class="rekomen">
                <strong>Rekomendasi Utama Pembangunan:</strong>
                Program prioritas 1 adalah <strong>"<?= htmlspecialchars($hasil_pembangunan[0]['kode']) ?> – <?= htmlspecialchars($hasil_pembangunan[0]['nama_program']) ?>"</strong>
                dengan nilai akhir <strong><?= number_format($hasil_pembangunan[0]['nilai_akhir'], 6) ?></strong>.
            </div>

            <!-- Sintesis Pembangunan -->
            <div style="margin-bottom: 20px;">
                <p style="font-weight:bold; font-size:8.5pt; margin-bottom:1em">Sintesis Bobot Global (Pembangunan Desa):</p>
                <table class="tbl-small">
                    <thead>
                        <tr>
                            <th rowspan="2" style="text-align:left; padding-left:6px;">Alternatif</th>
                            <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                if (empty($subs)) continue; ?>
                                <th colspan="<?= count($subs) ?>"><?= htmlspecialchars($krit['kode']) ?> (<?= number_format($krit['bobot'], 4) ?>)</th>
                            <?php endforeach; ?>
                            <th rowspan="2">Nilai Akhir</th>
                        </tr>
                        <tr>
                            <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                foreach ($subs as $sk): ?>
                                    <th><?= htmlspecialchars($sk['kode']) ?><br><small>(<?= number_format($sk['bobot'], 4) ?>)</small></th>
                            <?php endforeach;
                            endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alternatif_pembangunan as $i => $alt): ?>
                            <tr>
                                <td style="text-align:left"><?= htmlspecialchars($alt['kode']) ?> – <?= htmlspecialchars($alt['nama_program']) ?></td>
                                <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                    foreach ($subs as $sk):
                                        $pv = $detail_pem[$sk['id']]['priority'][$i] ?? 0;
                                ?>
                                        <td class="center"><?= number_format($pv, 4) ?></td>
                                <?php endforeach;
                                endforeach; ?>
                                <td class="center" style="font-weight:700"><?= isset($hasil_pem_map[(int)$alt['id']]) ? number_format($hasil_pem_map[(int)$alt['id']], 6) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="page-break"></div>

        <!-- ===== SECTION 2: BIDANG PEMBERDAYAAN MASYARAKAT ===== -->
        <div class="section-title">2. Prioritas Bidang Pemberdayaan Masyarakat</div>

        <table>
            <thead>
                <tr>
                    <th style="width:55px">Ranking</th>
                    <th style="width:75px">Kode</th>
                    <th>Nama Program Pemberdayaan Masyarakat</th>
                    <th style="width:110px">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($hasil_pemberdayaan)): ?>
                    <?php foreach ($hasil_pemberdayaan as $h): ?>
                        <tr class="<?= $h['ranking'] == 1 ? 'rank-1' : '' ?>">
                            <td class="center"><?= $h['ranking'] == 1 ? '★ 1' : $h['ranking'] ?></td>
                            <td class="center"><?= htmlspecialchars($h['kode']) ?></td>
                            <td><?= htmlspecialchars($h['nama_program']) ?></td>
                            <td class="center"><?= number_format($h['nilai_akhir'], 6) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="center">Tidak ada data hasil pemberdayaan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($hasil_pemberdayaan)): ?>
            <div class="rekomen">
                <strong>Rekomendasi Utama Pemberdayaan:</strong>
                Program prioritas 1 adalah <strong>"<?= htmlspecialchars($hasil_pemberdayaan[0]['kode']) ?> – <?= htmlspecialchars($hasil_pemberdayaan[0]['nama_program']) ?>"</strong>
                dengan nilai akhir <strong><?= number_format($hasil_pemberdayaan[0]['nilai_akhir'], 6) ?></strong>.
            </div>

            <!-- Sintesis Pemberdayaan -->
            <div style="margin-bottom: 20px;">
                <p style="font-weight:bold; font-size:8.5pt; margin-bottom:1em">Sintesis Bobot Global (Pemberdayaan Masyarakat):</p>
                <table class="tbl-small">
                    <thead>
                        <tr>
                            <th rowspan="2" style="text-align:left; padding-left:6px;">Alternatif</th>
                            <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                if (empty($subs)) continue; ?>
                                <th colspan="<?= count($subs) ?>"><?= htmlspecialchars($krit['kode']) ?> (<?= number_format($krit['bobot'], 4) ?>)</th>
                            <?php endforeach; ?>
                            <th rowspan="2">Nilai Akhir</th>
                        </tr>
                        <tr>
                            <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                foreach ($subs as $sk): ?>
                                    <th><?= htmlspecialchars($sk['kode']) ?><br><small>(<?= number_format($sk['bobot'], 4) ?>)</small></th>
                            <?php endforeach;
                            endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alternatif_pemberdayaan as $i => $alt): ?>
                            <tr>
                                <td style="text-align:left"><?= htmlspecialchars($alt['kode']) ?> – <?= htmlspecialchars($alt['nama_program']) ?></td>
                                <?php foreach ($kriteria_list as $krit): $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                    foreach ($subs as $sk):
                                        $pv = $detail_per[$sk['id']]['priority'][$i] ?? 0;
                                ?>
                                        <td class="center"><?= number_format($pv, 4) ?></td>
                                <?php endforeach;
                                endforeach; ?>
                                <td class="center" style="font-weight:700"><?= isset($hasil_per_map[(int)$alt['id']]) ? number_format($hasil_per_map[(int)$alt['id']], 6) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="footer-note">
            <span>SPK-P3D | Sistem Pendukung Keputusan Prioritas Program Desa (2 Bidang)</span>
            <span><?= $tanggal_cetak ?></span>
        </div>

    </div>

    <script>
        const params = new URLSearchParams(window.location.search);
        if (params.get('autoprint') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>

</html>