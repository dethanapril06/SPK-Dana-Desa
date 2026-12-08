<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

// ======== 1. AMBIL PERIODE AKTIF ========
$periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();

if (!$periode_aktif) {
  include __DIR__ . '/../layouts/header.php';
?>
  <div class="container">
    <div class="page-inner">
      <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
        <div class="text-center">
          <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
          <h4 class="fw-bold">Belum Ada Periode Aktif</h4>
          <p class="text-muted mb-4">Silakan buat atau aktifkan periode terlebih dahulu.</p>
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

$periode_id = $periode_aktif['id'];

// Penyebut yang bisa dipilih (harus sama dengan enum sub_kriteria.field_konstanta)
$KONSTANTA_OPTIONS = [
  'jumlah_penduduk' => 'Jumlah Penduduk (dari Data Desa)',
  'jumlah_kk' => 'Jumlah KK (dari Data Desa)',
  'total_usulan_bidang' => 'Total Usulan Anggaran Bidang (jumlah investasi seluruh alternatif di bidang yang sama)',
  'populasi_mp' => 'Populasi Mata Pencaharian Sasaran (otomatis dari aturan sasaran alternatif)',
  'total_pelaku_ekonomi' => 'Total Pelaku Ekonomi Desa (model lama)',
  'total_anggaran' => 'Total Anggaran Desa (model lama)',
];

$TIPE_LABEL = [
  'langsung' => 'Nilai Langsung',
  'daftar' => 'Daftar Cara Lain (jumlah item dihitung otomatis)',
  'rasio_konstanta' => 'Rasio thd Konstanta / Total Bidang',
  'rasio_data' => 'Rasio Dua Data (input manual)',
  'rasio_sasaran' => 'Rasio dari Aturan Sasaran & Data Penduduk (otomatis)',
  'biaya_per_penerima' => 'Efisiensi Biaya (biaya per penerima thd yang termahal di bidang)',
  'rasio_pekerjaan' => 'Rasio thd Kelompok Mata Pencaharian (model lama)',
];
$METRIK_OPTIONS = [
  'terdampak' => 'Warga terdampak = seluruh anggota KK yang punya penerima',
  'penerima' => 'Penerima manfaat langsung (orang)',
  'mp_terbantu' => 'Penduduk mata pencaharian sasaran yang terbantu (irisan penerima dan MP)',
];
$SATUAN_OPTIONS = ['%', 'tahun', 'unit', 'Rp'];
$satuan_tersimpan = $pdo->query("SELECT DISTINCT satuan FROM sub_kriteria WHERE satuan IS NOT NULL AND satuan <> '' ORDER BY satuan")
  ->fetchAll(PDO::FETCH_COLUMN);
foreach ($satuan_tersimpan as $satuan_tersimpan_item) {
  if (!in_array($satuan_tersimpan_item, $SATUAN_OPTIONS, true)) {
    $SATUAN_OPTIONS[] = $satuan_tersimpan_item;
  }
}
// Nilai di database tetap 'normal' / 'terbalik'; yang ditampilkan ke pengguna adalah Benefit / Cost.
$ARAH_LABEL = ['normal' => 'Benefit (besar = baik)', 'terbalik' => 'Cost (kecil = baik)'];

// ======== 2. HANDLE CRUD ========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // CRUD Sub Kriteria
  if ($action === 'add' || $action === 'edit') {
    $kriteria_id = $_POST['kriteria_id'];
    $kode = trim($_POST['kode']);
    $nama = trim($_POST['nama']);
    $tipe_input = $_POST['tipe_input'];
    $arah = $_POST['arah'];
    $label_pembilang = trim($_POST['label_pembilang'] ?? '');
    $label_penyebut = trim($_POST['label_penyebut'] ?? '');
    $format_pembilang = $_POST['format_pembilang'] ?? 'angka';
    $format_penyebut = $_POST['format_penyebut'] ?? 'angka';
    $field_konstanta = $_POST['field_konstanta'] ?? null;
    $pilihan_satuan = trim((string) ($_POST['satuan_pilih'] ?? ''));
    $satuan = $pilihan_satuan;
    if ($pilihan_satuan === '__satuan_baru__') {
      $satuan = trim((string) ($_POST['satuan_baru'] ?? ''));
      $satuan = preg_replace('/\s+/u', ' ', $satuan);
      if ($satuan === null) {
        $satuan = '';
      }
    }

    $metrik_sasaran = $_POST['metrik_sasaran'] ?? null;
    $error_validasi = null;

    if (!isset($TIPE_LABEL[$tipe_input])) {
      $error_validasi = 'Tipe input tidak valid.';
    } elseif (!in_array($arah, ['normal', 'terbalik'], true)) {
      $error_validasi = 'Jenis sub kriteria (benefit atau cost) tidak valid.';
    } elseif ($pilihan_satuan === '__satuan_baru__') {
      if ($satuan === '' || mb_strlen($satuan, 'UTF-8') > 50 || preg_match('/[\x00-\x1F\x7F]/', $satuan)) {
        $error_validasi = 'Satuan baru wajib diisi dan maksimal 50 karakter.';
      }
    } elseif (!in_array($satuan, $SATUAN_OPTIONS, true)) {
      $error_validasi = 'Pilih satuan yang tersedia atau tambahkan satuan baru.';
    }

    // Normalisasi field sesuai tipe_input supaya tidak menyimpan data yang tidak relevan
    if ($tipe_input === 'langsung' || $tipe_input === 'daftar') {
      $label_penyebut = null;
      $format_penyebut = 'angka';
      $field_konstanta = null;
      $metrik_sasaran = null;
      $format_pembilang = 'angka';
    } elseif ($tipe_input === 'rasio_konstanta') {
      $label_penyebut = null;
      $format_penyebut = 'angka';
      $metrik_sasaran = null;
      if (!isset($KONSTANTA_OPTIONS[$field_konstanta ?? ''])) {
        $error_validasi = $error_validasi ?? 'Pilih konstanta penyebut untuk tipe Rasio thd Konstanta.';
      }
    } elseif ($tipe_input === 'rasio_data' || $tipe_input === 'rasio_pekerjaan') {
      $field_konstanta = null;
      $metrik_sasaran = null;
    } elseif ($tipe_input === 'rasio_sasaran') {
      // pembilang dihitung otomatis dari aturan sasaran alternatif + Data Penduduk
      $label_penyebut = null;
      $format_pembilang = 'angka';
      $format_penyebut = 'angka';
      if (!isset($METRIK_OPTIONS[$metrik_sasaran ?? ''])) {
        $error_validasi = $error_validasi ?? 'Pilih sumber pembilang otomatis (terdampak / penerima / MP terbantu).';
      }
      if (!in_array($field_konstanta, ['jumlah_penduduk', 'jumlah_kk', 'populasi_mp'], true)) {
        $error_validasi = $error_validasi ?? 'Penyebut tipe ini harus Jumlah Penduduk, Jumlah KK, atau Populasi MP Sasaran.';
      }
    } elseif ($tipe_input === 'biaya_per_penerima') {
      // pembilang = nilai investasi (input), penyebut = penerima manfaat langsung (otomatis)
      $field_konstanta = null;
      $metrik_sasaran = 'penerima';
      $format_pembilang = 'rupiah';
      $format_penyebut = 'angka';
      if ($label_penyebut === '') {
        $label_penyebut = 'Penerima Manfaat Langsung (orang)';
      }
    }
    if ($field_konstanta === '') {
      $field_konstanta = null;
    }

    if ($error_validasi) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => $error_validasi];
      header("Location: " . BASE_URL . "admin/sub_kriteria.php");
      exit;
    }

    // Pastikan kriteria induk termasuk pada periode aktif
    $stmt_cek_krit = $pdo->prepare("SELECT id FROM kriteria WHERE id = :kid AND periode_id = :pid");
    $stmt_cek_krit->execute(['kid' => (int)$kriteria_id, 'pid' => $periode_id]);
    if (!$stmt_cek_krit->fetchColumn()) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Kriteria induk tidak ditemukan pada periode aktif.'];
      header("Location: " . BASE_URL . "admin/sub_kriteria.php");
      exit;
    }

    if ($action === 'add') {
      $stmt_check = $pdo->prepare("SELECT id FROM sub_kriteria WHERE kode = :kode AND kriteria_id = :kriteria_id");
      $stmt_check->execute(['kode' => $kode, 'kriteria_id' => $kriteria_id]);

      if ($stmt_check->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah ada di kriteria induk tersebut."];
      } else {
        try {
          $stmt = $pdo->prepare("
                        INSERT INTO sub_kriteria
                            (kriteria_id, kode, nama, tipe_input, arah, label_pembilang, label_penyebut, format_pembilang, format_penyebut, field_konstanta, metrik_sasaran, satuan)
                        VALUES
                            (:kriteria_id, :kode, :nama, :tipe_input, :arah, :label_pembilang, :label_penyebut, :format_pembilang, :format_penyebut, :field_konstanta, :metrik_sasaran, :satuan)
                    ");
          $stmt->execute([
            'kriteria_id' => $kriteria_id,
            'kode' => $kode,
            'nama' => $nama,
            'tipe_input' => $tipe_input,
            'arah' => $arah,
            'label_pembilang' => $label_pembilang,
            'label_penyebut' => $label_penyebut,
            'format_pembilang' => $format_pembilang,
            'format_penyebut' => $format_penyebut,
            'field_konstanta' => $field_konstanta,
            'metrik_sasaran' => $metrik_sasaran,
            'satuan' => $satuan,
          ]);
          $_SESSION['flash'] = ['type' => 'success', 'message' => 'Sub Kriteria berhasil ditambahkan!'];
        } catch (PDOException $e) {
          $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menambahkan sub kriteria: ' . $e->getMessage()];
        }
      }
    } else {
      $id = (int) ($_POST['id'] ?? 0);
      $stmt_owner = $pdo->prepare("SELECT sk.id FROM sub_kriteria sk JOIN kriteria k ON k.id = sk.kriteria_id WHERE sk.id = :id AND k.periode_id = :pid");
      $stmt_owner->execute(['id' => $id, 'pid' => $periode_id]);
      if (!$stmt_owner->fetchColumn()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Sub Kriteria tidak ditemukan pada periode aktif.'];
        header("Location: " . BASE_URL . "admin/sub_kriteria.php");
        exit;
      }
      $stmt_check = $pdo->prepare("SELECT id FROM sub_kriteria WHERE kode = :kode AND kriteria_id = :kriteria_id AND id != :id");
      $stmt_check->execute(['kode' => $kode, 'kriteria_id' => $kriteria_id, 'id' => $id]);

      if ($stmt_check->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah dipakai oleh sub kriteria lain di kriteria tersebut."];
      } else {
        try {
          $stmt = $pdo->prepare("
                        UPDATE sub_kriteria SET
                            kriteria_id = :kriteria_id, kode = :kode, nama = :nama,
                            tipe_input = :tipe_input, arah = :arah,
                            label_pembilang = :label_pembilang, label_penyebut = :label_penyebut,
                            format_pembilang = :format_pembilang, format_penyebut = :format_penyebut,
                            field_konstanta = :field_konstanta, metrik_sasaran = :metrik_sasaran, satuan = :satuan
                        WHERE id = :id
                    ");
          $stmt->execute([
            'kriteria_id' => $kriteria_id,
            'kode' => $kode,
            'nama' => $nama,
            'tipe_input' => $tipe_input,
            'arah' => $arah,
            'label_pembilang' => $label_pembilang,
            'label_penyebut' => $label_penyebut,
            'format_pembilang' => $format_pembilang,
            'format_penyebut' => $format_penyebut,
            'field_konstanta' => $field_konstanta,
            'metrik_sasaran' => $metrik_sasaran,
            'satuan' => $satuan,
            'id' => $id,
          ]);
          $_SESSION['flash'] = ['type' => 'success', 'message' => 'Sub Kriteria berhasil diperbarui!'];
        } catch (PDOException $e) {
          $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal memperbarui sub kriteria: ' . $e->getMessage()];
        }
      }
    }
    header("Location: " . BASE_URL . "admin/sub_kriteria.php");
    exit;
  }

  if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    try {
      $stmt = $pdo->prepare("DELETE sk FROM sub_kriteria sk JOIN kriteria k ON k.id = sk.kriteria_id WHERE sk.id = :id AND k.periode_id = :pid");
      $stmt->execute(['id' => $id, 'pid' => $periode_id]);
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Sub Kriteria berhasil dihapus!'];
    } catch (PDOException $e) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menghapus sub kriteria: ' . $e->getMessage()];
    }
    header("Location: " . BASE_URL . "admin/sub_kriteria.php");
    exit;
  }

  // CRUD Skala — DALAM 1 BATCH per sub kriteria
  if ($action === 'simpan_skala_batch') {
    $sub_kriteria_id = (int) ($_POST['sub_kriteria_id'] ?? 0);
    $stmt_owner_sk = $pdo->prepare("SELECT sk.id FROM sub_kriteria sk JOIN kriteria k ON k.id = sk.kriteria_id WHERE sk.id = :sid AND k.periode_id = :pid");
    $stmt_owner_sk->execute(['sid' => $sub_kriteria_id, 'pid' => $periode_id]);
    if (!$stmt_owner_sk->fetchColumn()) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Sub Kriteria tidak ditemukan pada periode aktif.'];
      header("Location: " . BASE_URL . "admin/sub_kriteria.php");
      exit;
    }

    $ids = $_POST['skala_id'] ?? [];
    $namas = $_POST['nama_skala'] ?? [];
    $bawahs = $_POST['batas_bawah'] ?? [];
    $atas_arr = $_POST['batas_atas'] ?? [];
    $nilais = $_POST['nilai_skala'] ?? [];
    $kets = $_POST['keterangan_skala'] ?? [];

    // Validasi rentang batas sebelum transaksi
    $jumlah = count($namas);
    for ($i = 0; $i < $jumlah; $i++) {
      $nama_skala_cek = trim((string)($namas[$i] ?? ''));
      if ($nama_skala_cek === '') continue;
      $bawah_cek = ($bawahs[$i] ?? '') === '' ? null : $bawahs[$i];
      $atas_cek = ($atas_arr[$i] ?? '') === '' ? null : $atas_arr[$i];
      if ($bawah_cek !== null && !is_numeric($bawah_cek)) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Batas bawah pada skala '$nama_skala_cek' harus berupa angka."];
        header("Location: " . BASE_URL . "admin/sub_kriteria.php");
        exit;
      }
      if ($atas_cek !== null && !is_numeric($atas_cek)) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Batas atas pada skala '$nama_skala_cek' harus berupa angka."];
        header("Location: " . BASE_URL . "admin/sub_kriteria.php");
        exit;
      }
      if ($bawah_cek !== null && $atas_cek !== null && (float)$bawah_cek >= (float)$atas_cek) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Skala '$nama_skala_cek': batas bawah harus lebih kecil dari batas atas."];
        header("Location: " . BASE_URL . "admin/sub_kriteria.php");
        exit;
      }
    }

    try {
      $pdo->beginTransaction();

      $stmt_existing = $pdo->prepare("SELECT id FROM skala_sub_kriteria WHERE sub_kriteria_id = :sid");
      $stmt_existing->execute(['sid' => $sub_kriteria_id]);
      $existing_ids = array_column($stmt_existing->fetchAll(), 'id');

      $submitted_ids = array_filter($ids, fn($v) => $v !== '' && $v !== null);
      $ids_to_delete = array_diff($existing_ids, $submitted_ids);
      if (!empty($ids_to_delete)) {
        $in = str_repeat('?,', count($ids_to_delete) - 1) . '?';
        $pdo->prepare("DELETE FROM skala_sub_kriteria WHERE sub_kriteria_id = ? AND id IN ($in)")->execute(array_merge([$sub_kriteria_id], array_values($ids_to_delete)));
      }

      $stmt_update = $pdo->prepare("
                UPDATE skala_sub_kriteria SET nama = :nama, keterangan = :keterangan, nilai = :nilai, batas_bawah = :bawah, batas_atas = :atas
                WHERE id = :id AND sub_kriteria_id = :sid
            ");
      $stmt_insert = $pdo->prepare("
                INSERT INTO skala_sub_kriteria (sub_kriteria_id, nama, keterangan, nilai, batas_bawah, batas_atas)
                VALUES (:sid, :nama, :keterangan, :nilai, :bawah, :atas)
            ");

      for ($i = 0; $i < $jumlah; $i++) {
        $nama_skala = trim($namas[$i] ?? '');
        if ($nama_skala === '') continue;

        $bawah = ($bawahs[$i] ?? '') === '' ? null : $bawahs[$i];
        $atas = ($atas_arr[$i] ?? '') === '' ? null : $atas_arr[$i];
        $nilai = $nilais[$i] ?? 0;
        $ket = trim($kets[$i] ?? '');
        $id = $ids[$i] ?? '';

        if ($id !== '') {
          $stmt_update->execute(['nama' => $nama_skala, 'keterangan' => $ket, 'nilai' => $nilai, 'bawah' => $bawah, 'atas' => $atas, 'id' => (int)$id, 'sid' => $sub_kriteria_id]);
        } else {
          $stmt_insert->execute(['sid' => $sub_kriteria_id, 'nama' => $nama_skala, 'keterangan' => $ket, 'nilai' => $nilai, 'bawah' => $bawah, 'atas' => $atas]);
        }
      }

      $pdo->commit();
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Semua skala berhasil disimpan!'];
    } catch (PDOException $e) {
      $pdo->rollBack();
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan skala: ' . $e->getMessage()];
    }
    header("Location: " . BASE_URL . "admin/sub_kriteria.php");
    exit;
  }
}

