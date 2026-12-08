<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/penduduk_lib.php';
require_once __DIR__ . '/penduduk_kelola_lib.php';
requireRole('admin');

if (empty($_SESSION['csrf_penduduk'])) {
  $_SESSION['csrf_penduduk'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_penduduk'];
$csrfOk = fn() => hash_equals($csrf, (string)($_POST['csrf'] ?? ''));
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// ---- periode terpilih ----
$periodeList = $pdo->query('SELECT id, nama, tahun, is_active, tanggal_acuan FROM periode ORDER BY tahun DESC')->fetchAll();
if (!$periodeList) {
  include __DIR__ . '/../layouts/header.php';
?>
  <div class="container">
    <div class="page-inner">
      <div class="d-flex justify-content-center align-items-center" style="min-height: 60vh;">
        <div class="text-center">
          <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
          <h4 class="fw-bold">Belum Ada Periode</h4>
          <p class="text-muted mb-4">Silakan buat periode terlebih dahulu untuk mengelola data penduduk.</p>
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
$periodeId = (int)($_GET['periode_id'] ?? $_POST['periode_id'] ?? 0);
$periode = null;
foreach ($periodeList as $p) {
  if ((int)$p['id'] === $periodeId) {
    $periode = $p;
  }
}
if (!$periode) {
  foreach ($periodeList as $p) {
    if ($p['is_active']) {
      $periode = $p;
      break;
    }
  }
  $periode = $periode ?: $periodeList[0];
}
$periodeId = (int)$periode['id'];
$tglAcuan = $periode['tanggal_acuan'] ?: ($periode['tahun'] . '-12-31');

// ---- AJAX baca (hanya Admin; tidak mengubah data) ----
if (isset($_GET['aksi']) && in_array($_GET['aksi'], ['ambil', 'kk'], true)) {
  header('Content-Type: application/json; charset=utf-8');
  if ($_GET['aksi'] === 'ambil') {
    $o = pend_ambil_orang($pdo, $periodeId, (int)($_GET['id'] ?? 0));
    echo json_encode($o ? [
      'id' => (int)$o['id'],
      'no_kk' => $o['no_kk'],
      'nik' => $o['nik'] ?? '',
      'nama' => $o['nama'],
      'tempat_lahir' => $o['tempat_lahir'] ?? '',
      'tanggal_lahir' => $o['tanggal_lahir'] ?? '',
      'jenis_kelamin' => $o['jenis_kelamin'],
      'dusun' => $o['dusun'],
      'rt' => $o['rt'] ?? '',
      'rw' => $o['rw'] ?? '',
      'pekerjaan' => $o['pekerjaan'],
      'pendidikan' => $o['pendidikan'] ?? ''
    ] : ['galat' => 'Data tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
  } else {
    $kk = preg_replace('/\D/', '', (string)($_GET['no_kk'] ?? ''));
    $q = $pdo->prepare('SELECT dusun, rt, rw, COUNT(*) AS n FROM penduduk WHERE periode_id = ? AND no_kk = ? GROUP BY dusun, rt, rw ORDER BY n DESC LIMIT 1');
    $q->execute([$periodeId, $kk]);
    $a = $q->fetch();
    echo json_encode($a ? ['ada' => true, 'dusun' => $a['dusun'], 'rt' => $a['rt'] ?? '', 'rw' => $a['rw'] ?? ''] : ['ada' => false], JSON_UNESCAPED_UNICODE);
  }
  exit;
}

// ---- unduh template CSV ----
if (isset($_GET['template'])) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="template_data_penduduk.csv"');
  echo "\xEF\xBB\xBF";
  $out = fopen('php://output', 'w');
  fputcsv($out, ['NAMA', 'NOMOR KARTU KELUARGA (NKK)', 'NOMOR INDUK KEPENDUDUKAN (NIK)', 'TEMPAT LAHIR', 'TANGGAL LAHIR', 'JENIS KELAMIN (L/P)', 'DUSUN', 'RT', 'RW', 'PEKERJAAN', 'PENDIDIKAN'], ',', '"', '\\');
  fclose($out);
  exit;
}

$tab = in_array($_GET['tab'] ?? '', ['daftar', 'impor', 'master'], true) ? $_GET['tab'] : 'daftar';
$periksa = null;      // hasil pemeriksaan file
$galat = null;

$tempFile = function (string $token): string {
  return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'spk_pend_' . $token . '.json';
};
$bersihkanImpor = function () use ($tempFile) {
  if (!empty($_SESSION['pend_import']['token']) && preg_match('/^[a-f0-9]{24}$/', $_SESSION['pend_import']['token'])) {
    @unlink($tempFile($_SESSION['pend_import']['token']));
  }
  unset($_SESSION['pend_import']);
};

// ---- aksi POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $aksi = $_POST['aksi'] ?? '';
  if (!$csrfOk()) {
    $galat = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
  } elseif ($aksi === 'periksa') {
    $tab = 'impor';
    $f = $_FILES['berkas'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
      $galat = 'File belum dipilih atau gagal diunggah.';
    } elseif ($f['size'] > 5 * 1024 * 1024) {
      $galat = 'Ukuran file melebihi 5 MB.';
    } else {
      try {
        $periksa = pend_periksa_file($f['tmp_name'], $f['name']);
        $bersihkanImpor();
        if (!pend_ada_error($periksa['issues'])) {
          $token = bin2hex(random_bytes(12));
          file_put_contents($tempFile($token), json_encode($periksa['rows'], JSON_UNESCAPED_UNICODE));
          $_SESSION['pend_import'] = [
            'token' => $token,
            'periode_id' => $periodeId,
            'nama_file' => $f['name'],
            'total' => count($periksa['rows'])
          ];
        }
        $periksa['nama_file'] = $f['name'];
      } catch (Throwable $ex) {
        $galat = $ex->getMessage();
      }
    }
  } elseif ($aksi === 'simpan') {
    $imp = $_SESSION['pend_import'] ?? null;
    if (!$imp || (int)$imp['periode_id'] !== $periodeId || !preg_match('/^[a-f0-9]{24}$/', $imp['token']) || !is_file($tempFile($imp['token']))) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Data hasil pemeriksaan tidak ditemukan. Unggah ulang filenya.'];
    } elseif (empty($_POST['yakin'])) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Centang kotak konfirmasi sebelum menyimpan.'];
    } else {
      try {
        $rows = json_decode(file_get_contents($tempFile($imp['token'])), true);
        $hasil = pend_simpan($pdo, $periodeId, $rows, $imp['nama_file'], $_SESSION['username'] ?? null);
        $bersihkanImpor();
        $sinkron = pend_sinkron_data_desa($pdo, $periodeId);
        $msg = 'Data penduduk periode ' . $periode['nama'] . ' berhasil disimpan: ' . $hasil['jumlah'] . ' orang, ' . $hasil['kk'] . ' KK, ' . $hasil['nik_kosong'] . ' NIK kosong.';
        if ($hasil['pekerjaan_baru']) {
          $msg .= count($hasil['pekerjaan_baru']) > 6
            ? ' ' . count($hasil['pekerjaan_baru']) . ' jenis pekerjaan baru ditambahkan ke master pekerjaan.'
            : ' Pekerjaan baru ditambahkan ke master: ' . implode(', ', $hasil['pekerjaan_baru']) . '.';
        }
        if (!empty($sinkron['sinkron'])) {
          $msg .= ' Data Desa (jumlah penduduk, KK, pelaku ekonomi, rincian mata pencaharian) ikut diperbarui.';
        }
        if ($hasil['pekerjaan_baru']) {
          $msg .= ' Tinjau jenis pekerjaan baru di tab Master Pekerjaan.';
        }
        $tdk = pend_penerima_tidak_ditemukan($pdo, $periodeId);
        $tipe = 'success';
        if ($tdk) {
          $contoh = implode(', ', array_map(fn($t) => $t['kode'] . ' ' . $t['nama'], array_slice($tdk, 0, 5)));
          $msg .= ' PERHATIAN: ' . count($tdk) . ' penerima manfaat tidak ditemukan lagi di Data Penduduk (' . $contoh . (count($tdk) > 5 ? ', dst.' : '') .
            '). Perbarui Daftar Penerima pada menu Alternatif.';
          $tipe = 'warning';
        }
        $_SESSION['flash'] = ['type' => $tipe, 'message' => $msg];
      } catch (Throwable $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan: ' . $ex->getMessage()];
      }
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  } elseif ($aksi === 'batal') {
    $bersihkanImpor();
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=impor');
    exit;
  } elseif ($aksi === 'hapus') {
    $terikat = pend_ringkas_penerima($pdo, $periodeId);
    if ($terikat) {
      $uraian = implode('; ', array_map(fn($t) => $t['kode'] . ' ' . $t['nama_program'] . ' (' . $t['n'] . ' penerima)', $terikat));
      $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Data periode ini tidak dapat dihapus karena masih ada penerima manfaat terdaftar pada: ' . $uraian .
        '. Kosongkan Daftar Penerima alternatif tersebut terlebih dahulu.'];
    } elseif (($_POST['konfirmasi'] ?? '') === 'HAPUS') {
      $n = $pdo->prepare('DELETE FROM penduduk WHERE periode_id = ?');
      $n->execute([$periodeId]);
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Seluruh data penduduk periode ' . $periode['nama'] . ' dihapus (' . $n->rowCount() . ' baris). Data Desa periode ini kembali diisi manual.'];
    } else {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Ketik HAPUS pada kolom konfirmasi untuk menghapus.'];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  } elseif ($aksi === 'tambah_orang') {
    [$row, $gal, $per] = pend_bersihkan_input($_POST);
    $_SESSION['pend_buka'] = 'tambah';
    if ($gal) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Data belum disimpan: ' . implode(' ', $gal)];
      $_SESSION['pend_old'] = array_diff_key($_POST, ['csrf' => 1, 'aksi' => 1]);
    } else {
      try {
        $h = pend_tambah_orang($pdo, $periodeId, $row);
        pend_sinkron_data_desa($pdo, $periodeId);
        $msg = $row['nama'] . ' ditambahkan ke data penduduk.';
        if ($per) {
          $msg .= ' Catatan: ' . implode(' ', $per);
        }
        if ($h['pekerjaan_baru']) {
          $msg .= ' Pekerjaan "' . $row['pekerjaan'] . '" adalah jenis baru; tinjau di tab Master Pekerjaan.';
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
        unset($_SESSION['pend_buka']);
      } catch (Throwable $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Data belum disimpan: ' . $ex->getMessage()];
        $_SESSION['pend_old'] = array_diff_key($_POST, ['csrf' => 1, 'aksi' => 1]);
      }
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  } elseif ($aksi === 'ubah_orang') {
    [$row, $gal, $per] = pend_bersihkan_input($_POST);
    if ($gal) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Perubahan belum disimpan: ' . implode(' ', $gal)];
    } else {
      try {
        $h = pend_ubah_orang($pdo, $periodeId, (int)($_POST['id'] ?? 0), $row);
        pend_sinkron_data_desa($pdo, $periodeId);
        $msg = 'Data ' . $row['nama'] . ' diperbarui.';
        if ($h['penerima_diperbarui'] > 0) {
          $msg .= ' Catatan penerima manfaat yang menunjuk orang ini ikut diperbarui; hasil perhitungan akan dihitung ulang.';
        }
        if ($per) {
          $msg .= ' Catatan: ' . implode(' ', $per);
        }
        if ($h['pekerjaan_baru']) {
          $msg .= ' Pekerjaan "' . $row['pekerjaan'] . '" adalah jenis baru; tinjau di tab Master Pekerjaan.';
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
      } catch (Throwable $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Perubahan belum disimpan: ' . $ex->getMessage()];
      }
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  } elseif ($aksi === 'hapus_orang') {
    try {
      $o = pend_hapus_orang($pdo, $periodeId, (int)($_POST['id'] ?? 0));
      pend_sinkron_data_desa($pdo, $periodeId);
      $_SESSION['flash'] = ['type' => 'success', 'message' => $o['nama'] . ' dihapus dari data penduduk.'];
    } catch (PendTerkunci $ex) {
      $_SESSION['flash'] = ['type' => 'warning', 'message' => $ex->getMessage()];
    } catch (Throwable $ex) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menghapus: ' . $ex->getMessage()];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  } elseif ($aksi === 'master_simpan') {
    $nama = (string)($_POST['nama'] ?? '');
    try {
      $n = pend_master_set($pdo, $nama, (int)($_POST['hitung'] ?? 1));
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Pekerjaan "' . $nama . '" disimpan sebagai ' . (((int)($_POST['hitung'] ?? 1)) ? 'DIHITUNG' : 'TIDAK dihitung') .
        ' sebagai mata pencaharian. Data Desa ' . $n . ' periode disinkronkan; buka menu Hasil untuk menghitung ulang peringkat.'];
    } catch (Throwable $ex) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan: ' . $ex->getMessage()];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=master');
    exit;
  } elseif ($aksi === 'master_tambah') {
    try {
      pend_master_tambah($pdo, (string)($_POST['nama'] ?? ''), (int)($_POST['hitung'] ?? 1));
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Jenis pekerjaan ditambahkan ke master.'];
    } catch (Throwable $ex) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => $ex->getMessage()];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=master');
    exit;
  } elseif ($aksi === 'master_hapus') {
    try {
      pend_master_hapus($pdo, (string)($_POST['nama'] ?? ''));
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Jenis pekerjaan dihapus dari master.'];
    } catch (PendTerkunci $ex) {
      $_SESSION['flash'] = ['type' => 'warning', 'message' => $ex->getMessage()];
    } catch (Throwable $ex) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => $ex->getMessage()];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=master');
    exit;
  } elseif ($aksi === 'acuan') {
    $t = (string)($_POST['tanggal_acuan'] ?? '');
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
      $pdo->prepare('UPDATE periode SET tanggal_acuan = ? WHERE id = ?')->execute([$t, $periodeId]);
      $_SESSION['flash'] = ['type' => 'success', 'message' => 'Tanggal acuan umur diperbarui.'];
    } else {
      $_SESSION['flash'] = ['type' => 'error', 'message' => 'Tanggal acuan tidak valid.'];
    }
    header('Location: ' . BASE_URL . 'admin/penduduk.php?periode_id=' . $periodeId . '&tab=daftar');
    exit;
  }
}

