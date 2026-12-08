<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/penduduk_lib.php';
requireRole('admin');

if (empty($_SESSION['csrf_data_desa'])) {
    $_SESSION['csrf_data_desa'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_data_desa'];

$parseNonNegativeInt = static function ($value): ?int {
    if (!is_scalar($value) || !preg_match('/^\d+$/D', (string)$value)) {
        return null;
    }
    $normalized = ltrim((string)$value, '0');
    if ($normalized === '') {
        return 0;
    }
    $parsed = filter_var($normalized, FILTER_VALIDATE_INT);
    return $parsed === false ? null : $parsed;
};
$parseAnggaran = static function ($value) use ($parseNonNegativeInt): ?int {
    if (!is_scalar($value)) {
        return null;
    }
    $raw = trim((string)$value);
    if (!preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)$/D', $raw)) {
        return null;
    }
    return $parseNonNegativeInt(str_replace('.', '', $raw));
};

// ======== AMBIL PERIODE AKTIF ========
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

// ======== MODE: OTOMATIS (ada Data Penduduk) ATAU MANUAL (periode lama tanpa Data Penduduk) ========
$st_pend = $pdo->prepare("SELECT COUNT(*) FROM penduduk WHERE periode_id = ?");
$st_pend->execute([$periode_id]);
$total_penduduk_terdata = (int)$st_pend->fetchColumn();
$mode_otomatis = $total_penduduk_terdata > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.'];
    header("Location: " . BASE_URL . "admin/data_desa.php");
    exit;
}

