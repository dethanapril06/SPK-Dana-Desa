<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);

// Jika belum ada periode, tampilkan halaman peringatan.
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
  include __DIR__ . '/../layouts/footer-kepala-desa.php';
  exit;
}

$periode_id = $periode_aktif['id'];

// ======== STATISTIK DATA (periode tampilan) ========
$stmt = $pdo->prepare("SELECT COUNT(*) FROM kriteria WHERE periode_id = ?");
$stmt->execute([$periode_id]);
$total_kriteria = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ?
");
$stmt->execute([$periode_id]);
$total_sub_kriteria = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM alternatif WHERE periode_id = ?");
$stmt->execute([$periode_id]);
$total_alternatif = $stmt->fetchColumn();

// Cek kelengkapan penilaian pada periode tampilan (hanya yang sudah mendapat skala).
$stmt = $pdo->prepare("SELECT COUNT(*) FROM penilaian_alternatif WHERE periode_id = ? AND skala_id IS NOT NULL");
$stmt->execute([$periode_id]);
$total_penilaian = $stmt->fetchColumn();

$expected_penilaian  = $total_alternatif * $total_sub_kriteria;
$penilaian_persen    = ($expected_penilaian > 0) ? round(($total_penilaian / $expected_penilaian) * 100) : 0;

// Ambil hasil ranking periode tampilan, dengan peringkat terpisah untuk tiap bidang.
$stmt = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program, a.bidang
    FROM hasil h
    JOIN alternatif a ON h.alternatif_id = a.id
    WHERE h.periode_id = ?
    ORDER BY FIELD(a.bidang, 'pembangunan', 'pemberdayaan'), h.ranking ASC
");
$stmt->execute([$periode_id]);
$hasil_ranking = $stmt->fetchAll();

// Waktu hitung terakhir pada periode tampilan.
$stmt = $pdo->prepare("SELECT MAX(created_at) FROM hasil WHERE periode_id = ?");
$stmt->execute([$periode_id]);
$latest_hitung = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM kriteria WHERE periode_id = ? AND bobot > 0");
$stmt->execute([$periode_id]);
$bobot_kriteria_done = (int)$stmt->fetchColumn();
$bobot_kriteria_status = $total_kriteria > 0 && $bobot_kriteria_done === (int)$total_kriteria;

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ? AND sk.bobot > 0
");
$stmt->execute([$periode_id]);
$bobot_sub_done = (int)$stmt->fetchColumn();
$bobot_sub_status = $total_sub_kriteria > 0 && $bobot_sub_done === (int)$total_sub_kriteria;

$ranking_pembangunan = array_values(array_filter($hasil_ranking, fn($r) => $r['bidang'] === 'pembangunan'));
$ranking_pemberdayaan = array_values(array_filter($hasil_ranking, fn($r) => $r['bidang'] === 'pemberdayaan'));