// ---- data tampilan ----
$stat = $pdo->prepare(
  'SELECT COUNT(*) total, COUNT(DISTINCT p.no_kk) kk, SUM(p.nik IS NULL) nik_kosong,
            SUM(COALESCE(r.hitung_mata_pencaharian, 1) = 1) bekerja
     FROM penduduk p LEFT JOIN ref_pekerjaan r ON r.nama = p.pekerjaan WHERE p.periode_id = ?'
);
$stat->execute([$periodeId]);
$s = $stat->fetch();
$total = (int)$s['total'];
$dataDesa = $pdo->prepare('SELECT jumlah_penduduk, jumlah_kk, total_pelaku_ekonomi FROM data_desa WHERE periode_id = ? LIMIT 1');
$dataDesa->execute([$periodeId]);
$dd = $dataDesa->fetch();
$log = $pdo->prepare('SELECT nama_file, jumlah_baris, jumlah_kk, nik_kosong, diimpor_oleh, created_at FROM penduduk_impor_log WHERE periode_id = ? ORDER BY id DESC LIMIT 5');
$log->execute([$periodeId]);
$logRows = $log->fetchAll();

$daftar = [];
$perDusun = [];
$perPekerjaan = [];
if ($total > 0) {
  $q = $pdo->prepare(
    'SELECT id, no_kk, nik, nama, tanggal_lahir, TIMESTAMPDIFF(YEAR, tanggal_lahir, ?) AS umur, jenis_kelamin, dusun, rt, rw, pekerjaan, pendidikan
         FROM penduduk WHERE periode_id = ? ORDER BY dusun, rw, rt, no_kk, id'
  );
  $q->execute([$tglAcuan, $periodeId]);
  $daftar = $q->fetchAll();
  $q = $pdo->prepare('SELECT dusun, COUNT(*) n, COUNT(DISTINCT no_kk) kk FROM penduduk WHERE periode_id = ? GROUP BY dusun ORDER BY n DESC');
  $q->execute([$periodeId]);
  $perDusun = $q->fetchAll();
  $q = $pdo->prepare(
    'SELECT p.pekerjaan, COUNT(*) n, COALESCE(r.hitung_mata_pencaharian, 1) hitung FROM penduduk p
         LEFT JOIN ref_pekerjaan r ON r.nama = p.pekerjaan WHERE p.periode_id = ? GROUP BY p.pekerjaan, r.hitung_mata_pencaharian ORDER BY n DESC'
  );
  $q->execute([$periodeId]);
  $perPekerjaan = $q->fetchAll();
}
$pekerjaanDikenal = $pdo->query('SELECT nama FROM ref_pekerjaan')->fetchAll(PDO::FETCH_COLUMN);

