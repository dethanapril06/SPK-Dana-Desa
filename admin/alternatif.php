<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/sasaran_lib.php';
requireRole('admin');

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

$periode_id = (int)$periode_aktif['id'];

$BIDANG_OPTIONS = ['pembangunan', 'pemberdayaan'];
$JENIS_OPTIONS = [
  'WILAYAH' => 'Wilayah — penerima = penghuni wilayah tertentu / seluruh desa',
  'KELOMPOK' => 'Kelompok — penerima = kelompok tertentu (mis. pengrajin, tukang)',
  'KUOTA' => 'Kuota — jumlah penerima dari RAB, nama penerima belum ada',
];
$DIMENSI_LABEL = [
  'DUSUN' => 'Dusun',
  'RT' => 'RT',
  'RW' => 'RW',
  'PEKERJAAN' => 'Pekerjaan (atau BEKERJA)',
  'JENIS_KELAMIN' => 'Jenis Kelamin (L/P)',
  'PENDIDIKAN' => 'Pendidikan',
  'UMUR_MIN' => 'Umur minimum (tahun)',
  'UMUR_MAX' => 'Umur maksimum (tahun)',
];

// ======== AJAX: DAFTAR PENERIMA (alternatif berjenis Kuota) ========
if (($_GET['aksi'] ?? '') === 'template_penerima') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="template_penerima_manfaat.csv"');
  echo "\xEF\xBB\xBF";
  $csv = fopen('php://output', 'w');
  fputcsv($csv, ['NAMA', 'NIK'], ',', '"', '\\');
  fputcsv($csv, ['CONTOH NAMA PENERIMA (hapus baris ini)', '5314000000000000'], ',', '"', '\\');
  fclose($csv);
  exit;
}

if (isset($_GET['aksi']) || isset($_POST['aksi'])) {
  header('Content-Type: application/json; charset=utf-8');
  $aksi = $_POST['aksi'] ?? $_GET['aksi'];
  $alt_id = (int)($_POST['alternatif_id'] ?? $_GET['alternatif_id'] ?? 0);
  $st = $pdo->prepare("SELECT id, jenis_penerima FROM alternatif WHERE id = ? AND periode_id = ?");
  $st->execute([$alt_id, $periode_id]);
  $alt_ajax = $st->fetch();
  $opsi_json = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
  if (!$alt_ajax || $alt_ajax['jenis_penerima'] !== 'KUOTA') {
    echo json_encode(['galat' => 'Daftar penerima hanya untuk alternatif berjenis Kuota pada periode aktif.'], $opsi_json);
    exit;
  }
  try {
    if ($aksi === 'kandidat') {
      $out = sasaran_kandidat($pdo, $periode_id, $alt_id, (string)($_GET['q'] ?? ''), ($_GET['semua'] ?? '0') === '1');
    } elseif ($aksi === 'terpilih') {
      $out = sasaran_penerima_terdaftar($pdo, $periode_id, $alt_id);
    } elseif ($aksi === 'impor_berkas') {
      $f = $_FILES['berkas'] ?? null;
      if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        $out = ['galat' => 'Berkas gagal diunggah. Pilih berkas .xlsx atau .csv (maksimal 5 MB).'];
      } elseif ($f['size'] > 5 * 1024 * 1024) {
        $out = ['galat' => 'Ukuran berkas melebihi 5 MB.'];
      } else {
        $out = ['rows' => sasaran_baca_berkas_penerima($f['tmp_name'], $f['name'])];
      }
    } elseif ($aksi === 'impor_teks') {
      $out = ['rows' => sasaran_baca_teks_penerima((string)($_POST['teks'] ?? ''))];
    } elseif ($aksi === 'periksa_impor') {
      $data = json_decode((string)($_POST['data'] ?? '[]'), true);
      if (!is_array($data)) {
        $out = ['galat' => 'Data impor tidak valid.'];
      } else {
        $ids = array_filter(array_map('intval', explode(',', (string)($_POST['ids_terpilih'] ?? ''))));
        $out = sasaran_periksa_impor($pdo, $periode_id, $alt_id, $data, $ids);
      }
    } else {
      $out = ['galat' => 'Aksi tidak dikenal.'];
    }
  } catch (Throwable $e) {
    $out = ['galat' => $e->getMessage() . ($e instanceof PDOException ? ' (pastikan migrasi_03_penerima_alternatif.sql sudah dijalankan)' : '')];
  }
  echo json_encode($out, $opsi_json);
  exit;
}

