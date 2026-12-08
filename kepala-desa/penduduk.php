<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireLogin();

if (($_SESSION['role'] ?? '') !== 'kepala_desa') {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini hanya untuk Kepala Desa.');
}

$periode_aktif = kepala_desa_periode($pdo);
$periode_id = $periode_aktif ? (int)$periode_aktif['id'] : 0;
$daftar = [];
$stat = ['total' => 0, 'kk' => 0];

if ($periode_aktif) {
    $stmt = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(DISTINCT no_kk) AS kk FROM penduduk WHERE periode_id = ?');
    $stmt->execute([$periode_id]);
    $stat = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT no_kk, nik, nama, tempat_lahir, tanggal_lahir,
                TIMESTAMPDIFF(YEAR, tanggal_lahir, ?) AS umur,
                jenis_kelamin, dusun, rt, rw, pekerjaan, pendidikan
         FROM penduduk
         WHERE periode_id = ?
         ORDER BY dusun, rw, rt, no_kk, id'
    );
    $tglAcuan = $periode_aktif['tanggal_acuan'] ?: ((int)$periode_aktif['tahun'] . '-12-31');
    $stmt->execute([$tglAcuan, $periode_id]);
    $daftar = $stmt->fetchAll();
}

$e = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Penduduk</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Master Data</a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Data Penduduk</a></li>
      </ul>
    </div>

    <?php if (!$periode_aktif): ?>
      <div class="alert alert-info">Belum ada periode untuk menampilkan data penduduk.</div>
    <?php else: ?>
      <div class="alert alert-warning">
        Data ini memuat informasi pribadi lengkap dan hanya-baca. Periode tampilan:
        <strong><?= $e($periode_aktif['nama']) ?></strong>. Penggantian periode tersedia di
        <a href="<?= BASE_URL ?>kepala-desa/periode.php" class="alert-link">halaman Periode</a>.
      </div>

      <div class="row">
        <div class="col-sm-6 col-lg-3">
          <div class="card card-round">
            <div class="card-body text-center">
              <div class="text-muted">Total Penduduk</div>
              <div class="fs-2 fw-bold"><?= number_format((int)$stat['total'], 0, ',', '.') ?></div>
            </div>
          </div>
        </div>
        <div class="col-sm-6 col-lg-3">
          <div class="card card-round">
            <div class="card-body text-center">
              <div class="text-muted">Jumlah KK</div>
              <div class="fs-2 fw-bold"><?= number_format((int)$stat['kk'], 0, ',', '.') ?></div>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h4 class="card-title mb-0">Daftar Penduduk — <?= $e($periode_aktif['nama']) ?></h4>
        </div>
        <div class="card-body">
          <?php if (!$daftar): ?>
            <div class="alert alert-info mb-0">Belum ada data penduduk pada periode ini.</div>
          <?php else: ?>
            <div class="table-responsive">
              <table id="tblPendudukKepalaDesa" class="table table-striped table-hover align-middle">
                <thead>
                  <tr>
                    <th>No</th>
                    <th>Nama</th>
                    <th>No. KK</th>
                    <th>NIK</th>
                    <th>Tempat Lahir</th>
                    <th>Tanggal Lahir</th>
                    <th>Umur</th>
                    <th>Jenis Kelamin</th>
                    <th>Dusun</th>
                    <th>RT/RW</th>
                    <th>Pekerjaan</th>
                    <th>Pendidikan</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($daftar as $index => $r): ?>
                    <tr>
                      <td><?= $index + 1 ?></td>
                      <td><?= $e($r['nama']) ?></td>
                      <td><?= $e($r['no_kk']) ?></td>
                      <td><?= $e($r['nik'] ?? '—') ?></td>
                      <td><?= $e($r['tempat_lahir'] ?? '—') ?></td>
                      <td><?= !empty($r['tanggal_lahir']) ? $e(date('d-m-Y', strtotime($r['tanggal_lahir']))) : '—' ?></td>
                      <td><?= $r['umur'] === null ? '—' : (int)$r['umur'] ?></td>
                      <td><?= $e($r['jenis_kelamin']) ?></td>
                      <td><?= $e($r['dusun']) ?></td>
                      <td><?= $e(($r['rt'] ?: '-') . '/' . ($r['rw'] ?: '-')) ?></td>
                      <td><?= $e($r['pekerjaan']) ?></td>
                      <td><?= $e($r['pendidikan'] ?? '—') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
window.addEventListener('load', function () {
  if (window.jQuery && jQuery.fn.DataTable && document.getElementById('tblPendudukKepalaDesa')) {
    jQuery('#tblPendudukKepalaDesa').DataTable({
      pageLength: 25,
      order: [[1, 'asc']],
      scrollX: true
    });
  }
});
</script>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>
