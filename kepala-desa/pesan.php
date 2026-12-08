<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);

$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}

$where = '';
if ($filter === 'unread') {
    $where = 'WHERE is_read = 0';
} elseif ($filter === 'read') {
    $where = 'WHERE is_read = 1';
}

$pesan_list = $pdo->query("SELECT * FROM pesan $where ORDER BY created_at DESC")->fetchAll();
$unread_count = (int)$pdo->query("SELECT COUNT(*) FROM pesan WHERE is_read = 0")->fetchColumn();
$total_count = (int)$pdo->query("SELECT COUNT(*) FROM pesan")->fetchColumn();

include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Pesan & Pengaduan</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Pesan & Pengaduan</a></li>
      </ul>
    </div>

    <div class="row">
      <div class="col-sm-6 col-md-4">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon"><div class="icon-big text-center icon-primary bubble-shadow-small"><i class="fas fa-envelope"></i></div></div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers"><p class="card-category">Total Pesan</p><h4 class="card-title"><?= $total_count ?></h4></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-md-4">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon"><div class="icon-big text-center icon-warning bubble-shadow-small"><i class="fas fa-envelope-open"></i></div></div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers"><p class="card-category">Belum Dibaca</p><h4 class="card-title"><?= $unread_count ?></h4></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-md-4">
        <div class="card card-stats card-round">
          <div class="card-body">
            <div class="row align-items-center">
              <div class="col-icon"><div class="icon-big text-center icon-success bubble-shadow-small"><i class="fas fa-check-circle"></i></div></div>
              <div class="col col-stats ms-3 ms-sm-0">
                <div class="numbers"><p class="card-category">Sudah Dibaca</p><h4 class="card-title"><?= $total_count - $unread_count ?></h4></div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h4 class="card-title mb-0">Daftar Pesan</h4>
          <div class="btn-group" role="group" aria-label="Filter pesan">
            <a href="<?= BASE_URL ?>kepala-desa/pesan.php?filter=all" class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">Semua</a>
            <a href="<?= BASE_URL ?>kepala-desa/pesan.php?filter=unread" class="btn btn-sm <?= $filter === 'unread' ? 'btn-warning' : 'btn-outline-warning' ?>">Belum Dibaca</a>
            <a href="<?= BASE_URL ?>kepala-desa/pesan.php?filter=read" class="btn btn-sm <?= $filter === 'read' ? 'btn-success' : 'btn-outline-success' ?>">Sudah Dibaca</a>
          </div>
        </div>
      </div>
      <div class="card-body">
        <?php if (empty($pesan_list)): ?>
          <div class="text-center py-5">
            <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
            <p class="text-muted">
              <?= $filter === 'unread' ? 'Tidak ada pesan yang belum dibaca.' : ($filter === 'read' ? 'Tidak ada pesan yang sudah dibaca.' : 'Belum ada pesan masuk.') ?>
            </p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table id="tabelPesan" class="display table table-striped table-hover">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Pengirim</th>
                  <th>Dusun</th>
                  <th>Subjek & Pesan</th>
                  <th>Waktu</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pesan_list as $i => $p): ?>
                  <tr class="<?= $p['is_read'] ? '' : 'table-warning' ?>">
                    <td><?= $i + 1 ?></td>
                    <td>
                      <strong><?= htmlspecialchars($p['nama']) ?></strong>
                      <small class="text-muted d-block"><?= htmlspecialchars($p['email']) ?></small>
                    </td>
                    <td><span class="badge bg-light text-dark"><?= htmlspecialchars($p['nama_dusun']) ?></span></td>
                    <td>
                      <details>
                        <summary class="fw-bold"><?= htmlspecialchars($p['subjek']) ?></summary>
                        <div class="mt-2 text-muted" style="white-space: pre-wrap;"><?= htmlspecialchars($p['pesan']) ?></div>
                      </details>
                    </td>
                    <td>
                      <small><?= date('d M Y', strtotime($p['created_at'])) ?></small>
                      <small class="text-muted d-block"><?= date('H:i', strtotime($p['created_at'])) ?></small>
                    </td>
                    <td>
                      <?php if ($p['is_read']): ?>
                        <span class="badge bg-success">Dibaca</span>
                      <?php else: ?>
                        <span class="badge bg-warning text-dark">Baru</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>