// ======== HANDLE CRUD ========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'add' || $action === 'edit') {
    $id = (int)($_POST['id'] ?? 0);
    $kode = trim($_POST['kode'] ?? '');
    $nama_program = trim($_POST['nama_program'] ?? '');
    $bidang = trim($_POST['bidang'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');
    $jenis = $_POST['jenis_penerima'] ?? 'WILAYAH';
    $dasar = trim($_POST['dasar_penerima'] ?? '');
    $kuota = ($_POST['kuota_penerima'] ?? '') === '' ? null : max(0, (int)$_POST['kuota_penerima']);

    $galat = null;
    if ($kode === '' || $nama_program === '') {
      $galat = 'Kode dan nama program wajib diisi.';
    } elseif (!in_array($bidang, $BIDANG_OPTIONS, true)) {
      $galat = 'Bidang tidak valid.';
    } elseif (!isset($JENIS_OPTIONS[$jenis])) {
      $galat = 'Jenis penerima tidak valid.';
    } elseif (mb_strlen($dasar) > 255) {
      $galat = 'Dasar penentuan penerima maksimal 255 karakter.';
    }
    if ($jenis !== 'KUOTA') {
      $kuota = null;
    }

    if ($galat) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => $galat];
    } elseif ($action === 'add') {
      // Validasi: Cek apakah kode alternatif sudah ada di periode ini
      $stmt_check = $pdo->prepare("SELECT id FROM alternatif WHERE kode = :kode AND periode_id = :periode_id");
      $stmt_check->execute(['kode' => $kode, 'periode_id' => $periode_id]);

      if ($stmt_check->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah digunakan pada periode ini."];
      } else {
        try {
          $stmt = $pdo->prepare("INSERT INTO alternatif (periode_id, bidang, kode, nama_program, keterangan, jenis_penerima, dasar_penerima, kuota_penerima)
                                 VALUES (:periode_id, :bidang, :kode, :nama_program, :keterangan, :jenis, :dasar, :kuota)");
          $stmt->execute([
            'periode_id' => $periode_id,
            'bidang' => $bidang,
            'kode' => $kode,
            'nama_program' => $nama_program,
            'keterangan' => $keterangan,
            'jenis' => $jenis,
            'dasar' => $dasar === '' ? null : $dasar,
            'kuota' => $kuota,
          ]);
          $_SESSION['flash'] = ['type' => 'success', 'message' => 'Alternatif program berhasil ditambahkan! Atur sasarannya lewat tombol Sasaran.'];
        } catch (PDOException $e) {
          $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menambahkan alternatif: ' . $e->getMessage()];
        }
      }
    } else {
      // Validasi: Cek apakah kode dipakai oleh alternatif LAIN di periode ini
      $stmt_check = $pdo->prepare("SELECT id FROM alternatif WHERE kode = :kode AND periode_id = :periode_id AND id != :id");
      $stmt_check->execute(['kode' => $kode, 'periode_id' => $periode_id, 'id' => $id]);

      if ($stmt_check->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => "Gagal! Kode '$kode' sudah digunakan oleh alternatif lain."];
      } else {
        try {
          $stmt = $pdo->prepare("UPDATE alternatif SET kode = :kode, bidang = :bidang, nama_program = :nama_program, keterangan = :keterangan,
                                 jenis_penerima = :jenis, dasar_penerima = :dasar, kuota_penerima = :kuota
                                 WHERE id = :id AND periode_id = :periode_id");
          $stmt->execute([
            'kode' => $kode,
            'bidang' => $bidang,
            'nama_program' => $nama_program,
            'keterangan' => $keterangan,
            'jenis' => $jenis,
            'dasar' => $dasar === '' ? null : $dasar,
            'kuota' => $kuota,
            'id' => $id,
            'periode_id' => $periode_id,
          ]);
          if ($jenis === 'KUOTA') {
            // Penerima KUOTA ditentukan oleh kuota, bukan aturan: buang aturan PENERIMA yang tersisa
            $pdo->prepare("DELETE FROM sasaran_alternatif WHERE alternatif_id = ? AND peran = 'PENERIMA'")->execute([$id]);
          } else {
            // Non-KUOTA tidak memakai daftar penerima manual: bersihkan agar penduduk tidak terkunci
            $pdo->prepare("DELETE FROM penerima_alternatif WHERE alternatif_id = ?")->execute([$id]);
          }
          $_SESSION['flash'] = ['type' => 'success', 'message' => 'Alternatif program berhasil diperbarui!'];
        } catch (PDOException $e) {
          $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal memperbarui alternatif: ' . $e->getMessage()];
        }
      }
    }
    header("Location: alternatif.php");
    exit;
  }

  if ($action === 'simpan_sasaran') {
    $alt_id = (int)($_POST['alternatif_id'] ?? 0);
    $st = $pdo->prepare("SELECT id, jenis_penerima FROM alternatif WHERE id = ? AND periode_id = ?");
    $st->execute([$alt_id, $periode_id]);
    $alt = $st->fetch();

    if (!$alt) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Alternatif tidak ditemukan pada periode aktif.'];
    } else {
      $perans = $_POST['peran'] ?? [];
      $dims = $_POST['dimensi'] ?? [];
      $nilais = $_POST['nilai'] ?? [];
      $baru = [];
      $galat = [];
      $umur = [];
      foreach ($nilais as $i => $nl) {
        $peran = $perans[$i] ?? '';
        $dim = $dims[$i] ?? '';
        if (!in_array($peran, SASARAN_PERAN, true) || !in_array($dim, SASARAN_DIMENSI, true)) {
          $galat[] = 'Baris ' . ($i + 1) . ': peran atau dimensi tidak valid';
          continue;
        }
        if (trim((string)$nl) === '') {
          continue; // baris kosong diabaikan
        }
        if ($alt['jenis_penerima'] === 'KUOTA' && $peran === 'PENERIMA') {
          continue;
        }
        [$v, $err] = sasaran_normalkan_nilai($dim, (string)$nl);
        if ($err !== null) {
          $galat[] = $peran . ' ' . $DIMENSI_LABEL[$dim] . ' "' . trim((string)$nl) . '": ' . $err;
          continue;
        }
        if ($dim === 'UMUR_MIN' || $dim === 'UMUR_MAX') {
          if (isset($umur[$peran][$dim])) {
            $galat[] = $peran . ': ' . $DIMENSI_LABEL[$dim] . ' hanya boleh satu baris';
            continue;
          }
          $umur[$peran][$dim] = (int)$v;
        }
        $baru[$peran . '|' . $dim . '|' . $v] = [$peran, $dim, $v];
      }
      foreach ($umur as $peran => $u) {
        if (isset($u['UMUR_MIN'], $u['UMUR_MAX']) && $u['UMUR_MIN'] > $u['UMUR_MAX']) {
          $galat[] = $peran . ': umur minimum lebih besar dari umur maksimum';
        }
      }

      if ($galat) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Aturan tidak disimpan. ' . implode('; ', array_slice($galat, 0, 5)) . (count($galat) > 5 ? '; dan lainnya.' : '.')];
      } else {
        try {
          $pdo->beginTransaction();
          $pdo->prepare("DELETE FROM sasaran_alternatif WHERE alternatif_id = ?")->execute([$alt_id]);
          $ins = $pdo->prepare("INSERT INTO sasaran_alternatif (alternatif_id, peran, dimensi, nilai) VALUES (?,?,?,?)");
          foreach ($baru as [$peran, $dim, $v]) {
            $ins->execute([$alt_id, $peran, $dim, $v]);
          }
          $pdo->commit();
          $_SESSION['flash'] = ['type' => 'success', 'message' => 'Aturan sasaran disimpan (' . count($baru) . ' aturan). Angka penerima, terdampak, dan MP dihitung ulang.'];
        } catch (Throwable $e) {
          if ($pdo->inTransaction()) {
            $pdo->rollBack();
          }
          $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan aturan sasaran: ' . $e->getMessage()];
        }
      }
    }
    header("Location: alternatif.php");
    exit;
  }

  if ($action === 'simpan_penerima') {
    $alt_id = (int)($_POST['alternatif_id'] ?? 0);
    $st = $pdo->prepare("SELECT id, jenis_penerima FROM alternatif WHERE id = ? AND periode_id = ?");
    $st->execute([$alt_id, $periode_id]);
    $alt = $st->fetch();
    if (!$alt || $alt['jenis_penerima'] !== 'KUOTA') {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Daftar penerima hanya untuk alternatif berjenis Kuota pada periode aktif.'];
    } else {
      try {
        $ids = array_filter(array_map('intval', explode(',', (string)($_POST['ids_csv'] ?? ''))));
        $n = sasaran_simpan_penerima($pdo, $periode_id, $alt_id, $ids);
        $_SESSION['flash'] = ['type' => 'success', 'message' => "Daftar penerima disimpan ($n orang). Warga terdampak dihitung ulang dari KK penerima."];
      } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan daftar penerima: ' . $e->getMessage()];
      }
    }
    header("Location: alternatif.php");
    exit;
  }

  if ($action === 'delete') {
    $id = (int)$_POST['id'];
    try {
      $stmt = $pdo->prepare("DELETE FROM alternatif WHERE id = :id AND periode_id = :periode_id");
      $stmt->execute(['id' => $id, 'periode_id' => $periode_id]);
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Alternatif berhasil dihapus!'];
    } catch (PDOException $e) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menghapus alternatif: ' . $e->getMessage()];
    }
    header("Location: alternatif.php");
    exit;
  }
}

// Fetch alternatif berdasarkan kategori
$stmt_all = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? ORDER BY bidang ASC, CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_all->execute([$periode_id]);
$alternatif_semua = $stmt_all->fetchAll();

$alternatif_pembangunan = array_values(array_filter($alternatif_semua, fn($a) => $a['bidang'] === 'pembangunan'));
$alternatif_pemberdayaan = array_values(array_filter($alternatif_semua, fn($a) => $a['bidang'] === 'pemberdayaan'));

// Hitungan sasaran (penerima, terdampak, MP) dari aturan + Data Penduduk
$sas = sasaran_hitung_periode($pdo, $periode_id, $alternatif_semua);
$pilihan_nilai = sasaran_pilihan_nilai($pdo, $periode_id);

$aturan_js = [];
$jumlah_aturan = [];
if ($alternatif_semua) {
  $ids = array_map('intval', array_column($alternatif_semua, 'id'));
  $in = implode(',', array_fill(0, count($ids), '?'));
  $st_ar = $pdo->prepare("SELECT alternatif_id, peran, dimensi, nilai FROM sasaran_alternatif WHERE alternatif_id IN ($in) ORDER BY id");
  $st_ar->execute($ids);
  foreach ($st_ar->fetchAll() as $r) {
    if ($r['dimensi'] === 'SEMUA') {
      continue;
    }
    $aturan_js[(int)$r['alternatif_id']][] = ['peran' => $r['peran'], 'dimensi' => $r['dimensi'], 'nilai' => $r['nilai']];
    $jumlah_aturan[(int)$r['alternatif_id']] = ($jumlah_aturan[(int)$r['alternatif_id']] ?? 0) + 1;
  }
}
$js_alt = [];
foreach ($alternatif_semua as $a) {
  $js_alt[(int)$a['id']] = [
    'kode' => $a['kode'],
    'nama' => $a['nama_program'],
    'jenis' => $a['jenis_penerima'],
    'kuota' => $a['kuota_penerima'],
    'aturan' => $aturan_js[(int)$a['id']] ?? [],
    'hasil' => $sas['hasil'][(int)$a['id']] ?? null,
  ];
}