$stmt = $pdo->prepare("SELECT kode, nama, bobot FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt->execute([$periode_id]);
$kriteria_list = $stmt->fetchAll();

// Include Header
include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="d-flex align-items-left align-items-md-center flex-column flex-md-row pt-2 pb-4">
      <div>
        <h3 class="fw-bold mb-1">Dashboard</h3>
        <h6 class="op-7 mb-2">Sistem Pendukung Keputusan Prioritas Program Pembangunan Desa - Metode AHP</h6>
        <!-- Badge periode tampilan -->
        <span class="badge bg-success rounded-pill px-3 py-1" style="font-size: 0.8rem;">
          <i class="fas fa-calendar-check me-1"></i>
          Periode Tampilan: <?= htmlspecialchars($periode_aktif['nama']) ?>
        </span>
      </div>
    </div>

    <!-- Stat Cards -->
    <div class="row">
      <div class="col-sm-6 col-md-3">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon">
                <div class="icon-big text-center icon-primary bubble-shadow-small">
                  <i class="fas fa-list-ol"></i>
                </div>
              </div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers">
                  <p class="card-category">Kriteria</p>
                  <h4 class="card-title"><?= $total_kriteria ?></h4>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-md-3">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon">
                <div class="icon-big text-center icon-info bubble-shadow-small">
                  <i class="fas fa-list-ul"></i>
                </div>
              </div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers">
                  <p class="card-category">Sub Kriteria</p>
                  <h4 class="card-title"><?= $total_sub_kriteria ?></h4>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-md-3">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon">
                <div class="icon-big text-center icon-success bubble-shadow-small">
                  <i class="fas fa-project-diagram"></i>
                </div>
              </div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers">
                  <p class="card-category">Program</p>
                  <h4 class="card-title"><?= $total_alternatif ?></h4>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-md-3">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon">
                <div class="icon-big text-center icon-secondary bubble-shadow-small">
                  <i class="fas fa-clipboard-check"></i>
                </div>
              </div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers">
                  <p class="card-category">Penilaian</p>
                  <h4 class="card-title"><?= $penilaian_persen ?>%</h4>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="row">
      <div class="col-md-12">
        <div class="card card-round">
          <div class="card-header">
            <h4 class="card-title">Status Proses AHP</h4>
            <p class="card-category mb-0"><?= htmlspecialchars($periode_aktif['nama']) ?></p>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/kriteria.php">
                  <span class="badge bg-<?= $total_kriteria > 0 ? 'success' : 'secondary' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $total_kriteria > 0 ? 'check' : 'minus' ?>"></i>
                  </span>
                  <span>Data Kriteria<small class="text-muted d-block"><?= (int)$total_kriteria ?> kriteria</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/sub_kriteria.php">
                  <span class="badge bg-<?= $total_sub_kriteria > 0 ? 'success' : 'secondary' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $total_sub_kriteria > 0 ? 'check' : 'minus' ?>"></i>
                  </span>
                  <span>Data Sub Kriteria<small class="text-muted d-block"><?= (int)$total_sub_kriteria ?> sub kriteria</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/alternatif.php">
                  <span class="badge bg-<?= $total_alternatif >= 2 ? 'success' : 'warning' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $total_alternatif >= 2 ? 'check' : 'exclamation' ?>"></i>
                  </span>
                  <span>Data Alternatif<small class="text-muted d-block"><?= (int)$total_alternatif ?> program</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/perbandingan_kriteria.php">
                  <span class="badge bg-<?= $bobot_kriteria_status ? 'success' : 'warning' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $bobot_kriteria_status ? 'check' : 'exclamation' ?>"></i>
                  </span>
                  <span>Bobot Kriteria<small class="text-muted d-block"><?= $bobot_kriteria_done ?>/<?= (int)$total_kriteria ?> dihitung</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/perbandingan_sub_kriteria.php">
                  <span class="badge bg-<?= $bobot_sub_status ? 'success' : 'warning' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $bobot_sub_status ? 'check' : 'exclamation' ?>"></i>
                  </span>
                  <span>Bobot Sub Kriteria<small class="text-muted d-block"><?= $bobot_sub_done ?>/<?= (int)$total_sub_kriteria ?> dihitung</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/penilaian.php">
                  <span class="badge bg-<?= $penilaian_persen == 100 ? 'success' : 'warning' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $penilaian_persen == 100 ? 'check' : 'exclamation' ?>"></i>
                  </span>
                  <span>Penilaian Alternatif<small class="text-muted d-block"><?= (int)$total_penilaian ?>/<?= (int)$expected_penilaian ?> (<?= $penilaian_persen ?>%)</small></span>
                </a>
              </div>
              <div class="col-sm-6 col-lg-3">
                <a class="d-flex align-items-center text-decoration-none" href="<?= BASE_URL ?>kepala-desa/hasil.php">
                  <span class="badge bg-<?= $latest_hitung ? 'success' : 'secondary' ?> rounded-circle p-2 me-2">
                    <i class="fas fa-<?= $latest_hitung ? 'check' : 'minus' ?>"></i>
                  </span>
                  <span>Hasil Perhitungan<small class="text-muted d-block"><?= $latest_hitung ? date('d/m/Y H:i', strtotime($latest_hitung)) : 'Belum dihitung' ?></small></span>
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <?php if ($bobot_kriteria_status && count($kriteria_list) > 0): ?>
      <div class="card card-round">
        <div class="card-header">
          <div class="card-title">Bobot Kriteria</div>
        </div>
        <div class="card-body">
          <div class="chart-container" style="min-height: 300px;">
            <canvas id="bobotKriteriaChart" aria-label="Grafik bobot kriteria" role="img"></canvas>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <!-- Tabel Ranking per Bidang -->
    <div class="row">
      <div class="col-md-12">
        <div class="card card-round">
          <div class="card-header">
            <div class="card-head-row card-tools-still-right">
              <div>
                <h4 class="card-title">Hasil Ranking Program per Bidang</h4>
                <p class="card-category mb-0">
                  <i class="fas fa-calendar-alt me-1"></i>
                  <?= htmlspecialchars($periode_aktif['nama']) ?>
                  <?php if ($latest_hitung): ?>
                    &nbsp;&bull;&nbsp; Perhitungan terakhir: <?= date('d F Y, H:i', strtotime($latest_hitung)) ?>
                  <?php endif; ?>
                </p>
              </div>
              <div class="card-tools d-flex align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Filter bidang ranking">
                  <button type="button" class="btn btn-outline-primary active" data-filter="semua">Semua Bidang</button>
                  <button type="button" class="btn btn-outline-primary" data-filter="pembangunan">Pembangunan</button>
                  <button type="button" class="btn btn-outline-primary" data-filter="pemberdayaan">Pemberdayaan</button>
                </div>
                <a href="hasil.php" class="btn btn-sm btn-label-info btn-round">
                  <span class="btn-label"><i class="fas fa-eye"></i></span>
                  Detail Lengkap
                </a>
              </div>
            </div>
          </div>
          <div class="card-body">
            <?php if (count($hasil_ranking) > 0): ?>
              <!-- Full Table -->
              <div class="table-responsive">
                <table class="table table-hover align-items-center mb-0" id="tabelRankingDashboard">
                  <thead class="thead-light">
                    <tr>
                      <th class="text-center" style="width: 80px;">Ranking</th>
                      <th>Bidang</th>
                      <th>Kode</th>
                      <th>Nama Program</th>
                      <th class="text-center">Nilai Akhir</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($hasil_ranking as $r):
                      $is_pembangunan = $r['bidang'] === 'pembangunan';
                      $bidang_label = $is_pembangunan ? 'Pembangunan' : 'Pemberdayaan';
                      $badge_bidang = $is_pembangunan ? 'bg-primary' : 'bg-success';
                      if ($r['ranking'] == 1)      $badge_class = 'bg-warning text-dark';
                      elseif ($r['ranking'] == 2)  $badge_class = 'bg-info text-dark';
                      elseif ($r['ranking'] == 3)  $badge_class = 'bg-secondary';
                      else                          $badge_class = 'bg-light text-dark border';
                    ?>
                      <tr data-bidang="<?= htmlspecialchars($r['bidang']) ?>">
                        <td class="text-center">
                          <span class="badge <?= $badge_class ?> rounded-pill px-3 py-2" style="font-size: 0.9rem;">
                            <?php if ($r['ranking'] == 1): ?>
                              <i class="fas fa-trophy me-1"></i>
                            <?php endif; ?>
                            #<?= $r['ranking'] ?>
                          </span>
                        </td>
                        <td><span class="badge <?= $badge_bidang ?>"><?= $bidang_label ?></span></td>
                        <td><strong><?= htmlspecialchars($r['kode']) ?></strong></td>
                        <td><?= htmlspecialchars($r['nama_program']) ?></td>
                        <td class="text-center"><strong><?= formatAngkaRapi($r['nilai_akhir'], 4) ?></strong></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

              <?php foreach (
                [
                  ['label' => 'Pembangunan Desa', 'ranking' => $ranking_pembangunan],
                  ['label' => 'Pemberdayaan Masyarakat', 'ranking' => $ranking_pemberdayaan],
                ] as $rekomendasi
              ): ?>
                <?php if (!empty($rekomendasi['ranking'])): $top = $rekomendasi['ranking'][0]; ?>
                  <div class="alert alert-light border mt-3 mb-0">
                    <i class="fas fa-info-circle text-primary me-2"></i>
                    <strong>Rekomendasi <?= htmlspecialchars($rekomendasi['label']) ?>:</strong>
                    <strong><?= htmlspecialchars($top['nama_program']) ?></strong> (<?= htmlspecialchars($top['kode']) ?>)
                    dengan nilai <?= formatAngkaRapi($top['nilai_akhir'], 4) ?>.
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>

            <?php else: ?>
              <div class="text-center py-5">
                <i class="fas fa-trophy fa-3x text-muted mb-3"></i>
                <h5 class="text-muted">Belum Ada Hasil Perhitungan</h5>
                <p class="text-muted">Silakan mengonfirmasikan ke admin untuk melakukan perhitungan AHP terlebih dahulu.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>

<?php if ($bobot_kriteria_status && count($kriteria_list) > 0): ?>
  <script src="<?= BASE_URL ?>assets/js/plugin/chart.js/chart.min.js"></script>
  <script>
    (function() {
      var canvas = document.getElementById('bobotKriteriaChart');
      var chartData = <?= json_encode([
                        'labels' => array_map(function ($k) {
                          return $k['kode'] . ' - ' . $k['nama'];
                        }, $kriteria_list),
                        'values' => array_map(function ($k) {
                          return (float)$k['bobot'];
                        }, $kriteria_list),
                      ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
      new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels: chartData.labels,
          datasets: [{
            label: 'Bobot',
            data: chartData.values,
            backgroundColor: 'rgba(21, 114, 232, 0.7)',
            borderColor: 'rgba(21, 114, 232, 1)',
            borderWidth: 2,
            borderRadius: 5
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          legend: {
            display: false
          },
          scales: {
            yAxes: [{
              ticks: {
                beginAtZero: true,
                max: 1,
                callback: function(value) {
                  return (value * 100).toFixed(0) + '%';
                }
              }
            }],
            xAxes: [{
              ticks: {
                autoSkip: false,
                maxRotation: 45,
                minRotation: 45
              }
            }]
          }
        }
      });
    })();
  </script>
<?php endif; ?>

<script>
  document.querySelectorAll('[data-filter]').forEach(function(button) {
    button.addEventListener('click', function() {
      var filter = this.dataset.filter;
      document.querySelectorAll('[data-filter]').forEach(function(item) {
        item.classList.toggle('active', item === button);
      });
      document.querySelectorAll('#tabelRankingDashboard tbody tr').forEach(function(row) {
        row.hidden = filter !== 'semua' && row.dataset.bidang !== filter;
      });
    });
  });
</script>