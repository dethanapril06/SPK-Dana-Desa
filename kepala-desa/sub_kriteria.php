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
    include __DIR__ . '/../layouts/footer-kepala-desa.php';
    exit;
}

$periode_id = $periode_aktif['id'];

$TIPE_LABEL = [
    'langsung' => 'Nilai Langsung',
    'daftar' => 'Daftar Cara Lain (jumlah item dihitung otomatis)',
    'rasio_konstanta' => 'Rasio terhadap Konstanta / Total Bidang',
    'rasio_data' => 'Rasio Dua Data',
    'rasio_sasaran' => 'Rasio Aturan Sasaran (otomatis)',
    'biaya_per_penerima' => 'Efisiensi Biaya per Penerima',
    'rasio_pekerjaan' => 'Rasio Mata Pencaharian',
];
$KONSTANTA_LABEL = [
    'jumlah_penduduk' => 'Jumlah Penduduk',
    'jumlah_kk' => 'Jumlah KK',
    'total_usulan_bidang' => 'Total Usulan Anggaran Bidang',
    'populasi_mp' => 'Populasi Mata Pencaharian Sasaran',
    'total_pelaku_ekonomi' => 'Total Pelaku Ekonomi',
    'total_anggaran' => 'Total Anggaran Desa',
];
$METRIK_LABEL = [
    'terdampak' => 'Warga terdampak',
    'penerima' => 'Penerima manfaat langsung',
    'mp_terbantu' => 'MP terbantu',
];

// ======== 2. FETCH DATA (Hanya untuk Periode Tampilan) ========

// Mengambil list kriteria hanya di periode tampilan.
$stmt_kriteria = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_kriteria->execute([$periode_id]);
$kriteria_list = $stmt_kriteria->fetchAll();

// Mengambil sub kriteria yang terhubung ke kriteria di periode tampilan.
$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama 
    FROM sub_kriteria sk 
    JOIN kriteria k ON sk.kriteria_id = k.id 
    WHERE k.periode_id = ?
    ORDER BY k.kode ASC, sk.kode ASC
");
$stmt_sub->execute([$periode_id]);
$sub_kriteria = $stmt_sub->fetchAll();

// Fetch skala (Mengambil skala yang berelasi dengan sub kriteria di atas)
$skala_data = [];
if (count($sub_kriteria) > 0) {
    // Ambil semua ID sub kriteria yang valid untuk periode ini
    $sub_kriteria_ids = array_column($sub_kriteria, 'id');
    $in_placeholders = str_repeat('?,', count($sub_kriteria_ids) - 1) . '?';
    
    $stmt_skala = $pdo->prepare("SELECT * FROM skala_sub_kriteria WHERE sub_kriteria_id IN ($in_placeholders) ORDER BY sub_kriteria_id, nilai ASC");
    $stmt_skala->execute($sub_kriteria_ids);
    $skala_all = $stmt_skala->fetchAll();
    
    foreach ($skala_all as $s) {
        $skala_data[$s['sub_kriteria_id']][] = $s;
    }
}