function alt_angka($v): string
{
  return number_format((int)$v, 0, ',', '.');
}

function alt_badge_jenis(string $jenis): string
{
  $kelas = ['WILAYAH' => 'info', 'KELOMPOK' => 'secondary', 'KUOTA' => 'warning text-dark'][$jenis] ?? 'light text-dark';
  return '<span class="badge bg-' . $kelas . '">' . htmlspecialchars(ucfirst(strtolower($jenis))) . '</span>';
}

/** Satu baris tabel alternatif. */
function alt_baris(array $a, int $no, bool $tampilBidang, array $sas, array $jumlah_aturan): void
{
  $h = $sas['hasil'][(int)$a['id']] ?? null;
  $warna = $a['bidang'] === 'pembangunan' ? 'primary' : 'success';
  $n_aturan = $jumlah_aturan[(int)$a['id']] ?? 0;
?>
  <tr>
    <td><?= $no ?></td>
    <?php if ($tampilBidang): ?>
      <td><span class="badge bg-<?= $warna ?>"><?= $a['bidang'] === 'pembangunan' ? 'Pembangunan' : 'Pemberdayaan' ?></span></td>
    <?php endif; ?>
    <td><span class="badge bg-<?= $warna ?>"><?= htmlspecialchars($a['kode']) ?></span></td>
    <td>
      <?= htmlspecialchars($a['nama_program']) ?>
      <?php if (!empty($a['keterangan'])): ?>
        <small class="text-muted d-block"><?= htmlspecialchars($a['keterangan']) ?></small>
      <?php endif; ?>
    </td>
    <td><?= alt_badge_jenis($a['jenis_penerima']) ?></td>
    <?php if ($h): ?>
      <td class="text-end">
        <?= alt_angka($h['penerima']) ?>
        <?php if ($a['jenis_penerima'] === 'KUOTA'): ?>
          <small class="d-block text-muted"><?= alt_angka($h['terdaftar']) ?> terdaftar</small>
        <?php endif; ?>
      </td>
      <td class="text-end">
        <?= alt_angka($h['terdampak']) ?>
        <?php if ($a['jenis_penerima'] === 'KUOTA'): ?>
          <small class="d-block <?= $h['mode'] === 'PASTI' ? 'text-success' : 'text-muted' ?>"><?= $h['mode'] === 'PASTI' ? 'terdata' : 'perkiraan' ?></small>
        <?php endif; ?>
      </td>
      <td class="text-end"><?= alt_angka($h['mp_terbantu']) ?> / <?= alt_angka($h['populasi_mp']) ?></td>
    <?php else: ?>
      <td class="text-end text-muted">-</td>
      <td class="text-end text-muted">-</td>
      <td class="text-end text-muted">-</td>
    <?php endif; ?>
    <td class="text-center">
      <span class="badge bg-<?= $n_aturan > 0 ? 'success' : 'secondary' ?>"><?= $n_aturan ?> aturan</span>
      <?php if ($h && $h['cek']): ?>
        <i class="fas fa-exclamation-triangle text-warning ms-1" title="<?= htmlspecialchars(implode(' ', $h['cek'])) ?>"></i>
      <?php endif; ?>
    </td>
    <td>
      <div class="form-button-action">
        <button type="button" class="btn btn-link btn-info btn-lg" title="Aturan Sasaran"
          onclick="bukaSasaran(<?= (int)$a['id'] ?>)">
          <i class="fas fa-bullseye"></i>
        </button>
        <?php if ($a['jenis_penerima'] === 'KUOTA'): ?>
          <button type="button" class="btn btn-link btn-success btn-lg" title="Daftar Penerima"
            onclick="bukaPenerima(<?= (int)$a['id'] ?>)">
            <i class="fas fa-user-check"></i>
          </button>
        <?php endif; ?>
        <button type="button" class="btn btn-link btn-primary btn-lg" title="Edit"
          onclick='editAlternatif(<?= htmlspecialchars(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
          <i class="fa fa-edit"></i>
        </button>
        <button type="button" class="btn btn-link btn-danger" title="Hapus"
          onclick='hapusAlternatif(<?= (int)$a['id'] ?>, <?= htmlspecialchars(json_encode((string)$a['nama_program'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)'>
          <i class="fa fa-times"></i>
        </button>
      </div>
    </td>
  </tr>
<?php
}

