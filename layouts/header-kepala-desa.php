<!doctype html>
<html lang="en">
  <head>
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <title>SPK Dana Desa</title>
    <meta
      content="width=device-width, initial-scale=1.0, shrink-to-fit=no"
      name="viewport"
    />
    <link
      rel="icon"
      href="<?= BASE_URL ?>assets/img/kaiadmin/favicon.ico"
      type="image/x-icon"
    />

    <!-- Fonts and icons -->
    <script src="<?= BASE_URL ?>assets/js/plugin/webfont/webfont.min.js"></script>
    <script>
      WebFont.load({
        google: { families: ["Public Sans:300,400,500,600,700"] },
        custom: {
          families: [
            "Font Awesome 5 Solid",
            "Font Awesome 5 Regular",
            "Font Awesome 5 Brands",
            "simple-line-icons",
          ],
          urls: ["<?= BASE_URL ?>assets/css/fonts.min.css"],
        },
        active: function () {
          sessionStorage.fonts = true;
        },
      });
    </script>

<?php
// Helper: waktu relatif
if (!function_exists('timeAgo')) {
    function timeAgo($datetime) {
        if (empty($datetime)) return '-';
        $now = new DateTime();
        $ago = new DateTime($datetime);
        if ($ago > $now) return 'Baru saja';
        $diff = $now->diff($ago);
        if ($diff->y > 0) return $diff->y . ' tahun lalu';
        if ($diff->m > 0) return $diff->m . ' bulan lalu';
        if ($diff->d > 0) return $diff->d . ' hari lalu';
        if ($diff->h > 0) return $diff->h . ' jam lalu';
        if ($diff->i > 0) return $diff->i . ' menit lalu';
        return 'Baru saja';
    }
}

