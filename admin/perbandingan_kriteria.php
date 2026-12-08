<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

// ======== AMBIL PERIODE AKTIF ========
$periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();

if (!$periode_aktif) {
    include __DIR__ . '/../layouts/header.php';
?>
    <div class="container">
        <div class="page-inner">
            <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
                <div class="text-center">
                    <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
                    <h4 class="fw-bold">Belum Ada Periode Aktif</h4>
                    <p class="text-muted mb-4">Silakan buat atau aktifkan periode terlebih dahulu.</p>
                    <a href="<?= BASE_URL ?>admin/periode.php" class="btn btn-primary btn-round">
                        <i class="fas fa-calendar-plus me-1"></i> Kelola Periode
                    </a>
                </div>
            </div>
        </div>
    </div>
<?php
    include __DIR__ . '/../layouts/footer.php';
    exit;
}

$periode_id = $periode_aktif['id'];

// ======== FETCH KRITERIA (Hanya Periode Aktif) ========
$stmt_kriteria = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_kriteria->execute([$periode_id]);
$kriteria = $stmt_kriteria->fetchAll();
$n = count($kriteria);

// Handle POST — simpan perbandingan & hitung bobot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'simpan') {
    if ($n < 2) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Minimal diperlukan 2 kriteria untuk melakukan perbandingan.'];
        header("Location: perbandingan_kriteria.php");
        exit;
    }
    try {
        $pdo->beginTransaction();

        // Hapus data lama HANYA untuk periode aktif ini
        $stmt_del = $pdo->prepare("DELETE FROM perbandingan_kriteria WHERE periode_id = :periode_id");
        $stmt_del->execute(['periode_id' => $periode_id]);

        // Simpan perbandingan baru (segitiga atas)
        $stmt = $pdo->prepare("INSERT INTO perbandingan_kriteria (periode_id, kriteria_id_1, kriteria_id_2, nilai) 
                               VALUES (:periode_id, :id1, :id2, :nilai)
                               ON DUPLICATE KEY UPDATE nilai = :nilai2");

        $submitted_values = []; // simpan input mentah, dipakai lagi kalau CR gagal supaya tidak hilang
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $key = 'nilai_' . $kriteria[$i]['id'] . '_' . $kriteria[$j]['id'];
                $nilai = floatval($_POST[$key] ?? 1);
                if ($nilai <= 0 || $nilai > 9) {
                    $nilai = 1;
                }
                $submitted_values[$kriteria[$i]['id'] . '_' . $kriteria[$j]['id']] = $nilai;
                $stmt->execute([
                    'periode_id' => $periode_id,
                    'id1' => $kriteria[$i]['id'],
                    'id2' => $kriteria[$j]['id'],
                    'nilai' => $nilai,
                    'nilai2' => $nilai,
                ]);
            }
        }

        // ======== HITUNG AHP ========
        // 1. Bangun matriks perbandingan
        $matrix = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i == $j) {
                    $matrix[$i][$j] = 1;
                }
            }
        }

        // Ambil data perbandingan yang baru disimpan untuk periode ini
        $stmt_pairs = $pdo->prepare("SELECT * FROM perbandingan_kriteria WHERE periode_id = :periode_id");
        $stmt_pairs->execute(['periode_id' => $periode_id]);
        $pairs = $stmt_pairs->fetchAll();

        $id_to_idx = [];
        foreach ($kriteria as $idx => $k) {
            $id_to_idx[$k['id']] = $idx;
        }

        foreach ($pairs as $p) {
            $idx1 = $id_to_idx[$p['kriteria_id_1']];
            $idx2 = $id_to_idx[$p['kriteria_id_2']];
            $matrix[$idx1][$idx2] = floatval($p['nilai']);
            $matrix[$idx2][$idx1] = 1 / floatval($p['nilai']);
        }

        // 2. Normalisasi kolom & hitung bobot (priority vector)
        $col_sum = array_fill(0, $n, 0);
        for ($j = 0; $j < $n; $j++) {
            for ($i = 0; $i < $n; $i++) {
                $col_sum[$j] += $matrix[$i][$j];
            }
        }

        $bobot = array_fill(0, $n, 0);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $bobot[$i] += $matrix[$i][$j] / $col_sum[$j];
            }
            $bobot[$i] /= $n;
        }

        // 3. Hitung Lambda Max (rumus baru: Σ (jumlah kolom × bobot kolom))
        $lambda_max = 0;
        for ($j = 0; $j < $n; $j++) {
            $lambda_max += $col_sum[$j] * $bobot[$j];
        }

        // 4. Hitung CI & CR
        $RI_table = [0, 0, 0, 0.58, 0.90, 1.12, 1.24, 1.32, 1.41, 1.45, 1.49, 1.51, 1.53, 1.56, 1.57, 1.59];
        $CI = ($n > 1) ? ($lambda_max - $n) / ($n - 1) : 0;
        $RI = isset($RI_table[$n]) ? $RI_table[$n] : 1.59;
        $CR = ($RI > 0) ? $CI / $RI : 0;

        // 5. Simpan bobot ke tabel kriteria
        $update_stmt = $pdo->prepare("UPDATE kriteria SET bobot = :bobot WHERE id = :id AND periode_id = :periode_id");
        foreach ($kriteria as $idx => $k) {
            $update_stmt->execute(['bobot' => $bobot[$idx], 'id' => $k['id'], 'periode_id' => $periode_id]);
        }

        $konsisten = ($CR < 0.1 || $n <= 2);
        if ($konsisten) {
            $pdo->commit();
            unset($_SESSION['pairwise_retry_kriteria'][$periode_id]); // sudah tersimpan aman, buang cadangan input gagal (kalau ada)
            $_SESSION['flash'] = ['type' => 'success', 'message' => "Perbandingan berhasil disimpan! CR = " . formatAngka($CR, 4) . " (Konsisten)"];
        } else {
            $pdo->rollBack();
            // Simpan input yang barusan diisi supaya tidak hilang saat form dimuat ulang
            $_SESSION['pairwise_retry_kriteria'][$periode_id] = $submitted_values;
            $_SESSION['flash'] = ['type' => 'error', 'message' => "Perbandingan TIDAK disimpan karena CR = " . formatAngka($CR, 4) . " (> 0.1, TIDAK Konsisten). Harap perbaiki perbandingan agar lebih konsisten!"];
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan: ' . $e->getMessage()];
    }

    header("Location: perbandingan_kriteria.php");
    exit;
}

