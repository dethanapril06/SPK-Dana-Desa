<?php
require_once  __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/kepala_desa_periode_helper.php';
requireRole('kepala_desa');

$periode_terpilih = kepala_desa_periode($pdo);

if (!$periode_terpilih) {
  include __DIR__ . '/../layouts/header-kepala-desa.php';
?>
  <div class="container">
    <div class="page-inner">
      <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
        <div class="text-center">
          <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
          <h4 class="fw-bold">Belum Ada Periode</h4>
          <p class="text-muted mb-4">Silakan informasikan ke admin agar membuat atau mengaktifkan periode terlebih dahulu.</p>
        </div>
      </div>
    </div>
  </div>
<?php
  include  __DIR__ . '/../layouts/footer-kepala-desa.php';
  exit;
}

$periode_id = $periode_terpilih['id'];
$periode_aktif = $periode_terpilih;

// ======== LOAD HASIL TERAKHIR UNTUK PERIODE TERPILIH ========
$stmt = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program, a.bidang
    FROM hasil h 
    JOIN alternatif a ON h.alternatif_id = a.id 
    WHERE h.periode_id = :periode_id
    ORDER BY FIELD(a.bidang, 'pembangunan', 'pemberdayaan'), h.ranking ASC
");
$stmt->execute(['periode_id' => $periode_id]);
$hasil_terakhir = $stmt->fetchAll();

$hasil_pembangunan = array_values(array_filter($hasil_terakhir, fn($h) => $h['bidang'] === 'pembangunan'));
$hasil_pemberdayaan = array_values(array_filter($hasil_terakhir, fn($h) => $h['bidang'] === 'pemberdayaan'));

// Include Header Kepala Desa
include  __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Hasil & Ranking</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Hasil & Ranking</a></li>
      </ul>
    </div>

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
      <span class="text-muted">Periode tampilan: <strong><?= htmlspecialchars($periode_terpilih['nama']) ?></strong></span>
      <a href="<?= BASE_URL ?>kepala-desa/periode.php" class="btn btn-outline-primary btn-sm">Ganti Periode</a>
    </div>

    <?php if (empty($hasil_terakhir)): ?>
      <div class="alert alert-info">
        <div class="d-flex align-items-center">
          <i class="fas fa-info-circle fa-2x me-3"></i>
          <div>
            <h4 class="alert-heading mb-1">Belum Ada Hasil Perhitungan</h4>
            <p class="mb-0">Admin belum memproses atau menyimpan perhitungan AHP untuk periode <b><?= htmlspecialchars($periode_terpilih['nama']) ?></b>.</p>
          </div>
        </div>
      </div>
    <?php else: ?>

      <!-- Tampilkan hasil terakhir yang tersimpan -->
      <div class="card">
        <div class="card-header">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h4 class="card-title mb-0">
              <i class="fas fa-trophy text-warning me-2"></i>Ranking Akhir Program per Bidang
              <span class="badge bg-success rounded-pill ms-2" style="font-size: 0.75rem;">
                <i class="fas fa-calendar-check me-1"></i><?= htmlspecialchars($periode_terpilih['nama']) ?>
              </span>
            </h4>
            <div class="d-flex gap-2">
              <a href="<?= BASE_URL ?>kepala-desa/report_pdf.php" target="_blank" class="btn btn-danger btn-sm btn-round">
                <i class="fas fa-file-pdf"></i> Export PDF
              </a>
            </div>
          </div>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-bordered table-hover">
              <thead class="thead-light">
                <tr>
                  <th class="text-center" style="width:80px">Ranking</th>
                  <th>Bidang</th>
                  <th style="width:100px">Kode</th>
                  <th>Nama Program</th>
                  <th class="text-center" style="width:150px">Nilai Akhir</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hasil_terakhir as $h):
                  $is_pembangunan = $h['bidang'] === 'pembangunan';
                  $badge_bidang = $is_pembangunan ? 'bg-primary' : 'bg-success';
                ?>
                  <tr class="<?= $h['ranking'] == 1 ? 'table-success fw-bold' : '' ?>">
                    <td class="text-center">
                      <?php if ($h['ranking'] == 1): ?>
                        <span class="badge bg-warning text-dark fs-6"><i class="fas fa-trophy"></i> <?= $h['ranking'] ?></span>
                      <?php elseif ($h['ranking'] == 2): ?>
                        <span class="badge bg-secondary fs-6"><?= $h['ranking'] ?></span>
                      <?php elseif ($h['ranking'] == 3): ?>
                        <span class="badge bg-info fs-6"><?= $h['ranking'] ?></span>
                      <?php else: ?>
                        <span class="badge bg-light text-dark"><?= $h['ranking'] ?></span>
                      <?php endif; ?>
                    </td>
                    <td><span class="badge <?= $badge_bidang ?>"><?= $is_pembangunan ? 'Pembangunan' : 'Pemberdayaan' ?></span></td>
                    <td><span class="badge <?= $badge_bidang ?>"><?= htmlspecialchars($h['kode']) ?></span></td>
                    <td><?= htmlspecialchars($h['nama_program']) ?></td>
                    <td class="text-center"><?= formatAngkaRapi($h['nilai_akhir'], 6) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <?php foreach ([
            ['label' => 'Bidang Pembangunan Desa', 'ranking' => $hasil_pembangunan],
            ['label' => 'Bidang Pemberdayaan Masyarakat', 'ranking' => $hasil_pemberdayaan],
          ] as $rekomendasi): ?>
            <?php if (!empty($rekomendasi['ranking'])): $top = $rekomendasi['ranking'][0]; ?>
              <div class="alert alert-success mt-3">
                <i class="fas fa-check-circle"></i>
                <strong>Rekomendasi <?= htmlspecialchars($rekomendasi['label']) ?>:</strong>
                <strong>"<?= htmlspecialchars($top['kode']) ?> - <?= htmlspecialchars($top['nama_program']) ?>"</strong>
                dengan nilai akhir <strong><?= formatAngkaRapi($top['nilai_akhir'], 6) ?></strong>.
              </div>
            <?php endif; ?>
          <?php endforeach; ?>

        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>