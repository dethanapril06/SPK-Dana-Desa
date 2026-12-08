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
$stmt = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt->execute([$periode_id]);
$kriteria = $stmt->fetchAll();

// Include Header
include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

  <div class="container">
    <div class="page-inner">
      <div class="page-header">
        <h3 class="fw-bold mb-3">Data Kriteria</h3>
        <ul class="breadcrumbs mb-3">
          <li class="nav-home">
            <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
          </li>
          <li class="separator"><i class="icon-arrow-right"></i></li>
          <li class="nav-item"><a href="#">Kriteria</a></li>
        </ul>
      </div>

      <div class="row">
        <div class="col-md-12">
          <div class="card">
            <div class="card-header">
              <div class="d-flex align-items-center">
                <div>
                  <h4 class="card-title mb-1">Daftar Kriteria</h4>
                  <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
                    <i class="fas fa-calendar-check me-1"></i>
                    <?= htmlspecialchars($periode_aktif['nama']) ?>
                  </span>
                </div>
              </div>
            </div>
            <div class="card-body">
              <div class="table-responsive">
                <table id="tabelKriteria" class="display table table-striped table-hover">
                  <thead>
                    <tr>
                      <th>No</th>
                      <th>Kode</th>
                      <th>Nama Kriteria</th>
                      <th>Keterangan</th>
                      <th>Bobot</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($kriteria as $i => $k): ?>
                    <tr>
                      <td><?= $i + 1 ?></td>
                      <td><span class="badge bg-primary"><?= htmlspecialchars($k['kode']) ?></span></td>
                      <td><?= htmlspecialchars($k['nama']) ?></td>
                      <td><?= htmlspecialchars($k['keterangan'] ?? '-') ?></td>
                      <td>
                        <?= $k['bobot'] > 0
                            ? formatAngkaRapi($k['bobot'], 4)
                            : '<span class="text-muted">Belum dihitung</span>' ?>
                      </td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>