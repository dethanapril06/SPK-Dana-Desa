<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/penilaian_lib.php';
requireRole('admin');

// ======== AMBIL SEMUA PERIODE ========
$semua_periode = $pdo->query("SELECT id, nama, is_active FROM periode ORDER BY tahun DESC, nama DESC")->fetchAll();

// ======== TENTUKAN PERIODE YANG DIGUNAKAN ========
$periode_id = null;
if (!empty($_GET['periode_id'])) {
  $periode_id = intval($_GET['periode_id']);
}
if (empty($periode_id)) {
  $stmt = $pdo->query("SELECT id FROM periode WHERE is_active = 1 LIMIT 1");
  $active = $stmt->fetch();
  $periode_id = $active ? $active['id'] : null;
}

$periode_terpilih = null;
if ($periode_id) {
  $stmt = $pdo->prepare("SELECT * FROM periode WHERE id = ?");
  $stmt->execute([$periode_id]);
  $periode_terpilih = $stmt->fetch();
}

if (!$periode_terpilih) {
  include __DIR__ . '/../layouts/header.php';
?>
  <div class="container">
    <div class="page-inner">
      <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
        <div class="text-center">
          <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
          <h4 class="fw-bold">Belum Ada Periode</h4>
          <p class="text-muted mb-4">Silakan buat periode terlebih dahulu.</p>
          <a href="<?= BASE_URL ?>admin/periode.php" class="btn btn-primary btn-round">
            <i class="fas fa-calendar-plus me-1"></i> Kelola Periode
          </a>
        </div>
      </div>
    </div>
  </div>
<?php
  include __DIR__ . '/../layouts/footer.php';
  exit;
}

// ======== AMBIL KRITERIA & SUB KRITERIA ========
$stmt_krit = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_krit->execute([$periode_id]);
$kriteria_list = $stmt_krit->fetchAll();

$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama, k.bobot as kriteria_bobot
    FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ?
    ORDER BY k.kode ASC, sk.kode ASC
");
$stmt_sub->execute([$periode_id]);
$sub_kriteria_all = $stmt_sub->fetchAll();

$sub_per_kriteria = [];
foreach ($sub_kriteria_all as $sk) {
  $sub_per_kriteria[$sk['kriteria_id']][] = $sk;
}

// ======== AMBIL ALTERNATIF PER BIDANG ========
$stmt_alt_pem = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pembangunan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_alt_pem->execute([$periode_id]);
$alternatif_pembangunan = $stmt_alt_pem->fetchAll();

$stmt_alt_per = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pemberdayaan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_alt_per->execute([$periode_id]);
$alternatif_pemberdayaan = $stmt_alt_per->fetchAll();

// ======== SINKRONISASI NILAI OTOMATIS ========
// Skor S1C1, S1C2, S2C2, S1C4, S2C4 bergantung pada aturan sasaran, data penduduk, dan investasi alternatif lain.
// Dihitung ulang sebelum ranking agar hasil mengikuti data terbaru (sama seperti Excel yang selalu dinamis).
$pesan_sinkron = [];
try {
  $hasil_sinkron = penilaian_sinkron_otomatis($pdo, (int)$periode_id, false);
  $pesan_sinkron = $hasil_sinkron['peringatan'];
} catch (Throwable $e) {
  $pesan_sinkron[] = 'Sinkronisasi nilai otomatis gagal: ' . $e->getMessage() . ' (pastikan migrasi_01 dan migrasi_02 sudah dijalankan).';
}

