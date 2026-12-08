<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);
$periode = $periode_aktif;

if (!$periode) {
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

$stmt = $pdo->prepare("SELECT * FROM data_desa WHERE periode_id = ?");
$stmt->execute([(int)$periode['id']]);
$data_desa = $stmt->fetch();

$stmt = $pdo->prepare("
    SELECT nama_pekerjaan, jumlah
    FROM data_desa_pekerjaan
    WHERE periode_id = ? AND jumlah > 0
    ORDER BY jumlah DESC, id ASC
");
$stmt->execute([(int)$periode['id']]);
$pekerjaan = $stmt->fetchAll();

include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Desa</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Data Desa</a></li>
      </ul>
    </div>

    <div class="card">
      <div class="card-header">
        <div>
          <h4 class="card-title mb-1">Ringkasan Data Desa</h4>
          <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
            <i class="fas fa-calendar-check me-1"></i><?= htmlspecialchars($periode['nama']) ?>
          </span>
        </div>
      </div>
      <div class="card-body">
        <?php if (!$data_desa): ?>
          <div class="alert alert-info mb-0">
            <i class="fas fa-info-circle me-1"></i>
            Data desa untuk periode ini belum tersedia. Silakan informasikan ke admin.
          </div>
        <?php else: ?>
          <div class="alert alert-info">
            <i class="fas fa-eye me-1"></i>
            Ringkasan ini hanya untuk dilihat. Nilai dapat berasal dari data penduduk atau input periode sebelumnya.
          </div>
          <div class="row">
            <div class="col-sm-6 col-lg-3">
              <div class="card card-stats card-round">
                <div class="card-body">
                  <p class="card-category">Jumlah Penduduk</p>
                  <h4 class="card-title"><?= number_format((int)$data_desa['jumlah_penduduk'], 0, ',', '.') ?> jiwa</h4>
                </div>
              </div>
            </div>
            <div class="col-sm-6 col-lg-3">
              <div class="card card-stats card-round">
                <div class="card-body">
                  <p class="card-category">Jumlah KK</p>
                  <h4 class="card-title"><?= number_format((int)$data_desa['jumlah_kk'], 0, ',', '.') ?> KK</h4>
                </div>
              </div>
            </div>
            <div class="col-sm-6 col-lg-3">
              <div class="card card-stats card-round">
                <div class="card-body">
                  <p class="card-category">Penduduk Bermata Pencaharian</p>
                  <h4 class="card-title"><?= number_format((int)($data_desa['total_pelaku_ekonomi'] ?? 0), 0, ',', '.') ?> jiwa</h4>
                </div>
              </div>
            </div>
            <div class="col-sm-6 col-lg-3">
              <div class="card card-stats card-round">
                <div class="card-body">
                  <p class="card-category">Total Anggaran Desa</p>
                  <h4 class="card-title">Rp <?= number_format((float)$data_desa['total_anggaran'], 0, ',', '.') ?></h4>
                </div>
              </div>
            </div>
          </div>

          <h5 class="fw-bold mt-4"><i class="fas fa-briefcase me-2"></i>Rincian Mata Pencaharian</h5>
          <?php if (empty($pekerjaan)): ?>
            <p class="text-muted mb-0">Belum ada rincian mata pencaharian untuk periode ini.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-bordered table-striped">
                <thead class="thead-light">
                  <tr>
                    <th>No</th>
                    <th>Mata Pencaharian</th>
                    <th class="text-end">Jumlah (Jiwa)</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($pekerjaan as $i => $p): ?>
                    <tr>
                      <td><?= $i + 1 ?></td>
                      <td><?= htmlspecialchars($p['nama_pekerjaan']) ?></td>
                      <td class="text-end"><?= number_format((int)$p['jumlah'], 0, ',', '.') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>