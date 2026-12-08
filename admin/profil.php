<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

// Ambil data user dari database
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: " . BASE_URL . "logout.php");
    exit;
}

// Handle POST — Update Profil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ====== Update Info Profil ======
    if ($action === 'update_profil') {
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');

        if (empty($nama_lengkap) || empty($username)) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Nama lengkap dan username tidak boleh kosong.'];
        } else {
            // Cek username unik (selain milik user sendiri)
            $cek = $pdo->prepare("SELECT id FROM users WHERE username = :username AND id != :id");
            $cek->execute(['username' => $username, 'id' => $_SESSION['user_id']]);

            if ($cek->fetch()) {
                $_SESSION['flash'] = ['type' => 'error', 'message' => 'Username sudah digunakan oleh user lain.'];
            } else {
                try {
                    $update = $pdo->prepare("UPDATE users SET nama_lengkap = :nama, username = :username WHERE id = :id");
                    $update->execute([
                        'nama' => $nama_lengkap,
                        'username' => $username,
                        'id' => $_SESSION['user_id'],
                    ]);

                    // Update session
                    $_SESSION['username'] = $username;
                    $_SESSION['nama_lengkap'] = $nama_lengkap;

                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Profil berhasil diperbarui.'];
                } catch (PDOException $e) {
                    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal memperbarui profil: ' . $e->getMessage()];
                }
            }
        }

        header("Location: " . BASE_URL . "admin/profil.php");
        exit;
    }

    // ====== Update Password ======
    if ($action === 'update_password') {
        $password_lama = $_POST['password_lama'] ?? '';
        $password_baru = $_POST['password_baru'] ?? '';
        $password_konfirmasi = $_POST['password_konfirmasi'] ?? '';

        if (empty($password_lama) || empty($password_baru) || empty($password_konfirmasi)) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Semua kolom password harus diisi.'];
        } elseif (!password_verify($password_lama, $user['password'])) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Password lama salah.'];
        } elseif (strlen($password_baru) < 6) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Password baru minimal 6 karakter.'];
        } elseif ($password_baru !== $password_konfirmasi) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Konfirmasi password tidak cocok.'];
        } else {
            try {
                $hash = password_hash($password_baru, PASSWORD_DEFAULT);
                $update = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
                $update->execute(['password' => $hash, 'id' => $_SESSION['user_id']]);

                $_SESSION['flash'] = ['type' => 'success', 'message' => 'Password berhasil diubah.'];
            } catch (PDOException $e) {
                $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal mengubah password: ' . $e->getMessage()];
            }
        }

        header("Location: " . BASE_URL . "admin/profil.php");
        exit;
    }
}

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

      <div class="container">
        <div class="page-inner">
          <div class="page-header">
            <h3 class="fw-bold mb-3">Profil Saya</h3>
            <ul class="breadcrumbs mb-3">
              <li class="nav-home">
                <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
              </li>
              <li class="separator"><i class="icon-arrow-right"></i></li>
              <li class="nav-item"><a href="<?= BASE_URL ?>admin/profil.php">Profil</a></li>
            </ul>
          </div>

          <div class="row">
            <!-- Kartu Info Profil -->
            <div class="col-md-4">
              <div class="card card-profile">
                <div class="card-header" style="background: linear-gradient(135deg, #1b55e2, #3672f8); min-height: 120px;">
                </div>
                <div class="card-body text-center" style="margin-top: -50px;">
                  <?php
                  $avatar_name_profil = urlencode($user['nama_lengkap'] ?? $user['username']);
                  $avatar_url_profil = "https://ui-avatars.com/api/?name={$avatar_name_profil}&background=1b55e2&color=fff&bold=true&size=100";
                  ?>
                  <div class="mx-auto mb-3" style="width: 100px; height: 100px;">
                    <img
                      src="<?= $avatar_url_profil ?>"
                      alt="Profile"
                      class="rounded-circle border border-4 border-white shadow"
                      style="width: 100px; height: 100px; object-fit: cover;"
                    />
                  </div>
                  <h4 class="fw-bold mb-1"><?= htmlspecialchars($user['nama_lengkap'] ?? $user['username']) ?></h4>
                  <p class="text-muted mb-2">@<?= htmlspecialchars($user['username']) ?></p>
                  <span class="badge bg-<?= $user['role'] === 'admin' ? 'primary' : 'info' ?> fs-6">
                    <i class="fas fa-<?= $user['role'] === 'admin' ? 'user-shield' : 'user' ?> me-1"></i>
                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$user['role']))) ?>
                  </span>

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
                    <div class="d-flex align-items-center mb-3">
                      <i class="fas fa-shield-alt text-primary me-3" style="width: 20px;"></i>
                      <div>
                        <small class="text-muted d-block">Role</small>
                        <span class="fw-bold"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$user['role']))) ?></span>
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
                </div>
              </div>
            </div>

            <!-- Form Edit Profil & Password -->
            <div class="col-md-8">
              <!-- Edit Profil -->
              <div class="card">
                <div class="card-header">
                  <h4 class="card-title">
                    <i class="fas fa-user-edit me-2"></i>Edit Profil
                  </h4>
                </div>
                <div class="card-body">
                  <form method="POST">
                    <input type="hidden" name="action" value="update_profil">
                    <div class="row">
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
                          <input
                            type="text"
                            class="form-control"
                            id="nama_lengkap"
                            name="nama_lengkap"
                            value="<?= htmlspecialchars($user['nama_lengkap'] ?? '') ?>"
                            required
                          />
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="username" class="form-label">Username</label>
                          <input
                            type="text"
                            class="form-control"
                            id="username"
                            name="username"
                            value="<?= htmlspecialchars($user['username']) ?>"
                            required
                          />
                        </div>
                      </div>
                    </div>
                    <div class="row mt-2">
                      <div class="col-md-6">
                        <div class="form-group">
                          <label class="form-label">Role</label>
                          <input
                            type="text"
                            class="form-control"
                            value="<?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$user['role']))) ?>"
                            disabled
                          />
                          <small class="text-muted">Role tidak dapat diubah.</small>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label class="form-label">Terdaftar Sejak</label>
                          <input
                            type="text"
                            class="form-control"
                            value="<?= date('d F Y, H:i', strtotime($user['created_at'])) ?>"
                            disabled
                          />
                        </div>
                      </div>
                    </div>
                    <div class="text-end mt-3">
                      <button type="submit" class="btn btn-primary btn-round">
                        <i class="fas fa-save me-1"></i> Simpan Perubahan
                      </button>
                    </div>
                  </form>
                </div>
              </div>

              <!-- Ubah Password -->
              <div class="card">
                <div class="card-header">
                  <h4 class="card-title">
                    <i class="fas fa-lock me-2"></i>Ubah Password
                  </h4>
                </div>
                <div class="card-body">
                  <form method="POST" id="formPassword">
                    <input type="hidden" name="action" value="update_password">
                    <div class="form-group">
                      <label for="password_lama" class="form-label">Password Lama</label>
                      <div class="input-group">
                        <input
                          type="password"
                          class="form-control"
                          id="password_lama"
                          name="password_lama"
                          required
                        />
                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_lama">
                          <i class="fas fa-eye"></i>
                        </button>
                      </div>
                    </div>
                    <div class="row mt-2">
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="password_baru" class="form-label">Password Baru</label>
                          <div class="input-group">
                            <input
                              type="password"
                              class="form-control"
                              id="password_baru"
                              name="password_baru"
                              minlength="6"
                              required
                            />
                            <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_baru">
                              <i class="fas fa-eye"></i>
                            </button>
                          </div>
                          <small class="text-muted">Minimal 6 karakter.</small>
                        </div>
                      </div>
                      <div class="col-md-6">
                        <div class="form-group">
                          <label for="password_konfirmasi" class="form-label">Konfirmasi Password Baru</label>
                          <div class="input-group">
                            <input
                              type="password"
                              class="form-control"
                              id="password_konfirmasi"
                              name="password_konfirmasi"
                              minlength="6"
                              required
                            />
                            <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_konfirmasi">
                              <i class="fas fa-eye"></i>
                            </button>
                          </div>
                        </div>
                      </div>
                    </div>
                    <div class="text-end mt-3">
                      <button type="submit" class="btn btn-warning btn-round">
                        <i class="fas fa-key me-1"></i> Ubah Password
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script>
  // Toggle show/hide password
  $(document).on('click', '.toggle-password', function () {
      var targetId = $(this).data('target');
      var input = $('#' + targetId);
      var icon = $(this).find('i');

      if (input.attr('type') === 'password') {
          input.attr('type', 'text');
          icon.removeClass('fa-eye').addClass('fa-eye-slash');
      } else {
          input.attr('type', 'password');
          icon.removeClass('fa-eye-slash').addClass('fa-eye');
      }
  });

  // Validasi konfirmasi password sebelum submit
  $('#formPassword').on('submit', function (e) {
      var baru = $('#password_baru').val();
      var konfirmasi = $('#password_konfirmasi').val();

      if (baru !== konfirmasi) {
          e.preventDefault();
          swal("Gagal!", "Konfirmasi password tidak cocok.", "error");
          return false;
      }

      if (baru.length < 6) {
          e.preventDefault();
          swal("Gagal!", "Password baru minimal 6 karakter.", "error");
          return false;
      }
  });

  // Flash message
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash']; unset($_SESSION['flash']); ?>
    swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
  <?php endif; ?>
</script>