// ======== AMBIL PENILAIAN SKALA ========
$stmt_penilaian = $pdo->prepare("
    SELECT pa.alternatif_id, pa.sub_kriteria_id, ss.nilai
    FROM penilaian_alternatif pa
    JOIN skala_sub_kriteria ss ON pa.skala_id = ss.id
    WHERE pa.periode_id = ?
");
$stmt_penilaian->execute([$periode_id]);
$penilaian_raw = $stmt_penilaian->fetchAll();

$nilai_map = [];
foreach ($penilaian_raw as $p) {
  $nilai_map[$p['alternatif_id']][$p['sub_kriteria_id']] = floatval($p['nilai']);
}

// ======== CEK KELENGKAPAN ========
$data_lengkap = true;
$pesan_error = [];

if (empty($kriteria_list)) {
  $data_lengkap = false;
  $pesan_error[] = "Belum ada data kriteria pada periode ini.";
}
if (empty($sub_kriteria_all)) {
  $data_lengkap = false;
  $pesan_error[] = "Belum ada data sub-kriteria pada periode ini.";
}
if (count($alternatif_pembangunan) < 2 && count($alternatif_pemberdayaan) < 2) {
  $data_lengkap = false;
  $pesan_error[] = "Minimal diperlukan 2 alternatif pada salah satu bidang untuk menghitung ranking AHP.";
}

foreach ($kriteria_list as $k) {
  if ($k['bobot'] <= 0) {
    $data_lengkap = false;
    $pesan_error[] = "Bobot kriteria '{$k['kode']}' belum dihitung.";
  }
}
foreach ($sub_kriteria_all as $sk) {
  if ($sk['bobot'] <= 0) {
    $data_lengkap = false;
    $pesan_error[] = "Bobot sub-kriteria '{$sk['kode']}' belum dihitung.";
  }
}

// Semua alternatif harus sudah dinilai pada semua sub kriteria
foreach ([$alternatif_pembangunan, $alternatif_pemberdayaan] as $daftar_alt) {
  foreach ($daftar_alt as $a) {
    foreach ($sub_kriteria_all as $sk) {
      if (!isset($nilai_map[$a['id']][$sk['id']])) {
        $data_lengkap = false;
        $pesan_error[] = "Penilaian alternatif '{$a['kode']}' pada sub-kriteria '{$sk['kode']}' belum lengkap.";
      }
    }
  }
}

// FUNGSI PERHITUNGAN AHP LENGKAP DENGAN DETAIL MATRIKS & CR
function hitungAHPBidangLengkap($alternatif_list, $sub_kriteria_all, $kriteria_list, $sub_per_kriteria, $nilai_map)
{
  $n_alt = count($alternatif_list);
  if ($n_alt < 2) return null;

  $detail_per_sub = [];
  foreach ($sub_kriteria_all as $sk) {
    $sk_id = $sk['id'];
    $values = [];
    foreach ($alternatif_list as $a) {
      $values[] = $nilai_map[$a['id']][$sk_id]; // kelengkapan sudah dicek sebelum perhitungan
    }

    // Sub kriteria bersifat Cost (arah = terbalik): nilai skala mengikuti besarnya kondisi aktual
    // (nilai besar = biaya/beban besar = kurang baik), jadi rasio dibalik satu kali di sini.
    $terbalik = (($sk['arah'] ?? 'normal') === 'terbalik');

    $matrix = [];
    for ($i = 0; $i < $n_alt; $i++) {
      for ($j = 0; $j < $n_alt; $j++) {
        if ($values[$i] > 0 && $values[$j] > 0) {
          $matrix[$i][$j] = $terbalik
            ? $values[$j] / $values[$i]   // Cost: skor kolom / skor baris
            : $values[$i] / $values[$j];  // Benefit: skor baris / skor kolom
        } else {
          $matrix[$i][$j] = 1;
        }
      }
    }

    $col_sum = array_fill(0, $n_alt, 0);
    for ($j = 0; $j < $n_alt; $j++) {
      for ($i = 0; $i < $n_alt; $i++) {
        $col_sum[$j] += $matrix[$i][$j];
      }
    }

    $norm_matrix = [];
    $priority = array_fill(0, $n_alt, 0);
    for ($i = 0; $i < $n_alt; $i++) {
      for ($j = 0; $j < $n_alt; $j++) {
        $norm_matrix[$i][$j] = ($col_sum[$j] > 0) ? $matrix[$i][$j] / $col_sum[$j] : 0;
        $priority[$i] += $norm_matrix[$i][$j];
      }
      $priority[$i] /= $n_alt;
    }

    // Lambda max, CI, CR
    $Ax = array_fill(0, $n_alt, 0);
    for ($i = 0; $i < $n_alt; $i++) {
      for ($j = 0; $j < $n_alt; $j++) {
        $Ax[$i] += $matrix[$i][$j] * $priority[$j];
      }
    }
    $lambda_max = 0;
    for ($i = 0; $i < $n_alt; $i++) {
      if ($priority[$i] > 0) $lambda_max += $Ax[$i] / $priority[$i];
    }
    $lambda_max /= $n_alt;

    $RI_table = [0, 0, 0, 0.58, 0.90, 1.12, 1.24, 1.32, 1.41, 1.45, 1.49, 1.51, 1.53, 1.56, 1.57, 1.59];
    $CI = ($n_alt > 1) ? ($lambda_max - $n_alt) / ($n_alt - 1) : 0;
    $RI = isset($RI_table[$n_alt]) ? $RI_table[$n_alt] : 1.59;
    $CR = ($RI > 0) ? $CI / $RI : 0;

    $detail_per_sub[$sk_id] = [
      'sub_kriteria' => $sk,
      'values' => $values,
      'matrix' => $matrix,
      'norm_matrix' => $norm_matrix,
      'col_sum' => $col_sum,
      'priority' => $priority,
      'lambda_max' => $lambda_max,
      'CI' => $CI,
      'RI' => $RI,
      'CR' => $CR,
    ];
  }

  $nilai_akhir = array_fill(0, $n_alt, 0);
  foreach ($sub_kriteria_all as $sk) {
    $sk_id = $sk['id'];
    $bobot_global = floatval($sk['kriteria_bobot']) * floatval($sk['bobot']);
    $priority = $detail_per_sub[$sk_id]['priority'];
    for ($i = 0; $i < $n_alt; $i++) {
      $nilai_akhir[$i] += $bobot_global * $priority[$i];
    }
  }

  $ranking_data = [];
  for ($i = 0; $i < $n_alt; $i++) {
    $ranking_data[] = [
      'index' => $i,
      'alternatif' => $alternatif_list[$i],
      'nilai' => $nilai_akhir[$i],
    ];
  }
  usort($ranking_data, fn($a, $b) => (round($b['nilai'], 10) <=> round($a['nilai'], 10)) ?: ($a['index'] <=> $b['index']));

  return [
    'detail_per_sub' => $detail_per_sub,
    'nilai_akhir' => $nilai_akhir,
    'ranking' => $ranking_data
  ];
}

$hasil_pembangunan = null;
$hasil_pemberdayaan = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'hitung') {
  if (!$data_lengkap) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Perhitungan tidak dapat dilakukan karena data belum lengkap. Periksa daftar peringatan di halaman.'];
  } else {
  if (count($alternatif_pembangunan) >= 2) {
    $hasil_pembangunan = hitungAHPBidangLengkap($alternatif_pembangunan, $sub_kriteria_all, $kriteria_list, $sub_per_kriteria, $nilai_map);
  }
  if (count($alternatif_pemberdayaan) >= 2) {
    $hasil_pemberdayaan = hitungAHPBidangLengkap($alternatif_pemberdayaan, $sub_kriteria_all, $kriteria_list, $sub_per_kriteria, $nilai_map);
  }

  try {
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM hasil WHERE periode_id = :p")->execute(['p' => $periode_id]);
    $stmt_ins = $pdo->prepare("INSERT INTO hasil (periode_id, alternatif_id, nilai_akhir, ranking) VALUES (:pid, :aid, :nilai, :rank)");

    if ($hasil_pembangunan) {
      foreach ($hasil_pembangunan['ranking'] as $r => $rd) {
        $stmt_ins->execute(['pid' => $periode_id, 'aid' => $rd['alternatif']['id'], 'nilai' => $rd['nilai'], 'rank' => $r + 1]);
      }
    }
    if ($hasil_pemberdayaan) {
      foreach ($hasil_pemberdayaan['ranking'] as $r => $rd) {
        $stmt_ins->execute(['pid' => $periode_id, 'aid' => $rd['alternatif']['id'], 'nilai' => $rd['nilai'], 'rank' => $r + 1]);
      }
    }
    $pdo->commit();
    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Perhitungan AHP 2 bidang berhasil dan tersimpan!'];
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan hasil: ' . $e->getMessage()];
  }
  }
}

