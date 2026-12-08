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

// ======== FETCH DATA (DI-SCOPE BERDASARKAN PERIODE TAMPILAN) ========
// Fetch alternatif
$stmt_alt = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? ORDER BY bidang ASC, CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_alt->execute([$periode_id]);
$alternatif_list = $stmt_alt->fetchAll();
$alternatif_pembangunan = array_values(array_filter($alternatif_list, static function ($alternatif) {
    return $alternatif['bidang'] === 'pembangunan';
}));
$alternatif_pemberdayaan = array_values(array_filter($alternatif_list, static function ($alternatif) {
    return $alternatif['bidang'] === 'pemberdayaan';
}));

// Fetch kriteria
$stmt_krit = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_krit->execute([$periode_id]);
$kriteria_list = $stmt_krit->fetchAll();

// Fetch sub_kriteria hanya milik kriteria pada periode tampilan.
$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama
    FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ?
    ORDER BY k.kode ASC, sk.kode ASC
");
$stmt_sub->execute([$periode_id]);
$sub_kriteria_all = $stmt_sub->fetchAll();

// Grup sub-kriteria per kriteria
$sub_per_kriteria = [];
foreach ($sub_kriteria_all as $sk) {
    $sub_per_kriteria[$sk['kriteria_id']][] = $sk;
}

// Fetch skala per sub-kriteria pada periode tampilan.
$skala_all = [];
if (!empty($sub_kriteria_all)) {
    $sub_kriteria_ids = array_column($sub_kriteria_all, 'id');
    $in_placeholders = str_repeat('?,', count($sub_kriteria_ids) - 1) . '?';
    $stmt_skala = $pdo->prepare("SELECT * FROM skala_sub_kriteria WHERE sub_kriteria_id IN ($in_placeholders) ORDER BY sub_kriteria_id, nilai ASC");
    $stmt_skala->execute($sub_kriteria_ids);
    $skala_all = $stmt_skala->fetchAll();
}

$skala_per_sub = [];
foreach ($skala_all as $s) {
    $skala_per_sub[$s['sub_kriteria_id']][] = $s;
}

// Detail hanya ditampilkan setelah alternatif dipilih.
$requested_alternatif_id = isset($_GET['alternatif_id']) && is_scalar($_GET['alternatif_id'])
    ? (int)$_GET['alternatif_id']
    : 0;
$requested_bidang = isset($_GET['bidang']) && is_scalar($_GET['bidang'])
    ? (string)$_GET['bidang']
    : '';
$bidang_tab = in_array($requested_bidang, ['pembangunan', 'pemberdayaan'], true)
    ? $requested_bidang
    : 'pembangunan';
$aktif_alternatif = null;
foreach ($alternatif_list as $a) {
    if ((int)$a['id'] === $requested_alternatif_id) {
        $aktif_alternatif = $a;
        break;
    }
}
$aktif_alternatif_id = $aktif_alternatif ? (int)$aktif_alternatif['id'] : 0;
if ($aktif_alternatif) {
    $bidang_tab = $aktif_alternatif['bidang'];
}

