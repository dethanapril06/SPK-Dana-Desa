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
$kriteria_list = $stmt_kriteria->fetchAll();

// Kriteria aktif (dari parameter GET; kosong = belum ada yang dipilih)
$requested_kriteria_id = isset($_GET['kriteria_id']) ? (int)$_GET['kriteria_id'] : 0;
$aktif_kriteria = null;
foreach ($kriteria_list as $k) {
    if ((int)$k['id'] === $requested_kriteria_id) {
        $aktif_kriteria = $k;
        break;
    }
}
$aktif_kriteria_id = $aktif_kriteria ? (int)$aktif_kriteria['id'] : 0;

// Fetch sub-kriteria untuk kriteria aktif
$sub_kriteria = [];
if ($aktif_kriteria_id) {
    $stmt = $pdo->prepare("SELECT * FROM sub_kriteria WHERE kriteria_id = :kid ORDER BY kode ASC");
    $stmt->execute(['kid' => $aktif_kriteria_id]);
    $sub_kriteria = $stmt->fetchAll();
}
$n = count($sub_kriteria);

// Skala Saaty options
$skala_saaty = [
    '1/9' => 1 / 9,
    '1/8' => 1 / 8,
    '1/7' => 1 / 7,
    '1/6' => 1 / 6,
    '1/5' => 1 / 5,
    '1/4' => 1 / 4,
    '1/3' => 1 / 3,
    '1/2' => 1 / 2,
    '1' => 1,
    '2' => 2,
    '3' => 3,
    '4' => 4,
    '5' => 5,
    '6' => 6,
    '7' => 7,
    '8' => 8,
    '9' => 9
];