// ======== HANDLE SIMPAN / SINKRON ========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sinkron') {
    try {
        $h = pend_sinkron_data_desa($pdo, $periode_id);
        $_SESSION['flash'] = $h['sinkron']
            ? ['type' => 'success', 'message' => 'Data Desa disinkronkan dari Data Penduduk: ' . $h['penduduk'] . ' jiwa, ' . $h['kk'] . ' KK, ' . $h['bekerja'] . ' pelaku ekonomi.']
            : ['type' => 'error', 'message' => 'Periode ini belum memiliki Data Penduduk.'];
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal sinkron: ' . $e->getMessage()];
    }
    header("Location: " . BASE_URL . "admin/data_desa.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'simpan') {
    $total_anggaran = $parseAnggaran($_POST['total_anggaran'] ?? null);
    if ($total_anggaran === null) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Total anggaran harus berupa angka rupiah non-negatif yang valid.'];
        header("Location: " . BASE_URL . "admin/data_desa.php");
        exit;
    }

    try {
        if ($mode_otomatis) {
            // Mode otomatis: jumlah penduduk, KK, pelaku ekonomi, dan rincian pekerjaan berasal dari Data Penduduk.
            // Isian formulir untuk bagian itu diabaikan; hanya Total Anggaran yang disimpan.
            pend_sinkron_data_desa($pdo, $periode_id);
            $pdo->prepare("UPDATE data_desa SET total_anggaran = ? WHERE periode_id = ?")->execute([$total_anggaran, $periode_id]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Total anggaran desa berhasil disimpan. Data lainnya otomatis dari Data Penduduk.'];
        } else {
            $jumlah_penduduk = $parseNonNegativeInt($_POST['jumlah_penduduk'] ?? null);
            $jumlah_kk = $parseNonNegativeInt($_POST['jumlah_kk'] ?? null);
            if ($jumlah_penduduk === null || $jumlah_kk === null) {
                throw new InvalidArgumentException('Jumlah penduduk dan jumlah KK harus berupa bilangan bulat non-negatif.');
            }

            // Data Pekerjaan
            $pekerjaan_ids = $_POST['pekerjaan_id'] ?? [];
            $nama_pekerjaan = $_POST['nama_pekerjaan'] ?? [];
            $jumlah_pekerjaan = $_POST['jumlah_pekerjaan'] ?? [];
            if (
                !is_array($pekerjaan_ids) || !is_array($nama_pekerjaan) || !is_array($jumlah_pekerjaan)
                || count($pekerjaan_ids) !== count($nama_pekerjaan) || count($nama_pekerjaan) !== count($jumlah_pekerjaan)
            ) {
                throw new InvalidArgumentException('Rincian mata pencaharian tidak valid. Muat ulang halaman lalu coba lagi.');
            }

            $pdo->beginTransaction();

            // 1. Upsert data_desa utama
            $stmt = $pdo->prepare("
                INSERT INTO data_desa (periode_id, jumlah_penduduk, jumlah_kk, total_anggaran)
                VALUES (:pid, :jp, :jk, :ta)
                ON DUPLICATE KEY UPDATE
                    jumlah_penduduk = VALUES(jumlah_penduduk),
                    jumlah_kk = VALUES(jumlah_kk),
                    total_anggaran = VALUES(total_anggaran)
            ");
            $stmt->execute([
                'pid' => $periode_id,
                'jp' => $jumlah_penduduk,
                'jk' => $jumlah_kk,
                'ta' => $total_anggaran,
            ]);

            // 2. Sync data rincian pekerjaan
            $stmt_ex = $pdo->prepare("SELECT id FROM data_desa_pekerjaan WHERE periode_id = ?");
            $stmt_ex->execute([$periode_id]);
            $existing_ids = array_column($stmt_ex->fetchAll(), 'id');
            $existing_id_map = array_fill_keys(array_map('strval', $existing_ids), true);
            foreach ($pekerjaan_ids as $id) {
                if ($id === '' || $id === null) {
                    continue;
                }
                $valid_id = $parseNonNegativeInt($id);
                if ($valid_id === null || $valid_id === 0 || !isset($existing_id_map[(string)$valid_id])) {
                    throw new InvalidArgumentException('Rincian mata pencaharian tidak valid untuk periode aktif.');
                }
            }

            $submitted_ids = array_filter($pekerjaan_ids, fn($v) => $v !== '' && $v !== null);
            if (count(array_unique(array_map('strval', $submitted_ids))) !== count($submitted_ids)) {
                throw new InvalidArgumentException('Rincian mata pencaharian tidak valid karena ada baris ganda.');
            }
            $ids_to_delete = array_diff($existing_ids, $submitted_ids);

            if (!empty($ids_to_delete)) {
                $in = str_repeat('?,', count($ids_to_delete) - 1) . '?';
                $pdo->prepare("DELETE FROM data_desa_pekerjaan WHERE id IN ($in)")->execute(array_values($ids_to_delete));
            }

            $stmt_update = $pdo->prepare("UPDATE data_desa_pekerjaan SET nama_pekerjaan = :nama, jumlah = :jml WHERE id = :id AND periode_id = :pid");
            $stmt_insert = $pdo->prepare("INSERT INTO data_desa_pekerjaan (periode_id, nama_pekerjaan, jumlah) VALUES (:pid, :nama, :jml)");

            for ($i = 0; $i < count($nama_pekerjaan); $i++) {
                $nama = trim((string)($nama_pekerjaan[$i] ?? ''));
                $id = $pekerjaan_ids[$i] ?? '';
                if ($nama === '') {
                    if ($id !== '') {
                        throw new InvalidArgumentException('Nama mata pencaharian wajib diisi.');
                    }
                    continue;
                }
                if (mb_strlen($nama) > 100) {
                    throw new InvalidArgumentException('Nama mata pencaharian maksimal 100 karakter.');
                }
                $jml = $parseNonNegativeInt($jumlah_pekerjaan[$i] ?? null);
                if ($jml === null) {
                    throw new InvalidArgumentException('Jumlah mata pencaharian harus berupa bilangan bulat non-negatif.');
                }

                if ($id !== '') {
                    $stmt_update->execute(['nama' => $nama, 'jml' => $jml, 'id' => $id, 'pid' => $periode_id]);
                } else {
                    $stmt_insert->execute(['pid' => $periode_id, 'nama' => $nama, 'jml' => $jml]);
                }
            }

            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Data Desa dan Rincian Mata Pencaharian berhasil disimpan!'];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan data desa: ' . $e->getMessage()];
    }
    header("Location: " . BASE_URL . "admin/data_desa.php");
    exit;
}

// ======== MODE OTOMATIS: SELALU SELARASKAN DENGAN DATA PENDUDUK SEBELUM TAMPIL ========
$info_sinkron = null;
if ($mode_otomatis) {
    $info_sinkron = pend_sinkron_data_desa($pdo, $periode_id);
}

// ======== FETCH DATA DESA & PEKERJAAN PERIODE AKTIF ========
$stmt = $pdo->prepare("SELECT * FROM data_desa WHERE periode_id = ?");
$stmt->execute([$periode_id]);
$data_desa = $stmt->fetch();
$data_desa_lengkap = (bool)$data_desa;

if (!$data_desa) {
    $data_desa = ['jumlah_penduduk' => 0, 'jumlah_kk' => 0, 'total_pelaku_ekonomi' => 0, 'total_anggaran' => 0];
}

$stmt_pek = $pdo->prepare("SELECT * FROM data_desa_pekerjaan WHERE periode_id = ? ORDER BY jumlah DESC, id ASC");
$stmt_pek->execute([$periode_id]);
$pekerjaan_list = $stmt_pek->fetchAll();
if (!$mode_otomatis) {
    // tampilan manual tetap berurutan sesuai input
    usort($pekerjaan_list, fn($a, $b) => $a['id'] <=> $b['id']);
}

include __DIR__ . '/../layouts/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/rupiah-input.css">

<div class="container">
    <div class="page-inner">
        <div class="page-header">
            <h3 class="fw-bold mb-3">Data Desa & Rincian Mata Pencaharian</h3>
            <ul class="breadcrumbs mb-3">
                <li class="nav-home"><a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a></li>
                <li class="separator"><i class="icon-arrow-right"></i></li>
                <li class="nav-item"><a href="<?= BASE_URL ?>admin/data_desa.php">Data Desa</a></li>
            </ul>
        </div>

        <?php if ($mode_otomatis): ?>
            <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <i class="fas fa-database"></i>
                    <strong>Otomatis dari Data Penduduk</strong> (<?= number_format($total_penduduk_terdata, 0, ',', '.') ?> orang).
                    Jumlah penduduk, jumlah KK, pelaku ekonomi, dan rincian mata pencaharian dihitung dari
                    <a href="<?= BASE_URL ?>admin/penduduk.php">Data Penduduk</a>. Hanya <strong>Total Anggaran Desa</strong> yang diisi manual.
                    Angka ini menjadi acuan penyebut/pembilang di <strong>Penilaian Alternatif</strong>.
                </div>
                <form method="POST" class="mt-2 mt-md-0">
                    <input type="hidden" name="action" value="sinkron">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="btn btn-sm btn-outline-success"><i class="fas fa-sync-alt me-1"></i> Sinkronkan Ulang</button>
                </form>
            </div>
            <?php
            $pekerjaan_tidak_cocok = $info_sinkron['tidak_cocok'] ?? [];
            if (!is_array($pekerjaan_tidak_cocok)) {
                $pekerjaan_tidak_cocok = [$pekerjaan_tidak_cocok];
            }
            $pekerjaan_tidak_cocok = array_values(array_filter(
                array_map('strval', $pekerjaan_tidak_cocok),
                static fn($nama) => trim($nama) !== ''
            ));
            ?>
            <?php if ($pekerjaan_tidak_cocok): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    Sinkronisasi menemukan data mata pencaharian yang tidak lagi cocok dengan Data Penduduk sehingga jumlahnya diset menjadi 0.
                    <strong><?= htmlspecialchars(implode(', ', $pekerjaan_tidak_cocok), ENT_QUOTES, 'UTF-8') ?></strong>.
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                Masukkan konstanta umum desa serta rincian jenis mata pencaharian penduduk. Rincian pekerjaan ini akan digunakan sebagai pilihan penyebut otomatis saat menilai sub kriteria terkait cakupan mata pencaharian di menu <strong>Penilaian Alternatif</strong>.
                Periode ini belum memiliki Data Penduduk; untuk mengisinya otomatis, impor di menu <a href="<?= BASE_URL ?>admin/penduduk.php">Data Penduduk</a>.
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <div class="d-flex align-items-center">
                    <h4 class="card-title mb-0">Konstanta & Mata Pencaharian Desa</h4>
                    <span class="badge bg-success rounded-pill ms-3" style="font-size: 0.75rem;">
                        <i class="fas fa-calendar-check me-1"></i>
                        <?= htmlspecialchars($periode_aktif['nama']) ?>
                    </span>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" id="formDataDesa">
                    <input type="hidden" name="action" value="simpan">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset id="fieldsetDesa" <?= $data_desa_lengkap ? 'disabled' : '' ?>>
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Jumlah Penduduk (Jiwa)</label>
                                    <input type="number" class="form-control" name="jumlah_penduduk" min="0" required
                                        <?= $mode_otomatis ? 'readonly' : '' ?>
                                        value="<?= htmlspecialchars($data_desa['jumlah_penduduk']) ?>">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Jumlah KK</label>
                                    <input type="number" class="form-control" name="jumlah_kk" min="0" required
                                        <?= $mode_otomatis ? 'readonly' : '' ?>
                                        value="<?= htmlspecialchars($data_desa['jumlah_kk']) ?>">
                                </div>
                            </div>
                            <?php if ($mode_otomatis): ?>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Jumlah Penduduk dengan Mata Pencaharian</label>
                                        <input type="number" class="form-control" value="<?= htmlspecialchars($data_desa['total_pelaku_ekonomi']) ?>" readonly>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Total Anggaran Desa (Rp) <span class="text-danger">*</span></label>
                                    <div class="rp-input-wrapper">
                                        <span class="rp-prefix">Rp</span>
                                        <input type="text" inputmode="numeric" class="form-control input-rupiah" placeholder="-" name="total_anggaran" id="total_anggaran" required
                                            value="<?= htmlspecialchars(number_format((float)$data_desa['total_anggaran'], 0, ',', '.')) ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr>
                        <h5 class="fw-bold mb-3"><i class="fas fa-briefcase me-2"></i> Rincian Jenis Mata Pencaharian Penduduk</h5>
                        <div class="table-responsive mb-3">
                            <table class="table table-bordered align-middle" id="tabelPekerjaan">
                                <thead class="thead-light">
                                    <tr>
                                        <th style="width:65%">Jenis Mata Pencaharian<?= $mode_otomatis ? '' : ' (mis. Nelayan, Petani, dll)' ?></th>
                                        <th style="width:25%">Jumlah (Jiwa)</th>
                                        <?php if (!$mode_otomatis): ?><th style="width:10%" class="text-center">Aksi</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="pekerjaanBody">
                                    <?php if ($mode_otomatis): ?>
                                        <?php foreach ($pekerjaan_list as $p): ?>
                                            <?php if ((int)$p['jumlah'] <= 0) continue; ?>
                                            <tr>
                                                <td><?= htmlspecialchars($p['nama_pekerjaan']) ?></td>
                                                <td><?= number_format((int)$p['jumlah'], 0, ',', '.') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php elseif (!empty($pekerjaan_list)): ?>
                                        <?php foreach ($pekerjaan_list as $p): ?>
                                            <tr>
                                                <td>
                                                    <input type="hidden" name="pekerjaan_id[]" value="<?= $p['id'] ?>">
                                                    <input type="text" class="form-control" name="nama_pekerjaan[]" value="<?= htmlspecialchars($p['nama_pekerjaan']) ?>" maxlength="100" placeholder="Nama Pekerjaan" required>
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control jumlah-pekerjaan" name="jumlah_pekerjaan[]" min="0" value="<?= $p['jumlah'] ?>" required>
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-link text-danger btn-hapus-pekerjaan"><i class="fa fa-times"></i></button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td>
                                                <input type="hidden" name="pekerjaan_id[]" value="">
                                                <input type="text" class="form-control" name="nama_pekerjaan[]" maxlength="100" placeholder="mis. Nelayan" required>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control jumlah-pekerjaan" name="jumlah_pekerjaan[]" min="0" value="0" required>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-link text-danger btn-hapus-pekerjaan"><i class="fa fa-times"></i></button>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (!$mode_otomatis): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary mb-3" id="btnTambahPekerjaan">
                                <i class="fa fa-plus"></i> Tambah Mata Pencaharian
                            </button>
                        <?php endif; ?>
                    </fieldset>

                    <div class="text-end mt-3">
                        <button type="button" class="btn btn-warning btn-round" id="btnEditDesa" style="<?= $data_desa_lengkap ? '' : 'display:none;' ?>">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button type="submit" class="btn btn-primary btn-round" id="btnSimpanDesa" style="<?= $data_desa_lengkap ? 'display:none;' : '' ?>">
                            <i class="fas fa-save"></i> Simpan Data Desa
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script src="<?= BASE_URL ?>assets/js/rupiah-format.js"></script>
<script>
    attachRupiahFormatting('.input-rupiah');

    document.getElementById('btnEditDesa').addEventListener('click', function() {
        document.getElementById('fieldsetDesa').disabled = false;
        document.getElementById('btnEditDesa').style.display = 'none';
        document.getElementById('btnSimpanDesa').style.display = '';
    });

    $('#btnTambahPekerjaan').click(function() {
        var html = `<tr>
            <td>
                <input type="hidden" name="pekerjaan_id[]" value="">
                <input type="text" class="form-control" name="nama_pekerjaan[]" maxlength="100" placeholder="Nama Pekerjaan" required>
            </td>
            <td>
                <input type="number" class="form-control jumlah-pekerjaan" name="jumlah_pekerjaan[]" min="0" value="0" required>
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-link text-danger btn-hapus-pekerjaan"><i class="fa fa-times"></i></button>
            </td>
        </tr>`;
        $('#pekerjaanBody').append(html);
    });

    $(document).on('click', '.btn-hapus-pekerjaan', function() {
        if ($('#pekerjaanBody tr').length > 1) {
            $(this).closest('tr').remove();
        } else {
            swal("Perhatian", "Minimal harus ada 1 jenis mata pencaharian.", "warning");
        }
    });

    <?php if (isset($_SESSION['flash'])): ?>
        <?php $flash = $_SESSION['flash'];
        unset($_SESSION['flash']); ?>
        swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
    <?php endif; ?>
</script>