/** Kolom isian bersama untuk modal tambah dan edit. */
function alt_form_fields(string $prefix, array $JENIS_OPTIONS): void
{
?>
  <div class="row">
    <div class="col-md-12">
      <div class="form-group">
        <label>Bidang Kegiatan <span class="text-danger">*</span></label>
        <select class="form-control" name="bidang" id="<?= $prefix ?>_bidang" required>
          <option value="pembangunan">Bidang Pelaksanaan Pembangunan Desa</option>
          <option value="pemberdayaan">Bidang Pemberdayaan Masyarakat</option>
        </select>
      </div>
    </div>
    <div class="col-md-4">
      <div class="form-group">
        <label>Kode <span class="text-danger">*</span></label>
        <input type="text" class="form-control" name="kode" id="<?= $prefix ?>_kode" placeholder="A1" required>
      </div>
    </div>
    <div class="col-md-8">
      <div class="form-group">
        <label>Nama Program <span class="text-danger">*</span></label>
        <input type="text" class="form-control" name="nama_program" id="<?= $prefix ?>_nama_program" placeholder="Nama Program" required>
      </div>
    </div>
    <div class="col-md-12">
      <div class="form-group">
        <label>Jenis Penerima Manfaat <span class="text-danger">*</span></label>
        <select class="form-control" name="jenis_penerima" id="<?= $prefix ?>_jenis_penerima" required>
          <?php foreach ($JENIS_OPTIONS as $k => $lbl): ?>
            <option value="<?= $k ?>"><?= htmlspecialchars($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="col-md-12" id="<?= $prefix ?>_wrap_kuota" style="display:none;">
      <div class="form-group">
        <label>Jumlah Penerima (kuota dari RAB) <span class="text-danger">*</span></label>
        <input type="number" min="0" class="form-control" name="kuota_penerima" id="<?= $prefix ?>_kuota_penerima" placeholder="mis. 23">
        <small class="text-muted">Kelompok tempat penerima dipilih ditentukan lewat aturan MP pada tombol Sasaran.</small>
      </div>
    </div>
    <div class="col-md-12">
      <div class="form-group">
        <label>Dasar Penentuan Penerima</label>
        <input type="text" class="form-control" name="dasar_penerima" id="<?= $prefix ?>_dasar_penerima" maxlength="255"
          placeholder="mis. Seluruh penghuni RW 004 (RT 007–008) Dusun Lendeiki">
      </div>
    </div>
    <div class="col-md-12">
      <div class="form-group">
        <label>Keterangan</label>
        <textarea class="form-control" name="keterangan" id="<?= $prefix ?>_keterangan" rows="2" placeholder="Keterangan (opsional)"></textarea>
      </div>
    </div>
  </div>
<?php
}

// Include Header
include __DIR__ . '/../layouts/header.php';
?>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Alternatif Program Desa</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home">
          <a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a>
        </li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="<?= BASE_URL ?>admin/alternatif.php">Alternatif</a></li>
      </ul>
    </div>

    <?php if (!$sas['ada_penduduk']): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Periode ini belum memiliki Data Penduduk, sehingga jumlah penerima, terdampak, dan MP belum dapat dihitung.
        Impor dulu di menu <a href="<?= BASE_URL ?>admin/penduduk.php" class="alert-link">Data Penduduk</a>.
      </div>
    <?php else: ?>
      <div class="alert alert-info">
        <i class="fas fa-info-circle"></i>
        Penerima, terdampak, dan MP dihitung otomatis dari <b>aturan sasaran</b> tiap alternatif dan
        <?= alt_angka($sas['total_penduduk']) ?> penduduk periode ini (tombol <i class="fas fa-bullseye"></i> Sasaran).
        <b>Terdampak</b> = seluruh anggota KK yang punya penerima. <b>MP</b> = penduduk kelompok mata pencaharian sasaran
        (kolom MP: terbantu / populasi). Angka ini dipakai di Penilaian Alternatif.
      </div>
    <?php endif; ?>

    <div class="row">
      <div class="col-md-12">
        <div class="card">
          <div class="card-header">
            <div class="d-flex align-items-center">
              <div>
                <h4 class="card-title mb-1">Daftar Alternatif Program</h4>
                <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
                  <i class="fas fa-calendar-check me-1"></i>
                  <?= htmlspecialchars($periode_aktif['nama']) ?>
                </span>
              </div>
              <button class="btn btn-primary btn-round ms-auto" data-bs-toggle="modal" data-bs-target="#modalTambah">
                <i class="fa fa-plus"></i> Tambah Alternatif
              </button>
            </div>

            <!-- Nav Tabs dengan Tombol "Semua Bidang" di sebelah kiri -->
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

              <!-- Tab 0: Semua Bidang -->
              <div class="tab-pane fade show active" id="pills-semua" role="tabpanel" aria-labelledby="pills-semua-tab">
                <div class="table-responsive">
                  <table id="tabelSemua" class="display table table-striped table-hover w-100">
                    <thead>
                      <tr>
                        <th>No</th>
                        <th>Bidang</th>
                        <th>Kode</th>
                        <th>Nama Program</th>
                        <th>Jenis</th>
                        <th class="text-end">Penerima</th>
                        <th class="text-end">Terdampak</th>
                        <th class="text-end">MP (terbantu / populasi)</th>
                        <th class="text-center">Sasaran</th>
                        <th style="width: 15%">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($alternatif_semua as $i => $a): alt_baris($a, $i + 1, true, $sas, $jumlah_aturan);
                      endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>

              <!-- Tab 1: Pembangunan Desa -->
              <div class="tab-pane fade" id="pills-pembangunan" role="tabpanel" aria-labelledby="pills-pembangunan-tab">
                <div class="table-responsive">
                  <table id="tabelPembangunan" class="display table table-striped table-hover w-100">
                    <thead>
                      <tr>
                        <th>No</th>
                        <th>Kode</th>
                        <th>Nama Program Pembangunan</th>
                        <th>Jenis</th>
                        <th class="text-end">Penerima</th>
                        <th class="text-end">Terdampak</th>
                        <th class="text-end">MP (terbantu / populasi)</th>
                        <th class="text-center">Sasaran</th>
                        <th style="width: 15%">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($alternatif_pembangunan as $i => $a): alt_baris($a, $i + 1, false, $sas, $jumlah_aturan);
                      endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>

              <!-- Tab 2: Pemberdayaan Masyarakat -->
              <div class="tab-pane fade" id="pills-pemberdayaan" role="tabpanel" aria-labelledby="pills-pemberdayaan-tab">
                <div class="table-responsive">
                  <table id="tabelPemberdayaan" class="display table table-striped table-hover w-100">
                    <thead>
                      <tr>
                        <th>No</th>
                        <th>Kode</th>
                        <th>Nama Program Pemberdayaan</th>
                        <th>Jenis</th>
                        <th class="text-end">Penerima</th>
                        <th class="text-end">Terdampak</th>
                        <th class="text-end">MP (terbantu / populasi)</th>
                        <th class="text-center">Sasaran</th>
                        <th style="width: 15%">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($alternatif_pemberdayaan as $i => $a): alt_baris($a, $i + 1, false, $sas, $jumlah_aturan);
                      endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>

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
          <b>Tambah Alternatif Program</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i>
            <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="add">
        <div class="modal-body">
          <?php alt_form_fields('add', $JENIS_OPTIONS); ?>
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
          <b>Edit Alternatif Program</b>
          <small class="text-muted fw-normal d-block" style="font-size: 0.8rem;">
            <i class="fas fa-calendar-check me-1 text-success"></i>
            <?= htmlspecialchars($periode_aktif['nama']) ?>
          </small>
        </h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" id="edit_id">
        <div class="modal-body">
          <?php alt_form_fields('edit', $JENIS_OPTIONS); ?>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Update</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Aturan Sasaran -->
<div class="modal fade" id="modalSasaran" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title"><b>Aturan Sasaran:</b> <span id="sasaranTitle" class="text-primary"></span></h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST" id="formSasaran">
        <input type="hidden" name="action" value="simpan_sasaran">
        <input type="hidden" name="alternatif_id" id="sas_alternatif_id">
        <div class="modal-body">
          <div class="alert alert-light border">
            <i class="fas fa-lightbulb text-warning"></i>
            Aturan dengan dimensi sama berlaku <b>ATAU</b> (mis. dua baris Dusun); antar-dimensi berlaku <b>DAN</b> (mis. Dusun dan RW).
            Peran tanpa aturan = <b>seluruh penduduk</b>. Nilai harus persis seperti Data Penduduk (huruf besar; RT/RW 3 digit, mis. 004).
            Nilai <b>BEKERJA</b> pada Pekerjaan = semua pekerjaan kecuali yang bukan mata pencaharian di master pekerjaan.
          </div>

          <div class="row text-center mb-3" id="sasaranRingkas">
            <div class="col">
              <div class="text-muted small">Penerima</div>
              <div class="h5 fw-bold mb-0" id="sum_penerima">-</div>
            </div>
            <div class="col">
              <div class="text-muted small">KK Penerima</div>
              <div class="h5 fw-bold mb-0" id="sum_kk">-</div>
            </div>
            <div class="col">
              <div class="text-muted small">Terdampak</div>
              <div class="h5 fw-bold mb-0" id="sum_terdampak">-</div>
            </div>
            <div class="col">
              <div class="text-muted small">MP Terbantu</div>
              <div class="h5 fw-bold mb-0" id="sum_mp_terbantu">-</div>
            </div>
            <div class="col">
              <div class="text-muted small">Populasi MP</div>
              <div class="h5 fw-bold mb-0" id="sum_populasi_mp">-</div>
            </div>
          </div>
          <div id="sasaranCek" class="text-warning small mb-3"></div>
          <div id="sasaranMetode" class="text-muted small mb-3"></div>

          <div class="card mb-3" id="cardPenerima">
            <div class="card-header py-2"><b>Aturan Penerima Manfaat Langsung</b> <span class="text-muted small">(pembilang S1C2, dasar terdampak S1C1)</span></div>
            <div class="card-body py-2">
              <table class="table table-sm table-bordered align-middle mb-2" id="tabelAturanPENERIMA">
                <thead class="thead-light">
                  <tr>
                    <th style="width:35%">Dimensi</th>
                    <th>Nilai</th>
                    <th style="width:5%"></th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
              <button type="button" class="btn btn-sm btn-outline-primary btn-tambah-aturan" data-peran="PENERIMA"><i class="fa fa-plus"></i> Tambah Aturan</button>
              <small class="text-muted ms-2" id="kosongPenerima">Tanpa aturan = seluruh penduduk menjadi penerima.</small>
            </div>
          </div>

          <div class="alert alert-warning" id="catatanKuota" style="display:none;">
            Jenis <b>Kuota</b>: jumlah penerima diambil dari kuota alternatif. Aturan di bawah menentukan <b>kelompok tempat penerima dipilih</b>
            (mis. Pekerjaan = NELAYAN); KK penerima dan terdampak diperkirakan dari kelompok itu.
          </div>

          <div class="card mb-2">
            <div class="card-header py-2"><b>Aturan Kelompok Mata Pencaharian Sasaran (MP)</b> <span class="text-muted small">(penyebut S2C2)</span></div>
            <div class="card-body py-2">
              <table class="table table-sm table-bordered align-middle mb-2" id="tabelAturanMP">
                <thead class="thead-light">
                  <tr>
                    <th style="width:35%">Dimensi</th>
                    <th>Nilai</th>
                    <th style="width:5%"></th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
              <button type="button" class="btn btn-sm btn-outline-primary btn-tambah-aturan" data-peran="MP"><i class="fa fa-plus"></i> Tambah Aturan</button>
              <small class="text-muted ms-2">Tanpa aturan = seluruh penduduk menjadi populasi MP. Umumnya isi Pekerjaan = BEKERJA atau jenis pekerjaan sasaran.</small>
            </div>
          </div>

        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Simpan Aturan</button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>
  /* Tabel di modal Daftar Penerima dibuat lebih kecil */
  #modalPenerima .table {
    font-size: .78rem !important;
  }

  #modalPenerima .table th {
    font-size: .72rem !important;
    text-transform: none !important;
  }

  #modalPenerima .table td,
  #modalPenerima .table th {
    padding: .22rem .4rem !important;
    vertical-align: middle;
  }

  #modalPenerima .badge {
    font-size: .66rem;
    font-weight: 600;
  }

  /* Warna status hasil pemeriksaan */
  #modalPenerima tr.imp-ok>td {
    background-color: #e6f4ea !important;
  }

  #modalPenerima tr.imp-luar>td {
    background-color: #fff3cd !important;
  }

  #modalPenerima tr.imp-periksa>td {
    background-color: #ffe0c2 !important;
  }

  #modalPenerima tr.imp-abu>td {
    background-color: #e9ecef !important;
    color: #6c757d;
  }

  #modalPenerima tr.imp-gagal>td {
    background-color: #f8d7da !important;
  }

  .imp-kotak {
    display: inline-block;
    width: 12px;
    height: 12px;
    border: 1px solid #adb5bd;
    vertical-align: middle;
  }

  .imp-kotak.imp-ok {
    background: #e6f4ea;
  }

  .imp-kotak.imp-luar {
    background: #fff3cd;
  }

  .imp-kotak.imp-periksa {
    background: #ffe0c2;
  }

  .imp-kotak.imp-abu {
    background: #e9ecef;
  }

  .imp-kotak.imp-gagal {
    background: #f8d7da;
  }
