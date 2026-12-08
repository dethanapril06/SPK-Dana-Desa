<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auth_helper.php';
requireRole('admin');

// ====== Handle Actions ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $isAjax = (($_POST['ajax'] ?? '') === '1');

    // Tandai sudah dibaca
    if ($action === 'mark_read') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE pesan SET is_read = 1 WHERE id = ?")->execute([$id]);
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Pesan ditandai sudah dibaca.'];
        header("Location: " . BASE_URL . "admin/pesan.php");
        exit;
    }

    // Tandai belum dibaca
    if ($action === 'mark_unread') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE pesan SET is_read = 0 WHERE id = ?")->execute([$id]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Pesan ditandai belum dibaca.'];
        header("Location: " . BASE_URL . "admin/pesan.php");
        exit;
    }

    // Hapus pesan
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM pesan WHERE id = ?")->execute([$id]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Pesan berhasil dihapus.'];
        header("Location: " . BASE_URL . "admin/pesan.php");
        exit;
    }

    // Tandai semua sudah dibaca
    if ($action === 'mark_all_read') {
        $pdo->exec("UPDATE pesan SET is_read = 1 WHERE is_read = 0");
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Semua pesan ditandai sudah dibaca.'];
        header("Location: " . BASE_URL . "admin/pesan.php");
        exit;
    }
}

// ====== Ambil Data ======
$filter = $_GET['filter'] ?? 'all';
$where = '';
if ($filter === 'unread') {
    $where = 'WHERE is_read = 0';
} elseif ($filter === 'read') {
    $where = 'WHERE is_read = 1';
}

$pesan_list = $pdo->query("SELECT * FROM pesan $where ORDER BY created_at DESC")->fetchAll();
$unread_count = $pdo->query("SELECT COUNT(*) FROM pesan WHERE is_read = 0")->fetchColumn();
$total_count = $pdo->query("SELECT COUNT(*) FROM pesan")->fetchColumn();

include __DIR__ . '/../layouts/header.php';
?>

