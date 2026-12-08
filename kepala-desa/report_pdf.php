<?php
require_once  __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);

if (!$periode_aktif) {
    die("<p style='font-family:sans-serif;padding:40px;text-align:center;'>Periode tidak ditemukan. <a href='hasil.php'>Kembali</a></p>");
}

$periode_id = $periode_aktif['id'];
$nama_periode = $periode_aktif['nama'];

// ======== FETCH DATA (HANYA UNTUK PERIODE TERPILIH) ========
$stmt_krit = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_krit->execute([$periode_id]);
$kriteria_list = $stmt_krit->fetchAll();

$stmt_alt = $pdo->prepare("
    SELECT * FROM alternatif
    WHERE periode_id = ?
    ORDER BY FIELD(bidang, 'pembangunan', 'pemberdayaan'), CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC
");
$stmt_alt->execute([$periode_id]);
$alternatif_list = $stmt_alt->fetchAll();
$alternatif_pembangunan = array_values(array_filter($alternatif_list, fn($a) => $a['bidang'] === 'pembangunan'));
$alternatif_pemberdayaan = array_values(array_filter($alternatif_list, fn($a) => $a['bidang'] === 'pemberdayaan'));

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

// Mengambil hasil terakhir hanya untuk periode terpilih
$stmt_hasil = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program, a.bidang FROM hasil h
    JOIN alternatif a ON h.alternatif_id = a.id 
    WHERE h.periode_id = ?
    ORDER BY FIELD(a.bidang, 'pembangunan', 'pemberdayaan'), h.ranking ASC
");
$stmt_hasil->execute([$periode_id]);
$hasil_terakhir = $stmt_hasil->fetchAll();
$hasil_pembangunan = array_values(array_filter($hasil_terakhir, fn($h) => $h['bidang'] === 'pembangunan'));
$hasil_pemberdayaan = array_values(array_filter($hasil_terakhir, fn($h) => $h['bidang'] === 'pemberdayaan'));

if (empty($hasil_terakhir)) {
    die("<p style='font-family:sans-serif;padding:40px;text-align:center;'>Belum ada data hasil pada periode <b>" . htmlspecialchars($nama_periode) . "</b>. Silakan hubungi admin untuk menghitung terlebih dahulu, atau kembali ke menu <a href='hasil.php'>Hasil & Ranking</a>.</p>");
}

// Ambil penilaian raw hanya untuk periode terpilih (hanya yang sudah memiliki skala valid)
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

function kepalaPdfPriorityVectorBidang(array $alternatif, array $subKriteria, array $nilaiMap): array
{
    $n = count($alternatif);
    $detail = [];
    if ($n === 0) {
        return $detail;
    }

    foreach ($subKriteria as $sk) {
        $values = [];
        foreach ($alternatif as $a) {
            $values[] = $nilaiMap[$a['id']][$sk['id']] ?? 1;
        }

        $matrix = [];
        $colSum = array_fill(0, $n, 0);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($values[$i] > 0 && $values[$j] > 0) {
                    $matrix[$i][$j] = (($sk['arah'] ?? 'normal') === 'terbalik')
                        ? $values[$j] / $values[$i]
                        : $values[$i] / $values[$j];
                } else {
                    $matrix[$i][$j] = 1;
                }
                $colSum[$j] += $matrix[$i][$j];
            }
        }

        $priority = array_fill(0, $n, 0);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $priority[$i] += $colSum[$j] > 0 ? $matrix[$i][$j] / $colSum[$j] : 0;
            }
            $priority[$i] /= $n;
        }
        $detail[$sk['id']] = ['priority' => $priority];
    }
    return $detail;
}

$detail_pembangunan = kepalaPdfPriorityVectorBidang($alternatif_pembangunan, $sub_kriteria_all, $nilai_map);
$detail_pemberdayaan = kepalaPdfPriorityVectorBidang($alternatif_pemberdayaan, $sub_kriteria_all, $nilai_map);

$tanggal_cetak = date('d/m/Y H:i');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Laporan Hasil & Ranking per Bidang – SPK Dana Desa</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 10.5pt;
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

        .toolbar span {
            font-size: 10pt;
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
            padding: 32px 36px;
        }

        /* ===== KOP ===== */
        .kop {
            border-bottom: 2px solid #111;
            padding-bottom: 10px;
            margin-bottom: 14px;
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
            letter-spacing: .5px;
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

        /* Info row */
        .info-row {
            display: flex;
            gap: 30px;
            font-size: 9pt;
            margin-bottom: 16px;
        }

        .info-row td:first-child {
            color: #555;
            padding-right: 6px;
            white-space: nowrap;
        }

        .info-row td:last-child {
            font-weight: 600;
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
            font-size: 9pt;
            margin-bottom: 12px;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 5px 8px;
            vertical-align: middle;
        }

        th {
            background: #333;
            color: #fff;
            font-weight: 600;
            text-align: center;
            font-size: 8.5pt;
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
            border-left: 3px solid #333;
            padding: 8px 12px;
            font-size: 9pt;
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
                padding: 12mm 14mm;
                max-width: 100%;
                box-shadow: none;
            }

            @page {
                size: A4 landscape;
                margin: 10mm 12mm;
            }
        }
    </style>