</style>

<!-- Modal Daftar Penerima (alternatif Kuota) -->
<div class="modal fade" id="modalPenerima" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title"><b>Daftar Penerima Manfaat Langsung:</b> <span id="penerimaTitle" class="text-primary"></span></h5>
        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
      </div>
      <form method="POST" id="formPenerima">
        <input type="hidden" name="action" value="simpan_penerima">
        <input type="hidden" name="alternatif_id" id="pn_alternatif_id">
        <input type="hidden" name="ids_csv" id="pn_ids_csv">
        <div class="modal-body">
          <div class="alert alert-light border">
            <i class="fas fa-lightbulb text-warning"></i>
            Pilih nama penerima. Sistem menelusuri <b>KK</b> tiap penerima, lalu menghitung <b>seluruh anggota KK tersebut</b> sebagai warga terdampak.
            Selama daftar belum selengkap kuota, terdampak masih berupa perkiraan.
          </div>

          <div class="row text-center mb-2">
            <div class="col">
              <div class="text-muted small">Terpilih / Kuota</div>
              <div class="h5 fw-bold mb-0"><span id="pn_n">0</span> / <span id="pn_kuota">0</span></div>
            </div>
            <div class="col">
              <div class="text-muted small">KK Penerima</div>
              <div class="h5 fw-bold mb-0" id="pn_kk">0</div>
            </div>
            <div class="col">
              <div class="text-muted small">Warga Terdampak</div>
              <div class="h5 fw-bold mb-0" id="pn_terdampak">0</div>
            </div>
            <div class="col">
              <div class="text-muted small">Di luar kelompok MP</div>
              <div class="h5 fw-bold mb-0" id="pn_luar">0</div>
            </div>
          </div>
          <div id="pn_cek" class="text-warning small mb-3"></div>

          <div class="row">
            <div class="col-lg-6">
              <div class="card">
                <div class="card-header py-2"><b>Cari Penduduk</b></div>
                <div class="card-body py-2">
                  <div class="input-group mb-2">
                    <input type="text" class="form-control" id="pn_q" placeholder="Nama, NIK, atau No. KK" autocomplete="off">
                    <button type="button" class="btn btn-primary" id="pn_btn_cari"><i class="fa fa-search"></i> Cari</button>
                  </div>
                  <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="pn_semua">
                    <label class="form-check-label small" for="pn_semua">Tampilkan semua penduduk (bukan hanya kelompok sasaran MP)</label>
                  </div>
                  <div class="d-flex align-items-center mb-1">
                    <small class="text-muted" id="pn_info_kandidat"></small>
                    <button type="button" class="btn btn-sm btn-outline-success ms-auto" id="pn_btn_tambah_semua">Tambah semua hasil</button>
                  </div>
                  <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                    <table class="table table-sm table-hover mb-0" id="pn_tabel_kandidat">
                      <thead>
                        <tr>
                          <th>Nama</th>
                          <th>KK</th>
                          <th>Dusun RT/RW</th>
                          <th>Pekerjaan</th>
                          <th style="width:40px"></th>
                        </tr>
                      </thead>
                      <tbody></tbody>
                    </table>
                  </div>
                  <hr>
                  <label class="small mb-1"><b>Impor penerima</b> (kolom NAMA dan NIK)</label>
                  <div class="input-group input-group-sm mb-1">
                    <input type="file" class="form-control" id="imp_berkas" accept=".xlsx,.csv">
                    <button type="button" class="btn btn-outline-primary" id="imp_btn_berkas">Impor</button>
                  </div>
                  <small class="text-muted d-block mb-2">Berkas .xlsx atau .csv, maksimal 5 MB. Format kolom NIK sebagai <b>Teks</b> agar tidak berubah menjadi angka ilmiah.
                    <a href="?aksi=template_penerima">Unduh templat</a></small>
                  <textarea class="form-control form-control-sm mb-1" id="imp_teks" rows="2" placeholder="atau tempel: NAMA lalu NIK (pisah tab atau titik koma), satu orang per baris"></textarea>
                  <button type="button" class="btn btn-sm btn-outline-secondary" id="imp_btn_teks">Muat dari teks</button>
                </div>
              </div>
            </div>
            <div class="col-lg-6">
              <div class="card">
                <div class="card-header py-2 d-flex align-items-center">
                  <b>Penerima Terpilih</b>
                  <button type="button" class="btn btn-sm btn-outline-danger ms-auto" id="pn_btn_kosongkan">Kosongkan</button>
                </div>
                <div class="card-body py-2">
                  <div id="pn_info_lama" class="small text-warning mb-2"></div>
                  <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                    <table class="table table-sm mb-0" id="pn_tabel_terpilih">
                      <thead>
                        <tr>
                          <th>Nama</th>
                          <th>KK (anggota)</th>
                          <th>Pekerjaan</th>
                          <th style="width:40px"></th>
                        </tr>
                      </thead>
                      <tbody></tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Hasil impor dan pemeriksaan -->
          <div class="card mt-3" id="imp_panel" style="display:none;">
            <div class="card-header py-2 d-flex align-items-center flex-wrap gap-2">
              <b>Hasil Impor</b> <span id="imp_info" class="small text-muted"></span>
              <div class="ms-auto d-flex gap-1">
                <button type="button" class="btn btn-sm btn-primary" id="imp_btn_periksa"><i class="fas fa-search"></i> Periksa Data</button>
                <button type="button" class="btn btn-sm btn-success" id="imp_btn_tambah" style="display:none;"><i class="fas fa-plus"></i> Tambahkan yang dicentang</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="imp_btn_bersih">Bersihkan</button>
              </div>
            </div>
            <div class="card-body py-2">
              <div id="imp_ringkas" class="mb-2"></div>
              <div class="table-responsive" style="max-height: 340px; overflow-y: auto;">
                <table class="table table-sm mb-0" id="imp_tabel">
                  <thead>
                    <tr>
                      <th style="width:26px"></th>
                      <th>No</th>
                      <th>Nama (berkas)</th>
                      <th>NIK (berkas)</th>
                      <th>Nama (Data Penduduk)</th>
                      <th>No. KK</th>
                      <th>Dusun RT/RW</th>
                      <th>Pekerjaan</th>
                      <th>Status</th>
                      <th style="width:26px"></th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
              <div class="small text-muted mt-2" id="imp_legenda" style="display:none;">
                <span class="imp-kotak imp-ok"></span> cocok dan dalam kelompok MP (tercentang) &nbsp;
                <span class="imp-kotak imp-luar"></span> di luar kelompok MP: centang bila tetap ingin disimpan &nbsp;
                <span class="imp-kotak imp-periksa"></span> NIK dan nama tidak sejalan: periksa dulu &nbsp;
                <span class="imp-kotak imp-abu"></span> sudah ada / duplikat &nbsp;
                <span class="imp-kotak imp-gagal"></span> tidak ditemukan atau nama kembar (hapus atau perbaiki berkas)
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Simpan Daftar Penerima</button>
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
  var SASARAN_DATA = <?= json_encode($js_alt, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var DIM_LABEL = <?= json_encode($DIMENSI_LABEL, JSON_UNESCAPED_UNICODE) ?>;
  var PILIHAN_NILAI = <?= json_encode($pilihan_nilai, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  $(document).ready(function() {
    $('#tabelSemua').DataTable({
      "pageLength": 10
    });
    $('#tabelPembangunan').DataTable({
      "pageLength": 10
    });
    $('#tabelPemberdayaan').DataTable({
      "pageLength": 10
    });
    toggleKuota('add');
    toggleKuota('edit');
  });

  // ---- Form tambah / edit ----
  function toggleKuota(prefix) {
    var kuota = $('#' + prefix + '_jenis_penerima').val() === 'KUOTA';
    $('#' + prefix + '_wrap_kuota').toggle(kuota);
    $('#' + prefix + '_kuota_penerima').prop('required', kuota);
  }
  $(document).on('change', '[id$="_jenis_penerima"]', function() {
    toggleKuota(this.id.replace('_jenis_penerima', ''));
  });

  function editAlternatif(a) {
    $('#edit_id').val(a.id);
    $('#edit_kode').val(a.kode);
    $('#edit_bidang').val(a.bidang);
    $('#edit_nama_program').val(a.nama_program);
    $('#edit_keterangan').val(a.keterangan || '');
    $('#edit_jenis_penerima').val(a.jenis_penerima || 'WILAYAH');
    $('#edit_dasar_penerima').val(a.dasar_penerima || '');
    $('#edit_kuota_penerima').val(a.kuota_penerima === null || a.kuota_penerima === undefined ? '' : a.kuota_penerima);
    toggleKuota('edit');
    $('#modalEdit').modal('show');
  }

  function hapusAlternatif(id, nama) {
    swal({
      title: "Hapus Alternatif?",
      text: "Anda yakin ingin menghapus program \"" + nama + "\"? Aturan sasaran dan data penilaian terkait juga akan terhapus!",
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

  // ---- Aturan sasaran ----
  function aturKolomNilai($tr, pertahankanNilaiLama) {
    var dim = $tr.find('.f-dim').val();
    var $kolom = $tr.find('.f-nilai');
    var nilai = $kolom.val() || '';
    if (dim === 'UMUR_MIN' || dim === 'UMUR_MAX') {
      if (!$kolom.is('input')) {
        $kolom.replaceWith($('<input type="text" class="form-control f-nilai" autocomplete="off">').val(nilai));
      }
      $tr.find('.f-nilai').attr('placeholder', 'angka, mis. 17');
    } else {
      var pilihan = PILIHAN_NILAI[dim] || [];
      var $select = $('<select class="form-control f-nilai"></select>');
      $select.append($('<option></option>').val('').text('Pilih nilai...'));
      pilihan.forEach(function(v) {
        $select.append($('<option></option>').val(v).text(v));
      });

      if (pertahankanNilaiLama && nilai && pilihan.indexOf(nilai) === -1) {
        $select.append($('<option></option>').val(nilai).text(nilai + ' (nilai tersimpan)'));
      }
      $select.val(pilihan.indexOf(nilai) !== -1 || pertahankanNilaiLama ? nilai : '');
      $kolom.replaceWith($select);
    }
  }

  function buatBarisAturan(dim, nilai) {
    var $tr = $('<tr></tr>');
    var $sel = $('<select class="form-control f-dim"></select>');
    Object.keys(DIM_LABEL).forEach(function(k) {
      $sel.append($('<option></option>').val(k).text(DIM_LABEL[k]));
    });
    $sel.val(dim || 'DUSUN');
    var $inp = $('<input type="text" class="form-control f-nilai" autocomplete="off">').val(nilai || '');
    $tr.append($('<td></td>').append($sel));
    $tr.append($('<td></td>').append($inp));
    $tr.append('<td class="text-center"><button type="button" class="btn btn-link btn-danger btn-hapus-aturan" title="Hapus"><i class="fa fa-times"></i></button></td>');
    aturKolomNilai($tr, true);
    return $tr;
  }

  $(document).on('change', '.f-dim', function() {
    aturKolomNilai($(this).closest('tr'), false);
  });
  $(document).on('click', '.btn-hapus-aturan', function() {
    $(this).closest('tr').remove();
  });
  $(document).on('click', '.btn-tambah-aturan', function() {
    $('#tabelAturan' + $(this).data('peran') + ' tbody').append(buatBarisAturan('DUSUN', ''));
  });

  function angkaId(v) {
    return (parseInt(v, 10) || 0).toLocaleString('id-ID');
  }

  function bukaSasaran(id) {
    var d = SASARAN_DATA[id];
    if (!d) return;
    $('#sasaranTitle').text(d.kode + ' - ' + d.nama);
    $('#sas_alternatif_id').val(id);
    $('#tabelAturanPENERIMA tbody, #tabelAturanMP tbody').empty();

    var kuota = d.jenis === 'KUOTA';
    $('#cardPenerima').toggle(!kuota);
    $('#catatanKuota').toggle(kuota);

    d.aturan.forEach(function(r) {
      if (kuota && r.peran === 'PENERIMA') return;
      $('#tabelAturan' + r.peran + ' tbody').append(buatBarisAturan(r.dimensi, r.nilai));
    });

    var h = d.hasil;
    var ids = ['penerima', 'kk_penerima', 'terdampak', 'mp_terbantu', 'populasi_mp'];
    var idEl = {
      penerima: 'sum_penerima',
      kk_penerima: 'sum_kk',
      terdampak: 'sum_terdampak',
      mp_terbantu: 'sum_mp_terbantu',
      populasi_mp: 'sum_populasi_mp'
    };
    ids.forEach(function(k) {
      $('#' + idEl[k]).text(h ? angkaId(h[k]) : '-');
    });
    $('#sasaranCek').text(h && h.cek.length ? '⚠ ' + h.cek.join(' ') : '');
    $('#sasaranMetode').text(h ? h.metode : 'Data Penduduk periode ini belum ada.');
    $('#modalSasaran').modal('show');
  }

  $('#formSasaran').on('submit', function() {
    var $form = $(this);
    $form.find('input[name="peran[]"], input[name="dimensi[]"], input[name="nilai[]"]').remove();
    ['PENERIMA', 'MP'].forEach(function(peran) {
      $('#tabelAturan' + peran + ' tbody tr').each(function() {
        var $r = $(this);
        $form.append($('<input type="hidden" name="peran[]">').val(peran));
        $form.append($('<input type="hidden" name="dimensi[]">').val($r.find('.f-dim').val()));
        $form.append($('<input type="hidden" name="nilai[]">').val($r.find('.f-nilai').val()));
      });
    });
  });

  // ---- Daftar penerima (alternatif Kuota) ----
  var PN = {
    alt: 0,
    kuota: 0,
    sel: {},
    urut: [],
    hasilCari: []
  };

  function pnTambah(r) {
    if (!PN.sel[r.id]) {
      PN.sel[r.id] = r;
      PN.urut.push(r.id);
    }
  }

  function pnHapus(id) {
    delete PN.sel[id];
    PN.urut = PN.urut.filter(function(x) {
      return x !== id;
    });
  }

  function pnRender() {
    var $tb = $('#pn_tabel_terpilih tbody').empty();
    var kk = {};
    var luar = 0;
    PN.urut.forEach(function(id) {
      var r = PN.sel[id];
      kk[r.no_kk] = r.ukuran_kk;
      if (!r.dalam_mp) luar++;
      var $tr = $('<tr></tr>');
      $tr.append($('<td></td>').text(r.nama));
      $tr.append($('<td></td>').text(r.no_kk + ' (' + r.ukuran_kk + ')'));
      $tr.append($('<td></td>').text(r.pekerjaan).append(r.dalam_mp ? '' : ' <span class="badge bg-warning text-dark">di luar MP</span>'));
      $tr.append($('<td></td>').append(
        $('<button type="button" class="btn btn-link btn-danger p-0"><i class="fa fa-times"></i></button>').on('click', function() {
          pnHapus(id);
          pnRender();
          pnTandaiKandidat();
        })
      ));
      $tb.append($tr);
    });
    var terdampak = 0;
    var jmlKk = 0;
    Object.keys(kk).forEach(function(k) {
      terdampak += kk[k];
      jmlKk++;
    });
    $('#pn_n').text(PN.urut.length);
    $('#pn_kuota').text(PN.kuota);
    $('#pn_kk').text(jmlKk);
    $('#pn_terdampak').text(terdampak);
    $('#pn_luar').text(luar);
    var cek = '';
    if (PN.kuota > 0 && PN.urut.length < PN.kuota) {
      cek = 'Baru ' + PN.urut.length + ' dari kuota ' + PN.kuota + '. Terdampak di sistem tetap perkiraan sampai daftar lengkap.';
    } else if (PN.kuota > 0 && PN.urut.length > PN.kuota) {
      cek = 'Jumlah terpilih melebihi kuota (' + PN.kuota + ').';
    }
    $('#pn_cek').text(cek);
  }

  function pnTandaiKandidat() {
    $('#pn_tabel_kandidat tbody tr').each(function() {
      var id = $(this).data('id');
      $(this).find('button').prop('disabled', !!PN.sel[id]).text(PN.sel[id] ? '✓' : '+');
    });
  }

  function pnRenderKandidat(rows, total) {
    PN.hasilCari = rows;
    var $tb = $('#pn_tabel_kandidat tbody').empty();
    rows.forEach(function(r) {
      var $tr = $('<tr></tr>').data('id', r.id);
      $tr.append($('<td></td>').text(r.nama));
      $tr.append($('<td></td>').text(r.no_kk));
      $tr.append($('<td></td>').text(r.dusun + ' ' + r.rt + '/' + r.rw));
      $tr.append($('<td></td>').text(r.pekerjaan).append(r.dalam_mp ? '' : ' <span class="badge bg-warning text-dark">di luar MP</span>'));
      $tr.append($('<td></td>').append(
        $('<button type="button" class="btn btn-sm btn-outline-success py-0 px-2">+</button>').on('click', function() {
          pnTambah(r);
          pnRender();
          pnTandaiKandidat();
        })
      ));
      $tb.append($tr);
    });
    $('#pn_info_kandidat').text('Menampilkan ' + rows.length + ' dari ' + total + ' penduduk');
    pnTandaiKandidat();
  }

  function pnCari() {
    $.getJSON(location.pathname, {
      aksi: 'kandidat',
      alternatif_id: PN.alt,
      q: $('#pn_q').val(),
      semua: $('#pn_semua').prop('checked') ? 1 : 0
    }, function(r) {
      if (r.galat) {
        swal('Gagal', r.galat, 'error');
        return;
      }
      pnRenderKandidat(r.rows, r.total);
    }).fail(function() {
      swal('Gagal', 'Tidak dapat memuat daftar penduduk.', 'error');
    });
  }

  function bukaPenerima(id) {
    var d = SASARAN_DATA[id];
    if (!d) return;
    PN = {
      alt: id,
      kuota: parseInt(d.kuota, 10) || 0,
      sel: {},
      urut: [],
      hasilCari: []
    };
    $('#penerimaTitle').text(d.kode + ' - ' + d.nama);
    $('#pn_alternatif_id').val(id);
    $('#pn_q').val('');
    $('#pn_semua').prop('checked', false);
    impReset();
    $('#pn_info_lama').text('');
    $('#pn_tabel_kandidat tbody').empty();
    $('#pn_info_kandidat').text('');
    pnRender();
    $('#modalPenerima').modal('show');
    $.getJSON(location.pathname, {
      aksi: 'terpilih',
      alternatif_id: id
    }, function(r) {
      if (r.galat) {
        swal('Gagal', r.galat, 'error');
        return;
      }
      r.rows.forEach(pnTambah);
      if (r.tidak_ditemukan > 0) {
        $('#pn_info_lama').text(r.tidak_ditemukan + ' penerima tersimpan tidak ditemukan di Data Penduduk saat ini dan akan dihapus saat Anda menyimpan.');
      }
      pnRender();
      pnCari();
    }).fail(function() {
      swal('Gagal', 'Tidak dapat memuat daftar penerima.', 'error');
    });
  }

  $('#pn_btn_cari').on('click', pnCari);
  $('#pn_q').on('keydown', function(e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      pnCari();
    }
  });
  $('#pn_semua').on('change', pnCari);
  $('#pn_btn_tambah_semua').on('click', function() {
    PN.hasilCari.forEach(pnTambah);
    pnRender();
    pnTandaiKandidat();
  });
  $('#pn_btn_kosongkan').on('click', function() {
    PN.sel = {};
    PN.urut = [];
    pnRender();
    pnTandaiKandidat();
  });
  // ---- Impor dan pemeriksaan penerima ----
  var IMP = {
    rows: [],
    hasil: null
  }; // rows: [{no, nama, nik, masalah}]; hasil: hasil pemeriksaan, urutan sama dengan rows

  var IMP_STATUS = {
    OK: {
      kelas: 'imp-ok',
      label: 'Cocok, dalam kelompok MP'
    },
    LUAR_MP: {
      kelas: 'imp-luar',
      label: 'Di luar kelompok MP'
    },
    PERIKSA: {
      kelas: 'imp-periksa',
      label: 'Perlu diperiksa'
    },
    SUDAH_ADA: {
      kelas: 'imp-abu',
      label: 'Sudah di daftar terpilih'
    },
    DUPLIKAT: {
      kelas: 'imp-abu',
      label: 'Duplikat di berkas'
    },
    TIDAK_DITEMUKAN: {
      kelas: 'imp-gagal',
      label: 'Tidak ditemukan'
    },
    AMBIGU: {
      kelas: 'imp-gagal',
      label: 'Nama kembar'
    }
  };
  var IMP_URUTAN = ['OK', 'LUAR_MP', 'PERIKSA', 'SUDAH_ADA', 'DUPLIKAT', 'TIDAK_DITEMUKAN', 'AMBIGU'];

  function impMaskNik(nik) {
    if (!nik) return '';
    return nik.length > 8 ? nik.substr(0, 4) + new Array(nik.length - 7).join('*') + nik.substr(-4) : new Array(nik.length + 1).join('*');
  }

  function impReset() {
    IMP = {
      rows: [],
      hasil: null
    };
    $('#imp_panel').hide();
    $('#imp_tabel tbody').empty();
    $('#imp_ringkas').empty();
    $('#imp_berkas').val('');
    $('#imp_teks').val('');
  }

  function impRender() {
    var diperiksa = IMP.hasil !== null;
    var $tb = $('#imp_tabel tbody').empty();
    var hitung = {};

    IMP.rows.forEach(function(r, k) {
      var h = diperiksa ? IMP.hasil[k] : null;
      var st = h ? IMP_STATUS[h.status] : null;
      var bisa = !!h && (h.status === 'OK' || h.status === 'LUAR_MP' || h.status === 'PERIKSA');
      if (h) hitung[h.status] = (hitung[h.status] || 0) + 1;

      var $tr = $('<tr></tr>');
      if (st) $tr.addClass(st.kelas);

      var $cb = $('<input type="checkbox">').prop('disabled', !bisa).prop('checked', bisa && !!h.pilih).on('change', function() {
        IMP.hasil[k].pilih = this.checked;
      });
      $tr.append($('<td></td>').append($cb));
      $tr.append($('<td></td>').text(r.no));
      $tr.append($('<td></td>').text(r.nama || '-'));
      var $nik = $('<td></td>').text(impMaskNik(r.nik) || '-');
      if (r.masalah) $nik.append($('<small class="d-block text-danger"></small>').text(r.masalah));
      $tr.append($nik);

      if (h && h.penduduk) {
        var p = h.penduduk;
        $tr.append($('<td></td>').text(p.nama));
        $tr.append($('<td></td>').text(p.no_kk));
        $tr.append($('<td></td>').text(p.dusun + ' ' + p.rt + '/' + p.rw));
        var $pek = $('<td></td>').text(p.pekerjaan);
        if (!p.dalam_mp) $pek.append(' <span class="badge bg-warning text-dark">di luar MP</span>');
        $tr.append($pek);
      } else {
        $tr.append('<td>-</td><td>-</td><td>-</td><td>-</td>');
      }

      var $status = $('<td></td>');
      if (h) {
        $status.append($('<b></b>').text(st.label));
        if (h.catatan) $status.append($('<small class="d-block"></small>').text(h.catatan));
      } else {
        $status.text('Belum diperiksa');
      }
      $tr.append($status);

      $tr.append($('<td></td>').append(
        $('<button type="button" class="btn btn-link btn-danger p-0" title="Hapus dari daftar impor"><i class="fa fa-times"></i></button>').on('click', function() {
          IMP.rows.splice(k, 1);
          if (IMP.hasil) IMP.hasil.splice(k, 1);
          if (!IMP.rows.length) {
            impReset();
          } else {
            impRender();
          }
        })
      ));
      $tb.append($tr);
    });

    $('#imp_info').text(IMP.rows.length + ' baris' + (diperiksa ? ' (sudah diperiksa)' : ' (belum diperiksa)'));
    $('#imp_btn_tambah').toggle(diperiksa);
    $('#imp_legenda').toggle(diperiksa);
    var $r = $('#imp_ringkas').empty();
    if (diperiksa) {
      IMP_URUTAN.forEach(function(kode) {
        if (hitung[kode]) {
          $r.append($('<span class="badge me-1 mb-1 text-dark"></span>').addClass(IMP_STATUS[kode].kelas).css('border', '1px solid #adb5bd')
            .text(IMP_STATUS[kode].label + ': ' + hitung[kode]));
        }
      });
    }
    $('#imp_panel').show();
  }

  function impTerima(r) {
    if (r.galat) {
      swal('Gagal', r.galat, 'error');
      return;
    }
    IMP = {
      rows: r.rows,
      hasil: null
    };
    impRender();
  }

  $('#imp_btn_berkas').on('click', function() {
    var f = $('#imp_berkas')[0].files[0];
    if (!f) {
      swal('Info', 'Pilih berkas .xlsx atau .csv terlebih dahulu.', 'info');
      return;
    }
    var fd = new FormData();
    fd.append('aksi', 'impor_berkas');
    fd.append('alternatif_id', PN.alt);
    fd.append('berkas', f);
    $.ajax({
        url: location.pathname,
        method: 'POST',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json'
      })
      .done(impTerima)
      .fail(function() {
        swal('Gagal', 'Berkas tidak dapat diproses.', 'error');
      });
  });

  $('#imp_btn_teks').on('click', function() {
    if (!$.trim($('#imp_teks').val())) {
      swal('Info', 'Isi teks daftar terlebih dahulu.', 'info');
      return;
    }
    $.post(location.pathname, {
        aksi: 'impor_teks',
        alternatif_id: PN.alt,
        teks: $('#imp_teks').val()
      }, impTerima, 'json')
      .fail(function() {
        swal('Gagal', 'Teks tidak dapat diproses.', 'error');
      });
  });

  $('#imp_btn_periksa').on('click', function() {
    if (!IMP.rows.length) return;
    var $b = $(this).prop('disabled', true);
    $.post(location.pathname, {
      aksi: 'periksa_impor',
      alternatif_id: PN.alt,
      data: JSON.stringify(IMP.rows),
      ids_terpilih: PN.urut.join(',')
    }, function(r) {
      $b.prop('disabled', false);
      if (r.galat) {
        swal('Gagal', r.galat, 'error');
        return;
      }
      // Urutan hasil sama dengan baris impor; baris OK tercentang, selain itu admin yang memutuskan
      IMP.hasil = r.rows.map(function(h) {
        h.pilih = (h.status === 'OK');
        return h;
      });
      IMP.rows = IMP.rows.slice(0, IMP.hasil.length);
      impRender();
    }, 'json').fail(function() {
      $b.prop('disabled', false);
      swal('Gagal', 'Pemeriksaan tidak dapat diproses.', 'error');
    });
  });

  $('#imp_btn_tambah').on('click', function() {
    if (!IMP.hasil) return;
    var ditambah = 0;
    var sisaRows = [];
    var sisaHasil = [];
    IMP.rows.forEach(function(r, k) {
      var h = IMP.hasil[k];
      if (h.pilih && h.penduduk) {
        pnTambah(h.penduduk);
        ditambah++;
      } else {
        sisaRows.push(r);
        sisaHasil.push(h);
      }
    });
    if (!ditambah) {
      swal('Info', 'Belum ada baris yang dicentang.', 'info');
      return;
    }
    IMP.rows = sisaRows;
    IMP.hasil = sisaHasil;
    pnRender();
    pnTandaiKandidat();
    if (!IMP.rows.length) {
      impReset();
    } else {
      impRender();
    }
    swal('Berhasil', ditambah + ' penerima ditambahkan ke daftar terpilih. Klik Simpan Daftar Penerima untuk menyimpan.', 'success');
  });

  $('#imp_btn_bersih').on('click', impReset);

  $('#formPenerima').on('submit', function() {
    $('#pn_ids_csv').val(PN.urut.join(','));
  });

  // Flash message
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : 'Gagal!') ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
  <?php endif; ?>
</script>