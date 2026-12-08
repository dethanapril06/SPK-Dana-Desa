<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireLogin();

if (($_SESSION['role'] ?? '') !== 'kepala_desa') {
  http_response_code(403);
  exit('Akses ditolak. Halaman ini hanya untuk Kepala Desa.');
}

$periodeList = $pdo->query('SELECT * FROM periode ORDER BY tahun DESC, nama DESC, id DESC')->fetchAll();
$periode_aktif = kepala_desa_periode($pdo);
$error = null;

if (empty($_SESSION['csrf_kepala_desa_periode'])) {
  $_SESSION['csrf_kepala_desa_periode'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $csrf = (string)($_POST['csrf'] ?? '');
  $periodeValue = $_POST['periode_id'] ?? null;
  $periodeId = is_scalar($periodeValue) ? filter_var($periodeValue, FILTER_VALIDATE_INT) : false;

  if (!hash_equals($_SESSION['csrf_kepala_desa_periode'], $csrf)) {
    $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
  } elseif (!$periodeId || $periodeId < 1 || !kepala_desa_pilih_periode($pdo, $periodeId)) {
    $error = 'Periode yang dipilih tidak ditemukan.';
  } else {
    header('Location: ' . BASE_URL . 'kepala-desa/periode.php?berhasil=1');
    exit;
  }
}

$periode_aktif = kepala_desa_periode($pdo);
include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Periode Tampilan</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Periode</a></li>
      </ul>
    </div>

    <?php if (isset($_GET['berhasil'])): ?>
      <div class="alert alert-success">Periode tampilan berhasil diperbarui. Periode aktif sistem tidak berubah.</div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header">
        <h4 class="card-title mb-0">Pilih periode untuk dilihat</h4>
      </div>
      <div class="card-body">
        <?php if (!$periodeList): ?>
          <div class="alert alert-info mb-0">Belum ada periode yang dapat ditampilkan.</div>
        <?php else: ?>
          <p class="text-muted">Pilihan ini hanya mengubah data yang ditampilkan pada akun Anda dan tidak mengaktifkan atau mengubah periode sistem.</p>
          <form method="post" class="row g-3 align-items-end">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_kepala_desa_periode'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="col-md-8">
              <label for="periode_id" class="form-label fw-bold">Periode</label>
              <select id="periode_id" name="periode_id" class="form-select" required>
                <?php foreach ($periodeList as $p): ?>
                  <option value="<?= (int)$p['id'] ?>" <?= $periode_aktif && (int)$p['id'] === (int)$periode_aktif['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$p['tahun'] ?>)<?= (int)$p['is_active'] === 1 ? ' — aktif di sistem' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <button type="submit" class="btn btn-primary"><i class="fas fa-eye me-1"></i>Tampilkan Periode</button>
            </div>
          </form>

          <hr>
          <h5 class="fw-bold">Daftar Periode</h5>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead>
                <tr>
                  <th>Nama Periode</th>
                  <th>Tahun</th>
                  <th>Tanggal Mulai</th>
                  <th>Tanggal Selesai</th>
                  <th>Status Sistem</th>
                  <th>Keterangan</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($periodeList as $p): ?>
                  <tr>
                    <td><?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= (int)$p['tahun'] ?></td>
                    <td><?= !empty($p['tanggal_mulai']) ? htmlspecialchars(date('d-m-Y', strtotime($p['tanggal_mulai'])), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                    <td><?= !empty($p['tanggal_selesai']) ? htmlspecialchars(date('d-m-Y', strtotime($p['tanggal_selesai'])), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                    <td><?= (int)$p['is_active'] === 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Tidak aktif</span>' ?></td>
                    <td><?= htmlspecialchars($p['keterangan'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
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