</head>

<body>

    <!-- Toolbar -->
    <div class="toolbar">
        <span>Pratinjau Laporan PDF &nbsp;|&nbsp; SPK Dana Desa</span>
        <div>
            <a href="hasil.php" class="btn-back">&#8592; Kembali</a>
            <button class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="page">

        <!-- Kop -->
        <div class="kop">
            <h1>Sistem Pendukung Keputusan – Dana Desa</h1>
            <p>Prioritas Program Pembangunan Desa menggunakan Metode Analytical Hierarchy Process (AHP)</p>
        </div>

        <div class="report-title">
            <h2>Laporan Hasil Perhitungan &amp; Ranking per Bidang</h2>
            <div class="sub">Periode: <b><?= htmlspecialchars($nama_periode) ?></b> &nbsp;|&nbsp; Dicetak: <?= $tanggal_cetak ?> &nbsp;|&nbsp; Oleh: <?= htmlspecialchars($_SESSION['username'] ?? 'Kepala Desa') ?></div>
        </div>

        <!-- Info -->
        <table style="width:auto; border:none; margin-bottom:14px;">
            <tr>
                <td style="border:none; font-size:9pt; color:#555; padding:2px 8px 2px 0;">Jumlah Kriteria</td>
                <td style="border:none; font-size:9pt; font-weight:600; padding:2px 20px 2px 0;"><?= count($kriteria_list) ?></td>
                <td style="border:none; font-size:9pt; color:#555; padding:2px 8px 2px 0;">Jumlah Sub Kriteria</td>
                <td style="border:none; font-size:9pt; font-weight:600; padding:2px 20px 2px 0;"><?= count($sub_kriteria_all) ?></td>
                <td style="border:none; font-size:9pt; color:#555; padding:2px 8px 2px 0;">Jumlah Alternatif</td>
                <td style="border:none; font-size:9pt; font-weight:600; padding:2px 0;"><?= count($alternatif_list) ?></td>
            </tr>
        </table>

        <hr class="divider">

        <!-- ===== RANKING AKHIR ===== -->
        <?php foreach ([
            ['title' => '1. Bidang Pelaksanaan Pembangunan Desa', 'ranking' => $hasil_pembangunan],
            ['title' => '2. Bidang Pemberdayaan Masyarakat', 'ranking' => $hasil_pemberdayaan],
        ] as $bagian): ?>
            <div class="section-title"><?= htmlspecialchars($bagian['title']) ?></div>
            <?php if (empty($bagian['ranking'])): ?>
                <p class="text-muted">Belum ada hasil perhitungan untuk bidang ini.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th style="width:55px">Ranking</th>
                            <th style="width:75px">Kode</th>
                            <th>Nama Program</th>
                            <th style="width:100px">Nilai Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bagian['ranking'] as $h): ?>
                            <tr class="<?= $h['ranking'] == 1 ? 'rank-1' : '' ?>">
                                <td class="center"><?= $h['ranking'] == 1 ? '1' : $h['ranking'] ?></td>
                                <td class="center"><?= htmlspecialchars($h['kode']) ?></td>
                                <td><?= htmlspecialchars($h['nama_program']) ?></td>
                                <td class="center"><?= formatAngkaRapi($h['nilai_akhir'], 6) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php $top = $bagian['ranking'][0]; ?>
                <div class="rekomen">
                    <strong>Rekomendasi:</strong>
                    <strong>"<?= htmlspecialchars($top['kode']) ?> - <?= htmlspecialchars($top['nama_program']) ?>"</strong>
                    adalah prioritas tertinggi untuk periode <strong><?= htmlspecialchars($nama_periode) ?></strong>,
                    dengan nilai akhir <strong><?= formatAngkaRapi($top['nilai_akhir'], 6) ?></strong>.
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <!-- ===== BOBOT KRITERIA ===== -->
        <div class="section-title">3. Bobot Kriteria &amp; Sub Kriteria</div>
        <table>
            <thead>
                <tr>
                    <th>Kode Kriteria</th>
                    <th>Nama Kriteria</th>
                    <th>Bobot Kriteria</th>
                    <th>Kode Sub Kriteria</th>
                    <th>Nama Sub Kriteria</th>
                    <th>Bobot Sub Kriteria</th>
                    <th>Bobot Global</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kriteria_list as $krit):
                    $subs  = $sub_per_kriteria[$krit['id']] ?? [];
                    if (empty($subs)) continue;
                    $first = true;
                    foreach ($subs as $sk):
                        $bg = floatval($krit['bobot']) * floatval($sk['bobot']);
                ?>
                        <tr>
                            <?php if ($first): ?>
                                <td class="center" rowspan="<?= count($subs) ?>" style="font-weight:700"><?= htmlspecialchars($krit['kode']) ?></td>
                                <td rowspan="<?= count($subs) ?>"><?= htmlspecialchars($krit['nama']) ?></td>
                                <td class="center" rowspan="<?= count($subs) ?>"><?= formatAngkaRapi($krit['bobot'], 4) ?></td>
                            <?php $first = false;
                            endif; ?>
                            <td class="center"><?= htmlspecialchars($sk['kode']) ?></td>
                            <td><?= htmlspecialchars($sk['nama']) ?></td>
                            <td class="center"><?= formatAngkaRapi($sk['bobot'], 4) ?></td>
                            <td class="center" style="font-weight:700"><?= formatAngkaRapi($bg, 4) ?></td>
                        </tr>
                <?php endforeach;
                endforeach; ?>
            </tbody>
        </table>

        <!-- ===== SINTESIS BOBOT GLOBAL ===== -->
        <div class="section-title">4. Sintesis Bobot Global &amp; Priority Vector per Bidang</div>
        <?php foreach ([
            ['title' => 'Bidang Pelaksanaan Pembangunan Desa', 'alternatif' => $alternatif_pembangunan, 'detail' => $detail_pembangunan],
            ['title' => 'Bidang Pemberdayaan Masyarakat', 'alternatif' => $alternatif_pemberdayaan, 'detail' => $detail_pemberdayaan],
        ] as $bagian): ?>
            <h4 style="font-size:9pt; margin:10px 0 5px;"><?= htmlspecialchars($bagian['title']) ?></h4>
            <?php if (empty($bagian['alternatif'])): ?>
                <p class="text-muted">Tidak ada alternatif pada bidang ini.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="tbl-small">
                        <thead>
                            <tr>
                                <th rowspan="2" style="min-width:130px; text-align:left; padding-left:6px;">Alternatif / Program</th>
                                <?php foreach ($kriteria_list as $krit):
                                    $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                    if (empty($subs)) continue;
                                ?>
                                    <th colspan="<?= count($subs) ?>">
                                        <?= htmlspecialchars($krit['kode']) ?>
                                        <br><small style="font-weight:400">(<?= formatAngkaRapi($krit['bobot'], 4) ?>)</small>
                                    </th>
                                <?php endforeach; ?>
                                <th rowspan="2">Nilai Sintesis</th>
                            </tr>
                            <tr>
                                <?php foreach ($kriteria_list as $krit):
                                    $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                    foreach ($subs as $sk):
                                ?>
                                    <th><?= htmlspecialchars($sk['kode']) ?><br><small style="font-weight:400">(<?= formatAngkaRapi($sk['bobot'], 4) ?>)</small></th>
                                <?php endforeach;
                                endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bagian['alternatif'] as $i => $alt):
                                $nilai_alt = 0;
                                foreach ($sub_kriteria_all as $sk) {
                                    $nilai_alt += (float)$sk['kriteria_bobot'] * (float)$sk['bobot']
                                        * ($bagian['detail'][$sk['id']]['priority'][$i] ?? 0);
                                }
                            ?>
                                <tr>
                                    <td style="text-align:left"><?= htmlspecialchars($alt['kode']) ?> - <?= htmlspecialchars($alt['nama_program']) ?></td>
                                    <?php foreach ($kriteria_list as $krit):
                                        $subs = $sub_per_kriteria[$krit['id']] ?? [];
                                        foreach ($subs as $sk):
                                            $pv = $bagian['detail'][$sk['id']]['priority'][$i] ?? 0;
                                    ?>
                                        <td class="center"><?= formatAngkaRapi($pv, 4) ?></td>
                                    <?php endforeach;
                                    endforeach; ?>
                                    <td class="center" style="font-weight:700"><?= formatAngkaRapi($nilai_alt, 6) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <p style="font-size:8pt; color:#666; margin-top:6px;">
            <em>Priority vector dihitung terpisah untuk masing-masing bidang; kriteria Cost membalik perbandingan nilai.</em>
        </p>

        <!-- Footer -->
        <div class="footer-note">
            <span>SPK Dana Desa – Sistem Pendukung Keputusan Prioritas Program Pembangunan</span>
            <span><?= $tanggal_cetak ?></span>
        </div>

    </div>

    <script>
        const params = new URLSearchParams(window.location.search);
        if (params.get('autoprint') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>

</html>