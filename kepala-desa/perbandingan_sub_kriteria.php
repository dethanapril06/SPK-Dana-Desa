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
$kriteria_list = $stmt_kriteria->fetchAll();

// Pilih hanya kriteria yang termasuk periode tampilan; detail menunggu pilihan pengguna.
$requested_kriteria_id = isset($_GET['kriteria_id']) && is_scalar($_GET['kriteria_id'])
    ? (int)$_GET['kriteria_id']
    : 0;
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
$lambda_max = 0; $CI = 0; $CR = 0; $RI = 0;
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

// Status perbandingan tiap kriteria pada periode yang sedang dilihat.
$kriteria_punya_data = [];
if ($kriteria_list) {
    $stmt_ada = $pdo->prepare(
        'SELECT DISTINCT psk.kriteria_id
         FROM perbandingan_sub_kriteria psk
         JOIN kriteria k ON k.id = psk.kriteria_id
         WHERE k.periode_id = ?'
    );
    $stmt_ada->execute([$periode_id]);
    foreach ($stmt_ada->fetchAll(PDO::FETCH_COLUMN) as $kid) {
        $kriteria_punya_data[$kid] = true;
    }
}

function kepalaDesaRenderDaftarKriteria(array $items, int $activeId, array $punyaData): void
{
    if (!$items) {
        return;
    }

    $baseUrl = BASE_URL . 'kepala-desa/perbandingan_sub_kriteria.php';
    echo '<div class="krit-picker">';
    if (count($items) > 5) {
        echo '<div class="input-group input-group-sm mb-2">'
            . '<span class="input-group-text"><i class="fas fa-search"></i></span>'
            . '<input type="text" class="form-control krit-filter" placeholder="Cari kode atau nama kriteria..." autocomplete="off">'
            . '<span class="input-group-text text-muted">' . count($items) . ' kriteria</span>'
            . '</div>';
    }
    echo '<div class="list-group krit-scroll" id="list-kriteria">';
    foreach ($items as $item) {
        $id = (int)$item['id'];
        $active = $id === $activeId;
        $href = $active ? $baseUrl : $baseUrl . '?kriteria_id=' . $id;
        $status = !empty($punyaData[$id])
            ? '<i class="fas fa-check-circle krit-done" title="Sudah ada perbandingan"></i>'
            : '';
        $text = mb_strtolower($item['kode'] . ' ' . $item['nama'], 'UTF-8');
        $codeClass = $active ? 'bg-white text-primary' : 'bg-primary';

        echo '<a href="' . $href . '" class="list-group-item list-group-item-action krit-item'
            . ($active ? ' active' : '') . '" data-text="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '">'
            . '<span class="badge ' . $codeClass . ' me-2">' . htmlspecialchars($item['kode'], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="krit-nama text-truncate">' . htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="ms-auto ps-2 flex-shrink-0">' . $status . '</span></a>';
    }
    echo '<div class="krit-kosong text-muted small text-center py-3" style="display:none;">Tidak ada kriteria yang cocok.</div>';
    echo '</div></div>';
}

// Include Header Kepala Desa
include  __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<style>
  .krit-scroll {
    --krit-row-h: 46px;
    max-height: calc(var(--krit-row-h) * 5);
    overflow-y: auto;
    border: 1px solid rgba(0, 0, 0, .125);
    border-radius: .5rem;
  }
  .krit-scroll .krit-item { display: flex; align-items: center; min-height: var(--krit-row-h); border-left: 0; border-right: 0; border-radius: 0; }
  .krit-item .krit-nama { min-width: 0; flex: 1 1 auto; }
  .krit-item .krit-done { color: #31ce36; }
  .krit-item.active .krit-done { color: #fff; }
</style>

      <div class="container">
        <div class="page-inner">
          <div class="page-header">
            <h3 class="fw-bold mb-3">Hasil Perbandingan Sub Kriteria</h3>
            <ul class="breadcrumbs mb-3">
              <li class="nav-home">
                <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
              </li>
              <li class="separator"><i class="icon-arrow-right"></i></li>
              <li class="nav-item"><a href="#">Perbandingan Sub Kriteria</a></li>
            </ul>
          </div>

          <?php if (empty($kriteria_list)): ?>
          <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            Data kriteria untuk periode ini belum ada.
          </div>
          <?php else: ?>

          <div class="card">
            <div class="card-header">
              <h4 class="card-title">Keterangan Skala Saaty</h4>
            </div>
            <div class="card-body py-2">
              <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                  <thead class="thead-light">
                    <tr><th class="text-center" style="width:80px">Nilai</th><th>Keterangan</th></tr>
                  </thead>
                  <tbody>
                    <tr><td class="text-center fw-bold">1</td><td>Kedua elemen sama pentingnya</td></tr>
                    <tr><td class="text-center fw-bold">3</td><td>Elemen yang satu sedikit lebih penting dari elemen lainnya</td></tr>
                    <tr><td class="text-center fw-bold">5</td><td>Elemen yang satu lebih penting dari elemen lainnya</td></tr>
                    <tr><td class="text-center fw-bold">7</td><td>Satu elemen jelas lebih mutlak penting dari elemen lainnya</td></tr>
                    <tr><td class="text-center fw-bold">9</td><td>Satu elemen mutlak penting dari elemen lainnya</td></tr>
                    <tr><td class="text-center fw-bold">2, 4, 6, 8</td><td>Nilai antara dua nilai pertimbangan yang berdekatan</td></tr>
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
              <?php kepalaDesaRenderDaftarKriteria($kriteria_list, $aktif_kriteria_id, $kriteria_punya_data); ?>
              <?php if (!$aktif_kriteria): ?>
                <p class="text-muted small mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>Pilih kriteria untuk melihat perbandingan dan hasil perhitungannya.</p>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($aktif_kriteria && $n < 2): ?>
          <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            Kriteria <b><?= htmlspecialchars($aktif_kriteria['kode'] ?? '') ?> - <?= htmlspecialchars($aktif_kriteria['nama'] ?? '') ?></b>
            memiliki <?= $n ?> sub-kriteria. Diperlukan minimal 2 sub-kriteria untuk perbandingan.
          </div>
          <?php elseif ($aktif_kriteria && !$has_data): ?>
          <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            Admin belum melakukan perhitungan perbandingan sub-kriteria untuk <strong><?= htmlspecialchars($aktif_kriteria['nama']) ?></strong> pada periode ini.
          </div>
          <?php elseif ($aktif_kriteria): ?>

          <!-- Hasil Perhitungan -->
          <div class="row">
            <div class="col-12">
              <div class="card">
                <div class="card-header">
                  <h4 class="card-title">Pratinjau Matriks Perbandingan — <?= htmlspecialchars($aktif_kriteria['kode']) ?></h4>
                </div>
                <div class="card-body">
                  <div class="table-responsive">
                    <table class="table table-bordered table-hover text-center">
                      <thead class="thead-light">
                        <tr>
                          <th>Sub Kriteria</th>
                          <?php foreach ($sub_kriteria as $sk): ?>
                            <th><span class="badge bg-info"><?= htmlspecialchars($sk['kode']) ?></span><br><small><?= htmlspecialchars($sk['nama']) ?></small></th>
                          <?php endforeach; ?>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($sub_kriteria as $i => $sk): ?>
                          <tr>
                            <th class="text-start"><span class="badge bg-info me-1"><?= htmlspecialchars($sk['kode']) ?></span><?= htmlspecialchars($sk['nama']) ?></th>
                            <?php foreach ($sub_kriteria as $j => $unused): ?>
                              <td class="<?= $i === $j ? 'table-light fw-bold' : '' ?>"><?= formatAngkaRapi((float)$matrix[$i][$j], 4, ',', '.') ?></td>
                            <?php endforeach; ?>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <small class="text-muted">Nilai berpasangan dibaca sebagai matriks resiprokal; nilai diagonal selalu 1.</small>
                </div>
              </div>
            </div>
            <div class="col-md-8">
              <div class="card">
                <div class="card-header">
                  <h4 class="card-title">Bobot Sub Kriteria — <?= htmlspecialchars($aktif_kriteria['kode']) ?></h4>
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
                      <td>Jumlah Sub Kriteria (n)</td>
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
                      <td class="fw-bold"><?= formatAngkaRapi($RI, 2) ?></td>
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

          <?php endif; ?>

        </div>
      </div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>

<script>
(function () {
  var daftar = document.getElementById('list-kriteria');
  if (!daftar) return;
  var input = document.querySelector('.krit-filter');
  if (input) {
    input.addEventListener('input', function () {
      var query = input.value.trim().toLowerCase();
      var visible = 0;
      daftar.querySelectorAll('.krit-item').forEach(function (item) {
        var matches = query === '' || (item.getAttribute('data-text') || '').indexOf(query) !== -1;
        item.style.setProperty('display', matches ? '' : 'none', matches ? '' : 'important');
        if (matches) visible++;
      });
      var empty = daftar.querySelector('.krit-kosong');
      if (empty) empty.style.display = visible === 0 ? '' : 'none';
    });
  }
  var active = daftar.querySelector('.krit-item.active');
  if (active) daftar.scrollTop = active.offsetTop - (daftar.clientHeight / 2) + (active.offsetHeight / 2);
})();
</script>