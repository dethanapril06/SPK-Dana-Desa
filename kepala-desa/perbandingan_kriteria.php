<?php
require_once  __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);

if (!$periode_aktif) {
    include __DIR__ . '/../layouts/header-kepala-desa.php';
    ?>
    <div class="container">
        <div class="page-inner">
            <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
                <div class="text-center">
                    <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
                    <h4 class="fw-bold">Belum Ada Periode</h4>
                    <p class="text-muted mb-4">Silakan informasikan kepada admin agar membuat periode terlebih dahulu.</p>
                </div>
            </div>
        </div>
    </div>
    <?php
    include  __DIR__ . '/../layouts/footer-kepala-desa.php';
    exit;
}

$periode_id = $periode_aktif['id'];

// ======== FETCH KRITERIA (periode tampilan) ========
$stmt_kriteria = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_kriteria->execute([$periode_id]);
$kriteria = $stmt_kriteria->fetchAll();
$n = count($kriteria);

// ======== LOAD DATA UNTUK TAMPILAN ========
// Ambil perbandingan existing hanya dari periode tampilan.
$existing = [];
$stmt_existing = $pdo->prepare("SELECT * FROM perbandingan_kriteria WHERE periode_id = ?");
$stmt_existing->execute([$periode_id]);
$pairs = $stmt_existing->fetchAll();

foreach ($pairs as $p) {
    $existing[$p['kriteria_id_1'] . '_' . $p['kriteria_id_2']] = floatval($p['nilai']);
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
    $lambda_max = 0;
    for ($j = 0; $j < $n; $j++) {
        $lambda_max += $col_sum[$j] * $bobot[$j];
    }

    $RI_table = [0, 0, 0, 0.58, 0.90, 1.12, 1.24, 1.32, 1.41, 1.45, 1.49, 1.51, 1.53, 1.56, 1.57, 1.59];
    $CI = ($lambda_max - $n) / ($n - 1);
    $RI = isset($RI_table[$n]) ? $RI_table[$n] : 1.59;
    $CR = ($RI > 0) ? $CI / $RI : 0;
}

// Include Header Kepala Desa
include  __DIR__ . '/../layouts/header-kepala-desa.php';
?>

      <div class="container">
        <div class="page-inner">
          <div class="page-header">
            <h3 class="fw-bold mb-3">Hasil Perbandingan Kriteria</h3>
            <ul class="breadcrumbs mb-3">
              <li class="nav-home">
                <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
              </li>
              <li class="separator"><i class="icon-arrow-right"></i></li>
              <li class="nav-item"><a href="#">Perbandingan Kriteria</a></li>
            </ul>
          </div>

          <?php if ($n < 2): ?>
          <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            Data kriteria untuk periode ini belum cukup (minimal 2 kriteria).
          </div>
          <?php elseif (!$has_data): ?>
          <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            Admin belum melakukan perhitungan perbandingan kriteria untuk periode <strong><?= htmlspecialchars($periode_aktif['nama']) ?></strong>.
          </div>
          <?php else: ?>

          <!-- Hasil Perhitungan -->
          <div class="row">
            <div class="col-md-8">
              <div class="card">
                <div class="card-header">
                  <div class="d-flex align-items-center">
                    <h4 class="card-title mb-0">Hasil Bobot Kriteria</h4>
                    <span class="badge bg-success rounded-pill ms-3" style="font-size: 0.75rem;">
                      <i class="fas fa-calendar-check me-1"></i>
                      <?= htmlspecialchars($periode_aktif['nama']) ?>
                    </span>
                  </div>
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
                          <td class="text-center"><?= formatAngkaRapi($bobot[$i], 6) ?></td>
                          <td class="text-center"><?= formatAngkaRapi($bobot[$i] * 100, 2) ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                      </tbody>
                      <tfoot>
                        <tr class="fw-bold">
                          <td colspan="3" class="text-end">Total</td>
                          <td class="text-center"><?= formatAngkaRapi(array_sum($bobot), 6) ?></td>
                          <td class="text-center"><?= formatAngkaRapi(array_sum($bobot) * 100, 2) ?>%</td>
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
                      <td class="fw-bold"><?= formatAngkaRapi($lambda_max, 4) ?></td>
                    </tr>
                    <tr>
                      <td>Consistency Index (CI)</td>
                      <td class="fw-bold"><?= formatAngkaRapi($CI, 4) ?></td>
                    </tr>
                    <tr>
                      <td>Random Index (RI)</td>
                      <td class="fw-bold"><?= formatAngkaRapi($RI ?? 0, 2) ?></td>
                    </tr>
                    <tr>
                      <td>Consistency Ratio (CR)</td>
                      <td>
                        <?php if ($CR < 0.1 || $n <= 2): ?>
                          <span class="badge bg-success fs-6"><?= formatAngkaRapi($CR, 4) ?></span>
                          <br><small class="text-success fw-bold">✓ KONSISTEN</small>
                        <?php else: ?>
                          <span class="badge bg-danger fs-6"><?= formatAngkaRapi($CR, 4) ?></span>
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

        </div>
      </div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>