// ======== LOAD DATA UNTUK TAMPILAN ========
// Ambil perbandingan existing HANYA dari periode aktif
$existing = [];
$stmt_existing = $pdo->prepare("SELECT * FROM perbandingan_kriteria WHERE periode_id = :periode_id");
$stmt_existing->execute(['periode_id' => $periode_id]);
$pairs = $stmt_existing->fetchAll();

foreach ($pairs as $p) {
    $existing[$p['kriteria_id_1'] . '_' . $p['kriteria_id_2']] = floatval($p['nilai']);
}

// Kalau ada input yang gagal disimpan (CR tidak konsisten) untuk periode ini, pakai itu
// supaya Ochy tidak perlu mengetik ulang dari nol — timpa nilai dari database di atas.
$ada_input_gagal = !empty($_SESSION['pairwise_retry_kriteria'][$periode_id]);
if ($ada_input_gagal) {
    $existing = $_SESSION['pairwise_retry_kriteria'][$periode_id];
}

// Bangun matriks untuk tampilan & perhitungan
$matrix = [];
$id_to_idx = [];
foreach ($kriteria as $idx => $k) {
    $id_to_idx[$k['id']] = $idx;
}

for ($i = 0; $i < $n; $i++) {
    for ($j = 0; $j < $n; $j++) {
        if ($i == $j) {
            $matrix[$i][$j] = 1;
        } else {
            $key1 = $kriteria[$i]['id'] . '_' . $kriteria[$j]['id'];
            $key2 = $kriteria[$j]['id'] . '_' . $kriteria[$i]['id'];
            if (isset($existing[$key1]) && $existing[$key1] > 0) {
                $matrix[$i][$j] = $existing[$key1];
            } elseif (isset($existing[$key2]) && $existing[$key2] > 0) {
                $matrix[$i][$j] = 1 / $existing[$key2];
            } else {
                $matrix[$i][$j] = 1;
            }
        }
    }
}

