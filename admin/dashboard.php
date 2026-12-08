<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

// ======== AMBIL PERIODE AKTIF ========
$periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();

// Jika tidak ada periode aktif, tampilkan halaman peringatan
if (!$periode_aktif) {
  include __DIR__ . '/../layouts/header.php';
?>
  <div class="container">
    <div class="page-inner">
      <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
        <div class="text-center">
          <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
          <h4 class="fw-bold">Belum Ada Periode Aktif</h4>
          <p class="text-muted mb-4">Silakan buat atau aktifkan periode terlebih dahulu untuk mulai menggunakan sistem.</p>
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

// ======== STATISTIK DATA (scope periode aktif) ========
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

// Cek kelengkapan penilaian (scope periode aktif, hanya yang sudah mendapat skala)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM penilaian_alternatif WHERE periode_id = ? AND skala_id IS NOT NULL");
$stmt->execute([$periode_id]);
$total_penilaian = $stmt->fetchColumn();

$expected_penilaian  = $total_alternatif * $total_sub_kriteria;
$penilaian_persen    = ($expected_penilaian > 0) ? round(($total_penilaian / $expected_penilaian) * 100) : 0;

// Ambil hasil ranking periode aktif dengan menyertakan kolom bidang dan ranking per bidang
$stmt = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program, a.bidang
    FROM hasil h
    JOIN alternatif a ON h.alternatif_id = a.id
    WHERE h.periode_id = ?
    ORDER BY FIELD(a.bidang, 'pembangunan', 'pemberdayaan'), h.nilai_akhir DESC
");
$stmt->execute([$periode_id]);
$hasil_ranking_raw = $stmt->fetchAll();

// Susun ulang nomor ranking per bidang atau urutan gabungan
$hasil_ranking = [];
$ranking_pembangunan = 1;
$ranking_pemberdayaan = 1;

foreach ($hasil_ranking_raw as $r) {
  if ($r['bidang'] === 'pembangunan') {
    $r['ranking_bidang'] = $ranking_pembangunan++;
  } else {
    $r['ranking_bidang'] = $ranking_pemberdayaan++;
  }
  $hasil_ranking[] = $r;
}

// Waktu hitung terakhir periode aktif
$stmt = $pdo->prepare("SELECT MAX(created_at) FROM hasil WHERE periode_id = ?");
$stmt->execute([$periode_id]);
$latest_hitung = $stmt->fetchColumn();

// Cek status bobot kriteria (scope periode aktif)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM kriteria WHERE periode_id = ? AND bobot > 0");
$stmt->execute([$periode_id]);
$bobot_kriteria_done   = $stmt->fetchColumn();
$bobot_kriteria_status = ($total_kriteria > 0 && $bobot_kriteria_done == $total_kriteria);

// Cek status bobot sub kriteria (scope periode aktif)
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ? AND sk.bobot > 0
");
$stmt->execute([$periode_id]);
$bobot_sub_done   = $stmt->fetchColumn();
$bobot_sub_status = ($total_sub_kriteria > 0 && $bobot_sub_done == $total_sub_kriteria);

// Ambil daftar kriteria + bobot untuk chart (scope periode aktif)
$stmt = $pdo->prepare("SELECT kode, nama, bobot FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt->execute([$periode_id]);
$kriteria_list = $stmt->fetchAll();

// Daftar semua periode untuk dropdown switcher
$semua_periode = $pdo->query("SELECT id, nama, is_active FROM periode ORDER BY tahun DESC, nama DESC")->fetchAll();

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="d-flex align-items-left align-items-md-center flex-column flex-md-row pt-2 pb-4">
      <div>
        <h3 class="fw-bold mb-1">Dashboard</h3>
        <h6 class="op-7 mb-2">Sistem Pendukung Keputusan Dana Desa - Metode AHP</h6>
        <!-- Badge periode aktif -->
        <span class="badge bg-success rounded-pill px-3 py-1" style="font-size: 0.8rem;">
          <i class="fas fa-calendar-check me-1"></i>
          Periode Aktif: <?= htmlspecialchars($periode_aktif['nama']) ?>
        </span>
      </div>
      <div class="ms-md-auto py-2 py-md-0 d-flex align-items-center gap-2">
        <!-- Switcher periode -->
        <?php if (count($semua_periode) > 1): ?>
          <div class="dropdown">
            <button class="btn btn-outline-secondary btn-round btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
              <i class="fas fa-exchange-alt me-1"></i> Ganti Periode
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php foreach ($semua_periode as $p): ?>
                <li>
                  <a class="dropdown-item <?= $p['is_active'] ? 'fw-bold text-success' : '' ?>"
                    href="<?= BASE_URL ?>admin/periode_switch.php?id=<?= $p['id'] ?>">
                    <?php if ($p['is_active']): ?>
                      <i class="fas fa-check me-1 text-success"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($p['nama']) ?>
                  </a>
                </li>
              <?php endforeach; ?>
              <li>
                <hr class="dropdown-divider">
              </li>
              <li>
                <a class="dropdown-item" href="<?= BASE_URL ?>admin/periode.php">
                  <i class="fas fa-cog me-1"></i> Kelola Periode
                </a>
              </li>
            </ul>
          </div>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>admin/hasil.php" class="btn btn-primary btn-round">
          <i class="fas fa-calculator me-1"></i> Hitung AHP
        </a>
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

    <!-- Status Proses AHP -->
    <div class="row">
      <div class="col-md-4">
        <div class="card card-round">
          <div class="card-header">
            <div class="card-title">Status Proses AHP</div>
            <p class="card-category mb-0">
              <i class="fas fa-calendar-alt me-1"></i>
              <?= htmlspecialchars($periode_aktif['nama']) ?>
            </p>
          </div>
          <div class="card-body">
            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($total_kriteria > 0): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-secondary rounded-circle p-2"><i class="fas fa-minus"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Data Kriteria</span>
                <small class="text-muted d-block"><?= $total_kriteria ?> kriteria</small>
              </div>
              <a href="kriteria.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($total_sub_kriteria > 0): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-secondary rounded-circle p-2"><i class="fas fa-minus"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Data Sub Kriteria</span>
                <small class="text-muted d-block"><?= $total_sub_kriteria ?> sub kriteria</small>
              </div>
              <a href="sub_kriteria.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($total_alternatif >= 2): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-warning rounded-circle p-2"><i class="fas fa-exclamation"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Data Alternatif</span>
                <small class="text-muted d-block"><?= $total_alternatif ?> program (min. 2)</small>
              </div>
              <a href="alternatif.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($bobot_kriteria_status): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-warning rounded-circle p-2"><i class="fas fa-exclamation"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Perbandingan Kriteria</span>
                <small class="text-muted d-block"><?= $bobot_kriteria_done ?>/<?= $total_kriteria ?> bobot</small>
              </div>
              <a href="perbandingan_kriteria.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($bobot_sub_status): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-warning rounded-circle p-2"><i class="fas fa-exclamation"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Perbandingan Sub Kriteria</span>
                <small class="text-muted d-block"><?= $bobot_sub_done ?>/<?= $total_sub_kriteria ?> bobot</small>
              </div>
              <a href="perbandingan_sub_kriteria.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center mb-3">
              <div class="me-3">
                <?php if ($penilaian_persen == 100): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-warning rounded-circle p-2"><i class="fas fa-exclamation"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Penilaian Alternatif</span>
                <div class="progress mt-1" style="height: 6px;">
                  <div class="progress-bar bg-<?= $penilaian_persen == 100 ? 'success' : 'warning' ?>"
                    style="width: <?= $penilaian_persen ?>%"></div>
                </div>
                <small class="text-muted"><?= $total_penilaian ?>/<?= $expected_penilaian ?> (<?= $penilaian_persen ?>%)</small>
              </div>
              <a href="penilaian.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>

            <div class="d-flex align-items-center">
              <div class="me-3">
                <?php if ($latest_hitung): ?>
                  <span class="badge bg-success rounded-circle p-2"><i class="fas fa-check"></i></span>
                <?php else: ?>
                  <span class="badge bg-secondary rounded-circle p-2"><i class="fas fa-minus"></i></span>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <span>Hasil Perhitungan</span>
                <small class="text-muted d-block">
                  <?= $latest_hitung ? 'Terakhir: ' . date('d/m/Y H:i', strtotime($latest_hitung)) : 'Belum dihitung' ?>
                </small>
              </div>
              <a href="hasil.php" class="btn btn-sm btn-link"><i class="fas fa-arrow-right"></i></a>
            </div>
          </div>
        </div>
      </div>

      <!-- Bobot Kriteria Chart -->
      <div class="col-md-8">
        <?php if ($bobot_kriteria_status && count($kriteria_list) > 0): ?>
          <div class="card card-round">
            <div class="card-header">
              <div class="card-head-row">
                <div class="card-title">Bobot Kriteria</div>
                <a href="perbandingan_kriteria.php" class="btn btn-sm btn-label-primary btn-round">
                  <i class="fas fa-cog me-1"></i> Detail
                </a>
              </div>
            </div>
            <div class="card-body">
              <div class="chart-container" style="min-height: 300px;">
                <canvas id="bobotKriteriaChart"></canvas>
              </div>
            </div>
          </div>
        <?php else: ?>
          <div class="card card-round">
            <div class="card-header">
              <div class="card-title">Bobot Kriteria</div>
            </div>
            <div class="card-body text-center py-5">
              <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
              <p class="text-muted">Bobot kriteria belum dihitung.<br>Lakukan perbandingan kriteria terlebih dahulu.</p>
              <a href="perbandingan_kriteria.php" class="btn btn-primary btn-round btn-sm mt-2">
                <i class="fas fa-exchange-alt me-1"></i> Perbandingan Kriteria
              </a>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Tabel Ranking dengan Filter Bidang -->
    <div class="row">
      <div class="col-md-12">
        <div class="card card-round">
          <div class="card-header">
            <div class="card-head-row card-tools-still-right">
              <div>
                <h4 class="card-title">Hasil Ranking Program</h4>
                <p class="card-category mb-0">
                  <i class="fas fa-calendar-alt me-1"></i>
                  <?= htmlspecialchars($periode_aktif['nama']) ?>
                  <?php if ($latest_hitung): ?>
                    &nbsp;&bull;&nbsp; Perhitungan terakhir: <?= date('d F Y, H:i', strtotime($latest_hitung)) ?>
                  <?php endif; ?>
                </p>
              </div>
              <div class="card-tools d-flex align-items-center gap-2">
                <!-- Opsi Tombol Filter Bidang -->
                <div class="btn-group btn-group-sm" role="group" aria-label="Filter Bidang">
                  <button type="button" class="btn btn-outline-primary active" data-filter="semua">Semua Bidang</button>
                  <button type="button" class="btn btn-outline-primary" data-filter="pembangunan">Bidang 1 (Pembangunan)</button>
                  <button type="button" class="btn btn-outline-primary" data-filter="pemberdayaan">Bidang 2 (Pemberdayaan)</button>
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
                      $is_pembangunan = ($r['bidang'] === 'pembangunan');
                      $badge_bidang_class = $is_pembangunan ? 'bg-primary' : 'bg-success';
                      $nama_bidang = $is_pembangunan ? 'Pembangunan' : 'Pemberdayaan';

                      $rk_bidang = $r['ranking_bidang'];
                      if ($rk_bidang == 1)      $badge_class = 'bg-warning text-dark';
                      elseif ($rk_bidang == 2)  $badge_class = 'bg-info text-dark';
                      elseif ($rk_bidang == 3)  $badge_class = 'bg-secondary';
                      else                      $badge_class = 'bg-light text-dark border';
                    ?>
                      <tr data-bidang="<?= htmlspecialchars($r['bidang']) ?>">
                        <td class="text-center">
                          <span class="badge <?= $badge_class ?> rounded-pill px-3 py-2" style="font-size: 0.9rem;">
                            <?php if ($rk_bidang <= 3): ?>
                              <i class="fas fa-trophy me-1"></i>
                            <?php endif; ?>
                            #<?= $rk_bidang ?>
                          </span>
                        </td>
                        <td>
                          <span class="badge <?= $badge_bidang_class ?>"><?= $nama_bidang ?></span>
                        </td>
                        <td><strong><?= htmlspecialchars($r['kode']) ?></strong></td>
                        <td><?= htmlspecialchars($r['nama_program']) ?></td>
                        <td class="text-center"><strong><?= number_format($r['nilai_akhir'], 4) ?></strong></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

              <div class="alert alert-light border mt-3 mb-0">
                <i class="fas fa-info-circle text-primary me-2"></i>
                <strong>Catatan:</strong> Daftar ranking di atas dikelompokkan berurutan mulai dari <strong>Bidang Pembangunan (Peringkat 1 s.d. terakhir)</strong> diikuti oleh <strong>Bidang Pemberdayaan (Peringkat 1 s.d. terakhir)</strong>, serta dapat disaring menggunakan tombol pilihan bidang di sudut kanan atas tabel.
              </div>

            <?php else: ?>
              <div class="text-center py-5">
                <i class="fas fa-trophy fa-3x text-muted mb-3"></i>
                <h5 class="text-muted">Belum Ada Hasil Perhitungan</h5>
                <p class="text-muted">Silakan lengkapi data dan lakukan perhitungan AHP terlebih dahulu.</p>
                <a href="hasil.php" class="btn btn-primary btn-round mt-2">
                  <i class="fas fa-calculator me-1"></i> Mulai Perhitungan
                </a>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<!-- Script Filter Tabel & Chart -->
<script>
  $(document).ready(function() {
    // Logika Filter Tabel Berdasarkan Tombol Opsi Bidang
    $('.card-tools .btn-group button').on('click', function() {
      var filter = $(this).data('filter');

      // Ubah state active tombol
      $('.card-tools .btn-group button').removeClass('active');
      $(this).addClass('active');

      // Filter baris tabel
      $('#tabelRankingDashboard tbody tr').each(function() {
        var rowBidang = $(this).data('bidang');
        if (filter === 'semua' || rowBidang === filter) {
          $(this).show();
        } else {
          $(this).hide();
        }
      });
    });
  });
</script>

<?php if ($bobot_kriteria_status && count($kriteria_list) > 0): ?>
  <script src="<?= BASE_URL ?>assets/js/plugin/chart.js/chart.min.js"></script>
  <script>
    $(document).ready(function() {
      var ctx = document.getElementById('bobotKriteriaChart').getContext('2d');
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: <?= json_encode(array_map(function ($k) {
                    return $k['kode'] . ' - ' . $k['nama'];
                  }, $kriteria_list), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
          datasets: [{
            label: 'Bobot',
            data: <?= json_encode(array_map(function ($k) {
                    return round((float)$k['bobot'], 4);
                  }, $kriteria_list)) ?>,
            backgroundColor: [
              'rgba(21, 114, 232, 0.7)',
              'rgba(255, 193, 7, 0.7)',
              'rgba(49, 203, 158, 0.7)',
              'rgba(255, 54, 54, 0.7)',
              'rgba(72, 169, 254, 0.7)',
              'rgba(153, 102, 255, 0.7)',
              'rgba(255, 159, 64, 0.7)',
              'rgba(75, 192, 192, 0.7)'
            ],
            borderColor: [
              'rgba(21, 114, 232, 1)',
              'rgba(255, 193, 7, 1)',
              'rgba(49, 203, 158, 1)',
              'rgba(255, 54, 54, 1)',
              'rgba(72, 169, 254, 1)',
              'rgba(153, 102, 255, 1)',
              'rgba(255, 159, 64, 1)',
              'rgba(75, 192, 192, 1)'
            ],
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
          tooltips: {
            callbacks: {
              label: function(tooltipItem) {
                return 'Bobot: ' + (tooltipItem.yLabel * 100).toFixed(2) + '%';
              }
            }
          },
          scales: {
            yAxes: [{
              ticks: {
                beginAtZero: true,
                max: 1,
                callback: function(value) {
                  return (value * 100).toFixed(0) + '%';
                }
              },
              gridLines: {
                drawBorder: false
              }
            }],
            xAxes: [{
              ticks: {
                autoSkip: false,
                maxRotation: 45,
                minRotation: 45,
                fontSize: 11
              },
              gridLines: {
                display: false
              }
            }]
          }
        }
      });
    });
  </script>
<?php endif; ?>