// ======== 3. FETCH DATA ========
$stmt_kriteria = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_kriteria->execute([$periode_id]);
$kriteria_list = $stmt_kriteria->fetchAll();

$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama
    FROM sub_kriteria sk
    JOIN kriteria k ON sk.kriteria_id = k.id
    WHERE k.periode_id = ?
    ORDER BY k.kode ASC, sk.kode ASC
");
$stmt_sub->execute([$periode_id]);
$sub_kriteria = $stmt_sub->fetchAll();

$skala_data = [];
if (count($sub_kriteria) > 0) {
  $sub_kriteria_ids = array_column($sub_kriteria, 'id');
  $in_placeholders = str_repeat('?,', count($sub_kriteria_ids) - 1) . '?';
  $stmt_skala = $pdo->prepare("SELECT * FROM skala_sub_kriteria WHERE sub_kriteria_id IN ($in_placeholders) ORDER BY sub_kriteria_id, nilai ASC");
  $stmt_skala->execute($sub_kriteria_ids);
  $skala_all = $stmt_skala->fetchAll();
  foreach ($skala_all as $s) {
    $skala_data[$s['sub_kriteria_id']][] = $s;
  }
}

include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Sub Kriteria & Skala</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="<?= BASE_URL ?>admin/sub_kriteria.php">Sub Kriteria</a></li>
      </ul>
    </div>

    <div class="alert alert-info">
      <i class="fas fa-info-circle"></i>
      Kolom <b>Tipe Input</b> dan <b>Rentang Skala</b> menentukan bagaimana sistem menghitung nilai otomatis di halaman Penilaian Alternatif.
      Tipe <b>Rasio dari Aturan Sasaran</b> menghitung pembilang (terdampak, penerima, MP terbantu) dari aturan sasaran tiap alternatif dan
      <a href="<?= BASE_URL ?>admin/penduduk.php" class="alert-link">Data Penduduk</a>; tipe <b>Efisiensi Biaya</b> membandingkan biaya per penerima dengan yang termahal di bidang yang sama.
      Konstanta desa diisi di menu <a href="<?= BASE_URL ?>admin/data_desa.php" class="alert-link">Data Desa</a>.
    </div>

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
              <button class="btn btn-primary btn-round ms-auto" data-bs-toggle="modal" data-bs-target="#modalTambahSub">
                <i class="fa fa-plus"></i> Tambah Sub Kriteria
              </button>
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
                    <th style="width: 15%">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($sub_kriteria as $i => $sk): ?>
                    <tr>
                      <td><?= $i + 1 ?></td>
                      <td><span class="badge bg-info"><?= htmlspecialchars($sk['kode']) ?></span></td>
                      <td><?= htmlspecialchars($sk['nama']) ?></td>
                      <td><span class="badge bg-primary"><?= htmlspecialchars($sk['kriteria_kode']) ?></span> <?= htmlspecialchars($sk['kriteria_nama']) ?></td>
                      <td><small><?= htmlspecialchars($TIPE_LABEL[$sk['tipe_input']] ?? ($sk['tipe_input'] ?? '')) ?></small></td>
                      <td>
                        <?php if ($sk['arah'] === 'terbalik'): ?>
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
                          <button type="button" class="btn btn-link btn-info btn-lg" title="Kelola Skala"
                            onclick='bukaModalSkala(<?= (int) $sk['id'] ?>, <?= htmlspecialchars(json_encode($sk['kode'] . ' - ' . $sk['nama'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($sk['satuan'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>)'>
                            <i class="fas fa-sliders-h"></i>
                          </button>
                          <button type="button" class="btn btn-link btn-primary btn-lg" title="Edit"
                            onclick='editSubKriteria(<?= htmlspecialchars(json_encode($sk, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>)'>
                            <i class="fa fa-edit"></i>
                          </button>
                          <button type="button" class="btn btn-link btn-danger" title="Hapus"
                            onclick='hapusSubKriteria(<?= (int)$sk['id'] ?>, <?= htmlspecialchars(json_encode((string)$sk['nama'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
                            <i class="fa fa-times"></i>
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

  </div>