<!-- Main Content -->
<div class="container">
    <div class="page-inner">
        <div class="page-header">
            <h3 class="fw-bold mb-3">Pesan & Pengaduan</h3>
            <ul class="breadcrumbs mb-3">
                <li class="nav-home">
                    <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
                </li>
                <li class="separator"><i class="icon-arrow-right"></i></li>
                <li class="nav-item"><a href="<?= BASE_URL ?>admin/pesan.php">Pesan & Pengaduan</a></li>
            </ul>
        </div>

        <?php
        $flash_pesan = $_SESSION['flash'] ?? null;
        if ($flash_pesan) {
            unset($_SESSION['flash']);
        }
        ?>

        <!-- Summary Cards -->
        <div class="row">
            <div class="col-sm-6 col-md-3">
                <div class="card card-stats card-round">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-icon">
                                <div class="icon-big text-center icon-primary bubble-shadow-small">
                                    <i class="fas fa-envelope"></i>
                                </div>
                            </div>
                            <div class="col col-stats ms-3 ms-sm-0">
                                <div class="numbers">
                                    <p class="card-category">Total Pesan</p>
                                    <h4 class="card-title"><?= $total_count ?></h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <div class="card card-stats card-round">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-icon">
                                <div class="icon-big text-center icon-warning bubble-shadow-small">
                                    <i class="fas fa-envelope-open"></i>
                                </div>
                            </div>
                            <div class="col col-stats ms-3 ms-sm-0">
                                <div class="numbers">
                                    <p class="card-category">Belum Dibaca</p>
                                    <h4 class="card-title"><?= $unread_count ?></h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <div class="card card-stats card-round">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-icon">
                                <div class="icon-big text-center icon-success bubble-shadow-small">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                            </div>
                            <div class="col col-stats ms-3 ms-sm-0">
                                <div class="numbers">
                                    <p class="card-category">Sudah Dibaca</p>
                                    <h4 class="card-title"><?= $total_count - $unread_count ?></h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter & Actions -->
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex align-items-center justify-content-between">
                            <h4 class="card-title">
                                Daftar Pesan
                                <?php if ($unread_count > 0): ?>
                                    <span class="badge bg-warning ms-2"><?= $unread_count ?> belum dibaca</span>
                                <?php endif; ?>
                            </h4>
                            <div class="d-flex gap-2">
                                <!-- Filter -->
                                <div class="btn-group" role="group">
                                    <a href="<?= BASE_URL ?>admin/pesan.php?filter=all" class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">
                                        Semua
                                    </a>
                                    <a href="<?= BASE_URL ?>admin/pesan.php?filter=unread" class="btn btn-sm <?= $filter === 'unread' ? 'btn-warning' : 'btn-outline-warning' ?>">
                                        <i class="fas fa-envelope me-1"></i> Belum Dibaca
                                    </a>
                                    <a href="<?= BASE_URL ?>admin/pesan.php?filter=read" class="btn btn-sm <?= $filter === 'read' ? 'btn-success' : 'btn-outline-success' ?>">
                                        <i class="fas fa-envelope-open me-1"></i> Sudah Dibaca
                                    </a>
                                </div>
                                <?php if ($unread_count > 0): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="mark_all_read">
                                    <button type="submit" class="btn btn-sm btn-info text-white">
                                        <i class="fas fa-check-double me-1"></i> Tandai Semua Dibaca
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pesan_list)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
                                <p class="text-muted">
                                    <?php if ($filter === 'unread'): ?>
                                        Tidak ada pesan yang belum dibaca.
                                    <?php elseif ($filter === 'read'): ?>
                                        Tidak ada pesan yang sudah dibaca.
                                    <?php else: ?>
                                        Belum ada pesan masuk.
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table id="tabelPesan" class="display table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th style="width: 5%">No</th>
                                            <th style="width: 15%">Pengirim</th>
                                            <th style="width: 12%">Dusun</th>
                                            <th style="width: 18%">Subjek</th>
                                            <th style="width: 25%">Pesan</th>
                                            <th style="width: 10%">Waktu</th>
                                            <th style="width: 5%">Status</th>
                                            <th style="width: 10%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pesan_list as $i => $p): ?>
                                        <tr class="<?= $p['is_read'] ? '' : 'table-warning' ?>" style="cursor: pointer;" data-modal="#modalPesan<?= $p['id'] ?>">
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <strong><?= htmlspecialchars($p['nama']) ?></strong>
                                                <br>
                                                <small class="text-muted"><?= htmlspecialchars($p['email']) ?></small>
                                            </td>
                                            <td><span class="badge bg-light text-dark"><?= htmlspecialchars($p['nama_dusun']) ?></span></td>
                                            <td>
                                                <?php if (!$p['is_read']): ?>
                                                    <i class="fas fa-circle text-warning me-1" style="font-size: 0.5rem; vertical-align: middle;"></i>
                                                <?php endif; ?>
                                                <strong><?= htmlspecialchars($p['subjek']) ?></strong>
                                            </td>
                                            <td><?= htmlspecialchars(mb_strimwidth($p['pesan'], 0, 80, '...')) ?></td>
                                            <td>
                                                <small><?= date('d M Y', strtotime($p['created_at'])) ?></small>
                                                <br>
                                                <small class="text-muted"><?= date('H:i', strtotime($p['created_at'])) ?></small>
                                            </td>
                                            <td>
                                                <?php if ($p['is_read']): ?>
                                                    <span class="badge bg-success">Dibaca</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Baru</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="col-aksi">
                                                <div class="d-flex gap-1">
                                                    <?php if (!$p['is_read']): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="action" value="mark_read">
                                                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-success" title="Tandai Dibaca">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                    </form>
                                                    <?php else: ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="action" value="mark_unread">
                                                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning" title="Tandai Belum Dibaca">
                                                            <i class="fas fa-envelope"></i>
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                    <form method="POST" class="d-inline" id="formDelete<?= $p['id'] ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                        <button type="button" class="btn btn-sm btn-danger" title="Hapus" onclick='hapusPesan(<?= (int)$p['id'] ?>, <?= htmlspecialchars(json_encode((string)$p['nama'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Modals Detail Pesan (di luar tabel agar HTML valid & DataTables berjalan normal) -->
                            <?php foreach ($pesan_list as $p): ?>
                            <div class="modal fade" id="modalPesan<?= (int)$p['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered modal-lg">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">
                                                <i class="fas fa-envelope-open-text text-primary me-2"></i>
                                                <?= htmlspecialchars($p['subjek']) ?>
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row mb-3">
                                                <div class="col-md-6">
                                                    <label class="text-muted small">Pengirim</label>
                                                    <p class="mb-1 fw-bold"><?= htmlspecialchars($p['nama']) ?></p>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="text-muted small">Email</label>
                                                    <p class="mb-1">
                                                        <a href="mailto:<?= htmlspecialchars($p['email']) ?>"><?= htmlspecialchars($p['email']) ?></a>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="row mb-3">
                                                <div class="col-md-6">
                                                    <label class="text-muted small">Dusun</label>
                                                    <p class="mb-1"><?= htmlspecialchars($p['nama_dusun']) ?></p>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="text-muted small">Waktu</label>
                                                    <p class="mb-1"><?= date('d M Y, H:i', strtotime($p['created_at'])) ?> WITA</p>
                                                </div>
                                            </div>
                                            <hr>
                                            <label class="text-muted small">Isi Pesan</label>
                                            <div class="p-3 bg-light rounded mt-1" style="white-space: pre-wrap;"><?= htmlspecialchars($p['pesan']) ?></div>
                                        </div>
                                        <div class="modal-footer">
                                            <?php if (!$p['is_read']): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="mark_read">
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-check me-1"></i> Tandai Dibaca
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                            <a href="mailto:<?= htmlspecialchars($p['email']) ?>?subject=Re: <?= urlencode($p['subjek']) ?>" class="btn btn-primary">
                                                <i class="fas fa-reply me-1"></i> Balas Email
                                            </a>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script>
