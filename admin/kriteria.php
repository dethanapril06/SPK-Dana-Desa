<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

// ======== TENTUKAN PERIODE (dari GET, fallback ke periode aktif) ========
// Mendukung mode "Lihat" dari periode.php: admin bisa membuka periode nonaktif
// lewat ?periode_id=X untuk melihat datanya, tanpa bisa mengubah apa pun.
$periode_id = null;
if (!empty($_GET['periode_id'])) {
  $periode_id = intval($_GET['periode_id']);
}

if (!empty($periode_id)) {
  $stmt = $pdo->prepare("SELECT * FROM periode WHERE id = ?");
  $stmt->execute([$periode_id]);
  $periode_aktif = $stmt->fetch();
} else {
  $periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();
}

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
$mode_lihat = !$periode_aktif['is_active']; // true = periode nonaktif, hanya boleh dilihat

// ======== HANDLE CRUD ========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Pengaman sisi server: tolak semua aksi tulis kalau sedang membuka periode nonaktif,
  // meskipun tombolnya sudah disembunyikan di UI (jaga-jaga dari submit manual/manipulasi).
  if ($mode_lihat) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Periode ini sedang tidak aktif (mode lihat saja). Aktifkan dulu di menu Periode untuk mengedit.'];
    header("Location: kriteria.php?periode_id=" . $periode_id);
    exit;
  }

  $action = $_POST['action'] ?? '';

  if ($action === 'add') {
    $kode       = trim($_POST['kode']);
    $nama       = trim($_POST['nama']);
    $keterangan = trim($_POST['keterangan']);

    // Cek apakah kode sudah digunakan di periode ini
    $stmt_check = $pdo->prepare("SELECT id FROM kriteria WHERE kode = :kode AND periode_id = :periode_id");
    $stmt_check->execute(['kode' => $kode, 'periode_id' => $periode_id]);

    if ($stmt_check->fetch()) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah digunakan pada periode ini."];
    } else {
      try {
        $stmt = $pdo->prepare("
                    INSERT INTO kriteria (periode_id, kode, nama, keterangan)
                    VALUES (:periode_id, :kode, :nama, :keterangan)
                ");
        $stmt->execute([
          'periode_id' => $periode_id,
          'kode'       => $kode,
          'nama'       => $nama,
          'keterangan' => $keterangan,
        ]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Kriteria berhasil ditambahkan!'];
      } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menambahkan kriteria: ' . $e->getMessage()];
      }
    }
    header("Location: kriteria.php?periode_id=" . $periode_id);
    exit;
  }

  if ($action === 'edit') {
    $id         = (int) $_POST['id'];
    $kode       = trim($_POST['kode']);
    $nama       = trim($_POST['nama']);
    $keterangan = trim($_POST['keterangan']);

    // Cek apakah kode sudah digunakan oleh kriteria LAIN di periode ini
    $stmt_check = $pdo->prepare("SELECT id FROM kriteria WHERE kode = :kode AND periode_id = :periode_id AND id != :id");
    $stmt_check->execute(['kode' => $kode, 'periode_id' => $periode_id, 'id' => $id]);

    if ($stmt_check->fetch()) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah digunakan oleh kriteria lain."];
    } else {
      try {
        $stmt = $pdo->prepare("
                    UPDATE kriteria SET kode = :kode, nama = :nama, keterangan = :keterangan
                    WHERE id = :id AND periode_id = :periode_id
                ");
        $stmt->execute([
          'kode'       => $kode,
          'nama'       => $nama,
          'keterangan' => $keterangan,
          'id'         => $id,
          'periode_id' => $periode_id,
        ]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Kriteria berhasil diperbarui!'];
      } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal memperbarui kriteria: ' . $e->getMessage()];
      }
    }
    header("Location: kriteria.php?periode_id=" . $periode_id);
    exit;
  }

  if ($action === 'delete') {
    $id = (int) $_POST['id'];
    try {
      $stmt = $pdo->prepare("DELETE FROM kriteria WHERE id = :id AND periode_id = :periode_id");
      $stmt->execute(['id' => $id, 'periode_id' => $periode_id]);
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Kriteria berhasil dihapus!'];
    } catch (PDOException $e) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menghapus kriteria: ' . $e->getMessage()];
    }
    header("Location: kriteria.php?periode_id=" . $periode_id);
    exit;
  }

  // ======== SALIN STRUKTUR KRITERIA + SUB KRITERIA + SKALA DARI PERIODE LAIN ========
  if ($action === 'salin_struktur') {
    $sumber_periode_id = (int) ($_POST['sumber_periode_id'] ?? 0);

    // Hanya boleh menyalin kalau periode ini masih benar-benar kosong (jaga-jaga dari submit ganda / manipulasi form)
    $stmt_cek_kosong = $pdo->prepare("SELECT COUNT(*) FROM kriteria WHERE periode_id = :pid");
    $stmt_cek_kosong->execute(['pid' => $periode_id]);
    $sudah_ada_kriteria = $stmt_cek_kosong->fetchColumn() > 0;

    if ($sudah_ada_kriteria) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyalin: periode ini sudah punya data kriteria.'];
      header("Location: kriteria.php?periode_id=" . $periode_id);
      exit;
    }

    if (!$sumber_periode_id) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyalin: periode sumber tidak dipilih.'];
      header("Location: kriteria.php?periode_id=" . $periode_id);
      exit;
    }

    try {
      $pdo->beginTransaction();

      // 1. Salin Kriteria (bobot direset ke 0, dihitung ulang lewat Perbandingan Kriteria periode baru)
      $stmt_krit_sumber = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = :pid ORDER BY kode ASC");
      $stmt_krit_sumber->execute(['pid' => $sumber_periode_id]);
      $kriteria_sumber = $stmt_krit_sumber->fetchAll();

      $stmt_ins_krit = $pdo->prepare("
                INSERT INTO kriteria (periode_id, kode, nama, keterangan, bobot)
                VALUES (:pid, :kode, :nama, :keterangan, 0)
            ");

      $map_kriteria = []; // [id_kriteria_lama => id_kriteria_baru]
      foreach ($kriteria_sumber as $k) {
        $stmt_ins_krit->execute([
          'pid' => $periode_id,
          'kode' => $k['kode'],
          'nama' => $k['nama'],
          'keterangan' => $k['keterangan'],
        ]);
        $map_kriteria[$k['id']] = $pdo->lastInsertId();
      }

      // 2. Salin Sub Kriteria (bobot direset ke 0, sisanya termasuk konfigurasi rumus & format ikut disalin)
      $sub_kriteria_sumber = [];
      if (!empty($map_kriteria)) {
        $ids_krit_lama = array_keys($map_kriteria);
        $in = str_repeat('?,', count($ids_krit_lama) - 1) . '?';
        $stmt_sub_sumber = $pdo->prepare("SELECT * FROM sub_kriteria WHERE kriteria_id IN ($in) ORDER BY kriteria_id ASC, kode ASC");
        $stmt_sub_sumber->execute($ids_krit_lama);
        $sub_kriteria_sumber = $stmt_sub_sumber->fetchAll();
      }

      $stmt_ins_sub = $pdo->prepare("
                INSERT INTO sub_kriteria
                    (kriteria_id, kode, nama, bobot, tipe_input, arah, label_pembilang, label_penyebut, format_pembilang, format_penyebut, field_konstanta, metrik_sasaran, satuan)
                VALUES
                    (:kriteria_id, :kode, :nama, 0, :tipe_input, :arah, :label_pembilang, :label_penyebut, :format_pembilang, :format_penyebut, :field_konstanta, :metrik_sasaran, :satuan)
            ");

      $map_sub = []; // [id_sub_lama => id_sub_baru]
      foreach ($sub_kriteria_sumber as $sk) {
        $stmt_ins_sub->execute([
          'kriteria_id' => $map_kriteria[$sk['kriteria_id']],
          'kode' => $sk['kode'],
          'nama' => $sk['nama'],
          'tipe_input' => $sk['tipe_input'],
          'arah' => $sk['arah'],
          'label_pembilang' => $sk['label_pembilang'],
          'label_penyebut' => $sk['label_penyebut'],
          'format_pembilang' => $sk['format_pembilang'],
          'format_penyebut' => $sk['format_penyebut'],
          'field_konstanta' => $sk['field_konstanta'],
          'metrik_sasaran' => $sk['metrik_sasaran'],
          'satuan' => $sk['satuan'],
        ]);
        $map_sub[$sk['id']] = $pdo->lastInsertId();
      }

      // 3. Salin Skala Penilaian tiap Sub Kriteria (ini yang paling menghemat waktu admin)
      $skala_sumber = [];
      if (!empty($map_sub)) {
        $ids_sub_lama = array_keys($map_sub);
        $in2 = str_repeat('?,', count($ids_sub_lama) - 1) . '?';
        $stmt_skala_sumber = $pdo->prepare("SELECT * FROM skala_sub_kriteria WHERE sub_kriteria_id IN ($in2) ORDER BY sub_kriteria_id ASC, nilai ASC");
        $stmt_skala_sumber->execute($ids_sub_lama);
        $skala_sumber = $stmt_skala_sumber->fetchAll();
      }

      $stmt_ins_skala = $pdo->prepare("
                INSERT INTO skala_sub_kriteria (sub_kriteria_id, nama, keterangan, nilai, batas_bawah, batas_atas)
                VALUES (:sub_kriteria_id, :nama, :keterangan, :nilai, :batas_bawah, :batas_atas)
            ");
      foreach ($skala_sumber as $s) {
        $stmt_ins_skala->execute([
          'sub_kriteria_id' => $map_sub[$s['sub_kriteria_id']],
          'nama' => $s['nama'],
          'keterangan' => $s['keterangan'],
          'nilai' => $s['nilai'],
          'batas_bawah' => $s['batas_bawah'],
          'batas_atas' => $s['batas_atas'],
        ]);
      }

      $pdo->commit();

      $jml_krit = count($map_kriteria);
      $jml_sub = count($map_sub);
      $jml_skala = count($skala_sumber);
      $_SESSION['flash'] = [
        'type' => 'success',
        'message' => "Berhasil menyalin $jml_krit kriteria, $jml_sub sub kriteria, dan $jml_skala skala penilaian! Bobot akan dihitung ulang lewat menu Perbandingan Kriteria & Sub Kriteria."
      ];
    } catch (PDOException $e) {
      $pdo->rollBack();
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyalin struktur: ' . $e->getMessage()];
    }

    header("Location: kriteria.php?periode_id=" . $periode_id);
    exit;
  }
}

// ======== FETCH KRITERIA (scope periode aktif) ========
$stmt = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt->execute([$periode_id]);
$kriteria = $stmt->fetchAll();

// ======== CEK PERIODE LAIN YANG PUNYA STRUKTUR KRITERIA (untuk tawaran salin) ========
$periode_sumber_list = [];
if (empty($kriteria)) {
  $stmt_sumber = $pdo->prepare("
        SELECT DISTINCT p.id, p.nama, p.tahun
        FROM periode p
        JOIN kriteria k ON k.periode_id = p.id
        WHERE p.id != :pid
        ORDER BY p.tahun DESC, p.nama DESC
    ");
  $stmt_sumber->execute(['pid' => $periode_id]);
  $periode_sumber_list = $stmt_sumber->fetchAll();
}
$tampilkan_banner_salin = empty($kriteria) && !empty($periode_sumber_list) && !$mode_lihat;

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Kriteria</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="<?= BASE_URL ?>admin/kriteria.php">Kriteria</a></li>
      </ul>
    </div>

    <?php if ($mode_lihat): ?>
      <div class="alert alert-secondary d-flex align-items-center">
        <i class="fas fa-eye fa-lg me-2"></i>
        <div>
          <b>Mode Lihat</b> — periode <b><?= htmlspecialchars($periode_aktif['nama']) ?></b> sedang tidak aktif, data hanya bisa dilihat, tidak bisa diubah.
          Aktifkan periode ini dulu di menu <a href="<?= BASE_URL ?>admin/periode.php" class="alert-link">Periode</a> untuk mengedit.
        </div>
      </div>
    <?php endif; ?>

    <?php if ($tampilkan_banner_salin): ?>
      <div class="card border-primary" id="bannerSalinStruktur">
        <div class="card-body">
          <div class="d-flex align-items-start">
            <i class="fas fa-copy fa-2x text-primary me-3 mt-1"></i>
            <div class="flex-grow-1">
              <h5 class="mb-1">Periode ini masih kosong — salin struktur dari periode sebelumnya?</h5>
              <p class="text-muted mb-3">
                Kalau kriteria dan sub kriteria untuk periode <b><?= htmlspecialchars($periode_aktif['nama']) ?></b> masih sama seperti periode sebelumnya,
                Ochy tidak perlu mengisi ulang dari nol — termasuk skala penilaian tiap sub kriteria yang biasanya paling lama diisi.
                <b>Bobot tetap perlu dihitung ulang</b> lewat Perbandingan Kriteria & Sub Kriteria karena bobot adalah hasil AHP periode lama.
              </p>
              <form method="POST" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="action" value="salin_struktur">
                <select class="form-select form-select-sm" name="sumber_periode_id" style="max-width:280px;" required>
                  <?php foreach ($periode_sumber_list as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-round btn-sm">
                  <i class="fas fa-copy"></i> Salin Struktur Ini
                </button>
                <button type="button" class="btn btn-outline-secondary btn-round btn-sm" onclick="document.getElementById('bannerSalinStruktur').style.display='none';">
                  Mulai Kosong
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="row">
      <div class="col-md-12">
        <div class="card">
          <div class="card-header">
            <div class="d-flex align-items-center">
              <div>
                <h4 class="card-title mb-1">Daftar Kriteria</h4>
                <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
                  <i class="fas fa-calendar-check me-1"></i>
                  <?= htmlspecialchars($periode_aktif['nama']) ?>
                </span>
              </div>
              <button class="btn btn-primary btn-round ms-auto" data-bs-toggle="modal" data-bs-target="#modalTambah" <?= $mode_lihat ? 'disabled style="display:none;"' : '' ?>>
                <i class="fa fa-plus"></i> Tambah Kriteria
              </button>
            </div>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table id="tabelKriteria" class="display table table-striped table-hover">
                <thead>
                  <tr>
                    <th>No</th>
                    <th>Kode</th>
                    <th>Nama Kriteria</th>
                    <th>Keterangan</th>
                    <th>Bobot</th>
                    <?php if (!$mode_lihat): ?><th style="width: 10%">Aksi</th><?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kriteria as $i => $k): ?>
                    <tr>
                      <td><?= $i + 1 ?></td>
                      <td><span class="badge bg-primary"><?= htmlspecialchars($k['kode']) ?></span></td>
                      <td><?= htmlspecialchars($k['nama']) ?></td>
                      <td><?= htmlspecialchars($k['keterangan'] ?? '-') ?></td>
                      <td>
                        <?= $k['bobot'] > 0
                          ? number_format($k['bobot'], 4)
                          : '<span class="text-muted">Belum dihitung</span>' ?>
                      </td>
                      <?php if (!$mode_lihat): ?>
                        <td>
                          <div class="form-button-action">
                            <button type="button" class="btn btn-link btn-primary btn-lg" title="Edit"
                              onclick='editKriteria(
                              <?= (int)$k['id'] ?>,
                              <?= htmlspecialchars(json_encode((string)$k['kode'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                              <?= htmlspecialchars(json_encode((string)$k['nama'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                              <?= htmlspecialchars(json_encode((string)($k['keterangan'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>
                            )'>
                              <i class="fa fa-edit"></i>
                            </button>
                            <button type="button" class="btn btn-link btn-danger" title="Hapus"
                              onclick='hapusKriteria(<?= (int)$k['id'] ?>, <?= htmlspecialchars(json_encode((string)$k['nama'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
                              <i class="fa fa-times"></i>
                            </button>
                          </div>
                        </td>
                      <?php endif; ?>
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

<!-- Modal Tambah -->
<div class="modal fade" id="modalTambah" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <b>Tambah Kriteria</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i>
            <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="add">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-4">
              <div class="form-group">
                <label>Kode <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="kode" placeholder="C1" required>
              </div>
            </div>
            <div class="col-md-8">
              <div class="form-group">
                <label>Nama Kriteria <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="nama" placeholder="Nama Kriteria" required>
              </div>
            </div>
            <div class="col-md-12">
              <div class="form-group">
                <label>Keterangan</label>
                <textarea class="form-control" name="keterangan" rows="3" placeholder="Keterangan (opsional)"></textarea>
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

<!-- Modal Edit -->
<div class="modal fade" id="modalEdit" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <b>Edit Kriteria</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i>
            <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" id="edit_id">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-4">
              <div class="form-group">
                <label>Kode <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="kode" id="edit_kode" required>
              </div>
            </div>
            <div class="col-md-8">
              <div class="form-group">
                <label>Nama Kriteria <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="nama" id="edit_nama" required>
              </div>
            </div>
            <div class="col-md-12">
              <div class="form-group">
                <label>Keterangan</label>
                <textarea class="form-control" name="keterangan" id="edit_keterangan" rows="3"></textarea>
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

<!-- Form Delete Hidden -->
<form id="formDelete" method="POST" style="display:none;">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id" id="delete_id">
</form>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script>
  $(document).ready(function() {
    $('#tabelKriteria').DataTable({
      "pageLength": 10,
    });
  });

  function editKriteria(id, kode, nama, keterangan) {
    $('#edit_id').val(id);
    $('#edit_kode').val(kode);
    $('#edit_nama').val(nama);
    $('#edit_keterangan').val(keterangan);
    $('#modalEdit').modal('show');
  }

  function hapusKriteria(id, nama) {
    swal({
      title: "Hapus Kriteria?",
      text: "Anda yakin ingin menghapus kriteria \"" + nama + "\"? Sub kriteria dan data terkait juga akan terhapus!",
      icon: "warning",
      buttons: {
        cancel: {
          visible: true,
          text: "Batal",
          className: "btn btn-secondary",
        },
        confirm: {
          text: "Ya, Hapus!",
          className: "btn btn-danger",
        },
      },
    }).then((willDelete) => {
      if (willDelete) {
        $('#delete_id').val(id);
        $('#formDelete').submit();
      }
    });
  }

  // Flash message
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal(
      <?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>,
      <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      <?= json_encode((string)$flash['type']) ?>
    );
  <?php endif; ?>
</script>