// Load hasil tersimpan jika ada
$hasil_terakhir_pem = [];
$hasil_terakhir_per = [];
$stmt_last = $pdo->prepare("
    SELECT h.*, a.kode, a.nama_program, a.bidang 
    FROM hasil h 
    JOIN alternatif a ON h.alternatif_id = a.id 
    WHERE h.periode_id = :pid
    ORDER BY a.bidang ASC, h.ranking ASC
");
$stmt_last->execute(['pid' => $periode_id]);
foreach ($stmt_last->fetchAll() as $row) {
  if ($row['bidang'] === 'pembangunan') {
    $hasil_terakhir_pem[] = $row;
  } else {
    $hasil_terakhir_per[] = $row;
  }
}

// ===== TAMPILAN DETAIL MATRIKS (hanya tampilan, tidak mengubah perhitungan) =====
function gcdInt($a, $b)
{
  $a = abs($a);
  $b = abs($b);
  while ($b) {
    [$a, $b] = [$b, $a % $b];
  }
  return $a ?: 1;
}

// a / b sebagai pecahan sederhana (mis. 6/9 -> 2/3). Jika bukan bilangan bulat, tampil desimal ringkas.
function fmtPecahan($a, $b)
{
  $a = (float)$a;
  $b = (float)$b;
  if ($b == 0) return '-';
  if (abs($a - round($a)) < 1e-9 && abs($b - round($b)) < 1e-9) {
    $x = (int)round($a);
    $y = (int)round($b);
    $d = gcdInt($x, $y);
    $x = intdiv($x, $d);
    $y = intdiv($y, $d);
    return $y === 1 ? (string)$x : $x . '/' . $y;
  }
  return rtrim(rtrim(number_format($a / $b, 4, '.', ''), '0'), '.');
}

function fmtSkor($v)
{
  return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
}

function renderDetailMatriks(array $detail_per_sub, array $alternatif_list, array $kriteria_list, array $sub_per_kriteria, string $prefix)
{
  $n = count($alternatif_list);
  echo '<div class="d-flex justify-content-end gap-1 mb-2">'
    . '<button type="button" class="btn btn-sm btn-link btn-buka-semua" data-prefix="' . htmlspecialchars($prefix) . '">Buka semua</button>'
    . '<button type="button" class="btn btn-sm btn-link btn-tutup-semua" data-prefix="' . htmlspecialchars($prefix) . '">Tutup semua</button>'
    . '</div>';

  foreach ($kriteria_list as $krit) {
    foreach (($sub_per_kriteria[$krit['id']] ?? []) as $sk) {
      if (!isset($detail_per_sub[$sk['id']])) continue;
      $det = $detail_per_sub[$sk['id']];
      $cost = (($sk['arah'] ?? 'normal') === 'terbalik');
      $values = $det['values'];
      $prio = $det['priority'];
      $maxP = max($prio);

      $tertinggi = [];
      foreach ($prio as $i => $p) {
        if (abs($p - $maxP) < 1e-9) $tertinggi[] = $alternatif_list[$i]['kode'];
      }
      $ringkas = (count($tertinggi) === $n)
        ? 'Semua alternatif sama (' . number_format($maxP, 4) . ')'
        : 'Bobot tertinggi: ' . implode(', ', $tertinggi) . ' (' . number_format($maxP, 4) . ')';

      $cid = 'detail-' . $prefix . '-' . (int)$sk['id'];
      $cara = $cost
        ? 'Cost: sel = skor kolom ÷ skor baris (dibalik, karena skor kecil lebih baik).'
        : 'Benefit: sel = skor baris ÷ skor kolom.';

      echo '<div class="card detail-sub mb-2">';
      echo '<div class="card-header py-2 detail-sub-header collapsed" role="button" data-bs-toggle="collapse" data-bs-target="#' . $cid . '" aria-expanded="false" aria-controls="' . $cid . '">';
      echo '<div class="detail-sub-grid">';
      echo '<i class="fas fa-chevron-right detail-chevron small text-muted"></i>';
      echo '<span class="fw-bold text-truncate" title="' . htmlspecialchars($sk['kode'] . ' - ' . $sk['nama'], ENT_QUOTES) . '">' . htmlspecialchars($sk['kode']) . ' - ' . htmlspecialchars($sk['nama']) . '</span>';
      echo '<span class="text-center"><span class="badge badge-sifat ' . ($cost ? 'bg-warning text-dark' : 'bg-info') . '">' . ($cost ? 'Cost' : 'Benefit') . '</span></span>';
      echo '<span class="text-muted small text-end text-nowrap">' . htmlspecialchars($ringkas) . '</span>';
      echo '</div></div>';

      echo '<div class="collapse detail-sub-collapse" id="' . $cid . '" data-prefix="' . htmlspecialchars($prefix) . '">';
      echo '<div class="card-body py-3">';
      echo '<p class="small text-muted mb-2">' . htmlspecialchars($cara) . ' Sel <span class="sel-unggul px-1">berwarna biru</span> berarti baris lebih unggul dari kolom.</p>';
      echo '<div class="d-flex flex-wrap gap-4 align-items-start"><div>';

      echo '<div class="table-responsive"><table class="table table-sm table-bordered text-center mb-2 tabel-matriks"><thead><tr><th class="bg-light"></th>';
      for ($j = 0; $j < $n; $j++) {
        echo '<th class="bg-light">' . htmlspecialchars($alternatif_list[$j]['kode']) . '<small class="d-block text-muted fw-normal">skor ' . fmtSkor($values[$j]) . '</small></th>';
      }
      echo '</tr></thead><tbody>';
      for ($i = 0; $i < $n; $i++) {
        echo '<tr><th class="bg-light">' . htmlspecialchars($alternatif_list[$i]['kode']) . '<small class="d-block text-muted fw-normal">skor ' . fmtSkor($values[$i]) . '</small></th>';
        for ($j = 0; $j < $n; $j++) {
          $v = $det['matrix'][$i][$j];
          $title = number_format($v, 4);
          if ($i === $j) {
            echo '<td class="sel-diagonal" title="' . $title . '">1</td>';
          } else {
            $teks = $cost ? fmtPecahan($values[$j], $values[$i]) : fmtPecahan($values[$i], $values[$j]);
            echo '<td class="' . ($v > 1 + 1e-9 ? 'sel-unggul' : '') . '" title="' . $title . '">' . htmlspecialchars($teks) . '</td>';
          }
        }
        echo '</tr>';
      }
      echo '</tbody></table></div>';

      echo '</div><div class="detail-vektor">';
      echo '<div class="table-responsive"><table class="table table-sm table-bordered text-center mb-2"><thead><tr>'
        . '<th class="bg-light">Alt</th><th class="bg-light">Skor</th><th class="bg-light">Bobot lokal</th></tr></thead><tbody>';
      for ($i = 0; $i < $n; $i++) {
        $p = $prio[$i];
        $top = abs($p - $maxP) < 1e-9;
        $lebar = $maxP > 0 ? round($p / $maxP * 60) : 0;
        echo '<tr><th class="bg-light">' . htmlspecialchars($alternatif_list[$i]['kode']) . '</th>'
          . '<td>' . fmtSkor($values[$i]) . '</td>'
          . '<td class="text-start"><div class="d-flex align-items-center gap-2">'
          . '<div class="bar-bobot' . ($top ? ' top' : '') . '" style="width:' . $lebar . '%"></div>'
          . '<span class="small' . ($top ? ' fw-bold' : '') . '">' . number_format($p, 4) . '</span></div></td></tr>';
      }
      echo '</tbody></table></div>';
      echo '</div></div>';
      echo '</div></div></div>';
    }
  }
}

include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Hasil & Ranking per Bidang</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="<?= BASE_URL ?>admin/hasil.php">Hasil & Ranking</a></li>
      </ul>
    </div>

    <!-- Selector Periode -->
    <div class="card mb-3">
      <div class="card-body">
        <div class="row align-items-center">
          <div class="col-md-8">
            <label class="form-label fw-bold mb-2">Pilih Periode:</label>
            <select class="form-select form-select-sm" id="periodeSelector" style="max-width: 400px;">
              <?php foreach ($semua_periode as $p): ?>
                <option value="<?= $p['id'] ?>" <?= ($p['id'] == $periode_id) ? 'selected' : '' ?>><?= htmlspecialchars($p['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4 text-end">
            <a href="<?= BASE_URL ?>admin/periode.php" class="btn btn-sm btn-outline-secondary btn-round"><i class="fas fa-cog me-1"></i> Kelola Periode</a>
          </div>
        </div>
      </div>
    </div>

    <script>
      document.getElementById('periodeSelector').addEventListener('change', function() {
        if (this.value) window.location.href = '<?= BASE_URL ?>admin/hasil.php?periode_id=' + this.value;
      });
    </script>

    <?php if (!empty($pesan_error)): ?>
      <div class="alert alert-warning">
        <h4 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Perhatian</h4>
        <ul class="mb-0">
          <?php foreach ($pesan_error as $err): ?><li><?= htmlspecialchars($err) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if (!empty($pesan_sinkron)): ?>
      <div class="alert alert-info">
        <h4 class="alert-heading"><i class="fas fa-info-circle"></i> Catatan nilai otomatis</h4>
        <ul class="mb-0">
          <?php foreach ($pesan_sinkron as $ps): ?><li><?= htmlspecialchars($ps) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <!-- Tombol Hitung & Ekspor -->
    <div class="card">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div>
            <h5 class="mb-1">Perhitungan AHP 2 Bidang <span class="badge bg-success rounded-pill ms-2"><?= htmlspecialchars($periode_terpilih['nama']) ?></span></h5>
            <p class="text-muted mb-0">Pembangunan Desa (<?= count($alternatif_pembangunan) ?> program) &bull; Pemberdayaan Masyarakat (<?= count($alternatif_pemberdayaan) ?> program)</p>
          </div>
          <div class="d-flex gap-2">
            <a href="report_pdf.php?periode_id=<?= $periode_id ?>" target="_blank" class="btn btn-danger btn-round">
              <i class="fas fa-file-pdf me-1"></i> Export PDF
            </a>
            <form method="POST" class="d-inline">
              <input type="hidden" name="action" value="hitung">
              <button type="submit" class="btn btn-primary btn-round"><i class="fas fa-calculator me-1"></i> Hitung Semua Bidang</button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- TAMPILAN TAB: PEMBANGUNAN & PEMBERDAYAAN -->
    <div class="card">
      <div class="card-header">
        <ul class="nav nav-pills nav-secondary" id="pills-tab" role="tablist">
          <li class="nav-item">
            <a class="nav-link active" id="pills-pem-tab" data-bs-toggle="pill" href="#pills-pem" role="tab"><i class="fas fa-building me-1"></i> Bidang Pembangunan Desa</a>
          </li>
          <li class="nav-item ms-2">
            <a class="nav-link" id="pills-per-tab" data-bs-toggle="pill" href="#pills-per" role="tab"><i class="fas fa-users me-1"></i> Bidang Pemberdayaan Masyarakat</a>
          </li>
        </ul>
      </div>
      <div class="card-body">
        <div class="tab-content" id="pills-tabContent">

          <!-- TAB 1: PEMBANGUNAN DESA -->
          <div class="tab-pane fade show active" id="pills-pem" role="tabpanel">
            <h4 class="fw-bold mb-3"><i class="fas fa-trophy text-warning me-2"></i>Ranking Prioritas - Bidang Pelaksanaan Pembangunan Desa</h4>

            <div class="table-responsive mb-4">
              <table class="table table-bordered table-hover">
                <thead class="thead-light">
                  <tr>
                    <th class="text-center" style="width:80px">Ranking</th>
                    <th>Kode</th>
                    <th>Nama Program Pembangunan</th>
                    <th class="text-center">Nilai Akhir</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $data_pem = $hasil_pembangunan ? $hasil_pembangunan['ranking'] : [];
                  if (empty($data_pem) && !empty($hasil_terakhir_pem)) {
                    foreach ($hasil_terakhir_pem as $ht) {
                      $data_pem[] = ['alternatif' => ['kode' => $ht['kode'], 'nama_program' => $ht['nama_program']], 'nilai' => $ht['nilai_akhir']];
                    }
                  }
                  if (!empty($data_pem)):
                    foreach ($data_pem as $rank => $rd):
                  ?>
                      <tr class="<?= $rank === 0 ? 'table-success fw-bold' : '' ?>">
                        <td class="text-center"><span class="badge bg-<?= $rank === 0 ? 'warning text-dark' : 'secondary' ?> fs-6"><?= $rank + 1 ?></span></td>
                        <td><span class="badge bg-primary"><?= htmlspecialchars($rd['alternatif']['kode']) ?></span></td>
                        <td><?= htmlspecialchars($rd['alternatif']['nama_program']) ?></td>
                        <td class="text-center"><?= number_format($rd['nilai'], 6) ?></td>
                      </tr>
                    <?php endforeach;
                  else: ?>
                    <tr>
                      <td colspan="4" class="text-center text-muted">Belum ada hasil dihitung atau alternatif kurang dari 2.</td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <?php if ($hasil_pembangunan): ?>
              <!-- Tabel Sintesis Bobot Global Pembangunan -->
              <h5 class="fw-bold mt-4 mb-2">Sintesis Bobot Global (Pembangunan Desa)</h5>
              <div class="table-responsive mb-4">
                <table class="table table-bordered table-hover text-center">
                  <thead>
                    <tr>
                      <th rowspan="2" class="align-middle bg-primary text-white">Alternatif</th>
                      <?php foreach ($kriteria_list as $krit): ?>
                        <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                        <?php if (!empty($subs)): ?>
                          <th colspan="<?= count($subs) ?>" class="bg-primary text-white">
                            <?= htmlspecialchars($krit['kode']) ?><br><small>(<?= number_format($krit['bobot'], 4) ?>)</small>
                          </th>
                        <?php endif; ?>
                      <?php endforeach; ?>
                      <th rowspan="2" class="align-middle bg-success text-white">Nilai Akhir</th>
                    </tr>
                    <tr>
                      <?php foreach ($kriteria_list as $krit): ?>
                        <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                        <?php foreach ($subs as $sk): ?>
                          <th class="bg-info text-white">
                            <small><?= htmlspecialchars($sk['kode']) ?></small><br><small>(<?= number_format($sk['bobot'], 4) ?>)</small>
                          </th>
                        <?php endforeach; ?>
                      <?php endforeach; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php for ($i = 0; $i < count($alternatif_pembangunan); $i++): ?>
                      <tr>
                        <td class="fw-bold text-start">
                          <span class="badge bg-primary me-1"><?= htmlspecialchars($alternatif_pembangunan[$i]['kode']) ?></span>
                          <?= htmlspecialchars($alternatif_pembangunan[$i]['nama_program']) ?>
                        </td>
                        <?php foreach ($kriteria_list as $krit): ?>
                          <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                          <?php foreach ($subs as $sk): ?>
                            <td><?= number_format($hasil_pembangunan['detail_per_sub'][$sk['id']]['priority'][$i], 4) ?></td>
                          <?php endforeach; ?>
                        <?php endforeach; ?>
                        <td class="fw-bold bg-light"><?= number_format($hasil_pembangunan['nilai_akhir'][$i], 6) ?></td>
                      </tr>
                    <?php endfor; ?>
                  </tbody>
                </table>
              </div>

              <!-- Tombol Collapse Detail Pembangunan -->
              <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
                <h5 class="fw-bold mb-0">Detail Matriks & Vektor Prioritas (Pembangunan Desa)</h5>
                <button class="btn btn-sm btn-outline-primary btn-round" type="button" data-bs-toggle="collapse" data-bs-target="#detailMatriksPem">
                  <i class="fas fa-eye me-1"></i> Tampilkan / Sembunyikan Detail Matriks
                </button>
              </div>

              <div class="collapse" id="detailMatriksPem">
                <?php renderDetailMatriks($hasil_pembangunan['detail_per_sub'], $alternatif_pembangunan, $kriteria_list, $sub_per_kriteria, 'pem'); ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- TAB 2: PEMBERDAYAAN MASYARAKAT -->
          <div class="tab-pane fade" id="pills-per" role="tabpanel">
            <h4 class="fw-bold mb-3"><i class="fas fa-trophy text-warning me-2"></i>Ranking Prioritas - Bidang Pemberdayaan Masyarakat</h4>

            <div class="table-responsive mb-4">
              <table class="table table-bordered table-hover">
                <thead class="thead-light">
                  <tr>
                    <th class="text-center" style="width:80px">Ranking</th>
                    <th>Kode</th>
                    <th>Nama Program Pemberdayaan</th>
                    <th class="text-center">Nilai Akhir</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $data_per = $hasil_pemberdayaan ? $hasil_pemberdayaan['ranking'] : [];
                  if (empty($data_per) && !empty($hasil_terakhir_per)) {
                    foreach ($hasil_terakhir_per as $ht) {
                      $data_per[] = ['alternatif' => ['kode' => $ht['kode'], 'nama_program' => $ht['nama_program']], 'nilai' => $ht['nilai_akhir']];
                    }
                  }
                  if (!empty($data_per)):
                    foreach ($data_per as $rank => $rd):
                  ?>
                      <tr class="<?= $rank === 0 ? 'table-success fw-bold' : '' ?>">
                        <td class="text-center"><span class="badge bg-<?= $rank === 0 ? 'warning text-dark' : 'secondary' ?> fs-6"><?= $rank + 1 ?></span></td>
                        <td><span class="badge bg-success"><?= htmlspecialchars($rd['alternatif']['kode']) ?></span></td>
                        <td><?= htmlspecialchars($rd['alternatif']['nama_program']) ?></td>
                        <td class="text-center"><?= number_format($rd['nilai'], 6) ?></td>
                      </tr>
                    <?php endforeach;
                  else: ?>
                    <tr>
                      <td colspan="4" class="text-center text-muted">Belum ada hasil dihitung atau alternatif kurang dari 2.</td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <?php if ($hasil_pemberdayaan): ?>
              <!-- Tabel Sintesis Bobot Global Pemberdayaan -->
              <h5 class="fw-bold mt-4 mb-2">Sintesis Bobot Global (Pemberdayaan Masyarakat)</h5>
              <div class="table-responsive mb-4">
                <table class="table table-bordered table-hover text-center">
                  <thead>
                    <tr>
                      <th rowspan="2" class="align-middle bg-success text-white">Alternatif</th>
                      <?php foreach ($kriteria_list as $krit): ?>
                        <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                        <?php if (!empty($subs)): ?>
                          <th colspan="<?= count($subs) ?>" class="bg-success text-white">
                            <?= htmlspecialchars($krit['kode']) ?><br><small>(<?= number_format($krit['bobot'], 4) ?>)</small>
                          </th>
                        <?php endif; ?>
                      <?php endforeach; ?>
                      <th rowspan="2" class="align-middle bg-primary text-white">Nilai Akhir</th>
                    </tr>
                    <tr>
                      <?php foreach ($kriteria_list as $krit): ?>
                        <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                        <?php foreach ($subs as $sk): ?>
                          <th class="bg-info text-white">
                            <small><?= htmlspecialchars($sk['kode']) ?></small><br><small>(<?= number_format($sk['bobot'], 4) ?>)</small>
                          </th>
                        <?php endforeach; ?>
                      <?php endforeach; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php for ($i = 0; $i < count($alternatif_pemberdayaan); $i++): ?>
                      <tr>
                        <td class="fw-bold text-start">
                          <span class="badge bg-success me-1"><?= htmlspecialchars($alternatif_pemberdayaan[$i]['kode']) ?></span>
                          <?= htmlspecialchars($alternatif_pemberdayaan[$i]['nama_program']) ?>
                        </td>
                        <?php foreach ($kriteria_list as $krit): ?>
                          <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                          <?php foreach ($subs as $sk): ?>
                            <td><?= number_format($hasil_pemberdayaan['detail_per_sub'][$sk['id']]['priority'][$i], 4) ?></td>
                          <?php endforeach; ?>
                        <?php endforeach; ?>
                        <td class="fw-bold bg-light"><?= number_format($hasil_pemberdayaan['nilai_akhir'][$i], 6) ?></td>
                      </tr>
                    <?php endfor; ?>
                  </tbody>
                </table>
              </div>

              <!-- Tombol Collapse Detail Pemberdayaan -->
              <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
                <h5 class="fw-bold mb-0">Detail Matriks & Vektor Prioritas (Pemberdayaan Masyarakat)</h5>
                <button class="btn btn-sm btn-outline-success btn-round" type="button" data-bs-toggle="collapse" data-bs-target="#detailMatriksPer">
                  <i class="fas fa-eye me-1"></i> Tampilkan / Sembunyikan Detail Matriks
                </button>
              </div>

              <div class="collapse" id="detailMatriksPer">
                <?php renderDetailMatriks($hasil_pemberdayaan['detail_per_sub'], $alternatif_pemberdayaan, $kriteria_list, $sub_per_kriteria, 'per'); ?>
              </div>
            <?php endif; ?>
          </div>

        </div>
      </div>
    </div>

  </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<style>
  .detail-sub-header {
    cursor: pointer;
    background: #f8f9fa;
  }

  .detail-chevron {
    transition: transform .15s ease;
  }

  .detail-sub-header:not(.collapsed) .detail-chevron {
    transform: rotate(90deg);
  }

  .detail-sub-grid {
    display: grid;
    grid-template-columns: 14px minmax(0, 1fr) 72px auto;
    align-items: center;
    gap: 10px;
  }

  .badge-sifat {
    display: inline-block;
    min-width: 62px;
    font-weight: 600;
  }

  .detail-sub .table {
    width: auto;
    margin-bottom: .25rem;
    font-size: .8rem;
  }

  .detail-sub .table th,
  .detail-sub .table td {
    padding: .2rem .4rem;
    vertical-align: middle;
    line-height: 1.2;
  }

  .detail-sub .tabel-matriks th,
  .detail-sub .tabel-matriks td {
    min-width: 46px;
  }

  .detail-sub .table small {
    font-size: .68rem;
  }

  .detail-vektor {
    min-width: 260px;
  }

  .sel-diagonal {
    background: #f1f3f5;
    color: #adb5bd;
  }

  .sel-unggul {
    background: rgba(21, 114, 232, .12);
    color: #1572e8;
    font-weight: 600;
  }

  .bar-bobot {
    height: 6px;
    border-radius: 2px;
    background: #ced4da;
    min-width: 2px;
  }

  .bar-bobot.top {
    background: #1572e8;
  }
</style>

<script>
  document.querySelectorAll('.btn-buka-semua, .btn-tutup-semua').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var buka = btn.classList.contains('btn-buka-semua');
      var prefix = btn.getAttribute('data-prefix');
      document.querySelectorAll('.detail-sub-collapse[data-prefix="' + prefix + '"]').forEach(function(el) {
        if (window.bootstrap && bootstrap.Collapse) {
          var c = bootstrap.Collapse.getOrCreateInstance(el, {
            toggle: false
          });
          if (buka) c.show();
          else c.hide();
        } else {
          el.classList.toggle('show', buka);
        }
      });
    });
  });
</script>

<script>
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
  <?php endif; ?>
</script>