// Fetch penilaian existing untuk alternatif aktif pada periode tampilan.
$penilaian_existing = [];
$cara_lain_existing = [];
if ($aktif_alternatif_id) {
    $stmt = $pdo->prepare("SELECT * FROM penilaian_alternatif WHERE alternatif_id = :aid AND periode_id = :pid");
    $stmt->execute(['aid' => $aktif_alternatif_id, 'pid' => $periode_id]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $r) {
        $penilaian_existing[$r['sub_kriteria_id']] = $r;
    }

    $stmt = $pdo->prepare("
        SELECT pa.sub_kriteria_id, pcl.deskripsi
        FROM penilaian_alternatif pa
        JOIN penilaian_cara_lain pcl ON pcl.penilaian_id = pa.id
        WHERE pa.alternatif_id = :aid AND pa.periode_id = :pid
        ORDER BY pa.sub_kriteria_id, pcl.urutan
    ");
    $stmt->execute(['aid' => $aktif_alternatif_id, 'pid' => $periode_id]);
    foreach ($stmt->fetchAll() as $r) {
        $cara_lain_existing[$r['sub_kriteria_id']][] = $r['deskripsi'];
    }
}

// Cek kelengkapan penilaian tiap alternatif pada periode tampilan.
$penilaian_count = [];
$total_sub = count($sub_kriteria_all);
$stmt_count = $pdo->prepare("SELECT alternatif_id, COUNT(*) as cnt FROM penilaian_alternatif WHERE periode_id = :pid AND skala_id IS NOT NULL GROUP BY alternatif_id");
$stmt_count->execute(['pid' => $periode_id]);
foreach ($stmt_count->fetchAll() as $r) {
    $penilaian_count[$r['alternatif_id']] = $r['cnt'];
}

function kepalaDesaRenderDaftarAlternatif(array $items, string $warna, int $activeId, array $penilaianCount, int $totalSub, string $listId, string $pesanKosong, string $bidang): void
{
    if (!$items) {
        echo '<p class="text-muted fst-italic mb-0">' . htmlspecialchars($pesanKosong, ENT_QUOTES, 'UTF-8') . '</p>';
        return;
    }

    $baseUrl = BASE_URL . 'kepala-desa/penilaian.php';
    echo '<div class="alt-picker alt-' . $warna . '">';
    echo '<div class="input-group input-group-sm mb-2">'
        . '<span class="input-group-text"><i class="fas fa-search"></i></span>'
        . '<input type="text" class="form-control alt-filter" data-target="#' . $listId . '" placeholder="Cari kode atau nama program..." autocomplete="off">'
        . '<span class="input-group-text text-muted">' . count($items) . ' program</span>'
        . '</div><div class="list-group alt-scroll" id="' . $listId . '">';

    foreach ($items as $item) {
        $id = (int)$item['id'];
        $active = $id === $activeId;
        $hrefClear = $baseUrl . '?bidang=' . rawurlencode($bidang);
        $hrefSelect = $hrefClear . '&alternatif_id=' . $id;
        $href = $active ? $hrefClear : $hrefSelect;
        $count = (int)($penilaianCount[$id] ?? 0);
        $status = '';
        if ($count > 0 && $count >= $totalSub) {
            $status = '<i class="fas fa-check-circle alt-done" title="Penilaian lengkap"></i>';
        } elseif ($count > 0) {
            $status = '<span class="badge bg-warning text-dark">' . $count . '/' . $totalSub . '</span>';
        }
        $text = mb_strtolower($item['kode'] . ' ' . $item['nama_program'], 'UTF-8');
        $codeClass = $active ? 'bg-white text-' . $warna : 'bg-' . $warna;

        echo '<a href="' . $href . '" data-href-pilih="' . $hrefSelect . '"'
            . ' class="list-group-item list-group-item-action alt-item' . ($active ? ' active' : '') . '"'
            . ' data-text="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '">'
            . '<span class="badge ' . $codeClass . ' me-2">' . htmlspecialchars($item['kode'], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="alt-nama text-truncate">' . htmlspecialchars($item['nama_program'], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="ms-auto ps-2 flex-shrink-0">' . $status . '</span></a>';
    }

    echo '<div class="alt-kosong text-muted small text-center py-3" style="display:none;">Tidak ada program yang cocok.</div>';
    echo '</div></div>';
}

// Include Header Kepala Desa
include  __DIR__ . '/../layouts/header-kepala-desa.php';
?>

<style>
  .alt-scroll {
    --alt-row-h: 46px;
    max-height: calc(var(--alt-row-h) * 5);
    overflow-y: auto;
    position: relative;
    border: 1px solid rgba(0, 0, 0, .125);
    border-radius: .5rem;
  }
  .alt-scroll .alt-item { display: flex; align-items: center; min-height: var(--alt-row-h); border-left: 0; border-right: 0; border-radius: 0; }
  .alt-item .alt-nama { min-width: 0; flex: 1 1 auto; }
  .alt-item .alt-done { color: #31ce36; }
  .alt-item.active .alt-done { color: #fff; }
  .alt-success .alt-item.active { background-color: var(--bs-success, #31ce36); border-color: var(--bs-success, #31ce36); }
</style>

  <div class="container">
    <div class="page-inner">
      <div class="page-header">
        <h3 class="fw-bold mb-3">Penilaian Alternatif</h3>
        <ul class="breadcrumbs mb-3">
          <li class="nav-home">
            <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
          </li>
          <li class="separator"><i class="icon-arrow-right"></i></li>
          <li class="nav-item"><a href="#">Penilaian Alternatif</a></li>
        </ul>
      </div>

      <?php if (empty($alternatif_list)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Belum ada data alternatif untuk periode ini.
      </div>
      <?php elseif (empty($sub_kriteria_all)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Belum ada data sub kriteria untuk periode ini.
      </div>
      <?php else: ?>

      <!-- Pilih Alternatif Berdasarkan Bidang -->
      <?php
      $active_tab_pane = $bidang_tab === 'pemberdayaan' ? 'pills-penilaian-pemberdayaan' : 'pills-penilaian-pembangunan';
      $active_pills_tab = $bidang_tab === 'pemberdayaan' ? 'pills-penilaian-pemberdayaan-tab' : 'pills-penilaian-pembangunan-tab';
      ?>
      <div class="card">
        <div class="card-header">
          <div class="d-flex align-items-center justify-content-between">
            <h4 class="card-title mb-0">Pilih Program (Alternatif) Berdasarkan Bidang</h4>
            <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
              <i class="fas fa-calendar-check me-1"></i><?= htmlspecialchars($periode_aktif['nama']) ?>
            </span>
          </div>
          <ul class="nav nav-pills nav-secondary mt-3" id="pills-tab-penilaian" role="tablist">
            <li class="nav-item">
              <a class="nav-link <?= $active_pills_tab === 'pills-penilaian-pembangunan-tab' ? 'active' : '' ?>" id="pills-penilaian-pembangunan-tab" data-bs-toggle="pill" href="#pills-penilaian-pembangunan" role="tab" aria-controls="pills-penilaian-pembangunan" aria-selected="<?= $active_pills_tab === 'pills-penilaian-pembangunan-tab' ? 'true' : 'false' ?>">
                <i class="fas fa-building me-1"></i>Bidang Pembangunan Desa
              </a>
            </li>
            <li class="nav-item ms-2">
              <a class="nav-link <?= $active_pills_tab === 'pills-penilaian-pemberdayaan-tab' ? 'active' : '' ?>" id="pills-penilaian-pemberdayaan-tab" data-bs-toggle="pill" href="#pills-penilaian-pemberdayaan" role="tab" aria-controls="pills-penilaian-pemberdayaan" aria-selected="<?= $active_pills_tab === 'pills-penilaian-pemberdayaan-tab' ? 'true' : 'false' ?>">
                <i class="fas fa-users me-1"></i>Bidang Pemberdayaan Masyarakat
              </a>
            </li>
          </ul>
        </div>
        <div class="card-body">
          <div class="tab-content" id="pills-tabContent-penilaian">
            <div class="tab-pane fade <?= $active_tab_pane === 'pills-penilaian-pembangunan' ? 'show active' : '' ?>" id="pills-penilaian-pembangunan" role="tabpanel" aria-labelledby="pills-penilaian-pembangunan-tab">
              <?php kepalaDesaRenderDaftarAlternatif($alternatif_pembangunan, 'primary', $aktif_alternatif_id, $penilaian_count, (int)$total_sub, 'list-alt-pembangunan', 'Belum ada data alternatif untuk Bidang Pembangunan.', 'pembangunan'); ?>
            </div>
            <div class="tab-pane fade <?= $active_tab_pane === 'pills-penilaian-pemberdayaan' ? 'show active' : '' ?>" id="pills-penilaian-pemberdayaan" role="tabpanel" aria-labelledby="pills-penilaian-pemberdayaan-tab">
              <?php kepalaDesaRenderDaftarAlternatif($alternatif_pemberdayaan, 'success', $aktif_alternatif_id, $penilaian_count, (int)$total_sub, 'list-alt-pemberdayaan', 'Belum ada data alternatif untuk Bidang Pemberdayaan.', 'pemberdayaan'); ?>
            </div>
          </div>
          <?php if (!$aktif_alternatif): ?>
            <p class="text-muted small mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>Pilih salah satu program untuk menampilkan detail data penilaiannya.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Detail Penilaian -->
      <?php if ($aktif_alternatif): ?>
        <div id="formPenilaianContainer">
        <div class="card bg-light border mb-3">
          <div class="card-body py-2">
            <span class="text-muted small d-block">Program yang dipilih — hanya lihat:</span>
            <h5 class="fw-bold mb-0 text-dark">
              <span class="badge bg-<?= $aktif_alternatif['bidang'] === 'pembangunan' ? 'primary' : 'success' ?> me-2">
                <?= $aktif_alternatif['bidang'] === 'pembangunan' ? 'Pembangunan' : 'Pemberdayaan' ?>
              </span>
              [<?= htmlspecialchars($aktif_alternatif['kode']) ?>] <?= htmlspecialchars($aktif_alternatif['nama_program']) ?>
            </h5>
          </div>
        </div>
        <?php foreach ($kriteria_list as $krit): ?>
          <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
          <?php if (!empty($subs)): ?>
          <div class="card">
            <div class="card-header">
              <h4 class="card-title">
                <span class="badge bg-primary me-2"><?= htmlspecialchars($krit['kode']) ?></span>
                <?= htmlspecialchars($krit['nama']) ?>
              </h4>
              <?php if ($krit['keterangan']): ?>
              <p class="card-category"><?= htmlspecialchars($krit['keterangan']) ?></p>
              <?php endif; ?>
            </div>
            <div class="card-body">
              <div class="table-responsive">
                <table class="table table-bordered table-hover">
                  <thead class="thead-light">
                    <tr>
                      <th style="width:20%">Sub Kriteria</th>
                      <th style="width:12%">Jenis</th>
                      <th style="width:24%">Data Penilaian</th>
                      <th style="width:18%">Hasil</th>
                      <th style="width:14%">Skala</th>
                      <th style="width:12%" class="text-center">Nilai Skala</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($subs as $sk): ?>
                      <?php $skalas = $skala_per_sub[$sk['id']] ?? []; ?>
                      <tr>
                        <td>
                          <span class="fw-bold"><?= htmlspecialchars($sk['kode']) ?></span>
                          <br><small class="text-muted"><?= htmlspecialchars($sk['nama']) ?></small>
                        </td>
                        <td>
                          <?php $penilaian = $penilaian_existing[$sk['id']] ?? null; ?>
                          <?php
                            $skala_terpilih = null;
                            if ($penilaian && !empty($penilaian['skala_id'])) {
                                foreach ($skalas as $s) {
                                    if ($s['id'] == $penilaian['skala_id']) {
                                        $skala_terpilih = $s;
                                        break;
                                    }
                                }
                            }
                          ?>
                          
                          <?php if (($sk['arah'] ?? 'normal') === 'terbalik'): ?>
                            <span class="badge bg-warning text-dark">Cost</span>
                          <?php else: ?>
                            <span class="badge bg-success">Benefit</span>
                          <?php endif; ?>
                          <small class="d-block text-muted"><?= htmlspecialchars($sk['satuan'] ?? '') ?></small>
                        </td>
                        <td class="small">
                          <?php if ($penilaian): ?>
                            <?php if (($sk['tipe_input'] ?? '') === 'daftar'): ?>
                              <span>Jumlah cara lain: <?= (int) $penilaian['nilai_pembilang'] ?></span>
                              <?php $cara_lain = $cara_lain_existing[$sk['id']] ?? []; ?>
                              <?php if ($cara_lain): ?>
                                <ul class="mb-0 ps-3">
                                  <?php foreach ($cara_lain as $deskripsi): ?>
                                    <li><?= htmlspecialchars($deskripsi, ENT_QUOTES, 'UTF-8') ?></li>
                                  <?php endforeach; ?>
                                </ul>
                              <?php elseif ((float) $penilaian['nilai_pembilang'] > 0): ?>
                                <span class="d-block text-warning">Rincian nilai lama belum dicatat.</span>
                              <?php else: ?>
                                <span class="d-block text-muted">Tidak ada cara lain yang tercatat.</span>
                              <?php endif; ?>
                            <?php elseif ($penilaian['nilai_pembilang'] !== null): ?>
                              <span><?= htmlspecialchars($sk['label_pembilang'] ?: 'Pembilang') ?>:
                                <?= ($sk['format_pembilang'] ?? '') === 'rupiah' ? 'Rp ' : '' ?><?= formatAngkaRapi((float)$penilaian['nilai_pembilang'], 2, ',', '.') ?>
                              </span>
                            <?php endif; ?>
                            <?php if ($penilaian['nilai_penyebut'] !== null): ?>
                              <span class="d-block"><?= htmlspecialchars($sk['label_penyebut'] ?: 'Penyebut') ?>:
                                <?= ($sk['format_penyebut'] ?? '') === 'rupiah' ? 'Rp ' : '' ?><?= formatAngkaRapi((float)$penilaian['nilai_penyebut'], 2, ',', '.') ?>
                              </span>
                            <?php endif; ?>
                            <?php if ($penilaian['nilai_pembilang'] === null && $penilaian['nilai_penyebut'] === null): ?>
                              <span class="text-muted">Otomatis dari aturan sasaran / data desa</span>
                            <?php endif; ?>
                          <?php else: ?>
                            <span class="text-muted">Belum ada data</span>
                          <?php endif; ?>
                        </td>
                        <td class="fw-bold">
                          <?php if ($penilaian && $penilaian['hasil_perhitungan'] !== null): ?>
                            <?= ($sk['satuan'] ?? '') === 'Rp' ? 'Rp ' : '' ?><?= formatAngkaRapi((float)$penilaian['hasil_perhitungan'], 2, ',', '.') ?>
                            <?php if (($sk['satuan'] ?? '') !== 'Rp'): ?> <?= htmlspecialchars($sk['satuan'] ?? '') ?><?php endif; ?>
                          <?php else: ?>
                            <span class="text-muted">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if (empty($skalas)): ?>
                            <span class="text-danger"><i class="fas fa-exclamation-circle"></i> Belum ada skala</span>
                          <?php elseif ($skala_terpilih): ?>
                            <span class="badge bg-info text-dark"><?= htmlspecialchars($skala_terpilih['nama']) ?></span>
                            <small class="d-block text-muted"><?= htmlspecialchars($skala_terpilih['keterangan'] ?? '-') ?></small>
                          <?php else: ?>
                            <span class="text-muted">Belum dinilai</span>
                          <?php endif; ?>
                        </td>
                        <td class="text-center fw-bold nilai-cell"><?= $skala_terpilih ? formatAngkaRapi($skala_terpilih['nilai'], 2) : '-' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
          <?php endif; ?>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Ringkasan Penilaian Semua Alternatif -->
      <?php if ($aktif_alternatif): ?>
      <div id="ringkasanPenilaianContainer">
      <div class="card">
        <div class="card-header">
          <h4 class="card-title">Ringkasan Penilaian Semua Alternatif</h4>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-bordered table-hover text-center" id="tabelRingkasan">
              <thead class="thead-light">
                <tr>
                  <th rowspan="2" class="align-middle">Kode</th>
                  <th rowspan="2" class="align-middle">Bidang</th>
                  <th rowspan="2" class="align-middle">Nama Program</th>
                  <?php foreach ($kriteria_list as $krit): ?>
                    <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                    <?php if (!empty($subs)): ?>
                    <th colspan="<?= count($subs) ?>" class="bg-primary text-white"><?= htmlspecialchars($krit['kode']) ?></th>
                    <?php endif; ?>
                  <?php endforeach; ?>
                  <th rowspan="2" class="align-middle">Status</th>
                </tr>
                <tr>
                  <?php foreach ($kriteria_list as $krit): ?>
                    <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                    <?php foreach ($subs as $sk): ?>
                    <th class="bg-light"><small><?= htmlspecialchars($sk['kode']) ?></small></th>
                    <?php endforeach; ?>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php
                // Ambil semua penilaian untuk periode ini
                $stmt_semua = $pdo->prepare("
                    SELECT pa.alternatif_id, pa.sub_kriteria_id, pa.hasil_perhitungan, ss.nilai, ss.nama as skala_nama
                    FROM penilaian_alternatif pa
                    LEFT JOIN skala_sub_kriteria ss ON pa.skala_id = ss.id
                    WHERE pa.periode_id = ?
                ");
                $stmt_semua->execute([$periode_id]);
                $semua_penilaian = $stmt_semua->fetchAll();
                
                $nilai_map = [];
                foreach ($semua_penilaian as $sp) {
                    $nilai_map[$sp['alternatif_id']][$sp['sub_kriteria_id']] = $sp;
                }
                ?>
                <?php foreach ($alternatif_list as $a): ?>
                <tr>
                  <td><span class="badge bg-<?= $a['bidang'] === 'pembangunan' ? 'primary' : 'success' ?>"><?= htmlspecialchars($a['kode']) ?></span></td>
                  <td>
                    <span class="badge bg-<?= $a['bidang'] === 'pembangunan' ? 'primary' : 'success' ?>">
                      <?= $a['bidang'] === 'pembangunan' ? 'Pembangunan' : 'Pemberdayaan' ?>
                    </span>
                  </td>
                  <td class="text-start"><?= htmlspecialchars($a['nama_program']) ?></td>
                  <?php
                  $filled = 0;
                  foreach ($kriteria_list as $krit):
                    $subs = $sub_per_kriteria[$krit['id']] ?? [];
                    foreach ($subs as $sk):
                      $val = $nilai_map[$a['id']][$sk['id']] ?? null;
                  ?>
                    <td>
                      <?php if ($val && $val['nilai'] !== null): ?>
                        <span title="<?= htmlspecialchars(($val['skala_nama'] ?? '') . ' | Hasil: ' . ($val['hasil_perhitungan'] ?? '-')) ?>"><?= formatAngkaRapi($val['nilai'], 2) ?></span>
                        <?php $filled++; ?>
                      <?php else: ?>
                        <span class="text-muted">-</span>
                      <?php endif; ?>
                    </td>
                  <?php
                    endforeach;
                  endforeach;
                  ?>
                  <td>
                    <?php if ($filled >= $total_sub && $total_sub > 0): ?>
                      <span class="badge bg-success">Lengkap</span>
                    <?php elseif ($filled > 0): ?>
                      <span class="badge bg-warning text-dark"><?= $filled ?>/<?= $total_sub ?></span>
                    <?php else: ?>
                      <span class="badge bg-secondary">Belum</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      </div>
      <?php endif; ?>

      <?php endif; ?>

    </div>
  </div>

<?php include  __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>

<script>
(function () {
  document.querySelectorAll('.alt-filter').forEach(function (input) {
    var list = document.querySelector(input.getAttribute('data-target'));
    if (!list) return;
    input.addEventListener('input', function () {
      var query = input.value.trim().toLowerCase();
      var visible = 0;
      list.querySelectorAll('.alt-item').forEach(function (item) {
        var matches = query === '' || (item.getAttribute('data-text') || '').indexOf(query) !== -1;
        item.style.setProperty('display', matches ? '' : 'none', matches ? '' : 'important');
        if (matches) visible++;
      });
      var empty = list.querySelector('.alt-kosong');
      if (empty) empty.style.display = visible === 0 ? '' : 'none';
    });
  });

  document.querySelectorAll('.alt-scroll .alt-item.active').forEach(function (item) {
    var list = item.closest('.alt-scroll');
    if (list) list.scrollTop = item.offsetTop - (list.clientHeight / 2) + (item.offsetHeight / 2);
  });

  document.querySelectorAll('#pills-tab-penilaian [data-bs-toggle="pill"]').forEach(function (tab) {
    tab.addEventListener('click', function () {
      var targetPane = (this.getAttribute('href') || '').replace('#', '');
      var activeItem = document.querySelector('.alt-scroll .alt-item.active');
      var activePane = activeItem ? activeItem.closest('.tab-pane') : null;
      if (activePane && activePane.id === targetPane) return;

      var bidang = this.getAttribute('href') === '#pills-penilaian-pemberdayaan' ? 'pemberdayaan' : 'pembangunan';
      var url = new URL(window.location.href);
      url.searchParams.delete('alternatif_id');
      url.searchParams.set('bidang', bidang);
      window.history.replaceState({}, '', url.toString());

      var detail = document.getElementById('formPenilaianContainer');
      if (detail) detail.style.display = 'none';
      var summary = document.getElementById('ringkasanPenilaianContainer');
      if (summary) summary.style.display = 'none';

      document.querySelectorAll('.alt-scroll .alt-item.active').forEach(function (item) {
        item.classList.remove('active');
        if (item.getAttribute('data-href-pilih')) item.setAttribute('href', item.getAttribute('data-href-pilih'));
        var code = item.querySelector('.badge.me-2');
        if (code) {
          code.classList.remove('bg-white', 'text-primary', 'text-success');
          code.classList.add(item.closest('.alt-picker').classList.contains('alt-success') ? 'bg-success' : 'bg-primary');
        }
      });
    });
  });
})();
</script>