</div>

<!-- Modal Tambah Sub Kriteria -->
<div class="modal fade" id="modalTambahSub" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <b>Tambah Sub Kriteria</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i> <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="add">
        <div class="modal-body">
          <?php $prefix = 'add'; ?>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Kriteria Induk <span class="text-danger">*</span></label>
                <select class="form-control" name="kriteria_id" id="<?= $prefix ?>_kriteria_id" required>
                  <option value="">-- Pilih Kriteria --</option>
                  <?php foreach ($kriteria_list as $k): ?>
                    <option value="<?= (int)$k['id'] ?>">[<?= htmlspecialchars($k['kode']) ?>] <?= htmlspecialchars($k['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="col-md-3">
              <div class="form-group">
                <label>Kode <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="kode" id="<?= $prefix ?>_kode" placeholder="mis. S1C1" required>
              </div>
            </div>
            <div class="col-md-3">
              <div class="form-group">
                <label>Satuan <span class="text-danger">*</span></label>
                <select class="form-control" name="satuan_pilih" id="<?= $prefix ?>_satuan" required>
                  <?php foreach ($SATUAN_OPTIONS as $st): ?>
                    <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                  <option value="__satuan_baru__">+ Tambah satuan baru</option>
                </select>
                <input type="text" class="form-control mt-2" name="satuan_baru" id="<?= $prefix ?>_satuan_baru"
                  placeholder="Masukkan satuan baru" maxlength="50" style="display:none;">
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>Nama Sub Kriteria <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="nama" id="<?= $prefix ?>_nama" placeholder="mis. Cakupan Populasi Terdampak" required>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Tipe Input <span class="text-danger">*</span></label>
                <select class="form-control" name="tipe_input" id="<?= $prefix ?>_tipe_input" required>
                  <?php foreach ($TIPE_LABEL as $tk => $tl): ?>
                    <option value="<?= htmlspecialchars($tk, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tl, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
                <small class="form-text text-muted">Pengaturan tipe input ini berlaku untuk periode yang sedang dipilih.</small>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group">
                <label>Jenis Sub Kriteria <span class="text-danger">*</span></label>
                <select class="form-control" name="arah" id="<?= $prefix ?>_arah" required>
                  <option value="normal">Benefit (makin besar makin baik)</option>
                  <option value="terbalik">Cost (makin kecil makin baik)</option>
                </select>
              </div>
            </div>
          </div>
          <div class="form-group" id="<?= $prefix ?>_wrap_metrik" style="display:none;">
            <label>Sumber Pembilang (otomatis)</label>
            <select class="form-control" name="metrik_sasaran" id="<?= $prefix ?>_metrik_sasaran">
              <option value="">-- Pilih Sumber --</option>
              <?php foreach ($METRIK_OPTIONS as $key => $lbl): ?>
                <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" id="<?= $prefix ?>_wrap_konstanta" style="display:none;">
            <label>Penyebut (konstanta / total / data otomatis)</label>
            <select class="form-control" name="field_konstanta" id="<?= $prefix ?>_field_konstanta">
              <option value="">-- Pilih Konstanta --</option>
              <?php foreach ($KONSTANTA_OPTIONS as $key => $lbl): ?>
                <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Label Pembilang (Data Mentah 1)</label>
                <input type="text" class="form-control" name="label_pembilang" id="<?= $prefix ?>_label_pembilang" placeholder="mis. Warga Terdampak">
              </div>
            </div>
            <div class="col-md-6" id="<?= $prefix ?>_wrap_format_pembilang">
              <div class="form-group">
                <label>Format Pembilang</label>
                <select class="form-control" name="format_pembilang" id="<?= $prefix ?>_format_pembilang">
                  <option value="angka">Angka Biasa</option>
                  <option value="rupiah">Format Rupiah (Rp)</option>
                </select>
              </div>
            </div>
          </div>
          <div class="row" id="<?= $prefix ?>_wrap_penyebut" style="display:none;">
            <div class="col-md-6">
              <div class="form-group">
                <label>Label Penyebut (Data Mentah 2)</label>
                <input type="text" class="form-control" name="label_penyebut" id="<?= $prefix ?>_label_penyebut" placeholder="mis. Total Sasaran">
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group">
                <label>Format Penyebut</label>
                <select class="form-control" name="format_penyebut" id="<?= $prefix ?>_format_penyebut">
                  <option value="angka">Angka Biasa</option>
                  <option value="rupiah">Format Rupiah (Rp)</option>
                </select>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Edit Sub Kriteria -->
<div class="modal fade" id="modalEditSub" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <b>Edit Sub Kriteria</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i> <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" id="edit_sub_id">
        <div class="modal-body">
          <?php $prefix = 'edit'; ?>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Kriteria Induk <span class="text-danger">*</span></label>
                <select class="form-control" name="kriteria_id" id="<?= $prefix ?>_kriteria_id" required>
                  <option value="">-- Pilih Kriteria --</option>
                  <?php foreach ($kriteria_list as $k): ?>
                    <option value="<?= (int)$k['id'] ?>">[<?= htmlspecialchars($k['kode']) ?>] <?= htmlspecialchars($k['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="col-md-3">
              <div class="form-group">
                <label>Kode <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="kode" id="<?= $prefix ?>_kode" placeholder="mis. S1C1" required>
              </div>
            </div>
            <div class="col-md-3">
              <div class="form-group">
                <label>Satuan <span class="text-danger">*</span></label>
                <select class="form-control" name="satuan_pilih" id="<?= $prefix ?>_satuan" required>
                  <?php foreach ($SATUAN_OPTIONS as $st): ?>
                    <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                  <option value="__satuan_baru__">+ Tambah satuan baru</option>
                </select>
                <input type="text" class="form-control mt-2" name="satuan_baru" id="<?= $prefix ?>_satuan_baru"
                  placeholder="Masukkan satuan baru" maxlength="50" style="display:none;">
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>Nama Sub Kriteria <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="nama" id="<?= $prefix ?>_nama" placeholder="mis. Cakupan Populasi Terdampak" required>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Tipe Input <span class="text-danger">*</span></label>
                <select class="form-control" name="tipe_input" id="<?= $prefix ?>_tipe_input" required>
                  <?php foreach ($TIPE_LABEL as $tk => $tl): ?>
                    <option value="<?= htmlspecialchars($tk, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tl, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
                <small class="form-text text-muted">Pengaturan tipe input ini berlaku untuk periode yang sedang dipilih.</small>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group">
                <label>Jenis Sub Kriteria <span class="text-danger">*</span></label>
                <select class="form-control" name="arah" id="<?= $prefix ?>_arah" required>
                  <option value="normal">Benefit (makin besar makin baik)</option>
                  <option value="terbalik">Cost (makin kecil makin baik)</option>
                </select>
              </div>
            </div>
          </div>
          <div class="form-group" id="<?= $prefix ?>_wrap_metrik" style="display:none;">
            <label>Sumber Pembilang (otomatis)</label>
            <select class="form-control" name="metrik_sasaran" id="<?= $prefix ?>_metrik_sasaran">
              <option value="">-- Pilih Sumber --</option>
              <?php foreach ($METRIK_OPTIONS as $key => $lbl): ?>
                <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" id="<?= $prefix ?>_wrap_konstanta" style="display:none;">
            <label>Penyebut (konstanta / total / data otomatis)</label>
            <select class="form-control" name="field_konstanta" id="<?= $prefix ?>_field_konstanta">
              <option value="">-- Pilih Konstanta --</option>
              <?php foreach ($KONSTANTA_OPTIONS as $key => $lbl): ?>
                <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label>Label Pembilang (Data Mentah 1)</label>
                <input type="text" class="form-control" name="label_pembilang" id="<?= $prefix ?>_label_pembilang" placeholder="mis. Warga Terdampak">
              </div>
            </div>
            <div class="col-md-6" id="<?= $prefix ?>_wrap_format_pembilang">
              <div class="form-group">
                <label>Format Pembilang</label>
                <select class="form-control" name="format_pembilang" id="<?= $prefix ?>_format_pembilang">
                  <option value="angka">Angka Biasa</option>
                  <option value="rupiah">Format Rupiah (Rp)</option>
                </select>
              </div>
            </div>
          </div>
          <div class="row" id="<?= $prefix ?>_wrap_penyebut" style="display:none;">
            <div class="col-md-6">
              <div class="form-group">
                <label>Label Penyebut (Data Mentah 2)</label>
                <input type="text" class="form-control" name="label_penyebut" id="<?= $prefix ?>_label_penyebut" placeholder="mis. Total Sasaran">
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group">
                <label>Format Penyebut</label>
                <select class="form-control" name="format_penyebut" id="<?= $prefix ?>_format_penyebut">
                  <option value="angka">Angka Biasa</option>
                  <option value="rupiah">Format Rupiah (Rp)</option>
                </select>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Update</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Kelola Skala -->
<div class="modal fade" id="modalKelolaSkala" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title"><b>Kelola Skala Penilaian:</b> <span id="skalaTitle" class="text-primary"></span></h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST" id="formSkalaBatch">
        <input type="hidden" name="action" value="simpan_skala_batch">
        <input type="hidden" name="sub_kriteria_id" id="batch_sub_id">
        <div class="modal-body">
          <div class="alert alert-light border mb-3">
            <i class="fas fa-lightbulb text-warning"></i>
            <b>Batas Bawah</b> bersifat inklusif (&ge;), <b>Batas Atas</b> bersifat eksklusif (&lt;). Kosongkan salah satu untuk rentang terbuka.
            <button type="button" class="btn btn-sm btn-outline-success ms-2" id="btnPresetSkala">
              <i class="fas fa-magic"></i> Terapkan skala standar (Excel v9)
            </button>
            <small class="text-muted d-block mt-1">Baris skala yang dihapus ikut menghapus penilaian yang memakainya. Tombol standar mempertahankan baris yang sudah ada.</small>
          </div>
          <div class="table-responsive">
            <table class="table table-bordered align-middle" id="tabelSkalaBatch">
              <thead class="thead-light">
                <tr>
                  <th style="width:22%">Nama Skala</th>
                  <th style="width:18%">Batas Bawah <span id="batch_satuan_bawah" class="text-muted"></span></th>
                  <th style="width:18%">Batas Atas <span id="batch_satuan_atas" class="text-muted"></span></th>
                  <th style="width:12%">Nilai (1-5)</th>
                  <th>Keterangan</th>
                  <th style="width:5%"></th>
                </tr>
              </thead>
              <tbody id="skalaBatchBody"></tbody>
            </table>
          </div>
          <button type="button" class="btn btn-sm btn-outline-primary" id="btnTambahBarisSkala">
            <i class="fa fa-plus"></i> Tambah Baris
          </button>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success">
            <i class="fas fa-save"></i> Simpan Semua Skala
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Form Delete Hidden -->
<form id="formDeleteSub" method="POST" style="display:none;">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id" id="delete_sub_id">
</form>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script>
  var skalaData = <?= json_encode($skala_data) ?>;

  $(document).ready(function() {
    if ($('#tabelSubKriteria').length) {
      $('#tabelSubKriteria').DataTable({
        "pageLength": 10
      });
    }
    toggleFieldsByTipe('add');
    toggleFieldsByTipe('edit');
    toggleSatuanCustom('add');
    toggleSatuanCustom('edit');
  });

  function toggleSatuanCustom(prefix) {
    var custom = $('#' + prefix + '_satuan').val() === '__satuan_baru__';
    $('#' + prefix + '_satuan_baru').toggle(custom).prop('required', custom);
  }
  $(document).on('change', '[id$="_satuan"]', function() {
    toggleSatuanCustom(this.id.replace('_satuan', ''));
  });

  function toggleFieldsByTipe(prefix) {
    var tipe = $('#' + prefix + '_tipe_input').val();
    $('#' + prefix + '_wrap_konstanta').toggle(tipe === 'rasio_konstanta' || tipe === 'rasio_sasaran');
    $('#' + prefix + '_wrap_metrik').toggle(tipe === 'rasio_sasaran');
    $('#' + prefix + '_wrap_penyebut').toggle(tipe === 'rasio_data' || tipe === 'biaya_per_penerima');
    // Penyebut otomatis hanya menawarkan pilihan yang valid untuk tipenya
    var boleh = tipe === 'rasio_sasaran' ? ['', 'jumlah_penduduk', 'jumlah_kk', 'populasi_mp'] : null;
    var $selKonst = $('#' + prefix + '_field_konstanta');
    $selKonst.find('option').each(function() {
      var ok = boleh === null || boleh.indexOf(this.value) !== -1;
      $(this).prop('disabled', !ok).toggle(ok);
    });
    if (boleh !== null && boleh.indexOf($selKonst.val() || '') === -1) {
      $selKonst.val('');
    }
    if (tipe === 'biaya_per_penerima') {
      $('#' + prefix + '_format_pembilang').val('rupiah');
    }
  }
  $(document).on('change', '[id$="_tipe_input"]', function() {
    var prefix = this.id.replace('_tipe_input', '');
    toggleFieldsByTipe(prefix);
  });

  function editSubKriteria(sk) {
    $('#edit_sub_id').val(sk.id);
    $('#edit_kriteria_id').val(sk.kriteria_id);
    $('#edit_kode').val(sk.kode);
    $('#edit_nama').val(sk.nama);
    $('#edit_tipe_input').val(sk.tipe_input);
    $('#edit_arah').val(sk.arah);
    $('#edit_label_pembilang').val(sk.label_pembilang);
    $('#edit_label_penyebut').val(sk.label_penyebut);
    $('#edit_format_pembilang').val(sk.format_pembilang || 'angka');
    $('#edit_format_penyebut').val(sk.format_penyebut || 'angka');
    $('#edit_field_konstanta').val(sk.field_konstanta);
    $('#edit_metrik_sasaran').val(sk.metrik_sasaran);
    var satuanOptions = $('#edit_satuan option').map(function() {
      return this.value;
    }).get();
    if (satuanOptions.indexOf(sk.satuan) !== -1) {
      $('#edit_satuan').val(sk.satuan);
      $('#edit_satuan_baru').val('');
    } else {
      $('#edit_satuan').val('__satuan_baru__');
      $('#edit_satuan_baru').val(sk.satuan);
    }
    toggleSatuanCustom('edit');
    toggleFieldsByTipe('edit');
    $('#modalEditSub').modal('show');
  }

  function hapusSubKriteria(id, nama) {
    swal({
      title: "Hapus Sub Kriteria?",
      text: "Anda yakin ingin menghapus \"" + nama + "\"? Semua skala & penilaian terkait juga akan terhapus!",
      icon: "warning",
      buttons: {
        cancel: {
          visible: true,
          text: "Batal",
          className: "btn btn-secondary"
        },
        confirm: {
          text: "Ya, Hapus!",
          className: "btn btn-danger"
        },
      },
    }).then((willDelete) => {
      if (willDelete) {
        $('#delete_sub_id').val(id);
        $('#formDeleteSub').submit();
      }
    });
  }

  var DEFAULT_ROWS = [{
      nama: 'Sangat Rendah',
      nilai: 1
    },
    {
      nama: 'Rendah',
      nilai: 2
    },
    {
      nama: 'Cukup',
      nilai: 3
    },
    {
      nama: 'Tinggi',
      nilai: 4
    },
    {
      nama: 'Sangat Tinggi',
      nilai: 5
    },
  ];

  // Angka dari database datang sebagai "20.0000"; tampilkan "20" jika bulat, dan tetap "2.5" / "2.0001" jika berdesimal
  function rapikanAngka(v) {
    if (v === null || v === undefined || v === '') return '';
    var n = parseFloat(v);
    return isNaN(n) ? '' : String(n);
  }

  function buatBarisSkala(s) {
    s = s || {};
    var tr = $('<tr></tr>');
    tr.append('<td><input type="hidden" class="f-id" value="' + (s.id || '') + '">' +
      '<input type="text" class="form-control f-nama" value="' + escapeHtml(s.nama || '') + '" placeholder="mis. Sangat Rendah" required></td>');
    tr.append('<td><input type="number" step="0.01" class="form-control f-bawah" value="' + rapikanAngka(s.batas_bawah) + '" placeholder="tak terbatas"></td>');
    tr.append('<td><input type="number" step="0.01" class="form-control f-atas" value="' + rapikanAngka(s.batas_atas) + '" placeholder="tak terbatas"></td>');
    tr.append('<td><input type="number" step="0.01" min="1" max="5" class="form-control f-nilai" value="' + rapikanAngka(s.nilai) + '" required></td>');
    tr.append('<td><input type="text" class="form-control f-ket" value="' + escapeHtml(s.keterangan || '') + '" placeholder="opsional"></td>');
    tr.append('<td class="text-center"><button type="button" class="btn btn-link btn-danger btn-hapus-baris-skala" title="Hapus baris"><i class="fa fa-times"></i></button></td>');
    return tr;
  }

  var skalaKodeAktif = '';

  // Skala standar sesuai Excel v9: [nilai, batas bawah (>=), batas atas (<)]
  var PCT4 = [
    [1, null, 20],
    [2, 20, 40],
    [3, 40, 60],
    [4, 60, 80],
    [5, 80, null]
  ];
  var PRESET_SKALA = {
    S1C1: PCT4,
    S2C1: [
      [1, 0, 1],
      [2, 1, 2],
      [3, 2, 3],
      [4, 3, 4],
      [5, 4, null]
    ],
    S1C2: [
      [1, null, 2],
      [2, 2, 5],
      [3, 5, 10],
      [4, 10, 30],
      [5, 30, null]
    ],
    S2C2: PCT4,
    S1C3: [
      [1, null, 2],
      [2, 2, 5],
      [3, 5, 10],
      [4, 10, 15],
      [5, 15, null]
    ],
    S2C3: [
      [1, null, 2],
      [2, 2, 4],
      [3, 4, 6],
      [4, 6, 8],
      [5, 8, null]
    ],
    S1C4: [
      [1, null, 10],
      [2, 10, 20],
      [3, 20, 30],
      [4, 30, 40],
      [5, 40, null]
    ],
    S2C4: PCT4,
    S1C5: PCT4,
    S2C5: PCT4
  };
  var NAMA_SKALA = {
    1: 'Sangat Rendah',
    2: 'Rendah',
    3: 'Cukup',
    4: 'Tinggi',
    5: 'Sangat Tinggi'
  };

  $('#btnPresetSkala').click(function() {
    var p = PRESET_SKALA[skalaKodeAktif];
    if (!p) {
      swal('Info', 'Belum ada skala standar untuk kode ' + skalaKodeAktif + '.', 'info');
      return;
    }
    var idPerNilai = {};
    $('#skalaBatchBody tr').each(function() {
      var n = parseFloat($(this).find('.f-nilai').val());
      var id = $(this).find('.f-id').val();
      if (id && !isNaN(n) && idPerNilai[n] === undefined) idPerNilai[n] = id;
    });
    var body = $('#skalaBatchBody');
    body.empty();
    p.forEach(function(r) {
      body.append(buatBarisSkala({
        id: idPerNilai[r[0]] || '',
        nama: NAMA_SKALA[r[0]],
        nilai: r[0],
        batas_bawah: r[1],
        batas_atas: r[2]
      }));
    });
  });

  function bukaModalSkala(subId, title, satuan) {
    skalaKodeAktif = String(title).split(' - ')[0].trim();
    $('#skalaTitle').text(title);
    $('#batch_sub_id').val(subId);
    $('#batch_satuan_bawah, #batch_satuan_atas').text(satuan ? '(' + satuan + ')' : '');

    var body = $('#skalaBatchBody');
    body.empty();

    var data = skalaData[subId] || [];
    if (data.length > 0) {
      data.forEach(function(s) {
        body.append(buatBarisSkala(s));
      });
    } else {
      DEFAULT_ROWS.forEach(function(s) {
        body.append(buatBarisSkala(s));
      });
    }

    $('#modalKelolaSkala').modal('show');
  }

  $('#btnTambahBarisSkala').click(function() {
    $('#skalaBatchBody').append(buatBarisSkala({}));
  });

  $(document).on('click', '.btn-hapus-baris-skala', function() {
    $(this).closest('tr').remove();
  });

  $('#formSkalaBatch').on('submit', function() {
    var $form = $(this);
    $form.find('input[name^="nama_skala"], input[name^="batas_bawah"], input[name^="batas_atas"], input[name^="nilai_skala"], input[name^="keterangan_skala"], input[name^="skala_id"]').remove();

    $('#skalaBatchBody tr').each(function() {
      var row = $(this);
      $form.append('<input type="hidden" name="skala_id[]" value="' + row.find('.f-id').val() + '">');
      $form.append('<input type="hidden" name="nama_skala[]" value="' + escapeHtml(row.find('.f-nama').val()) + '">');
      $form.append('<input type="hidden" name="batas_bawah[]" value="' + row.find('.f-bawah').val() + '">');
      $form.append('<input type="hidden" name="batas_atas[]" value="' + row.find('.f-atas').val() + '">');
      $form.append('<input type="hidden" name="nilai_skala[]" value="' + row.find('.f-nilai').val() + '">');
      $form.append('<input type="hidden" name="keterangan_skala[]" value="' + escapeHtml(row.find('.f-ket').val()) + '">');
    });
  });

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(text || ''));
    return div.innerHTML.replace(/'/g, '&#39;').replace(/"/g, '&quot;');
  }

  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
  <?php endif; ?>
</script>