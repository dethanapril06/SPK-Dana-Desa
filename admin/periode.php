<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

$periode = $pdo->query("SELECT * FROM periode ORDER BY tahun DESC, nama DESC")->fetchAll();

// ======== HANDLE CRUD ========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $nama            = trim($_POST['nama'] ?? '');
        $tahun           = (int) trim($_POST['tahun'] ?? '0');
        $tanggal_mulai   = trim($_POST['tanggal_mulai'] ?? '');
        $tanggal_selesai = trim($_POST['tanggal_selesai'] ?? '');
        $is_active       = (($_POST['is_active'] ?? '') === 'aktif') ? 1 : 0;
        $keterangan      = trim($_POST['keterangan'] ?? '');

        if ($nama === '' || $tahun < 1901 || $tahun > 2155) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Nama periode wajib diisi dan tahun harus antara 1901 hingga 2155.'];
            header("Location: periode.php");
            exit;
        }
        if ($tanggal_mulai !== '' && $tanggal_selesai !== '' && $tanggal_selesai < $tanggal_mulai) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'];
            header("Location: periode.php");
            exit;
        }

        try {
            $pdo->beginTransaction(); // Mulai transaksi database

            // Jika periode baru ini di-set Aktif, non-aktifkan semua periode lainnya terlebih dahulu
            if ($is_active === 1) {
                $pdo->exec("UPDATE periode SET is_active = 0");
            }

            $stmt = $pdo->prepare("
                INSERT INTO periode (nama, tahun, tanggal_mulai, tanggal_selesai, is_active, keterangan)
                VALUES (:nama, :tahun, :tanggal_mulai, :tanggal_selesai, :is_active, :keterangan)
            ");
            $stmt->execute([
                'nama'            => $nama,
                'tahun'           => $tahun,
                'tanggal_mulai'   => $tanggal_mulai !== '' ? $tanggal_mulai : null,
                'tanggal_selesai' => $tanggal_selesai !== '' ? $tanggal_selesai : null,
                'is_active'       => $is_active,
                'keterangan'      => $keterangan,
            ]);
            
            $pdo->commit(); // Simpan perubahan secara permanen
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Periode berhasil ditambahkan!'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack(); // Batalkan semua jika ada error
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menambahkan periode: ' . $e->getMessage()];
        }
        header("Location: periode.php");
        exit;
    }

    if ($action === 'edit') {
        $id              = (int) ($_POST['id'] ?? 0);
        $nama            = trim($_POST['nama'] ?? '');
        $tahun           = (int) trim($_POST['tahun'] ?? '0');
        $tanggal_mulai   = trim($_POST['tanggal_mulai'] ?? '');
        $tanggal_selesai = trim($_POST['tanggal_selesai'] ?? '');
        $is_active       = (($_POST['is_active'] ?? '') === 'aktif') ? 1 : 0;
        $keterangan      = trim($_POST['keterangan'] ?? '');

        if ($nama === '' || $tahun < 1901 || $tahun > 2155) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Nama periode wajib diisi dan tahun harus antara 1901 hingga 2155.'];
            header("Location: periode.php");
            exit;
        }
        if ($tanggal_mulai !== '' && $tanggal_selesai !== '' && $tanggal_selesai < $tanggal_mulai) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'];
            header("Location: periode.php");
            exit;
        }
        
        try {
            $pdo->beginTransaction();

            // Jika periode ini diubah jadi Aktif, non-aktifkan semua periode LAINNYA
            if ($is_active === 1) {
                $stmtNonAktif = $pdo->prepare("UPDATE periode SET is_active = 0 WHERE id != :id");
                $stmtNonAktif->execute(['id' => $id]);
            }

            $stmt = $pdo->prepare("
                UPDATE periode SET nama = :nama, tahun = :tahun, tanggal_mulai = :tanggal_mulai, tanggal_selesai = :tanggal_selesai, is_active = :is_active, keterangan = :keterangan
                WHERE id = :id
            ");
            $stmt->execute([
                'nama'            => $nama,
                'tahun'           => $tahun,
                'tanggal_mulai'   => $tanggal_mulai !== '' ? $tanggal_mulai : null,
                'tanggal_selesai' => $tanggal_selesai !== '' ? $tanggal_selesai : null,
                'is_active'       => $is_active,
                'keterangan'      => $keterangan,
                'id'              => $id,
            ]);

            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Periode berhasil diperbarui!'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal memperbarui periode: ' . $e->getMessage()];
        }
        header("Location: periode.php");
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            // Bersihkan tabel data_desa_pekerjaan yang tidak punya FK CASCADE ke periode
            $pdo->prepare("DELETE FROM data_desa_pekerjaan WHERE periode_id = :id")->execute(['id' => $id]);
            $stmt = $pdo->prepare("DELETE FROM periode WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Periode berhasil dihapus!'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menghapus periode: ' . $e->getMessage()];
        }
        header("Location: periode.php");
        exit;
    }

    // ======== TOGGLE STATUS AKTIF/TIDAK AKTIF (tombol on/off di kotak periode) ========
    if ($action === 'toggle_status') {
        $id     = (int) $_POST['id'];
        $status = ((int) ($_POST['status'] ?? 0)) === 1 ? 1 : 0;

        try {
            $pdo->beginTransaction();

            // Kalau diaktifkan, non-aktifkan semua periode lain dulu (hanya boleh 1 yang aktif)
            if ($status === 1) {
                $pdo->exec("UPDATE periode SET is_active = 0");
            }

            $stmt = $pdo->prepare("UPDATE periode SET is_active = :status WHERE id = :id");
            $stmt->execute(['status' => $status, 'id' => $id]);

            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Status periode berhasil diperbarui!'];
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal mengubah status periode: ' . $e->getMessage()];
        }
        header("Location: periode.php");
        exit;
    }
}

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

  <div class="container">
    <div class="page-inner">
      <div class="page-header">
        <h3 class="fw-bold mb-3">Data Periode</h3>
        <ul class="breadcrumbs mb-3">
          <li class="nav-home">
            <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
          </li>
          <li class="separator"><i class="icon-arrow-right"></i></li>
          <li class="nav-item"><a href="<?= BASE_URL ?>admin/periode.php">Periode</a></li>
        </ul>
      </div>

      <div class="d-flex align-items-center mb-3">
        <h4 class="mb-0">Daftar Periode</h4>
        <button class="btn btn-primary btn-round ms-auto" data-bs-toggle="modal" data-bs-target="#modalTambah">
          <i class="fa fa-plus"></i> Tambah Periode
        </button>
      </div>

      <?php if (empty($periode)): ?>
        <div class="alert alert-info">
          <i class="fas fa-info-circle"></i> Belum ada periode. Klik "Tambah Periode" untuk membuat yang pertama.
        </div>
      <?php else: ?>
      <div class="row">
        <?php foreach ($periode as $p): ?>
        <div class="col-md-4 col-lg-3 mb-4">
          <div class="card h-100 <?= $p['is_active'] ? 'border-success' : '' ?>">
            <div class="card-body text-center d-flex flex-column">

              <h5 class="fw-bold mb-1">Periode <?= htmlspecialchars($p['tahun']) ?></h5>
              <p class="text-muted small mb-3"><?= htmlspecialchars($p['nama']) ?></p>

              <a href="<?= BASE_URL ?><?= $p['is_active'] ? 'admin/dashboard.php' : 'admin/hasil.php?periode_id=' . $p['id'] ?>"
                 class="btn <?= $p['is_active'] ? 'btn-primary' : 'btn-outline-secondary' ?> btn-round btn-sm mb-3">
                <?= $p['is_active'] ? '<i class="fas fa-cogs me-1"></i> Kelola' : '<i class="fas fa-eye me-1"></i> Lihat' ?>
              </a>

              <div class="d-flex align-items-center justify-content-between border-top pt-3 mt-auto">
                <span class="fw-bold small text-muted">Status</span>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input toggle-status-periode" type="checkbox" role="switch"
                         style="width: 2.5em; height: 1.3em; cursor:pointer;"
                         data-id="<?= $p['id'] ?>"
                         <?= $p['is_active'] ? 'checked' : '' ?>>
                </div>
              </div>
              <div class="small fw-bold mt-1 <?= $p['is_active'] ? 'text-success' : 'text-muted' ?>" id="statusLabel<?= $p['id'] ?>">
                <?= $p['is_active'] ? 'Aktif' : 'Tidak Aktif' ?>
              </div>

              <div class="mt-3 d-flex justify-content-center gap-1 border-top pt-2">
                <button type="button" class="btn btn-link btn-sm btn-primary" title="Edit"
                  onclick='editPeriode(
                    <?= (int)$p['id'] ?>,
                    <?= htmlspecialchars(json_encode((string)($p['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                    <?= htmlspecialchars(json_encode((string)($p['tahun'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                    <?= htmlspecialchars(json_encode((string)($p['tanggal_mulai'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                    <?= htmlspecialchars(json_encode((string)($p['tanggal_selesai'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                    <?= htmlspecialchars(json_encode((string)($p['keterangan'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,
                    <?= htmlspecialchars(json_encode($p['is_active'] ? 'aktif' : 'non-aktif'), ENT_QUOTES, 'UTF-8') ?>
                  )'>
                  <i class="fa fa-edit"></i> Edit
                </button>
                <button type="button" class="btn btn-link btn-sm text-danger" title="Hapus"
                  onclick='hapusPeriode(<?= (int)$p['id'] ?>, <?= htmlspecialchars(json_encode((string)($p['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
                  <i class="fa fa-times"></i> Hapus
                </button>
              </div>

            </div>
          </div>

          <!-- Form tersembunyi untuk toggle status kotak ini -->
          <form method="POST" id="formToggle<?= $p['id'] ?>" style="display:none;">
            <input type="hidden" name="action" value="toggle_status">
            <input type="hidden" name="id" value="<?= $p['id'] ?>">
            <input type="hidden" name="status" id="toggleStatusValue<?= $p['id'] ?>" value="<?= $p['is_active'] ?>">
          </form>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div>
  </div>

  <!-- Modal Tambah -->
  <div class="modal fade" id="modalTambah" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <div class="modal-header border-0">
          <h5 class="modal-title">
            <b>Tambah Periode</b>
          </h5>
          <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="modal-body">
            <div class="row">
              <div class="col-md-8">
                <div class="form-group">
                  <label>Nama Periode <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="nama" placeholder="Nama Periode" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tahun <span class="text-danger">*</span></label>
                  <input type="number" class="form-control" name="tahun" placeholder="Tahun" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tanggal Mulai <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="tanggal_mulai" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tanggal Selesai <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="tanggal_selesai" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Status <span class="text-danger">*</span></label>
                  <select class="form-control" name="is_active" required>
                    <option value="aktif">Aktif</option>
                    <option value="non-aktif">Non-Aktif</option>
                  </select>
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
            <b>Edit Periode</b>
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
              <div class="col-md-8">
                <div class="form-group">
                  <label>Nama Periode <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="nama" id="edit_nama" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tahun <span class="text-danger">*</span></label>
                  <input type="number" class="form-control" name="tahun" id="edit_tahun" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tanggal Mulai <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="tanggal_mulai" id="edit_tanggal_mulai" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Tanggal Selesai <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="tanggal_selesai" id="edit_tanggal_selesai" required>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-group">
                  <label>Status <span class="text-danger">*</span></label>
                  <select class="form-control" name="is_active" id="edit_is_active" required>
                    <option value="aktif">Aktif</option>
                    <option value="non-aktif">Non-Aktif</option>
                  </select>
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
  function editPeriode(id, nama, tahun, tanggal_mulai, tanggal_selesai, keterangan, is_active) {
    $('#edit_id').val(id);
    $('#edit_nama').val(nama);
    $('#edit_tahun').val(tahun);
    $('#edit_tanggal_mulai').val(tanggal_mulai);
    $('#edit_tanggal_selesai').val(tanggal_selesai);
    $('#edit_is_active').val(is_active);
    $('#edit_keterangan').val(keterangan);
    $('#modalEdit').modal('show');
  }

  function hapusPeriode(id, nama) {
    swal({
      title: "Hapus Periode?",
      text: "Anda yakin ingin menghapus periode \"" + nama + "\"? Sub periode dan data terkait juga akan terhapus!",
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

  // Toggle status aktif/tidak aktif lewat saklar on/off di tiap kotak periode
  $(document).on('change', '.toggle-status-periode', function() {
    var id = $(this).data('id');
    var checked = $(this).is(':checked');

    if (checked) {
      swal({
        title: "Aktifkan Periode Ini?",
        text: "Periode lain yang sedang aktif akan otomatis dinonaktifkan.",
        icon: "warning",
        buttons: {
          cancel: { visible: true, text: "Batal", className: "btn btn-secondary" },
          confirm: { text: "Ya, Aktifkan", className: "btn btn-success" },
        },
      }).then((konfirmasi) => {
        if (konfirmasi) {
          $('#toggleStatusValue' + id).val(1);
          $('#formToggle' + id).submit();
        } else {
          // Batal -> kembalikan saklar ke posisi semula
          $(this).prop('checked', false);
        }
      });
    } else {
      $('#toggleStatusValue' + id).val(0);
      $('#formToggle' + id).submit();
    }
  });

  // Flash message
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash']; unset($_SESSION['flash']); ?>
    swal(
      <?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>,
      <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      <?= json_encode((string)$flash['type']) ?>
    );
  <?php endif; ?>
</script>