// Handle POST — simpan perbandingan & hitung bobot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'simpan') {
    $aktif_kriteria_id = (int) ($_POST['kriteria_id'] ?? 0);

    // Pastikan kriteria termasuk pada periode aktif
    $cek_krit = $pdo->prepare("SELECT id FROM kriteria WHERE id = :kid AND periode_id = :pid");
    $cek_krit->execute(['kid' => $aktif_kriteria_id, 'pid' => $periode_id]);
    if (!$cek_krit->fetchColumn()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Kriteria tidak ditemukan pada periode aktif.'];
        header("Location: perbandingan_sub_kriteria.php");
        exit;
    }

    // Reload sub-kriteria
    $stmt = $pdo->prepare("SELECT * FROM sub_kriteria WHERE kriteria_id = :kid ORDER BY kode ASC");
    $stmt->execute(['kid' => $aktif_kriteria_id]);
    $sub_kriteria = $stmt->fetchAll();
    $n = count($sub_kriteria);
    if ($n < 2) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Minimal diperlukan 2 sub-kriteria untuk perbandingan.'];
        header("Location: perbandingan_sub_kriteria.php?kriteria_id=" . $aktif_kriteria_id);
        exit;
    }
    $submitted_values = []; // simpan input mentah, dipakai lagi kalau CR gagal supaya tidak hilang

    try {
        $pdo->beginTransaction();

        // Hapus data lama untuk kriteria ini
        $pdo->prepare("DELETE FROM perbandingan_sub_kriteria WHERE kriteria_id = :kid")->execute(['kid' => $aktif_kriteria_id]);

        // Simpan perbandingan baru
        $stmt = $pdo->prepare("INSERT INTO perbandingan_sub_kriteria (kriteria_id, sub_kriteria_id_1, sub_kriteria_id_2, nilai) 
                               VALUES (:kid, :id1, :id2, :nilai)
                               ON DUPLICATE KEY UPDATE nilai = :nilai2");

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $key = 'nilai_' . $sub_kriteria[$i]['id'] . '_' . $sub_kriteria[$j]['id'];
                $nilai = floatval($_POST[$key] ?? 1);
                if ($nilai <= 0 || $nilai > 9) {
                    $nilai = 1;
                }
                $submitted_values[$sub_kriteria[$i]['id'] . '_' . $sub_kriteria[$j]['id']] = $nilai;
                $stmt->execute([
                    'kid' => $aktif_kriteria_id,
                    'id1' => $sub_kriteria[$i]['id'],
                    'id2' => $sub_kriteria[$j]['id'],
                    'nilai' => $nilai,
                    'nilai2' => $nilai,
                ]);
            }
        }

        // ======== HITUNG AHP ========
        // Bangun matriks
        $matrix = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i == $j) {
                    $matrix[$i][$j] = 1;
                }
            }
        }

        $pairs_stmt = $pdo->prepare("SELECT * FROM perbandingan_sub_kriteria WHERE kriteria_id = :kid");
        $pairs_stmt->execute(['kid' => $aktif_kriteria_id]);
        $pairs = $pairs_stmt->fetchAll();

        $id_to_idx = [];
        foreach ($sub_kriteria as $idx => $sk) {
            $id_to_idx[$sk['id']] = $idx;
        }
        foreach ($pairs as $p) {
            $idx1 = $id_to_idx[$p['sub_kriteria_id_1']];
            $idx2 = $id_to_idx[$p['sub_kriteria_id_2']];
            $matrix[$idx1][$idx2] = floatval($p['nilai']);
            $matrix[$idx2][$idx1] = 1 / floatval($p['nilai']);
        }

        // Normalisasi & bobot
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

        // Lambda Max (rumus baru: Σ (jumlah kolom × bobot kolom))
        $lambda_max = 0;
        for ($j = 0; $j < $n; $j++) {
            $lambda_max += $col_sum[$j] * $bobot[$j];
        }

        // CI & CR
        $RI_table = [0, 0, 0, 0.58, 0.90, 1.12, 1.24, 1.32, 1.41, 1.45, 1.49, 1.51, 1.53, 1.56, 1.57, 1.59];
        $CI = ($n > 1) ? ($lambda_max - $n) / ($n - 1) : 0;
        $RI = isset($RI_table[$n]) ? $RI_table[$n] : 1.59;
        $CR = ($RI > 0) ? $CI / $RI : 0;

        // Simpan bobot ke sub_kriteria
        $update_stmt = $pdo->prepare("UPDATE sub_kriteria SET bobot = :bobot WHERE id = :id");
        foreach ($sub_kriteria as $idx => $sk) {
            $update_stmt->execute(['bobot' => $bobot[$idx], 'id' => $sk['id']]);
        }

        $konsisten = ($CR < 0.1 || $n <= 2);
        if ($konsisten) {
            $pdo->commit();
            unset($_SESSION['pairwise_retry_sub'][$aktif_kriteria_id]); // sudah tersimpan aman, buang cadangan input gagal (kalau ada)
            $_SESSION['flash'] = ['type' => 'success', 'message' => "Perbandingan sub-kriteria berhasil disimpan! CR = " . formatAngka($CR, 4) . " (Konsisten)"];
        } else {
            $pdo->rollBack();
            // Simpan input yang barusan diisi supaya tidak hilang saat form dimuat ulang
            $_SESSION['pairwise_retry_sub'][$aktif_kriteria_id] = $submitted_values;
            $_SESSION['flash'] = ['type' => 'error', 'message' => "Perbandingan TIDAK disimpan karena CR = " . formatAngka($CR, 4) . " (> 0.1, TIDAK Konsisten). Harap perbaiki perbandingan agar lebih konsisten!"];
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan: ' . $e->getMessage()];
    }

    header("Location: perbandingan_sub_kriteria.php?kriteria_id=" . $aktif_kriteria_id);
    exit;
}

// ======== LOAD DATA UNTUK TAMPILAN ========
$existing = [];
if ($aktif_kriteria_id) {
    $stmt = $pdo->prepare("SELECT * FROM perbandingan_sub_kriteria WHERE kriteria_id = :kid");
    $stmt->execute(['kid' => $aktif_kriteria_id]);
    $pairs = $stmt->fetchAll();
    foreach ($pairs as $p) {
        $existing[$p['sub_kriteria_id_1'] . '_' . $p['sub_kriteria_id_2']] = floatval($p['nilai']);
    }
}

// Kalau ada input yang gagal disimpan (CR tidak konsisten) untuk kriteria ini, pakai itu
// supaya Ochy tidak perlu mengetik ulang dari nol — timpa nilai dari database di atas.
$ada_input_gagal = !empty($_SESSION['pairwise_retry_sub'][$aktif_kriteria_id]);
if ($ada_input_gagal) {
    $existing = $_SESSION['pairwise_retry_sub'][$aktif_kriteria_id];
}