// Hitung bobot, lambda, CI, CR untuk tampilan
$bobot = array_fill(0, max($n, 1), 0);
$lambda_max = 0;
$CI = 0;
$CR = 0;
$has_data = !empty($existing);

if ($has_data && $n > 1) {
    $col_sum = array_fill(0, $n, 0);
    for ($j = 0; $j < $n; $j++) {
        for ($i = 0; $i < $n; $i++) {
            $col_sum[$j] += $matrix[$i][$j];
        }
    }
    for ($i = 0; $i < $n; $i++) {
        for ($j = 0; $j < $n; $j++) {
            $bobot[$i] += $matrix[$i][$j] / $col_sum[$j];
        }
        $bobot[$i] /= $n;
    }
    // Lambda Max (rumus baru: Σ (jumlah kolom × bobot kolom))
    $lambda_max = 0;
    for ($j = 0; $j < $n; $j++) {
        $lambda_max += $col_sum[$j] * $bobot[$j];
    }

    $RI_table = [0, 0, 0, 0.58, 0.90, 1.12, 1.24, 1.32, 1.41, 1.45, 1.49, 1.51, 1.53, 1.56, 1.57, 1.59];
    $CI = ($lambda_max - $n) / ($n - 1);
    $RI = isset($RI_table[$n]) ? $RI_table[$n] : 1.59;
    $CR = ($RI > 0) ? $CI / $RI : 0;
}

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
    <div class="page-inner">
        <div class="page-header">
            <h3 class="fw-bold mb-3">Perbandingan Kriteria</h3>
            <ul class="breadcrumbs mb-3">
                <li class="nav-home">
                    <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
                </li>
                <li class="separator"><i class="icon-arrow-right"></i></li>
                <li class="nav-item"><a href="<?= BASE_URL ?>admin/perbandingan_kriteria.php">Perbandingan Kriteria</a></li>
            </ul>
        </div>

        <?php if ($n < 2): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                Data kriteria untuk periode ini belum cukup (minimal 2 kriteria). Silakan tambah kriteria terlebih dahulu di menu
                <a href="<?= BASE_URL ?>admin/kriteria.php" class="alert-link">Kriteria</a>.
            </div>
        <?php else: ?>

            <!-- Info Skala Saaty -->
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">Keterangan Skala Saaty</h4>
                </div>
                <div class="card-body py-2">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th class="text-center" style="width:80px">Nilai</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-center fw-bold">1</td>
                                    <td>Kedua elemen sama pentingnya</td>
                                </tr>
                                <tr>
                                    <td class="text-center fw-bold">3</td>
                                    <td>Elemen yang satu sedikit lebih penting dari elemen lainnya</td>
                                </tr>
                                <tr>
                                    <td class="text-center fw-bold">5</td>
                                    <td>Elemen yang satu lebih penting dari elemen lainnya</td>
                                </tr>
                                <tr>
                                    <td class="text-center fw-bold">7</td>
                                    <td>Satu elemen jelas lebih mutlak penting dari elemen lainnya</td>
                                </tr>
                                <tr>
                                    <td class="text-center fw-bold">9</td>
                                    <td>Satu elemen mutlak penting dari elemen lainnya</td>
                                </tr>
                                <tr>
                                    <td class="text-center fw-bold">2,4,6,8</td>
                                    <td>Nilai-nilai antara dua nilai pertimbangan yang berdekatan</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Form Perbandingan Berpasangan -->
            <?php if ($ada_input_gagal): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-history"></i>
                    Ini input terakhir yang <b>belum berhasil disimpan</b> (tidak konsisten). Silakan perbaiki pasangan yang menyebabkan CR tinggi, lalu simpan lagi.
                </div>
            <?php endif; ?>
            <div class="card">
                <div class="card-header">
                    <div class="d-flex align-items-center">
                        <h4 class="card-title mb-0">Perbandingan Berpasangan Kriteria</h4>
                        <span class="badge bg-success rounded-pill ms-3" style="font-size: 0.75rem;">
                            <i class="fas fa-calendar-check me-1"></i>
                            <?= htmlspecialchars($periode_aktif['nama']) ?>
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST" id="formPerbandingan">
                        <input type="hidden" name="action" value="simpan">

                        <?php $kunci_form = $has_data && !$ada_input_gagal; ?>
                        <fieldset id="fieldsetPerbandingan" <?= $kunci_form ? 'disabled' : '' ?>>
                            <?php
                            $pair_num = 0;
                            for ($i = 0; $i < $n; $i++):
                                for ($j = $i + 1; $j < $n; $j++):
                                    $pair_num++;
                                    $id1 = $kriteria[$i]['id'];
                                    $id2 = $kriteria[$j]['id'];
                                    $field_name = 'nilai_' . $id1 . '_' . $id2;
                                    $current_val = $matrix[$i][$j];

                                    // Tentukan mana yang terpilih & intensitasnya
                                    if ($current_val >= 1) {
                                        $selected_side = 'left';   // kriteria i lebih penting
                                        $intensity = round($current_val);
                                    } else {
                                        $selected_side = 'right';  // kriteria j lebih penting
                                        $intensity = round(1 / $current_val);
                                    }
                                    if ($intensity < 1) $intensity = 1;
                                    if ($intensity > 9) $intensity = 9;
                            ?>

                                    <!-- Pair #<?= $pair_num ?> -->
                                    <div class="comparison-pair card mb-3 border" data-pair="<?= $pair_num ?>">
                                        <div class="card-body py-3">
                                            <div class="row align-items-center">
                                                <!-- Nomor -->
                                                <div class="col-auto">
                                                    <span class="badge bg-secondary rounded-circle d-flex align-items-center justify-content-center"
                                                        style="width: 32px; height: 32px; font-size: 0.85rem;">
                                                        <?= $pair_num ?>
                                                    </span>
                                                </div>

                                                <!-- Kriteria Kiri -->
                                                <div class="col">
                                                    <label class="comparison-option d-flex align-items-center p-2 rounded cursor-pointer
                                    <?= $selected_side === 'left' ? 'bg-primary-light border border-primary' : 'border' ?>"
                                                        style="cursor: pointer; transition: all 0.2s;">
                                                        <input type="radio"
                                                            class="form-check-input me-2 pair-radio"
                                                            name="pilih_<?= $id1 ?>_<?= $id2 ?>"
                                                            value="left"
                                                            data-pair="<?= $pair_num ?>"
                                                            <?= $selected_side === 'left' ? 'checked' : '' ?>>
                                                        <div>
                                                            <span class="badge bg-primary me-1"><?= htmlspecialchars($kriteria[$i]['kode']) ?></span>
                                                            <strong><?= htmlspecialchars($kriteria[$i]['nama']) ?></strong>
                                                        </div>
                                                    </label>
                                                </div>

                                                <!-- VS -->
                                                <div class="col-auto text-center px-2">
                                                    <span class="text-muted fw-bold" style="font-size: 0.8rem;">VS</span>
                                                </div>

                                                <!-- Kriteria Kanan -->
                                                <div class="col">
                                                    <label class="comparison-option d-flex align-items-center p-2 rounded cursor-pointer
                                    <?= $selected_side === 'right' ? 'bg-primary-light border border-primary' : 'border' ?>"
                                                        style="cursor: pointer; transition: all 0.2s;">
                                                        <input type="radio"
                                                            class="form-check-input me-2 pair-radio"
                                                            name="pilih_<?= $id1 ?>_<?= $id2 ?>"
                                                            value="right"
                                                            data-pair="<?= $pair_num ?>"
                                                            <?= $selected_side === 'right' ? 'checked' : '' ?>>
                                                        <div>
                                                            <span class="badge bg-primary me-1"><?= htmlspecialchars($kriteria[$j]['kode']) ?></span>
                                                            <strong><?= htmlspecialchars($kriteria[$j]['nama']) ?></strong>
                                                        </div>
                                                    </label>
                                                </div>

                                                <!-- Tingkat Kepentingan -->
                                                <div class="col-auto" style="min-width: 200px;">
                                                    <select class="form-select form-select-sm intensity-select"
                                                        data-pair="<?= $pair_num ?>"
                                                        data-id1="<?= $id1 ?>"
                                                        data-id2="<?= $id2 ?>">
                                                        <option value="1" <?= $intensity == 1 ? 'selected' : '' ?>>1 - Sama penting</option>
                                                        <option value="2" <?= $intensity == 2 ? 'selected' : '' ?>>2 - Mendekati sedikit</option>
                                                        <option value="3" <?= $intensity == 3 ? 'selected' : '' ?>>3 - Sedikit lebih penting</option>
                                                        <option value="4" <?= $intensity == 4 ? 'selected' : '' ?>>4 - Mendekati lebih</option>
                                                        <option value="5" <?= $intensity == 5 ? 'selected' : '' ?>>5 - Lebih penting</option>
                                                        <option value="6" <?= $intensity == 6 ? 'selected' : '' ?>>6 - Mendekati sangat</option>
                                                        <option value="7" <?= $intensity == 7 ? 'selected' : '' ?>>7 - Sangat penting</option>
                                                        <option value="8" <?= $intensity == 8 ? 'selected' : '' ?>>8 - Mendekati mutlak</option>
                                                        <option value="9" <?= $intensity == 9 ? 'selected' : '' ?>>9 - Mutlak lebih penting</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- Hidden input yang dikirim ke server -->
                                            <input type="hidden" name="<?= $field_name ?>" id="hidden_<?= $pair_num ?>" value="<?= $current_val ?>">
                                        </div>
                                    </div>

                            <?php
                                endfor;
                            endfor;
                            ?>
                        </fieldset>

                        <div class="text-end mt-3">
                            <button type="button" class="btn btn-warning btn-round" id="btnEditPerbandingan" style="<?= $kunci_form ? '' : 'display:none;' ?>">
                                <i class="fas fa-edit"></i> Edit Perbandingan
                            </button>
                            <button type="submit" class="btn btn-primary btn-round" id="btnSimpanPerbandingan" style="<?= $kunci_form ? 'display:none;' : '' ?>">
                                <i class="fas fa-calculator"></i> Simpan & Hitung Bobot
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($has_data): ?>
                <!-- Hasil Perhitungan -->
                <div class="row">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">
                                    <?= $ada_input_gagal ? 'Pratinjau Bobot Kriteria (belum tersimpan)' : 'Hasil Bobot Kriteria' ?>
                                </h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover">
                                        <thead class="thead-light">
                                            <tr>
                                                <th>No</th>
                                                <th>Kode</th>
                                                <th>Nama Kriteria</th>
                                                <th class="text-center">Bobot</th>
                                                <th class="text-center">Persentase</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($kriteria as $i => $k): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><span class="badge bg-primary"><?= htmlspecialchars($k['kode']) ?></span></td>
                                                    <td><?= htmlspecialchars($k['nama']) ?></td>
                                                    <td class="text-center"><?= formatAngka($bobot[$i], 6) ?></td>
                                                    <td class="text-center"><?= formatAngka($bobot[$i] * 100, 2) ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr class="fw-bold">
                                                <td colspan="3" class="text-end">Total</td>
                                                <td class="text-center"><?= formatAngka(array_sum($bobot), 6) ?></td>
                                                <td class="text-center"><?= formatAngka(array_sum($bobot) * 100, 2) ?>%</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Uji Konsistensi</h4>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm">
                                    <tr>
                                        <td>Jumlah Kriteria (n)</td>
                                        <td class="fw-bold"><?= $n ?></td>
                                    </tr>
                                    <tr>
                                        <td>Lambda Max (λ max)</td>
                                        <td class="fw-bold"><?= formatAngka($lambda_max, 4) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Consistency Index (CI)</td>
                                        <td class="fw-bold"><?= formatAngka($CI, 4) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Random Index (RI)</td>
                                        <td class="fw-bold"><?= formatAngka($RI ?? 0, 2) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Consistency Ratio (CR)</td>
                                        <td>
                                            <?php if ($CR < 0.1 || $n <= 2): ?>
                                                <span class="badge bg-success fs-6"><?= formatAngka($CR, 4) ?></span>
                                                <br><small class="text-success fw-bold">✓ KONSISTEN</small>
                                            <?php else: ?>
                                                <span class="badge bg-danger fs-6"><?= formatAngka($CR, 4) ?></span>
                                                <br><small class="text-danger fw-bold">✗ TIDAK KONSISTEN (> 0.1)</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        <?php endif; ?>

    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<style>
    .bg-primary-light {
        background-color: rgba(27, 85, 226, 0.08) !important;
    }

    .comparison-option {
        transition: all 0.2s ease;
    }

    .comparison-option:hover {
        background-color: rgba(27, 85, 226, 0.04) !important;
        border-color: #1b55e2 !important;
    }

    .comparison-option.selected {
        background-color: rgba(27, 85, 226, 0.08) !important;
        border-color: #1b55e2 !important;
    }

    .comparison-pair {
        transition: box-shadow 0.2s ease;
    }

    .comparison-pair:hover {
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }
</style>