$(document).ready(function () {
    if ($('#tabelPesan').length) {
        $('#tabelPesan').DataTable({
            pageLength: 10,
            order: [[5, 'desc']],
            language: {
                search: "Cari:",
                lengthMenu: "Tampilkan _MENU_ data",
                info: "Menampilkan _START_ - _END_ dari _TOTAL_ pesan",
                infoEmpty: "Tidak ada data",
                infoFiltered: "(disaring dari _MAX_ total pesan)",
                paginate: {
                    first: "Awal",
                    last: "Akhir",
                    next: "»",
                    previous: "«"
                },
                zeroRecords: "Tidak ada pesan yang cocok"
            }
        });
    }

    // Delegasi klik baris agar tetap berfungsi di semua halaman DataTables
    $('#tabelPesan tbody').on('click', 'tr[data-modal]', function (e) {
        if ($(e.target).closest('.col-aksi').length) return;
        var modalSelector = $(this).attr('data-modal');
        var modalEl = document.querySelector(modalSelector);
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });

    // Auto mark as read saat modal dibuka (tanpa set flash / redirect)
    document.querySelectorAll('.modal[id^="modalPesan"]').forEach(function(modal) {
        modal.addEventListener('shown.bs.modal', function() {
            var id = this.id.replace('modalPesan', '');
            var row = document.querySelector('tr[data-modal="#' + this.id + '"]');
            if (row && row.classList.contains('table-warning')) {
                fetch('pesan.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=mark_read&ajax=1&id=' + encodeURIComponent(id)
                }).then(function(res) {
                    if (!res.ok) return;
                    row.classList.remove('table-warning');
                    var badge = row.querySelector('.badge.bg-warning');
                    if (badge) {
                        badge.className = 'badge bg-success';
                        badge.textContent = 'Dibaca';
                    }
                    var dot = row.querySelector('.fa-circle.text-warning');
                    if (dot) dot.remove();
                });
            }
        });
    });

    <?php if ($flash_pesan): ?>
    swal(
        <?= json_encode($flash_pesan['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>,
        <?= json_encode((string)$flash_pesan['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        <?= json_encode((string)$flash_pesan['type']) ?>
    );
    <?php endif; ?>
});

function hapusPesan(id, nama) {
    swal({
        title: "Hapus Pesan?",
        text: "Anda yakin ingin menghapus pesan dari \"" + nama + "\"?",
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
            document.getElementById('formDelete' + id).submit();
        }
    });
}
</script>