// Bangun matriks tampilan
$matrix = [];
$id_to_idx = [];
foreach ($sub_kriteria as $idx => $sk) {
    $id_to_idx[$sk['id']] = $idx;
}
for ($i = 0; $i < $n; $i++) {
    for ($j = 0; $j < $n; $j++) {
        if ($i == $j) {
            $matrix[$i][$j] = 1;
        } else {
            $key1 = $sub_kriteria[$i]['id'] . '_' . $sub_kriteria[$j]['id'];
            $key2 = $sub_kriteria[$j]['id'] . '_' . $sub_kriteria[$i]['id'];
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

// Hitung bobot & konsistensi untuk tampilan
$bobot = array_fill(0, max($n, 1), 0);
$lambda_max = 0;
$CI = 0;
$CR = 0;
$RI = 0;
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

// Status kriteria yang sudah punya data perbandingan (satu query, bukan satu per kriteria)
$kriteria_punya_data = [];
if (!empty($kriteria_list)) {
    $stmt_ada = $pdo->prepare("SELECT DISTINCT psk.kriteria_id FROM perbandingan_sub_kriteria psk JOIN kriteria k ON k.id = psk.kriteria_id WHERE k.periode_id = ?");
    $stmt_ada->execute([$periode_id]);
    foreach ($stmt_ada->fetchAll(PDO::FETCH_COLUMN) as $kid) {
        $kriteria_punya_data[$kid] = true;
    }
}

// Daftar kriteria: bergulir (tinggi 5 baris); kolom cari muncul jika kriteria lebih dari 5
function renderDaftarKriteria(array $items, $aktif_id, array $punya_data)
{
    if (empty($items)) {
        return;
    }
    $href_dasar = BASE_URL . 'admin/perbandingan_sub_kriteria.php';
    echo '<div class="krit-picker">';
    if (count($items) > 5) {
        echo '<div class="input-group input-group-sm mb-2">'
            . '<span class="input-group-text"><i class="fas fa-search"></i></span>'
            . '<input type="text" class="form-control krit-filter" placeholder="Cari kode atau nama kriteria..." autocomplete="off">'
            . '<span class="input-group-text text-muted">' . count($items) . ' kriteria</span>'
            . '</div>';
    }
    echo '<div class="list-group krit-scroll" id="list-kriteria">';
    foreach ($items as $k) {
        $aktif = ($k['id'] == $aktif_id);
        $href = $aktif ? $href_dasar : $href_dasar . '?kriteria_id=' . (int)$k['id']; // klik item aktif = batal pilih
        $status = !empty($punya_data[$k['id']]) ? '<i class="fas fa-check-circle krit-done" title="Sudah ada perbandingan"></i>' : '';
        $teks = mb_strtolower($k['kode'] . ' ' . $k['nama'], 'UTF-8');
        $kelas_kode = $aktif ? 'bg-white text-primary' : 'bg-primary';
        echo '<a href="' . $href . '" class="list-group-item list-group-item-action krit-item' . ($aktif ? ' active' : '') . '"'
            . ' data-text="' . htmlspecialchars($teks, ENT_QUOTES) . '">'
            . '<span class="badge ' . $kelas_kode . ' me-2">' . htmlspecialchars($k['kode']) . '</span>'
            . '<span class="krit-nama text-truncate">' . htmlspecialchars($k['nama']) . '</span>'
            . '<span class="ms-auto ps-2 flex-shrink-0">' . $status . '</span>'
            . '</a>';
    }
    echo '<div class="krit-kosong text-muted small text-center py-3" style="display:none;">Tidak ada kriteria yang cocok.</div>';
    echo '</div></div>';
}

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
    <div class="page-inner">
        <div class="page-header">
            <h3 class="fw-bold mb-3">Perbandingan Sub Kriteria</h3>
            <ul class="breadcrumbs mb-3">
                <li class="nav-home">
                    <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
                </li>
                <li class="separator"><i class="icon-arrow-right"></i></li>
                <li class="nav-item"><a href="<?= BASE_URL ?>admin/perbandingan_sub_kriteria.php">Perbandingan Sub Kriteria</a></li>
            </ul>
        </div>

        <?php if (empty($kriteria_list)): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                Data kriteria untuk periode ini belum ada. Silakan tambah kriteria terlebih dahulu di menu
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

            <!-- Pilih Kriteria -->
            <div class="card">
                <div class="card-header">
                    <div class="d-flex align-items-center">
                        <h4 class="card-title mb-0">Pilih Kriteria</h4>
                        <span class="badge bg-success rounded-pill ms-3" style="font-size: 0.75rem;">
                            <i class="fas fa-calendar-check me-1"></i>
                            <?= htmlspecialchars($periode_aktif['nama']) ?>
                        </span>
                    </div>
                </div>
                <div class="card-body py-3">
                    <?php renderDaftarKriteria($kriteria_list, $aktif_kriteria_id, $kriteria_punya_data); ?>
                    <?php if (!$aktif_kriteria): ?>
                        <p class="text-muted small mt-3 mb-0"><i class="fas fa-info-circle me-1"></i> Pilih salah satu kriteria di atas untuk menampilkan form perbandingan sub kriteria.</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($aktif_kriteria && $n < 2): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    Kriteria <b><?= htmlspecialchars($aktif_kriteria['kode'] ?? '') ?> - <?= htmlspecialchars($aktif_kriteria['nama'] ?? '') ?></b>
                    memiliki <?= $n ?> sub-kriteria. Diperlukan minimal 2 sub-kriteria untuk perbandingan.
                    <a href="<?= BASE_URL ?>admin/sub_kriteria.php" class="alert-link">Tambah Sub Kriteria</a>.
                </div>
            <?php elseif ($aktif_kriteria): ?>

                <!-- Form Perbandingan Berpasangan (muncul setelah kriteria dipilih) -->
                <?php if ($ada_input_gagal): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-history"></i>
                        Ini input terakhir untuk <b><?= htmlspecialchars($aktif_kriteria['kode']) ?></b> yang <b>belum berhasil disimpan</b> (tidak konsisten). Silakan perbaiki pasangan yang menyebabkan CR tinggi, lalu simpan lagi.
                    </div>
                <?php endif; ?>
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex align-items-center">
                            <h4 class="card-title">
                                Perbandingan Berpasangan — <?= htmlspecialchars($aktif_kriteria['kode']) ?>: <?= htmlspecialchars($aktif_kriteria['nama']) ?>
                            </h4>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="formPerbandingan">
                            <input type="hidden" name="action" value="simpan">
                            <input type="hidden" name="kriteria_id" value="<?= $aktif_kriteria_id ?>">

                            <?php $kunci_form = $has_data && !$ada_input_gagal; ?>
                            <fieldset id="fieldsetPerbandingan" <?= $kunci_form ? 'disabled' : '' ?>>
                                <?php
                                $pair_num = 0;
                                for ($i = 0; $i < $n; $i++):
                                    for ($j = $i + 1; $j < $n; $j++):
                                        $pair_num++;
                                        $id1 = $sub_kriteria[$i]['id'];
                                        $id2 = $sub_kriteria[$j]['id'];
                                        $field_name = 'nilai_' . $id1 . '_' . $id2;
                                        $current_val = $matrix[$i][$j];

                                        if ($current_val >= 1) {
                                            $selected_side = 'left';
                                            $intensity = round($current_val);
                                        } else {
                                            $selected_side = 'right';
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

                                                    <!-- Sub Kriteria Kiri -->
                                                    <div class="col">
                                                        <label class="comparison-option d-flex align-items-center p-2 rounded cursor-pointer
                                    <?= $selected_side === 'left' ? 'selected bg-primary-light border border-primary' : 'border' ?>"
                                                            style="cursor: pointer; transition: all 0.2s;">
                                                            <input type="radio"
                                                                class="form-check-input me-2 pair-radio"
                                                                name="pilih_<?= $id1 ?>_<?= $id2 ?>"
                                                                value="left"
                                                                data-pair="<?= $pair_num ?>"
                                                                <?= $selected_side === 'left' ? 'checked' : '' ?>>
                                                            <div>
                                                                <span class="badge bg-info me-1"><?= htmlspecialchars($sub_kriteria[$i]['kode']) ?></span>
                                                                <strong><?= htmlspecialchars($sub_kriteria[$i]['nama']) ?></strong>
                                                            </div>
                                                        </label>
                                                    </div>

                                                    <!-- VS -->
                                                    <div class="col-auto text-center px-2">
                                                        <span class="text-muted fw-bold" style="font-size: 0.8rem;">VS</span>
                                                    </div>

                                                    <!-- Sub Kriteria Kanan -->
                                                    <div class="col">
                                                        <label class="comparison-option d-flex align-items-center p-2 rounded cursor-pointer
                                    <?= $selected_side === 'right' ? 'selected bg-primary-light border border-primary' : 'border' ?>"
                                                            style="cursor: pointer; transition: all 0.2s;">
                                                            <input type="radio"
                                                                class="form-check-input me-2 pair-radio"
                                                                name="pilih_<?= $id1 ?>_<?= $id2 ?>"
                                                                value="right"
                                                                data-pair="<?= $pair_num ?>"
                                                                <?= $selected_side === 'right' ? 'checked' : '' ?>>
                                                            <div>
                                                                <span class="badge bg-info me-1"><?= htmlspecialchars($sub_kriteria[$j]['kode']) ?></span>
                                                                <strong><?= htmlspecialchars($sub_kriteria[$j]['nama']) ?></strong>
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
                                        <?= $ada_input_gagal ? 'Pratinjau Bobot Sub Kriteria (belum tersimpan) — ' : 'Bobot Sub Kriteria — ' ?><?= htmlspecialchars($aktif_kriteria['kode']) ?>
                                    </h4>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>No</th>
                                                    <th>Kode</th>
                                                    <th>Nama Sub Kriteria</th>
                                                    <th class="text-center">Bobot Lokal</th>
                                                    <th class="text-center">Persentase</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($sub_kriteria as $i => $sk): ?>
                                                    <tr>
                                                        <td><?= $i + 1 ?></td>
                                                        <td><span class="badge bg-info"><?= htmlspecialchars($sk['kode']) ?></span></td>
                                                        <td><?= htmlspecialchars($sk['nama']) ?></td>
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
                                            <td>Jumlah Sub Kriteria (n)</td>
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
                                            <td class="fw-bold"><?= formatAngka($RI, 2) ?></td>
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

            <?php endif; // $n < 2 
            ?>
        <?php endif; // empty kriteria_list 
        ?>

    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<style>
    .krit-scroll {
        --krit-row-h: 46px;
        max-height: calc(var(--krit-row-h) * 5);
        overflow-y: auto;
        position: relative;
        border: 1px solid rgba(0, 0, 0, .125);
        border-radius: .5rem;
    }

    .krit-scroll .krit-item {
        display: flex;
        align-items: center;
        min-height: var(--krit-row-h);
        border-left: 0;
        border-right: 0;
        border-radius: 0;
    }

    .krit-scroll .krit-item:first-child {
        border-top: 0;
    }

    .krit-scroll .krit-item:last-of-type {
        border-bottom: 0;
    }

    .krit-item .krit-nama {
        min-width: 0;
        flex: 1 1 auto;
    }

    .krit-item .krit-done {
        color: #31ce36;
    }

    .krit-item.active .krit-done {
        color: #fff;
    }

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
    // Pencarian daftar kriteria + gulir ke kriteria yang sedang dipilih
    (function() {
        var daftar = document.getElementById('list-kriteria');
        if (!daftar) return;
        var input = document.querySelector('.krit-filter');
        if (input) {
            input.addEventListener('input', function() {
                var q = input.value.trim().toLowerCase();
                var ada = 0;
                daftar.querySelectorAll('.krit-item').forEach(function(item) {
                    var cocok = q === '' || (item.getAttribute('data-text') || '').indexOf(q) !== -1;
                    item.style.setProperty('display', cocok ? '' : 'none', cocok ? '' : 'important');
                    if (cocok) ada++;
                });
                var kosong = daftar.querySelector('.krit-kosong');
                if (kosong) kosong.style.display = ada === 0 ? '' : 'none';
            });
        }
        var aktif = daftar.querySelector('.krit-item.active');
        if (aktif) daftar.scrollTop = aktif.offsetTop - (daftar.clientHeight / 2) + (aktif.offsetHeight / 2);
    })();

    function updateHiddenValue(pairNum) {
        var pair = $('[data-pair="' + pairNum + '"].comparison-pair');
        var selectedRadio = pair.find('.pair-radio:checked').val();
        var intensity = parseInt(pair.find('.intensity-select').val());
        var hiddenInput = $('#hidden_' + pairNum);

        if (selectedRadio === 'left') {
            hiddenInput.val(intensity);
        } else {
            hiddenInput.val(1 / intensity);
        }

        updateRadioStyles(pair);
    }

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

    $(document).on('change', '.pair-radio', function() {
        var pairNum = $(this).data('pair');
        updateHiddenValue(pairNum);
    });

    $(document).on('change', '.intensity-select', function() {
        var pairNum = $(this).data('pair');
        updateHiddenValue(pairNum);
    });

    $(document).on('click', '.comparison-option', function() {
        var radio = $(this).find('.pair-radio');
        if (radio.is(':disabled') || $(this).closest('fieldset').is(':disabled')) return;
        radio.prop('checked', true).trigger('change');
    });

    // Toggle kunci/edit untuk form Perbandingan Sub Kriteria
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