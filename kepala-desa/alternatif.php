<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../admin/sasaran_lib.php';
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
    include __DIR__ . '/../layouts/footer-kepala-desa.php';
    exit;
}

$periode_id = (int)$periode_aktif['id'];
$stmt = $pdo->prepare("
    SELECT * FROM alternatif
    WHERE periode_id = ?
    ORDER BY bidang ASC, CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC
");
$stmt->execute([$periode_id]);
$alternatif_semua = $stmt->fetchAll();

$alternatif_pembangunan = array_values(array_filter($alternatif_semua, fn($a) => $a['bidang'] === 'pembangunan'));
$alternatif_pemberdayaan = array_values(array_filter($alternatif_semua, fn($a) => $a['bidang'] === 'pemberdayaan'));

$sas = sasaran_hitung_periode($pdo, $periode_id, $alternatif_semua);
$aturan = sasaran_muat_aturan($pdo, array_map('intval', array_column($alternatif_semua, 'id')));

function kepala_alt_angka($nilai): string
{
    return number_format((int)$nilai, 0, ',', '.');
}

function kepala_alt_badge_jenis(string $jenis): string
{
    $opsi = [
        'WILAYAH' => ['info', 'Wilayah'],
        'KELOMPOK' => ['secondary', 'Kelompok'],
        'KUOTA' => ['warning text-dark', 'Kuota'],
    ];
    [$kelas, $label] = $opsi[$jenis] ?? ['light text-dark', 'Tidak diketahui'];
    return '<span class="badge bg-' . $kelas . '">' . $label . '</span>';
}

function kepala_alt_tabel(array $daftar, bool $tampilkanBidang, array $sas, array $aturan): void
{
    ?>
    <div class="table-responsive">
      <table class="display table table-striped table-hover w-100">
        <thead>
          <tr>
            <th>No</th>
            <?php if ($tampilkanBidang): ?><th>Bidang</th><?php endif; ?>
            <th>Kode</th>
            <th>Nama Program</th>
            <th>Jenis</th>
            <th class="text-end">Penerima</th>
            <th class="text-end">Terdampak</th>
            <th class="text-end">MP (terbantu / populasi)</th>
            <th class="text-center">Sasaran</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftar as $i => $a):
              $warna = $a['bidang'] === 'pembangunan' ? 'primary' : 'success';
              $hasil = $sas['hasil'][(int)$a['id']] ?? null;
              $aturanAlternatif = $aturan[(int)$a['id']] ?? [];
              $jumlahAturan = 0;
              foreach ($aturanAlternatif as $dimMap) {
                  foreach ($dimMap as $nilaiList) {
                      $jumlahAturan += count($nilaiList);
                  }
              }
          ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <?php if ($tampilkanBidang): ?>
              <td><span class="badge bg-<?= $warna ?>"><?= $a['bidang'] === 'pembangunan' ? 'Pembangunan' : 'Pemberdayaan' ?></span></td>
            <?php endif; ?>
            <td><span class="badge bg-<?= $warna ?>"><?= htmlspecialchars($a['kode']) ?></span></td>
            <td>
              <?= htmlspecialchars($a['nama_program']) ?>
              <?php if (!empty($a['keterangan'])): ?>
                <small class="text-muted d-block"><?= htmlspecialchars($a['keterangan']) ?></small>
              <?php endif; ?>
            </td>
            <td><?= kepala_alt_badge_jenis((string)($a['jenis_penerima'] ?? '')) ?></td>
            <?php if ($hasil): ?>
              <td class="text-end">
                <?= kepala_alt_angka($hasil['penerima']) ?>
                <?php if ($a['jenis_penerima'] === 'KUOTA'): ?>
                  <small class="d-block text-muted"><?= kepala_alt_angka($hasil['terdaftar']) ?> terdaftar</small>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <?= kepala_alt_angka($hasil['terdampak']) ?>
                <?php if ($a['jenis_penerima'] === 'KUOTA'): ?>
                  <small class="d-block <?= $hasil['mode'] === 'PASTI' ? 'text-success' : 'text-muted' ?>">
                    <?= $hasil['mode'] === 'PASTI' ? 'terdata' : 'perkiraan' ?>
                  </small>
                <?php endif; ?>
              </td>
              <td class="text-end"><?= kepala_alt_angka($hasil['mp_terbantu']) ?> / <?= kepala_alt_angka($hasil['populasi_mp']) ?></td>
            <?php else: ?>
              <td class="text-end text-muted">-</td>
              <td class="text-end text-muted">-</td>
              <td class="text-end text-muted">-</td>
            <?php endif; ?>
            <td class="text-center">
              <span class="badge bg-<?= $jumlahAturan > 0 ? 'success' : 'secondary' ?>"><?= $jumlahAturan ?> aturan</span>
              <?php if ($hasil && !empty($hasil['cek'])): ?>
                <i class="fas fa-exclamation-triangle text-warning ms-1"
                   title="<?= htmlspecialchars(implode(' ', $hasil['cek'])) ?>"></i>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Alternatif Program Desa</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Alternatif</a></li>
      </ul>
    </div>

    <?php if (!$sas['ada_penduduk']): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Periode ini belum memiliki data penduduk, sehingga jumlah penerima, terdampak, dan MP belum dapat dihitung.
      </div>
    <?php else: ?>
      <div class="alert alert-info">
        <i class="fas fa-info-circle"></i>
        Penerima, terdampak, dan MP dihitung otomatis dari aturan sasaran dan
        <b><?= kepala_alt_angka($sas['total_penduduk']) ?></b> penduduk periode ini.
        <b>Terdampak</b> adalah seluruh anggota KK yang memiliki penerima. <b>MP</b> adalah jumlah penduduk kelompok mata pencaharian sasaran (terbantu / populasi).
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header">
        <div>
          <h4 class="card-title mb-1">Daftar Alternatif Program</h4>
          <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
            <i class="fas fa-calendar-check me-1"></i>
            <?= htmlspecialchars($periode_aktif['nama']) ?>
          </span>
        </div>
        <ul class="nav nav-pills nav-secondary mt-3" id="pills-tab" role="tablist">
          <li class="nav-item">
            <a class="nav-link active" id="pills-semua-tab" data-bs-toggle="pill" href="#pills-semua" role="tab" aria-controls="pills-semua" aria-selected="true">
              <i class="fas fa-list me-1"></i> Semua Bidang
            </a>
          </li>
          <li class="nav-item ms-2">
            <a class="nav-link" id="pills-pembangunan-tab" data-bs-toggle="pill" href="#pills-pembangunan" role="tab" aria-controls="pills-pembangunan" aria-selected="false">
              <i class="fas fa-building me-1"></i> Bidang Pembangunan Desa
            </a>
          </li>
          <li class="nav-item ms-2">
            <a class="nav-link" id="pills-pemberdayaan-tab" data-bs-toggle="pill" href="#pills-pemberdayaan" role="tab" aria-controls="pills-pemberdayaan" aria-selected="false">
              <i class="fas fa-users me-1"></i> Bidang Pemberdayaan Masyarakat
            </a>
          </li>
        </ul>
      </div>
      <div class="card-body">
        <div class="tab-content" id="pills-tabContent">
          <div class="tab-pane fade show active" id="pills-semua" role="tabpanel" aria-labelledby="pills-semua-tab">
            <?php kepala_alt_tabel($alternatif_semua, true, $sas, $aturan); ?>
          </div>
          <div class="tab-pane fade" id="pills-pembangunan" role="tabpanel" aria-labelledby="pills-pembangunan-tab">
            <?php kepala_alt_tabel($alternatif_pembangunan, false, $sas, $aturan); ?>
          </div>
          <div class="tab-pane fade" id="pills-pemberdayaan" role="tabpanel" aria-labelledby="pills-pemberdayaan-tab">
            <?php kepala_alt_tabel($alternatif_pemberdayaan, false, $sas, $aturan); ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>