// ---- master pekerjaan, penerima terdaftar, pilihan dropdown ----
$masterPek = pend_master_pekerjaan($pdo, $periodeId);
$jumlahBelum = count(array_filter($masterPek, fn($m) => !(int)$m['ditinjau']));
$aturanPek = pend_aturan_pekerjaan($pdo);
$petaPenerima = pend_peta_penerima($pdo, $periodeId);
$optPekerjaan = array_column($masterPek, 'nama');
$optDusun = $pdo->prepare('SELECT DISTINCT dusun FROM penduduk WHERE periode_id = ? ORDER BY dusun');
$optDusun->execute([$periodeId]);
$optDusun = $optDusun->fetchAll(PDO::FETCH_COLUMN);
$optPendidikan = $pdo->query("SELECT DISTINCT pendidikan FROM penduduk WHERE pendidikan IS NOT NULL AND pendidikan <> '' ORDER BY pendidikan")->fetchAll(PDO::FETCH_COLUMN);
$old = $_SESSION['pend_old'] ?? [];
$bukaTambah = ($_SESSION['pend_buka'] ?? '') === 'tambah';
unset($_SESSION['pend_old'], $_SESSION['pend_buka']);
$nl = fn($k) => $e($old[$k] ?? '');

include __DIR__ . '/../layouts/header.php';
?>
<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Data Penduduk</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Master Data</a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="#">Data Penduduk</a></li>
      </ul>
    </div>

    <?php if ($galat): ?>
      <div class="alert alert-danger"><?= $e($galat) ?></div>
    <?php endif; ?>

    <?php if ($jumlahBelum > 0): ?>
      <div class="alert alert-warning">
        <strong><?= $jumlahBelum ?> jenis pekerjaan baru belum ditinjau.</strong>
        Bawaannya dihitung sebagai mata pencaharian (ikut populasi MP). Tentukan di tab
        <a href="?periode_id=<?= $periodeId ?>&tab=master" class="alert-link">Master Pekerjaan</a>.
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
          <div class="col-md-4">
            <label class="form-label fw-bold">Periode</label>
            <select name="periode_id" class="form-select" onchange="this.form.submit()">
              <?php foreach ($periodeList as $p): ?>
                <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $periodeId ? 'selected' : '' ?>><?= $e($p['nama']) ?><?= $p['is_active'] ? ' (aktif)' : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-8 text-md-end text-muted small">
            Umur dihitung per tanggal acuan <strong><?= $e(date('d-m-Y', strtotime($tglAcuan))) ?></strong>.
            Data penduduk bersifat pribadi: NIK disamarkan dan halaman ini hanya untuk Admin.
          </div>
        </form>
      </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
      <li class="nav-item"><button class="nav-link <?= $tab === 'daftar' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-daftar" type="button">Daftar Penduduk</button></li>
      <li class="nav-item"><button class="nav-link <?= $tab === 'impor' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-impor" type="button">Impor Data</button></li>
      <li class="nav-item"><button class="nav-link <?= $tab === 'master' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-master" type="button">Master Pekerjaan<?php if ($jumlahBelum > 0): ?> <span class="badge bg-warning text-dark"><?= $jumlahBelum ?></span><?php endif; ?></button></li>
    </ul>

    <div class="tab-content">
      <!-- ============ DAFTAR ============ -->
      <div class="tab-pane fade <?= $tab === 'daftar' ? 'show active' : '' ?>" id="tab-daftar">
        <div class="row">
          <?php foreach ([['Total Penduduk', $total], ['Jumlah KK', (int)$s['kk']], ['Bekerja (mata pencaharian)', (int)$s['bekerja']], ['NIK Kosong', (int)$s['nik_kosong']]] as [$lbl, $val]): ?>
            <div class="col-6 col-md-3">
              <div class="card card-round">
                <div class="card-body text-center">
                  <div class="text-muted"><?= $e($lbl) ?></div>
                  <div class="fs-2 fw-bold"><?= number_format($val, 0, ',', '.') ?></div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="card">
          <div class="card-header d-flex align-items-center">
            <div class="card-title">Tambah Penduduk</div>
            <button class="btn btn-primary btn-sm ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#formTambah"><i class="fa fa-plus"></i> Tambah Data</button>
          </div>
          <div id="formTambah" class="collapse <?= $bukaTambah ? 'show' : '' ?>">
            <div class="card-body">
              <form method="post" class="row g-2" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="aksi" value="tambah_orang">
                <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
                <div class="col-md-4"><label class="form-label">Nama <span class="text-danger">*</span></label>
                  <input name="nama" class="form-control" maxlength="150" required value="<?= $nl('nama') ?>">
                </div>
                <div class="col-md-4"><label class="form-label">No. KK <span class="text-danger">*</span></label>
                  <input name="no_kk" id="tNkk" class="form-control" inputmode="numeric" maxlength="20" required value="<?= $nl('no_kk') ?>">
                  <div class="form-text" id="tNkkInfo"></div>
                </div>
                <div class="col-md-4"><label class="form-label">NIK</label>
                  <input name="nik" class="form-control" inputmode="numeric" maxlength="16" value="<?= $nl('nik') ?>">
                </div>
                <div class="col-md-3"><label class="form-label">Tempat lahir</label>
                  <input name="tempat_lahir" class="form-control" maxlength="60" value="<?= $nl('tempat_lahir') ?>">
                </div>
                <div class="col-md-3"><label class="form-label">Tanggal lahir</label>
                  <input type="date" name="tanggal_lahir" class="form-control" value="<?= $nl('tanggal_lahir') ?>">
                </div>
                <div class="col-md-2"><label class="form-label">Jenis kelamin <span class="text-danger">*</span></label>
                  <select name="jenis_kelamin" class="form-select" required>
                    <option value="">Pilih</option>
                    <option value="L" <?= ($old['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>L</option>
                    <option value="P" <?= ($old['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>P</option>
                  </select>
                </div>
                <div class="col-md-4"><label class="form-label">Pendidikan</label>
                  <input name="pendidikan" class="form-control" maxlength="40" list="dlPendidikan" value="<?= $nl('pendidikan') ?>">
                </div>
                <div class="col-md-4"><label class="form-label">Dusun <span class="text-danger">*</span></label>
                  <input name="dusun" id="tDusun" class="form-control" maxlength="50" list="dlDusun" required value="<?= $nl('dusun') ?>">
                </div>
                <div class="col-md-2"><label class="form-label">RT</label>
                  <input name="rt" id="tRt" class="form-control" maxlength="3" inputmode="numeric" value="<?= $nl('rt') ?>">
                </div>
                <div class="col-md-2"><label class="form-label">RW</label>
                  <input name="rw" id="tRw" class="form-control" maxlength="3" inputmode="numeric" value="<?= $nl('rw') ?>">
                </div>
                <div class="col-md-4"><label class="form-label">Pekerjaan <span class="text-danger">*</span></label>
                  <select name="pekerjaan" id="tPek" class="form-select" required>
                    <option value="">Pilih pekerjaan</option>
                    <?php foreach ($optPekerjaan as $pk): ?>
                      <option value="<?= $e($pk) ?>" <?= ($old['pekerjaan'] ?? '') === $pk ? 'selected' : '' ?>><?= $e($pk) ?></option>
                    <?php endforeach; ?>
                    <option value="__baru__" <?= ($old['pekerjaan'] ?? '') === '__baru__' ? 'selected' : '' ?>>+ Pekerjaan baru…</option>
                  </select>
                  <input name="pekerjaan_baru" id="tPekBaru" class="form-control mt-1" maxlength="60" placeholder="Nama pekerjaan baru" style="display:none" value="<?= $nl('pekerjaan_baru') ?>">
                </div>
                <div class="col-12">
                  <button class="btn btn-success">Simpan Penduduk</button>
                  <span class="text-muted small ms-2">Jika No. KK sudah ada, dusun dan RT/RW terisi otomatis. Pekerjaan baru ditandai &quot;belum ditinjau&quot; di Master Pekerjaan.</span>
                </div>
              </form>
            </div>
          </div>
          <datalist id="dlDusun"><?php foreach ($optDusun as $x): ?><option value="<?= $e($x) ?>"><?php endforeach; ?></datalist>
          <datalist id="dlPendidikan"><?php foreach ($optPendidikan as $x): ?><option value="<?= $e($x) ?>"><?php endforeach; ?></datalist>
        </div>

        <?php if ($total === 0): ?>
          <div class="alert alert-info">Belum ada data penduduk untuk periode ini. Gunakan tab <strong>Impor Data</strong>.</div>
        <?php else: ?>
          <?php if ($dd && ((int)$dd['jumlah_penduduk'] !== $total || (int)$dd['jumlah_kk'] !== (int)$s['kk'] || (int)$dd['total_pelaku_ekonomi'] !== (int)$s['bekerja'])): ?>
            <div class="alert alert-warning">
              <strong>Data Desa (input manual) berbeda dengan Data Penduduk:</strong>
              penduduk <?= (int)$dd['jumlah_penduduk'] ?> / <?= $total ?>,
              KK <?= (int)$dd['jumlah_kk'] ?> / <?= (int)$s['kk'] ?>,
              pelaku ekonomi <?= (int)$dd['total_pelaku_ekonomi'] ?> / <?= (int)$s['bekerja'] ?> (Data Desa / Data Penduduk).
              Buka halaman <a href="<?= BASE_URL ?>admin/data_desa.php">Data Desa</a> untuk menyinkronkannya (hanya berlaku untuk periode aktif).
            </div>
          <?php endif; ?>
          <div class="row">
            <div class="col-md-5">
              <div class="card">
                <div class="card-header">
                  <div class="card-title">Per Dusun</div>
                </div>
                <div class="card-body p-0">
                  <table class="table table-sm mb-0">
                    <thead>
                      <tr>
                        <th>Dusun</th>
                        <th class="text-end">Orang</th>
                        <th class="text-end">KK</th>
                      </tr>
                    </thead>
                    <tbody><?php foreach ($perDusun as $d): ?><tr>
                          <td><?= $e($d['dusun']) ?></td>
                          <td class="text-end"><?= (int)$d['n'] ?></td>
                          <td class="text-end"><?= (int)$d['kk'] ?></td>
                        </tr><?php endforeach; ?></tbody>
                  </table>
                </div>
              </div>
            </div>
            <div class="col-md-7">
              <div class="card">
                <div class="card-header">
                  <div class="card-title">Per Pekerjaan</div>
                </div>
                <div class="card-body p-0" style="max-height:260px;overflow:auto">
                  <table class="table table-sm mb-0">
                    <thead>
                      <tr>
                        <th>Pekerjaan</th>
                        <th class="text-end">Orang</th>
                        <th>Dihitung mata pencaharian</th>
                      </tr>
                    </thead>
                    <tbody><?php foreach ($perPekerjaan as $d): ?><tr>
                          <td><?= $e($d['pekerjaan']) ?></td>
                          <td class="text-end"><?= (int)$d['n'] ?></td>
                          <td><?= (int)$d['hitung'] ? 'Ya' : 'Tidak' ?></td>
                        </tr><?php endforeach; ?></tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <div class="card">
            <div class="card-body">
              <div class="table-responsive">
                <table id="tblPenduduk" class="table table-striped table-hover" style="width:100%">
                  <thead>
                    <tr>
                      <th>No</th>
                      <th>Nama</th>
                      <th>No. KK</th>
                      <th>NIK</th>
                      <th>L/P</th>
                      <th>Tgl Lahir</th>
                      <th>Umur</th>
                      <th>Dusun</th>
                      <th>RT/RW</th>
                      <th>Pekerjaan</th>
                      <th>Pendidikan</th>
                      <th>Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($daftar as $i => $r): $kodePen = pend_kode_penerima($petaPenerima, ['nik' => $r['nik'], 'no_kk' => $r['no_kk'], 'nama' => $r['nama']]); ?>
                      <tr data-id="<?= (int)$r['id'] ?>">
                        <td><?= $i + 1 ?></td>
                        <td><?= $e($r['nama']) ?><?php foreach ($kodePen as $kp): ?> <span class="badge bg-info text-dark" title="Terdaftar sebagai penerima manfaat">Penerima <?= $e($kp) ?></span><?php endforeach; ?></td>
                        <td><?= $e($r['no_kk']) ?></td>
                        <td><?= $r['nik'] === null ? '<span class="text-muted">—</span>' : $e(pend_mask_nik($r['nik'])) ?></td>
                        <td><?= $e($r['jenis_kelamin']) ?></td>
                        <td><?= $r['tanggal_lahir'] ? $e(date('d-m-Y', strtotime($r['tanggal_lahir']))) : '<span class="text-muted">—</span>' ?></td>
                        <td><?= $r['umur'] === null ? '' : (int)$r['umur'] ?></td>
                        <td><?= $e($r['dusun']) ?></td>
                        <td><?= $e(($r['rt'] ?? '-') . '/' . ($r['rw'] ?? '-')) ?></td>
                        <td><?= $e($r['pekerjaan']) ?></td>
                        <td><?= $e($r['pendidikan']) ?></td>
                        <td class="text-nowrap">
                          <button type="button" class="btn btn-link btn-primary p-0 me-2 btn-edit" title="Edit"><i class="fa fa-edit"></i></button>
                          <?php if ($kodePen): ?>
                            <button type="button" class="btn btn-link text-secondary p-0 btn-terkunci" title="Tidak dapat dihapus"
                              data-pesan="<?= $e($r['nama'] . ' terdaftar sebagai penerima manfaat pada alternatif ' . implode(', ', $kodePen) . '. Keluarkan dulu dari Daftar Penerima, baru data penduduk ini dapat dihapus.') ?>"><i class="fa fa-lock"></i></button>
                          <?php else: ?>
                            <form method="post" class="d-inline" onsubmit='return confirm(<?= htmlspecialchars(json_encode('Hapus ' . $r['nama'] . ' dari data penduduk?', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>);'>
                              <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                              <input type="hidden" name="aksi" value="hapus_orang">
                              <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
                              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                              <button class="btn btn-link btn-danger p-0" title="Hapus"><i class="fa fa-times"></i></button>
                            </form>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <form method="post" id="formEdit">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="aksi" value="ubah_orang">
            <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
            <input type="hidden" name="id" value="">
          </form>

          <div class="card">
            <div class="card-header">
              <div class="card-title">Pengaturan Periode</div>
            </div>
            <div class="card-body">
              <form method="post" class="row g-2 align-items-end mb-4">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="aksi" value="acuan">
                <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
                <div class="col-md-4"><label class="form-label">Tanggal acuan umur</label>
                  <input type="date" name="tanggal_acuan" class="form-control" value="<?= $e($tglAcuan) ?>">
                </div>
                <div class="col-md-3"><button class="btn btn-secondary">Simpan Tanggal Acuan</button></div>
              </form>
              <form method="post" class="row g-2 align-items-end" onsubmit="return confirm('Hapus SELURUH data penduduk periode ini? Tindakan ini tidak dapat dibatalkan.');">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
                <div class="col-md-4"><label class="form-label text-danger">Hapus seluruh data periode ini (ketik HAPUS)</label>
                  <input type="text" name="konfirmasi" class="form-control" autocomplete="off">
                </div>
                <div class="col-md-3"><button class="btn btn-danger">Hapus Data Periode</button></div>
              </form>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- ============ IMPOR ============ -->
      <div class="tab-pane fade <?= $tab === 'impor' ? 'show active' : '' ?>" id="tab-impor">
        <div class="card">
          <div class="card-header">
            <div class="card-title">1. Unggah dan periksa file</div>
          </div>
          <div class="card-body">
            <p class="mb-2">Format: <strong>.xlsx</strong> (sheet pertama) atau <strong>.csv</strong>, maksimal 5 MB. Kolom: NAMA, NKK, NIK, TEMPAT LAHIR, TANGGAL LAHIR, JENIS KELAMIN (L/P), DUSUN, RT, RW, PEKERJAAN, PENDIDIKAN.
              Kolom lain (mis. AGAMA) diabaikan dan tidak disimpan.
              <a href="?template=1&periode_id=<?= $periodeId ?>">Unduh template CSV</a>.
            </p>
            <div class="alert alert-secondary py-2 mb-3">
              <strong>NIK boleh kosong</strong> bila belum tersedia; baris tetap diimpor dan ditandai di daftar.
              Format kolom NKK dan NIK di Excel harus <strong>Teks</strong> agar angka 16 digit tidak berubah.
              Impor <strong>mengganti seluruh</strong> data penduduk periode terpilih (<?= $e($periode['nama']) ?>, saat ini <?= $total ?> orang).
            </div>
            <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end">
              <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="aksi" value="periksa">
              <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
              <div class="col-md-6"><input type="file" name="berkas" class="form-control" accept=".xlsx,.csv" required></div>
              <div class="col-md-3"><button class="btn btn-primary">Periksa File</button></div>
            </form>
          </div>
        </div>

        <?php if ($periksa): $ik = pend_kelompok_isu($periksa['issues']);
          $adaErr = pend_ada_error($periksa['issues']);
          $r = $periksa['ringkas']; ?>
          <div class="card">
            <div class="card-header">
              <div class="card-title">2. Hasil pemeriksaan: <?= $e($periksa['nama_file']) ?></div>
            </div>
            <div class="card-body">
              <div class="row mb-3">
                <?php foreach ([['Baris data', $r['total']], ['KK unik', $r['kk']], ['Laki-laki', $r['laki']], ['Perempuan', $r['perempuan']], ['NIK kosong', $r['nik_kosong']]] as [$lbl, $val]): ?>
                  <div class="col-6 col-md">
                    <div class="border rounded p-2 text-center">
                      <div class="text-muted small"><?= $e($lbl) ?></div>
                      <div class="fs-4 fw-bold"><?= number_format($val, 0, ',', '.') ?></div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>

              <?php if ($ik): ?>
                <table class="table table-sm">
                  <thead>
                    <tr>
                      <th>Jenis</th>
                      <th>Temuan</th>
                      <th class="text-end">Jumlah</th>
                      <th>Contoh (baris di file)</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($ik as $g): ?>
                      <tr>
                        <td><span class="badge bg-<?= $g['level'] === 'error' ? 'danger' : ($g['level'] === 'warning' ? 'warning' : 'info') ?>"><?= $g['level'] === 'error' ? 'Error' : ($g['level'] === 'warning' ? 'Peringatan' : 'Info') ?></span></td>
                        <td><?= $e(pend_label_isu($g['kode'])) ?></td>
                        <td class="text-end"><?= (int)$g['jumlah'] ?></td>
                        <td class="small"><?php foreach ($g['contoh'] as $c): ?>baris <?= (int)$c['baris'] ?>: <?= $e($c['pesan']) ?><br><?php endforeach; ?><?= $g['jumlah'] > count($g['contoh']) ? '…' : '' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php endif; ?>

              <div class="row">
                <div class="col-md-5">
                  <h6>Per dusun</h6>
                  <table class="table table-sm">
                    <tbody><?php foreach ($r['dusun'] as $k => $v): ?><tr>
                          <td><?= $e($k) ?></td>
                          <td class="text-end"><?= (int)$v ?></td>
                        </tr><?php endforeach; ?></tbody>
                  </table>
                </div>
                <div class="col-md-7">
                  <h6>Per pekerjaan</h6>
                  <table class="table table-sm">
                    <tbody><?php foreach ($r['pekerjaan'] as $k => $v): ?><tr>
                          <td><?= $e($k) ?><?= in_array($k, $pekerjaanDikenal, true) ? '' : ' <span class="badge bg-info">baru</span>' ?></td>
                          <td class="text-end"><?= (int)$v ?></td>
                        </tr><?php endforeach; ?></tbody>
                  </table>
                  <div class="small text-muted">Periksa ejaan: pekerjaan yang ditulis berbeda untuk hal yang sama akan terhitung sebagai pekerjaan terpisah.</div>
                </div>
              </div>

              <?php if ($adaErr): ?>
                <div class="alert alert-danger mt-3 mb-0"><strong>Data belum dapat disimpan.</strong> Perbaiki semua <em>Error</em> di file, lalu unggah ulang. Peringatan dan info tidak menghalangi penyimpanan.</div>
              <?php else: ?>
                <form method="post" class="mt-3">
                  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="aksi" value="simpan">
                  <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
                  <?php $terikatImpor = pend_ringkas_penerima($pdo, $periodeId); ?>
                  <?php if ($terikatImpor): ?>
                    <div class="alert alert-warning">
                      <strong>Ada penerima manfaat yang terdaftar pada data periode ini:</strong>
                      <?= $e(implode('; ', array_map(fn($t) => $t['kode'] . ' ' . $t['nama_program'] . ' (' . $t['n'] . ' penerima)', $terikatImpor))) ?>.
                      Penerima dihubungkan kembali lewat NIK atau No. KK + nama. Penerima yang tidak ditemukan lagi setelah impor akan dilaporkan,
                      dan Daftar Penerima perlu diperbarui di menu Alternatif.
                    </div>
                  <?php endif; ?>
                  <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="yakin" value="1" id="yakin">
                    <label class="form-check-label" for="yakin">Saya paham data penduduk periode <strong><?= $e($periode['nama']) ?></strong> (<?= $total ?> orang) akan diganti dengan <?= (int)$r['total'] ?> orang dari file ini.</label>
                  </div>
                  <button class="btn btn-success">3. Simpan ke Database</button>
                  <button class="btn btn-light" name="aksi" value="batal" formnovalidate>Batal</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($logRows): ?>
          <div class="card">
            <div class="card-header">
              <div class="card-title">Riwayat impor periode ini</div>
            </div>
            <div class="card-body p-0">
              <table class="table table-sm mb-0">
                <thead>
                  <tr>
                    <th>Waktu</th>
                    <th>File</th>
                    <th class="text-end">Baris</th>
                    <th class="text-end">KK</th>
                    <th class="text-end">NIK kosong</th>
                    <th>Oleh</th>
                  </tr>
                </thead>
                <tbody><?php foreach ($logRows as $l): ?><tr>
                      <td><?= $e($l['created_at']) ?></td>
                      <td><?= $e($l['nama_file']) ?></td>
                      <td class="text-end"><?= (int)$l['jumlah_baris'] ?></td>
                      <td class="text-end"><?= (int)$l['jumlah_kk'] ?></td>
                      <td class="text-end"><?= (int)$l['nik_kosong'] ?></td>
                      <td><?= $e($l['diimpor_oleh']) ?></td>
                    </tr><?php endforeach; ?></tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- ============ MASTER PEKERJAAN ============ -->
      <div class="tab-pane fade <?= $tab === 'master' ? 'show active' : '' ?>" id="tab-master">
        <div class="alert alert-light border">
          Tentukan apakah tiap jenis pekerjaan <strong>dihitung sebagai mata pencaharian</strong>. Yang dihitung ikut populasi MP (nilai <em>BEKERJA</em> pada aturan sasaran).
          Master ini berlaku untuk <strong>semua periode</strong>: mengubahnya memengaruhi populasi MP dan peringkat, jadi hitung ulang hasilnya setelah perubahan.
          Pekerjaan baru dari impor atau form tambah masuk dengan bawaan <em>dihitung</em> dan ditandai &quot;belum ditinjau&quot; sampai Anda menyimpannya di sini.
          Jenis pekerjaan yang masih dipakai penduduk atau aturan sasaran tidak dapat dihapus.
        </div>
        <div class="card">
          <div class="card-header">
            <div class="card-title">Tambah Jenis Pekerjaan</div>
          </div>
          <div class="card-body">
            <form method="post" class="row g-2 align-items-end">
              <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="aksi" value="master_tambah">
              <input type="hidden" name="periode_id" value="<?= $periodeId ?>">
              <div class="col-md-5"><label class="form-label">Nama pekerjaan</label><input name="nama" class="form-control" maxlength="60" required></div>
              <div class="col-md-4"><label class="form-label">Dihitung sebagai mata pencaharian?</label>
                <select name="hitung" class="form-select">
                  <option value="1">Ya</option>
                  <option value="0">Tidak</option>
                </select>
              </div>
              <div class="col-md-3"><button class="btn btn-primary">Tambah</button></div>
            </form>
          </div>
        </div>
        <div class="card">
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-hover align-middle">
                <thead>
                  <tr>
                    <th>Pekerjaan</th>
                    <th class="text-end">Penduduk (<?= $e($periode['nama']) ?>)</th>
                    <th class="text-end">Penduduk (semua periode)</th>
                    <th>Dihitung sebagai mata pencaharian</th>
                    <th>Status</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($masterPek as $mi => $m):
                    $aturan = $aturanPek[pend_kunci_pekerjaan($m['nama'])] ?? [];
                    $terkunciM = (int)$m['jumlah_semua'] > 0 || $aturan;
                    $alasanM = [];
                    if ((int)$m['jumlah_semua'] > 0) {
                      $alasanM[] = (int)$m['jumlah_semua'] . ' penduduk memakai pekerjaan ini';
                    }
                    foreach ($aturan as $a) {
                      $alasanM[] = 'disebut pada aturan sasaran ' . $a;
                    } ?>
                    <tr class="<?= (int)$m['ditinjau'] ? '' : 'table-warning' ?>">
                      <td><?= $e($m['nama']) ?></td>
                      <td class="text-end"><?= (int)$m['jumlah'] ?></td>
                      <td class="text-end"><?= (int)$m['jumlah_semua'] ?></td>
                      <td style="min-width:160px">
                        <select form="mf<?= $mi ?>" name="hitung" class="form-select form-select-sm">
                          <option value="1" <?= (int)$m['hitung'] ? 'selected' : '' ?>>Ya, dihitung</option>
                          <option value="0" <?= (int)$m['hitung'] ? '' : 'selected' ?>>Tidak dihitung</option>
                        </select>
                      </td>
                      <td><?= (int)$m['ditinjau'] ? '<span class="badge bg-success">Ditinjau</span>' : '<span class="badge bg-warning text-dark">Belum ditinjau</span>' ?></td>
                      <td class="text-nowrap">
                        <button form="mf<?= $mi ?>" class="btn btn-success btn-sm py-0 px-2">Simpan</button>
                        <?php if ($terkunciM): ?>
                          <button type="button" class="btn btn-link text-secondary p-0 btn-terkunci" title="Tidak dapat dihapus"
                            data-pesan="<?= $e('Pekerjaan ' . $m['nama'] . ' tidak dapat dihapus: ' . implode('; ', $alasanM) . '.') ?>"><i class="fa fa-lock"></i></button>
                        <?php else: ?>
                          <button form="mh<?= $mi ?>" class="btn btn-link btn-danger p-0" title="Hapus" onclick="return confirm('Hapus pekerjaan ini dari master?');"><i class="fa fa-times"></i></button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php foreach ($masterPek as $mi => $m): ?>
              <form method="post" id="mf<?= $mi ?>" class="d-none">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="aksi" value="master_simpan">
                <input type="hidden" name="periode_id" value="<?= $periodeId ?>"><input type="hidden" name="nama" value="<?= $e($m['nama']) ?>">
              </form>
              <form method="post" id="mh<?= $mi ?>" class="d-none">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="aksi" value="master_hapus">
                <input type="hidden" name="periode_id" value="<?= $periodeId ?>"><input type="hidden" name="nama" value="<?= $e($m['nama']) ?>">
              </form>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  window.addEventListener('load', function() {
    if (window.jQuery && jQuery.fn.DataTable && document.getElementById('tblPenduduk')) {
      jQuery('#tblPenduduk').DataTable({
        pageLength: 25,
        columnDefs: [{
          orderable: false,
          searchable: false,
          targets: -1
        }],
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ data',
          info: 'Menampilkan _START_–_END_ dari _TOTAL_ orang',
          infoEmpty: 'Tidak ada data',
          zeroRecords: 'Tidak ditemukan',
          paginate: {
            previous: 'Sebelumnya',
            next: 'Berikutnya'
          }
        }
      });
    }
  });
</script>
<?php include __DIR__ . '/../layouts/footer.php'; ?>
<script>
  window.addEventListener('load', function() {
    var $ = window.jQuery;
    if (!$) return;
    var PEKERJAAN = <?= json_encode(array_values($optPekerjaan), JSON_UNESCAPED_UNICODE) ?>;
    var URL_DASAR = '?periode_id=<?= $periodeId ?>';
    var sedang = null;

    function esc(s) {
      return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function input(name, val, extra) {
      return '<input form="formEdit" class="form-control form-control-sm" name="' + name + '" value="' + esc(val) + '" ' + (extra || '') + '>';
    }

    function batal() {
      if (sedang) {
        sedang.tr.html(sedang.asli);
        sedang = null;
      }
    }

    // ---- edit langsung pada baris tabel ----
    $(document).on('click', '.btn-edit', function() {
      var tr = $(this).closest('tr');
      var id = tr.data('id');
      batal();
      $.getJSON(URL_DASAR + '&aksi=ambil&id=' + id, function(d) {
        if (d.galat) {
          swal('Gagal', d.galat, 'error');
          return;
        }
        sedang = {
          tr: tr,
          asli: tr.html()
        };
        var c = tr.children('td');
        var opsi = PEKERJAAN.slice();
        if (opsi.indexOf(d.pekerjaan) === -1) opsi.push(d.pekerjaan);
        var pek = '<select form="formEdit" class="form-select form-select-sm" name="pekerjaan" id="ePek">';
        opsi.forEach(function(p) {
          pek += '<option value="' + esc(p) + '"' + (p === d.pekerjaan ? ' selected' : '') + '>' + esc(p) + '</option>';
        });
        pek += '<option value="__baru__">+ Pekerjaan baru…</option></select>' + input('pekerjaan_baru', '', 'id="ePekBaru" placeholder="Nama pekerjaan baru" style="display:none;margin-top:4px"');
        c.eq(1).html(input('nama', d.nama, 'required maxlength="150"'));
        c.eq(2).html(input('no_kk', d.no_kk, 'required inputmode="numeric" maxlength="20"'));
        c.eq(3).html(input('nik', d.nik, 'inputmode="numeric" maxlength="16"'));
        c.eq(4).html('<select form="formEdit" class="form-select form-select-sm" name="jenis_kelamin"><option value="L"' + (d.jenis_kelamin === 'L' ? ' selected' : '') + '>L</option><option value="P"' + (d.jenis_kelamin === 'P' ? ' selected' : '') + '>P</option></select>');
        c.eq(5).html(input('tempat_lahir', d.tempat_lahir, 'placeholder="Tempat lahir" maxlength="60"') +
          '<input form="formEdit" type="date" class="form-control form-control-sm mt-1" name="tanggal_lahir" value="' + esc(d.tanggal_lahir) + '">');
        c.eq(7).html(input('dusun', d.dusun, 'required maxlength="50" list="dlDusun"'));
        c.eq(8).html('<div class="d-flex gap-1">' + input('rt', d.rt, 'maxlength="3" placeholder="RT" style="width:56px"') + input('rw', d.rw, 'maxlength="3" placeholder="RW" style="width:56px"') + '</div>');
        c.eq(9).html(pek);
        c.eq(10).html(input('pendidikan', d.pendidikan, 'maxlength="40" list="dlPendidikan"'));
        c.eq(11).html('<button type="submit" form="formEdit" class="btn btn-success btn-sm py-0 px-2 me-1">Simpan</button><button type="button" class="btn btn-light btn-sm py-0 px-2 btn-batal">Batal</button>');
        $('#formEdit input[name=id]').val(id);
      }).fail(function() {
        swal('Gagal', 'Data tidak dapat dimuat.', 'error');
      });
    });
    $(document).on('click', '.btn-batal', batal);
    $(document).on('change', '#ePek', function() {
      $('#ePekBaru').toggle(this.value === '__baru__').prop('required', this.value === '__baru__');
    });

    // ---- penghapusan ditolak: tampilkan alasannya ----
    $(document).on('click', '.btn-terkunci', function() {
      swal('Tidak dapat dihapus', $(this).data('pesan'), 'warning');
    });

    // ---- form tambah: pekerjaan baru dan isi otomatis alamat dari No. KK ----
    function aturPekBaru() {
      var baru = $('#tPek').val() === '__baru__';
      $('#tPekBaru').toggle(baru).prop('required', baru);
    }
    $('#tPek').on('change', aturPekBaru);
    aturPekBaru();
    $('#tNkk').on('blur', function() {
      var kk = this.value.replace(/\D/g, '');
      if (!kk) return;
      $.getJSON(URL_DASAR + '&aksi=kk&no_kk=' + kk, function(d) {
        if (!d.ada) {
          $('#tNkkInfo').text('KK baru (belum ada anggota di periode ini).');
          return;
        }
        $('#tNkkInfo').text('KK sudah ada: dusun dan RT/RW diisi dari anggota yang ada.');
        if (!$('#tDusun').val()) $('#tDusun').val(d.dusun);
        if (!$('#tRt').val()) $('#tRt').val(d.rt);
        if (!$('#tRw').val()) $('#tRw').val(d.rw);
      });
    });
  });
</script>
<script>
  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal(<?= json_encode($flash['type'] === 'success' ? 'Berhasil!' : ($flash['type'] === 'warning' ? 'Perhatian!' : 'Gagal!')) ?>, <?= json_encode((string)$flash['message'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$flash['type']) ?>);
  <?php endif; ?>
</script>