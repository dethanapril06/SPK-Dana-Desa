<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_aktif = kepala_desa_periode($pdo);

$stmt = $pdo->prepare("SELECT nama_lengkap, username, role, created_at FROM users WHERE id = :id");
$stmt->execute(['id' => $_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: " . BASE_URL . "logout.php");
    exit;
}

include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Profil Saya</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Profil</a></li>
      </ul>
    </div>

    <div class="row justify-content-center">
      <div class="col-md-8 col-lg-6">
        <div class="card card-profile">
          <div class="card-header" style="background: linear-gradient(135deg, #1b55e2, #3672f8); min-height: 120px;"></div>
          <div class="card-body text-center" style="margin-top: -50px;">
            <?php
            $avatar_name_profil = urlencode($user['nama_lengkap'] ?? $user['username']);
            $avatar_url_profil = "https://ui-avatars.com/api/?name={$avatar_name_profil}&background=1b55e2&color=fff&bold=true&size=100";
            ?>
            <div class="mx-auto mb-3" style="width: 100px; height: 100px;">
              <img src="<?= $avatar_url_profil ?>" alt="Foto profil" class="rounded-circle border border-4 border-white shadow" style="width: 100px; height: 100px; object-fit: cover;">
            </div>
            <h4 class="fw-bold mb-1"><?= htmlspecialchars($user['nama_lengkap'] ?? $user['username']) ?></h4>
            <p class="text-muted mb-2">@<?= htmlspecialchars($user['username']) ?></p>
            <span class="badge bg-info fs-6"><i class="fas fa-user me-1"></i><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$user['role']))) ?></span>
            <hr>
            <div class="text-start px-3">
              <div class="d-flex align-items-center mb-3">
                <i class="fas fa-user text-primary me-3" style="width: 20px;"></i>
                <div>
                  <small class="text-muted d-block">Nama Lengkap</small>
                  <span class="fw-bold"><?= htmlspecialchars($user['nama_lengkap'] ?? '-') ?></span>
                </div>
              </div>
              <div class="d-flex align-items-center mb-3">
                <i class="fas fa-at text-primary me-3" style="width: 20px;"></i>
                <div>
                  <small class="text-muted d-block">Username</small>
                  <span class="fw-bold"><?= htmlspecialchars($user['username']) ?></span>
                </div>
              </div>
              <div class="d-flex align-items-center">
                <i class="fas fa-calendar text-primary me-3" style="width: 20px;"></i>
                <div>
                  <small class="text-muted d-block">Terdaftar Sejak</small>
                  <span class="fw-bold"><?= date('d F Y', strtotime($user['created_at'])) ?></span>
                </div>
              </div>
            </div>
            <div class="alert alert-info text-start mt-4 mb-0">
              <i class="fas fa-info-circle me-1"></i>
              Perubahan informasi akun perlu disampaikan kepada admin.
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>