// Include Header
include __DIR__ . '/../layouts/header-kepala-desa.php';
?>

      <div class="container">
        <div class="page-inner">
          <div class="page-header">
            <h3 class="fw-bold mb-3">Data Sub Kriteria & Skala</h3>
            <ul class="breadcrumbs mb-3">
              <li class="nav-home">
                <a href="<?= BASE_URL ?>kepala-desa/dashboard.php"><i class="icon-home"></i></a>
              </li>
              <li class="separator"><i class="icon-arrow-right"></i></li>
              <li class="nav-item"><a href="<?= BASE_URL ?>kepala-desa/sub_kriteria.php">Sub Kriteria</a></li>
            </ul>
          </div>

          <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            Tipe input, arah Benefit/Cost, dan rentang skala menentukan cara nilai penilaian dibentuk.
            Beberapa tipe mengambil data otomatis dari sasaran alternatif dan data desa.
          </div>

          <!-- Sub Kriteria Table -->
          <div class="row">
            <div class="col-md-12">
              <div class="card">
                <div class="card-header">
                  <div class="d-flex align-items-center">
                    <div>
                        <h4 class="card-title mb-1">Daftar Sub Kriteria</h4>
                        <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
                            <i class="fas fa-calendar-check me-1"></i>
                            <?= htmlspecialchars($periode_aktif['nama']) ?>
                        </span>
                    </div>
                  </div>
                </div>
                <div class="card-body">
                  <div class="table-responsive">
                    <table id="tabelSubKriteria" class="display table table-striped table-hover">
                      <thead>
                        <tr>
                          <th>No</th>
                          <th>Kode</th>
                          <th>Nama Sub Kriteria</th>
                          <th>Kriteria Induk</th>
                          <th>Tipe Input</th>
                          <th>Jenis</th>
                          <th>Bobot</th>
                          <th>Jumlah Skala</th>
                          <th style="width: 10%">Detail Skala</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($sub_kriteria as $i => $sk): ?>
                        <tr>
                          <td><?= $i + 1 ?></td>
                          <td><span class="badge bg-info"><?= htmlspecialchars($sk['kode']) ?></span></td>
                          <td>
                            <?= htmlspecialchars($sk['nama']) ?>
                            <?php if (!empty($sk['label_pembilang'])): ?>
                              <small class="text-muted d-block">
                                <?= htmlspecialchars($sk['label_pembilang']) ?>
                                <?php if (!empty($sk['label_penyebut'])): ?>
                                  / <?= htmlspecialchars($sk['label_penyebut']) ?>
                                <?php elseif (!empty($sk['field_konstanta'])): ?>
                                  / <?= htmlspecialchars($KONSTANTA_LABEL[$sk['field_konstanta']] ?? $sk['field_konstanta']) ?>
                                <?php endif; ?>
                              </small>
                            <?php endif; ?>
                            <?php if (!empty($sk['metrik_sasaran'])): ?>
                              <small class="text-muted d-block">Sumber otomatis: <?= htmlspecialchars($METRIK_LABEL[$sk['metrik_sasaran']] ?? $sk['metrik_sasaran']) ?></small>
                            <?php endif; ?>
                          </td>
                          <td><span class="badge bg-primary"><?= htmlspecialchars($sk['kriteria_kode']) ?></span> <?= htmlspecialchars($sk['kriteria_nama']) ?></td>
                          <td><small><?= htmlspecialchars($TIPE_LABEL[$sk['tipe_input'] ?? ''] ?? ($sk['tipe_input'] ?? '')) ?></small></td>
                          <td>
                            <?php if (($sk['arah'] ?? 'normal') === 'terbalik'): ?>
                              <span class="badge bg-warning text-dark"><i class="fas fa-exchange-alt"></i> Cost</span>
                            <?php else: ?>
                              <span class="badge bg-success">Benefit</span>
                            <?php endif; ?>
                          </td>
                          <td><?= $sk['bobot'] > 0 ? formatAngka($sk['bobot'], 4) : '<span class="text-muted">Belum dihitung</span>' ?></td>
                          <td>
                            <?php $jumlah_skala = isset($skala_data[$sk['id']]) ? count($skala_data[$sk['id']]) : 0; ?>
                            <span class="badge bg-<?= $jumlah_skala > 0 ? 'success' : 'secondary' ?>"><?= $jumlah_skala ?> skala</span>
                          </td>
                          <td>
                            <div class="form-button-action">
                              <button type="button" class="btn btn-link btn-info btn-lg" title="Lihat Skala"
                                onclick='lihatSkala(<?= (int)$sk['id'] ?>, <?= htmlspecialchars(json_encode($sk['kode'] . ' - ' . $sk['nama'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
                                <i class="fas fa-eye"></i> Lihat Skala
                              </button>
                            </div>
                          </td>
                        </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Skala Section -->
          <div class="row" id="skalaSection" style="display:none;">
            <div class="col-md-12">
              <div class="card">
                <div class="card-header">
                  <div class="d-flex align-items-center">
                    <h4 class="card-title">Detail Skala Penilaian: <span id="skalaTitle" class="text-primary"></span></h4>
                  </div>
                </div>
                <div class="card-body">
                  <div class="table-responsive">
                    <table class="table table-striped table-hover">
                      <thead>
                        <tr>
                          <th>No</th>
                          <th>Nama Skala</th>
                          <th>Keterangan</th>
                          <th>Rentang Nilai</th>
                          <th>Nilai</th>
                        </tr>
                      </thead>
                      <tbody id="skalaBody">
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

<?php include __DIR__ . '/../layouts/footer-kepala-desa.php'; ?>

<script>
  // Skala data from PHP
  var skalaData = <?= json_encode($skala_data) ?>;
  var currentSubId = null;

  $(document).ready(function() {
    if ($('#tabelSubKriteria').length) {
      $('#tabelSubKriteria').DataTable({ "pageLength": 10 });
    }
  });

  function lihatSkala(subId, title) {
    currentSubId = subId;
    $('#skalaTitle').text(title);
    $('#skala_sub_id').val(subId);
    $('#skalaSection').slideDown();
    renderSkala(subId);
    
    // Scroll ke section skala
    $('html, body').animate({ scrollTop: $('#skalaSection').offset().top - 80 }, 500);
  }

  function renderSkala(subId) {
    var body = $('#skalaBody');
    body.empty();
    var data = skalaData[subId] || [];
    
    if (data.length === 0) {
      body.append('<tr><td colspan="5" class="text-center text-muted">Belum ada skala penilaian.</td></tr>');
      return;
    }
    
    data.forEach(function(s, i) {
      var formatAngkaJs = function(v) {
        var n = parseFloat(v);
        return isNaN(n) ? String(v) : String(n);
      };
      var batasBawah = s.batas_bawah === null ? 'tanpa batas bawah' : formatAngkaJs(s.batas_bawah);
      var batasAtas = s.batas_atas === null ? 'tanpa batas atas' : formatAngkaJs(s.batas_atas);
      body.append(
        '<tr>' +
          '<td>' + (i + 1) + '</td>' +
          '<td><span class="badge bg-warning text-dark">' + escapeHtml(s.nama) + '</span></td>' +
          '<td>' + escapeHtml(s.keterangan || '-') + '</td>' +
          '<td>[' + escapeHtml(String(batasBawah)) + ', ' + escapeHtml(String(batasAtas)) + ')</td>' +
          '<td><b>' + escapeHtml(formatAngkaJs(s.nilai)) + '</b></td>' +
        '</tr>'
      );
    });
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(text));
    return div.innerHTML;
  }
</script>