<script>
    // Fungsi untuk menghitung hidden value berdasarkan pilihan radio & intensitas
    function updateHiddenValue(pairNum) {
        var pair = $('[data-pair="' + pairNum + '"].comparison-pair');
        var selectedRadio = pair.find('.pair-radio:checked').val();
        var intensity = parseInt(pair.find('.intensity-select').val());
        var hiddenInput = $('#hidden_' + pairNum);

        if (selectedRadio === 'left') {
            // Kriteria kiri lebih penting → nilai = intensity
            hiddenInput.val(intensity);
        } else {
            // Kriteria kanan lebih penting → nilai = 1/intensity
            hiddenInput.val(1 / intensity);
        }

        // Update visual styling
        updateRadioStyles(pair);
    }

    // Update styling radio options
    function updateRadioStyles(pair) {
        pair.find('.comparison-option').each(function() {
            var radio = $(this).find('.pair-radio');
            if (radio.is(':checked')) {
                $(this).addClass('selected bg-primary-light border-primary').removeClass('border');
            } else {
                $(this).removeClass('selected bg-primary-light border-primary').addClass('border');
            }
        });
    }

    // Event: radio change
    $(document).on('change', '.pair-radio', function() {
        var pairNum = $(this).data('pair');
        updateHiddenValue(pairNum);
    });

    // Event: intensity select change
    $(document).on('change', '.intensity-select', function() {
        var pairNum = $(this).data('pair');
        updateHiddenValue(pairNum);
    });

    // Click pada label container juga toggle radio (abaikan bila form sedang dikunci)
    $(document).on('click', '.comparison-option', function() {
        var radio = $(this).find('.pair-radio');
        if (radio.is(':disabled') || $(this).closest('fieldset').is(':disabled')) return;
        radio.prop('checked', true).trigger('change');
    });

    // Toggle kunci/edit untuk form Perbandingan Kriteria
    var $btnEditPerbandingan = document.getElementById('btnEditPerbandingan');
    if ($btnEditPerbandingan) {
        $btnEditPerbandingan.addEventListener('click', function() {
            document.getElementById('fieldsetPerbandingan').disabled = false;
            document.getElementById('btnEditPerbandingan').style.display = 'none';
            document.getElementById('btnSimpanPerbandingan').style.display = '';
        });
    }

    // Flash message
    <?php if (isset($_SESSION['flash'])): ?>
        <?php $flash = $_SESSION['flash'];
        unset($_SESSION['flash']); ?>
        swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : ($flash['type'] === 'warning' ? 'Perhatian!' : 'Gagal!')) ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
    <?php endif; ?>
</script>