$avatar_name = urlencode($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Kepala Desa');
$avatar_url = "https://ui-avatars.com/api/?name={$avatar_name}&background=1b55e2&color=fff&bold=true";

// Notifikasi pesan masuk
$notif_pesan = $pdo->query("SELECT * FROM pesan WHERE is_read = 0 ORDER BY created_at DESC LIMIT 5")->fetchAll();
$notif_count = $pdo->query("SELECT COUNT(*) FROM pesan WHERE is_read = 0")->fetchColumn();
?>
    <!-- CSS Files -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/bootstrap.min.css" />
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/plugins.min.css" />
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/kaiadmin.min.css" />

  </head>
  <body>
    <div class="wrapper">
      <!-- Sidebar -->
      <div class="sidebar" data-background-color="dark">
        <div class="sidebar-logo">
          <!-- Logo Header -->
          <div class="logo-header" data-background-color="dark">
            <a href="<?= BASE_URL ?>kepala-desa/dashboard.php" class="logo">
              <span class="navbar-brand text-white fw-bold" style="font-size: 1.2rem;">SPK - AHP</span>
            </a>
            <div class="nav-toggle">
              <button class="btn btn-toggle toggle-sidebar">
                <i class="gg-menu-right"></i>
              </button>
              <button class="btn btn-toggle sidenav-toggler">
                <i class="gg-menu-left"></i>
              </button>
            </div>
            <button class="topbar-toggler more">
              <i class="gg-more-vertical-alt"></i>
            </button>
          </div>
          <!-- End Logo Header -->
        </div>
        <div class="sidebar-wrapper scrollbar scrollbar-inner">
          <div class="sidebar-content">
            <ul class="nav nav-secondary">
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/dashboard.php">
                  <i class="fas fa-home"></i>
                  <p>Dashboard</p>
                </a>
              </li>
              <li class="nav-section">
                <span class="sidebar-mini-icon">
                  <i class="fa fa-ellipsis-h"></i>
                </span>
                <h4 class="text-section">Master Data</h4>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'kriteria.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/kriteria.php">
                  <i class="fas fa-list"></i>
                  <p>Kriteria</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'sub_kriteria.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/sub_kriteria.php">
                  <i class="fas fa-th-list"></i>
                  <p>Sub Kriteria</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'alternatif.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/alternatif.php">
                  <i class="fas fa-project-diagram"></i>
                  <p>Alternatif (Program)</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'data_desa.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/data_desa.php">
                  <i class="fas fa-chart-pie"></i>
                  <p>Data Desa</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'penduduk.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/penduduk.php">
                  <i class="fas fa-users"></i>
                  <p>Data Penduduk</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'periode.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/periode.php">
                  <i class="fas fa-calendar-alt"></i>
                  <p>Periode Tampilan</p>
                </a>
              </li>
              <li class="nav-section">
                <span class="sidebar-mini-icon">
                  <i class="fa fa-ellipsis-h"></i>
                </span>
                <h4 class="text-section">Perhitungan AHP</h4>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'perbandingan_kriteria.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/perbandingan_kriteria.php">
                  <i class="fas fa-balance-scale"></i>
                  <p>Perbandingan Kriteria</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'perbandingan_sub_kriteria.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/perbandingan_sub_kriteria.php">
                  <i class="fas fa-exchange-alt"></i>
                  <p>Perbandingan Sub Kriteria</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'penilaian.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/penilaian.php">
                  <i class="fas fa-clipboard-check"></i>
                  <p>Penilaian Alternatif</p>
                </a>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'hasil.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/hasil.php">
                  <i class="fas fa-trophy"></i>
                  <p>Hasil & Ranking</p>
                </a>
              </li>
              <li class="nav-section">
                <span class="sidebar-mini-icon">
                  <i class="fa fa-ellipsis-h"></i>
                </span>
                <h4 class="text-section">Lainnya</h4>
              </li>
              <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'pesan.php' ? 'active' : '' ?>">
                <a href="<?= BASE_URL ?>kepala-desa/pesan.php">
                  <i class="fas fa-envelope"></i>
                  <p>Pesan & Pengaduan</p>
                  <?php if ($notif_count > 0): ?>
                  <span class="badge badge-count bg-warning ms-auto"><?= $notif_count ?></span>
                  <?php endif; ?>
                </a>
              </li>
            </ul>
          </div>
        </div>
      </div>
      <!-- End Sidebar -->

      <!-- Main Panel -->
      <div class="main-panel">
        <div class="main-header">
          <div class="main-header-logo">
            <div class="logo-header" data-background-color="dark">
              <a href="<?= BASE_URL ?>kepala-desa/dashboard.php" class="logo">
                <span class="navbar-brand text-white fw-bold" style="font-size: 1.2rem;">SPK - AHP</span>
              </a>
              <div class="nav-toggle">
                <button class="btn btn-toggle toggle-sidebar"><i class="gg-menu-right"></i></button>
                <button class="btn btn-toggle sidenav-toggler"><i class="gg-menu-left"></i></button>
              </div>
              <button class="topbar-toggler more"><i class="gg-more-vertical-alt"></i></button>
            </div>
          </div>
          <!-- Navbar Header -->
          <nav
            class="navbar navbar-header navbar-header-transparent navbar-expand-lg border-bottom"
          >
            <div class="container-fluid">
              <nav
                class="navbar navbar-header-left navbar-expand-lg navbar-form nav-search p-0 d-none d-lg-flex"
              >
                <div class="input-group" style="position: relative;">
                  <div class="input-group-prepend">
                    <button type="button" class="btn btn-search pe-1">
                      <i class="fa fa-search search-icon"></i>
                    </button>
                  </div>
                  <input
                    type="text"
                    placeholder="Cari menu ..."
                    class="form-control"
                    id="searchMenuDesktop"
                    autocomplete="off"
                  />
                  <div id="searchResultsDesktop" class="search-results-dropdown"></div>
                </div>
              </nav>

              <?php if (($_SESSION['role'] ?? '') === 'kepala_desa' && !empty($periode_aktif['id'])): ?>
                <?php
                  $periode_nav_list = isset($periodeList)
                    ? $periodeList
                    : $pdo->query('SELECT id, nama, tahun, is_active FROM periode ORDER BY tahun DESC, nama DESC, id DESC')->fetchAll();
                  if (empty($_SESSION['csrf_kepala_desa_periode'])) {
                    $_SESSION['csrf_kepala_desa_periode'] = bin2hex(random_bytes(32));
                  }
                ?>
                <form method="post" action="<?= BASE_URL ?>kepala-desa/periode.php" class="d-none d-lg-flex align-items-center ms-lg-3">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_kepala_desa_periode'], ENT_QUOTES, 'UTF-8') ?>">
                  <label for="periodeTampilan" class="form-label small mb-0 me-2">Periode:</label>
                  <select id="periodeTampilan" name="periode_id" class="form-select form-select-sm" aria-label="Pilih periode tampilan" onchange="this.form.submit()">
                    <?php foreach ($periode_nav_list as $periode_nav): ?>
                      <option value="<?= (int)$periode_nav['id'] ?>" <?= (int)$periode_nav['id'] === (int)$periode_aktif['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($periode_nav['nama'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$periode_nav['tahun'] ?>)
                      </option>
                    <?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>

              <ul class="navbar-nav topbar-nav ms-md-auto align-items-center">
                <li
                  class="nav-item topbar-icon dropdown hidden-caret d-flex d-lg-none"
                >
                  <a
                    class="nav-link dropdown-toggle"
                    data-bs-toggle="dropdown"
                    href="#"
                    role="button"
                    aria-expanded="false"
                    aria-haspopup="true"
                  >
                    <i class="fa fa-search"></i>
                  </a>
                  <ul class="dropdown-menu dropdown-search animated fadeIn">
                    <form class="navbar-left navbar-form nav-search">
                      <div class="input-group" style="position: relative;">
                        <input
                          type="text"
                          placeholder="Cari menu ..."
                          class="form-control"
                          id="searchMenuMobile"
                          autocomplete="off"
                        />
                        <div id="searchResultsMobile" class="search-results-dropdown"></div>
                      </div>
                    </form>
                  </ul>
                </li>
                <li class="nav-item topbar-icon dropdown hidden-caret">
                  <a
                    class="nav-link dropdown-toggle"
                    href="#"
                    id="notifDropdown"
                    role="button"
                    data-bs-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false"
                  >
                    <i class="fa fa-bell"></i>
                    <?php if ($notif_count > 0): ?>
                    <span class="notification"><?= $notif_count ?></span>
                    <?php endif; ?>
                  </a>
                  <ul
                    class="dropdown-menu notif-box animated fadeIn"
                    aria-labelledby="notifDropdown"
                  >
                    <li>
                      <div class="dropdown-title">
                        <?php if ($notif_count > 0): ?>
                          <?= $notif_count ?> pesan baru
                        <?php else: ?>
                          Tidak ada pesan baru
                        <?php endif; ?>
                      </div>
                    </li>
                    <li>
                      <div class="notif-scroll scrollbar-outer">
                        <div class="notif-center">
                          <?php if (empty($notif_pesan)): ?>
                            <div class="text-center py-4 text-muted">
                              <i class="fa fa-inbox d-block mb-2" style="font-size: 1.5rem;"></i>
                              <small>Semua pesan sudah dibaca</small>
                            </div>
                          <?php else: ?>
                            <?php foreach ($notif_pesan as $np): ?>
                            <a href="<?= BASE_URL ?>kepala-desa/pesan.php">
                              <div class="notif-icon notif-primary">
                                <i class="fa fa-envelope"></i>
                              </div>
                              <div class="notif-content">
                                <span class="block">
                                  <strong><?= htmlspecialchars($np['nama']) ?></strong> — <?= htmlspecialchars(mb_strimwidth($np['subjek'], 0, 30, '...')) ?>
                                </span>
                                <span class="time"><?= timeAgo($np['created_at']) ?></span>
                              </div>
                            </a>
                            <?php endforeach; ?>
                          <?php endif; ?>
                        </div>
                      </div>
                    </li>
                    <li>
                      <a class="see-all" href="<?= BASE_URL ?>kepala-desa/pesan.php"
                        >Lihat semua pesan<i class="fa fa-angle-right"></i>
                      </a>
                    </li>
                  </ul>
                </li>
                <li class="nav-item topbar-user dropdown hidden-caret">
                  <a
                    class="dropdown-toggle profile-pic"
                    data-bs-toggle="dropdown"
                    href="#"
                    aria-expanded="false"
                  >
                    <div class="avatar-sm">
                      <img
                        src="<?= $avatar_url ?>&size=40"
                        alt="avatar"
                        class="avatar-img rounded-circle"
                      />
                    </div>
                    <span class="profile-username">
                      <span class="op-7">Hi,</span>
                      <span class="fw-bold"><?= htmlspecialchars($_SESSION['username'] ?? 'Kepala Desa') ?></span>
                    </span>
                  </a>
                  <ul class="dropdown-menu dropdown-user animated fadeIn">
                    <div class="dropdown-user-scroll scrollbar-outer">
                      <li>
                        <div class="user-box">
                          <div class="avatar-lg">
                            <img
                              src="<?= $avatar_url ?>&size=80"
                              alt="avatar"
                              class="avatar-img rounded"
                            />
                          </div>
                          <div class="u-text">
                            <h4><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Kepala Desa') ?></h4>
                            <p class="text-muted">@<?= htmlspecialchars($_SESSION['username'] ?? 'kepala_desa') ?></p>
                          </div>
                        </div>
                      </li>
                      <li>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="<?= BASE_URL ?>kepala-desa/profil.php">Profil Saya</a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="<?= BASE_URL ?>logout.php">Logout</a>
                      </li>
                    </div>
                  </ul>
                </li>
              </ul>
            </div>
          </nav>
          <!-- End Navbar -->
        </div>

<style>
  .search-results-dropdown {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #fff;
    border: 1px solid #e8e8e8;
    border-radius: 0 0 8px 8px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
    z-index: 9999;
    max-height: 320px;
    overflow-y: auto;
  }
  .search-results-dropdown.show {
    display: block;
  }
  .search-result-item {
    display: flex;
    align-items: center;
    padding: 10px 14px;
    text-decoration: none;
    color: #333;
    border-bottom: 1px solid #f2f2f2;
    transition: background 0.15s;
  }
  .search-result-item:hover,
  .search-result-item.active {
    background: #f0f4ff;
    color: #1b55e2;
  }
  .search-result-item:last-child {
    border-bottom: none;
  }
  .search-result-item i {
    width: 24px;
    text-align: center;
    margin-right: 10px;
    color: #888;
    font-size: 0.9rem;
  }
  .search-result-item:hover i,
  .search-result-item.active i {
    color: #1b55e2;
  }
  .search-result-item .sr-section {
    font-size: 0.7rem;
    color: #aaa;
    margin-left: auto;
    padding-left: 8px;
  }
  .search-no-result {
    padding: 14px;
    text-align: center;
    color: #999;
    font-size: 0.9rem;
  }
</style>