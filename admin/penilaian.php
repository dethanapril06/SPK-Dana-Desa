<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/format_helper.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/penilaian_lib.php';
requireLogin();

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

// ======== AMBIL DATA DESA & RINCIAN PEKERJAAN ========
$stmt_dd = $pdo->prepare("SELECT * FROM data_desa WHERE periode_id = ?");
$stmt_dd->execute([$periode_id]);
$data_desa = $stmt_dd->fetch();
$data_desa_lengkap = (bool)$data_desa;
if (!$data_desa) {
  $data_desa = ['jumlah_penduduk' => 0, 'jumlah_kk' => 0, 'total_anggaran' => 0];
}

$stmt_pek = $pdo->prepare("SELECT * FROM data_desa_pekerjaan WHERE periode_id = ? AND jumlah > 0 ORDER BY id ASC");
$stmt_pek->execute([$periode_id]);
$pekerjaan_desa = $stmt_pek->fetchAll();

// ======== FETCH DATA ALTERNATIF & KRITERIA ========
$stmt_pem = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pembangunan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_pem->execute([$periode_id]);
$alternatif_pembangunan = $stmt_pem->fetchAll();

$stmt_per = $pdo->prepare("SELECT * FROM alternatif WHERE periode_id = ? AND bidang = 'pemberdayaan' ORDER BY CAST(SUBSTRING(kode, 2) AS UNSIGNED) ASC, kode ASC");
$stmt_per->execute([$periode_id]);
$alternatif_pemberdayaan = $stmt_per->fetchAll();

$alternatif_list = array_merge($alternatif_pembangunan, $alternatif_pemberdayaan);

$stmt_krit = $pdo->prepare("SELECT * FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
$stmt_krit->execute([$periode_id]);
$kriteria_list = $stmt_krit->fetchAll();

$stmt_sub = $pdo->prepare("
    SELECT sk.*, k.kode as kriteria_kode, k.nama as kriteria_nama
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

$aktif_alternatif_id = $_GET['alternatif_id'] ?? 0; // tidak ada alternatif terpilih sampai salah satu diklik
$bidang_tab = $_GET['bidang'] ?? '';
$aktif_alternatif = null;
foreach ($alternatif_list as $a) {
  if ($a['id'] == $aktif_alternatif_id) {
    $aktif_alternatif = $a;
    break;
  }
}

// Total anggaran S1C4 dari alternatif lain di bidang yang sama
$total_anggaran_bidang_db = 0;
if ($aktif_alternatif) {
  $stmt_tot_init = $pdo->prepare("
    SELECT SUM(pa.nilai_pembilang) as total 
    FROM penilaian_alternatif pa
    JOIN alternatif a ON pa.alternatif_id = a.id
    JOIN sub_kriteria sk ON pa.sub_kriteria_id = sk.id
    WHERE pa.periode_id = ? AND a.bidang = ? AND sk.kode = 'S1C4' AND pa.alternatif_id != ?
  ");
  $stmt_tot_init->execute([$periode_id, $aktif_alternatif['bidang'], $aktif_alternatif_id]);
  $total_anggaran_bidang_db = (float)($stmt_tot_init->fetch()['total'] ?? 0);
}

// ======== FUNGSI: HITUNG HASIL & COCOKKAN SKALA ========
function hitungDanCocokkanSkala($sk, $pembilang, $penyebut, $data_desa, $skalas)
{
  if ($pembilang === null || $pembilang === '') {
    return [null, null];
  }
  $pembilang = (float)$pembilang;
  $hasil = null;

  if ($sk['tipe_input'] === 'langsung' || $sk['tipe_input'] === 'daftar') {
    $hasil = $pembilang;
  } elseif ($sk['tipe_input'] === 'rasio_konstanta') {
    if ($sk['kode'] === 'S1C4' || strpos($sk['field_konstanta'] ?? '', 'anggaran') !== false) {
      $konstanta = (float)$penyebut;
    } else {
      $konstanta = (float)($data_desa[$sk['field_konstanta']] ?? 0);
    }

    if ($konstanta <= 0) return [null, null];
    $hasil = $pembilang / $konstanta;
    if ($sk['satuan'] === '%') $hasil *= 100;
  } elseif ($sk['tipe_input'] === 'rasio_data' || $sk['tipe_input'] === 'rasio_pekerjaan') {
    if ($penyebut === null || $penyebut === '' || (float)$penyebut <= 0) return [null, null];
    $hasil = $pembilang / (float)$penyebut;
    if ($sk['satuan'] === '%') $hasil *= 100;
  }

  if ($hasil === null) return [null, null];

  $skala_cocok = null;
  foreach ($skalas as $s) {
    $bawah = $s['batas_bawah'];
    $atas = $s['batas_atas'];
    $cocok_bawah = ($bawah === null) || ($hasil >= (float)$bawah);
    $cocok_atas = ($atas === null) || ($hasil < (float)$atas);
    if ($cocok_bawah && $cocok_atas) {
      $skala_cocok = $s;
      break;
    }
  }

  return [$hasil, $skala_cocok];
}

// ======== HANDLE POST — SIMPAN PENILAIAN ========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'simpan') {
  $alt_id = $_POST['alternatif_id'];

  $stmt_alt_info = $pdo->prepare("SELECT * FROM alternatif WHERE id = ?");
  $stmt_alt_info->execute([$alt_id]);
  $current_alt = $stmt_alt_info->fetch();
  if (!$current_alt || (int)$current_alt['periode_id'] !== (int)$periode_id) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Alternatif tidak ditemukan pada periode aktif.'];
    header("Location: penilaian.php");
    exit;
  }
  $bidang_alt = $current_alt ? $current_alt['bidang'] : 'pembangunan';

  $gagal = [];
  foreach ($sub_kriteria_all as $sk) {
    foreach (['pembilang' => 'format_pembilang', 'penyebut' => 'format_penyebut'] as $field => $format_field) {
      $raw_value = $_POST[$field . '_' . $sk['id']] ?? null;
      if (!is_scalar($raw_value) || $raw_value === '') {
        continue;
      }

      $normalized_value = ($sk[$format_field] ?? 'angka') === 'rupiah'
        ? str_replace(['.', ','], ['', '.'], (string) $raw_value)
        : str_replace(',', '.', (string) $raw_value);
      if (is_numeric($normalized_value) && (float) $normalized_value < 0) {
        $_SESSION['flash'] = [
          'type' => 'error',
          'message' => "Sub kriteria '{$sk['nama']}': nilai tidak boleh minus.",
        ];
        header("Location: penilaian.php?bidang=" . urlencode($bidang_alt) . "&alternatif_id=" . (int) $alt_id);
        exit;
      }
    }
  }

  try {
    $pdo->beginTransaction();

    $stmt_lama = $pdo->prepare("
      SELECT pa.sub_kriteria_id, pa.nilai_pembilang, COUNT(pcl.id) AS jumlah_rincian
      FROM penilaian_alternatif pa
      LEFT JOIN penilaian_cara_lain pcl ON pcl.penilaian_id = pa.id
      WHERE pa.alternatif_id = :aid AND pa.periode_id = :pid
      GROUP BY pa.id, pa.sub_kriteria_id, pa.nilai_pembilang
    ");
    $stmt_lama->execute(['aid' => $alt_id, 'pid' => $periode_id]);
    $nilai_lama_per_sub = [];
    foreach ($stmt_lama->fetchAll() as $row_lama) {
      $nilai_lama_per_sub[$row_lama['sub_kriteria_id']] = $row_lama;
    }

    $daftar_cara_per_sub = [];
    $input_daftar = $_POST['cara_lain'] ?? [];
    foreach ($sub_kriteria_all as $sk) {
      if ($sk['tipe_input'] !== 'daftar') {
        continue;
      }

      $skid = (int) $sk['id'];
      $raw_items = is_array($input_daftar) ? ($input_daftar[$skid] ?? null) : null;
      if (!is_array($raw_items)) {
        throw new RuntimeException("Sub kriteria '{$sk['nama']}': daftar cara lain tidak valid.");
      }

      $items = [];
      foreach ($raw_items as $raw_item) {
        if (!is_string($raw_item)) {
          throw new RuntimeException("Sub kriteria '{$sk['nama']}': deskripsi cara lain tidak valid.");
        }
        $item = preg_replace('/\s+/u', ' ', trim($raw_item));
        if ($item === null) {
          throw new RuntimeException("Sub kriteria '{$sk['nama']}': deskripsi cara lain tidak valid.");
        }
        if ($item === '') {
          continue;
        }
        if (mb_strlen($item, 'UTF-8') > 255) {
          throw new RuntimeException("Sub kriteria '{$sk['nama']}': setiap deskripsi maksimal 255 karakter.");
        }
        $items[] = $item;
      }

      if (count($items) > 100) {
        throw new RuntimeException("Sub kriteria '{$sk['nama']}': maksimal 100 cara lain.");
      }

      $nilai_lama = $nilai_lama_per_sub[$skid] ?? null;
      if ($nilai_lama && (int) $nilai_lama['jumlah_rincian'] === 0 && (float) $nilai_lama['nilai_pembilang'] > 0) {
        $jumlah_minimum = (int) ceil((float) $nilai_lama['nilai_pembilang']);
        $konfirmasi_post = $_POST['konfirmasi_perubahan_jumlah'] ?? [];
        $konfirmasi_perubahan = is_array($konfirmasi_post) ? ($konfirmasi_post[$skid] ?? '') : '';
        if (count($items) < $jumlah_minimum && $konfirmasi_perubahan !== '1') {
          throw new RuntimeException(
            "Sub kriteria '{$sk['nama']}': nilai lama menunjukkan {$jumlah_minimum} cara. Lengkapi rincian atau konfirmasi perubahan jumlah."
          );
        }
      }

      $daftar_cara_per_sub[$skid] = $items;
    }

    // Hapus penilaian lama untuk alternatif ini
    $stmt_del = $pdo->prepare("DELETE FROM penilaian_alternatif WHERE alternatif_id = :aid AND periode_id = :pid");
    $stmt_del->execute(['aid' => $alt_id, 'pid' => $periode_id]);

    // PRE-CALCULATE: Hitung total anggaran bidang dari input yang dikirimkan form ini dan database untuk S1C4 yang konsisten
    // Agar akurat, kumpulkan pembilang anggaran dari form POST jika ada, atau fallback ke database
    $total_anggaran_bidang_post = 0.0;
    foreach ($sub_kriteria_all as $sk_item) {
      if ($sk_item['kode'] === 'S1C4' || strpos($sk_item['field_konstanta'] ?? '', 'anggaran') !== false) {
        $val_p_form = $_POST['pembilang_' . $sk_item['id']] ?? null;
        if ($val_p_form !== null && $val_p_form !== '') {
          if (($sk_item['format_pembilang'] ?? 'angka') === 'rupiah') {
            $val_p_form = str_replace(['.', ','], ['', '.'], $val_p_form);
          } else {
            $val_p_form = str_replace(',', '.', $val_p_form);
          }
          $total_anggaran_bidang_post += (float)$val_p_form;
        }
      }
    }

    // Ambil total anggaran dari alternatif lain di bidang yang sama yang belum tersubmit dalam POST ini (jika ada)
    $stmt_tot_lain = $pdo->prepare("
        SELECT SUM(pa.nilai_pembilang) as total 
        FROM penilaian_alternatif pa
        JOIN alternatif a ON pa.alternatif_id = a.id
        JOIN sub_kriteria sk ON pa.sub_kriteria_id = sk.id
        WHERE pa.periode_id = ? AND a.bidang = ? AND (sk.kode = 'S1C4' OR sk.field_konstanta LIKE '%anggaran%') AND pa.alternatif_id != ?
    ");
    $stmt_tot_lain->execute([$periode_id, $bidang_alt, $alt_id]);
    $total_anggaran_lain_db = (float)($stmt_tot_lain->fetch()['total'] ?? 0);

    // Total penyebut final untuk S1C4 = anggaran alternatif ini + anggaran alternatif lain di database
    $total_penyebut_s1c4_final = $total_anggaran_bidang_post + $total_anggaran_lain_db;

    $stmt_ins = $pdo->prepare("
            INSERT INTO penilaian_alternatif
                (periode_id, alternatif_id, sub_kriteria_id, nilai_pembilang, nilai_penyebut, pekerjaan_ids, hasil_perhitungan, skala_id)
            VALUES
                (:pid, :aid, :skid, :np, :ns, :pids, :hp, :sid)
        ");

    $count = 0;
    foreach ($sub_kriteria_all as $sk) {
      $skid = $sk['id'];
      $daftar_cara = $sk['tipe_input'] === 'daftar' ? ($daftar_cara_per_sub[$skid] ?? []) : null;
      $pembilang = $sk['tipe_input'] === 'daftar'
        ? count($daftar_cara)
        : ($_POST['pembilang_' . $skid] ?? null);
      $penyebut = $_POST['penyebut_' . $skid] ?? null;
      $pids_str = null;

      // Nilai otomatis (sasaran, total usulan bidang, efisiensi biaya) dihitung oleh penilaian_sinkron_otomatis().
      // Dari form hanya investasi yang disimpan; hasil dan skalanya diisi saat sinkronisasi di bawah.
      if (penilaian_adalah_otomatis($sk)) {
        if (!penilaian_menyimpan_investasi($sk) || $pembilang === null || $pembilang === '') {
          continue;
        }
        $inv_post = (($sk['format_pembilang'] ?? 'angka') === 'rupiah')
          ? str_replace(['.', ','], ['', '.'], $pembilang)
          : str_replace(',', '.', $pembilang);
        if (!is_numeric($inv_post) || (float)$inv_post < 0) {
          $gagal[] = "Sub kriteria '{$sk['nama']}': nilai tidak valid.";
          continue;
        }
        $stmt_ins->execute([
          'pid' => $periode_id,
          'aid' => $alt_id,
          'skid' => $skid,
          'np' => (float)$inv_post,
          'ns' => null,
          'pids' => null,
          'hp' => null,
          'sid' => null,
        ]);
        continue;
      }

      if ($pembilang === null || $pembilang === '') {
        continue;
      }

      // Normalisasi format angka / rupiah
      if (($sk['format_pembilang'] ?? 'angka') === 'rupiah') {
        $pembilang = str_replace(['.', ','], ['', '.'], $pembilang);
      } else {
        $pembilang = str_replace(',', '.', $pembilang);
      }

      if (($sk['format_penyebut'] ?? 'angka') === 'rupiah' && $penyebut !== null) {
        $penyebut = str_replace(['.', ','], ['', '.'], $penyebut);
      } elseif ($penyebut !== null) {
        $penyebut = str_replace(',', '.', $penyebut);
      }

      // Tangani khusus S1C4 / kriteria anggaran
      if ($sk['kode'] === 'S1C4' || strpos($sk['field_konstanta'] ?? '', 'anggaran') !== false) {
        $penyebut = $total_penyebut_s1c4_final;
      }

      // Tangani rasio pekerjaan
      if ($sk['tipe_input'] === 'rasio_pekerjaan') {
        $selected_pek = $_POST['pekerjaan_ids_' . $skid] ?? [];
        if (!empty($selected_pek)) {
          $pids_str = implode(',', $selected_pek);
          $in_p = str_repeat('?,', count($selected_pek) - 1) . '?';
          $stmt_sum = $pdo->prepare("SELECT SUM(jumlah) as total FROM data_desa_pekerjaan WHERE id IN ($in_p)");
          $stmt_sum->execute($selected_pek);
          $penyebut = $stmt_sum->fetch()['total'] ?? 0;
        }
      }

      $skalas = $skala_per_sub[$skid] ?? [];
      [$hasil, $skala_cocok] = hitungDanCocokkanSkala($sk, $pembilang, $penyebut, $data_desa, $skalas);

      if ($hasil === null) {
        if ($sk['tipe_input'] === 'daftar') {
          throw new RuntimeException("Sub kriteria '{$sk['nama']}': hasil hitungan tidak valid.");
        }
        $gagal[] = "Sub kriteria '{$sk['nama']}': input tidak valid.";
        continue;
      }
      if ($skala_cocok === null) {
        if ($sk['tipe_input'] === 'daftar') {
          throw new RuntimeException(
            "Sub kriteria '{$sk['nama']}': jumlah cara lain " . formatAngka($hasil, 2) . ' tidak masuk ke rentang skala mana pun.'
          );
        }
        $gagal[] = "Sub kriteria '{$sk['nama']}': hasil " . formatAngka($hasil, 2) . " tidak masuk ke rentang skala manapun.";
        continue;
      }

      $stmt_ins->execute([
        'pid' => $periode_id,
        'aid' => $alt_id,
        'skid' => $skid,
        'np' => (float)$pembilang,
        'ns' => ($penyebut !== '' && $penyebut !== null ? (float)$penyebut : null),
        'pids' => $pids_str,
        'hp' => (float)$hasil,
        'sid' => $skala_cocok['id'],
      ]);
      if ($sk['tipe_input'] === 'daftar') {
        $penilaian_id = (int) $pdo->lastInsertId();
        $stmt_ins_cara = $pdo->prepare("
          INSERT INTO penilaian_cara_lain (penilaian_id, urutan, deskripsi)
          VALUES (:penilaian_id, :urutan, :deskripsi)
        ");
        foreach ($daftar_cara as $index => $deskripsi) {
          $stmt_ins_cara->execute([
            'penilaian_id' => $penilaian_id,
            'urutan' => $index + 1,
            'deskripsi' => $deskripsi,
          ]);
        }
      }
      $count++;
    }

    // Hitung ulang nilai otomatis seluruh alternatif (total usulan dan biaya termahal per bidang ikut berubah)
    $sinkron = penilaian_sinkron_otomatis($pdo, (int)$periode_id);
    foreach ($sinkron['peringatan'] as $pw) {
      $gagal[] = $pw;
    }

    $pdo->commit();

    if (!empty($gagal)) {
      $_SESSION['flash'] = ['type' => 'error', 'message' => "Sebagian tersimpan ($count sub-kriteria). Kendala: " . implode(' ', $gagal)];
    } else {
      $_SESSION['flash'] = ['type' => 'success', 'message' => "Penilaian berhasil disimpan & disinkronkan secara presisi! ($count sub-kriteria)"];
    }
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Gagal menyimpan penilaian: ' . $e->getMessage()];
  }

  header("Location: penilaian.php?bidang=" . urlencode($bidang_alt) . "&alternatif_id=" . (int)$alt_id);
  exit;
}

// ======== SINKRONISASI NILAI OTOMATIS & KONTEKS ========
// Sasaran/penduduk atau investasi alternatif lain bisa berubah sejak penilaian terakhir disimpan.
$sinkron_peringatan = [];
$ctx_nilai = null;
try {
  $hasil_sinkron = penilaian_sinkron_otomatis($pdo, (int)$periode_id);
  $sinkron_peringatan = $hasil_sinkron['peringatan'];
  $ctx_nilai = $hasil_sinkron['konteks'];
} catch (Throwable $e) {
  $sinkron_peringatan[] = 'Sinkronisasi nilai otomatis gagal: ' . $e->getMessage() . ' (pastikan migrasi_01 dan migrasi_02 sudah dijalankan).';
}

$sasaran_aktif = null;
$maks_bpp_lain = 0.0;
if ($ctx_nilai && $aktif_alternatif) {
  $sasaran_aktif = $ctx_nilai['sasaran'][(int)$aktif_alternatif['id']] ?? null;
  $total_lain = 0.0;
  foreach ($ctx_nilai['alternatif'] as $id_lain => $a_lain) {
    if ((int)$id_lain === (int)$aktif_alternatif['id'] || $a_lain['bidang'] !== $aktif_alternatif['bidang']) {
      continue;
    }
    $total_lain += (float)($ctx_nilai['investasi'][$id_lain] ?? 0);
    if (($ctx_nilai['bpp'][$id_lain] ?? null) !== null) {
      $maks_bpp_lain = max($maks_bpp_lain, (float)$ctx_nilai['bpp'][$id_lain]);
    }
  }
  $total_anggaran_bidang_db = $total_lain; // total usulan bidang tanpa alternatif yang sedang dibuka
}
$LABEL_PENYEBUT_OTOMATIS = [
  'jumlah_penduduk' => 'jumlah penduduk desa',
  'jumlah_kk' => 'jumlah KK desa',
  'populasi_mp' => 'populasi MP sasaran',
];

// Fetch penilaian existing untuk alternatif aktif
$penilaian_existing = [];
$cara_lain_existing = [];
if ($aktif_alternatif_id) {
  $stmt = $pdo->prepare("SELECT * FROM penilaian_alternatif WHERE alternatif_id = :aid AND periode_id = :pid");
  $stmt->execute(['aid' => $aktif_alternatif_id, 'pid' => $periode_id]);
  foreach ($stmt->fetchAll() as $r) {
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

// Kelengkapan penilaian tiap alternatif
$penilaian_count = [];
$total_sub = count($sub_kriteria_all);
$stmt_count = $pdo->prepare("SELECT alternatif_id, COUNT(*) as cnt FROM penilaian_alternatif WHERE periode_id = :pid AND skala_id IS NOT NULL GROUP BY alternatif_id");
$stmt_count->execute(['pid' => $periode_id]);
foreach ($stmt_count->fetchAll() as $r) {
  $penilaian_count[$r['alternatif_id']] = $r['cnt'];
}

$TIPE_LABEL = [
  'langsung' => 'Nilai Langsung',
  'daftar' => 'Daftar Cara Lain (jumlah item dihitung otomatis)',
  'rasio_konstanta' => 'Rasio thd Konstanta / Total Bidang',
  'rasio_data' => 'Rasio Dua Data',
  'rasio_sasaran' => 'Otomatis dari Aturan Sasaran',
  'biaya_per_penerima' => 'Efisiensi Biaya (otomatis)',
  'rasio_pekerjaan' => 'Rasio thd Kelompok Mata Pencaharian (lama)',
];

// Daftar alternatif: bergulir (tinggi 5 baris), ada kolom cari, siap untuk ratusan alternatif
function renderDaftarAlternatif(array $items, string $warna, $aktif_id, array $penilaian_count, int $total_sub, string $list_id, string $pesan_kosong, string $bidang)
{
  if (empty($items)) {
    echo '<p class="text-muted fst-italic mb-0">' . htmlspecialchars($pesan_kosong) . '</p>';
    return;
  }
  echo '<div class="alt-picker alt-' . $warna . '">';
  echo '<div class="input-group input-group-sm mb-2">'
    . '<span class="input-group-text"><i class="fas fa-search"></i></span>'
    . '<input type="text" class="form-control alt-filter" data-target="#' . $list_id . '" placeholder="Cari kode atau nama program..." autocomplete="off">'
    . '<span class="input-group-text text-muted">' . count($items) . ' program</span>'
    . '</div>';
  echo '<div class="list-group alt-scroll" id="' . $list_id . '">';
  foreach ($items as $a) {
    $aktif = ($a['id'] == $aktif_id);
    $cnt = $penilaian_count[$a['id']] ?? 0;
    $status = '';
    if ($cnt > 0 && $cnt >= $total_sub) {
      $status = '<i class="fas fa-check-circle alt-done" title="Lengkap"></i>';
    } elseif ($cnt > 0) {
      $status = '<span class="badge bg-warning text-dark">' . $cnt . '/' . $total_sub . '</span>';
    }
    $teks = mb_strtolower($a['kode'] . ' ' . $a['nama_program'], 'UTF-8');
    $kelas_kode = $aktif ? 'bg-white text-' . $warna : 'bg-' . $warna;
    $href_lepas = BASE_URL . 'admin/penilaian.php?bidang=' . urlencode($bidang);
    $href_pilih = $href_lepas . '&alternatif_id=' . (int)$a['id'];
    $href = $aktif ? $href_lepas : $href_pilih; // klik item aktif = batal pilih
    echo '<a href="' . $href . '" data-href-pilih="' . $href_pilih . '"'
      . ' class="list-group-item list-group-item-action alt-item' . ($aktif ? ' active' : '') . '"'
      . ' data-text="' . htmlspecialchars($teks, ENT_QUOTES) . '">'
      . '<span class="badge ' . $kelas_kode . ' me-2">' . htmlspecialchars($a['kode']) . '</span>'
      . '<span class="alt-nama text-truncate">' . htmlspecialchars($a['nama_program']) . '</span>'
      . '<span class="ms-auto ps-2 flex-shrink-0">' . $status . '</span>'
      . '</a>';
  }
  echo '<div class="alt-kosong text-muted small text-center py-3" style="display:none;">Tidak ada program yang cocok.</div>';
  echo '</div></div>';
}

include __DIR__ . '/../layouts/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/rupiah-input.css">
<style>
  .alt-scroll {
    --alt-row-h: 46px;
    max-height: calc(var(--alt-row-h) * 5);
    overflow-y: auto;
    position: relative;
    border: 1px solid rgba(0, 0, 0, .125);
    border-radius: .5rem;
  }

  .alt-scroll .alt-item {
    display: flex;
    align-items: center;
    min-height: var(--alt-row-h);
    border-left: 0;
    border-right: 0;
    border-radius: 0;
  }

  .alt-scroll .alt-item:first-child {
    border-top: 0;
  }

  .alt-scroll .alt-item:last-of-type {
    border-bottom: 0;
  }

  .alt-item .alt-nama {
    min-width: 0;
    flex: 1 1 auto;
  }

  .alt-item .alt-done {
    color: #31ce36;
  }

  .alt-item.active .alt-done {
    color: #fff;
  }

  .alt-success .alt-item.active {
    background-color: var(--bs-success, #31ce36);
    border-color: var(--bs-success, #31ce36);
  }
</style>

<div class="container">
  <div class="page-inner">
    <div class="page-header">
      <h3 class="fw-bold mb-3">Penilaian Alternatif Program</h3>
      <ul class="breadcrumbs mb-3">
        <li class="nav-home"><a href="<?= BASE_URL ?>admin/dashboard.php"><i class="icon-home"></i></a></li>
        <li class="separator"><i class="icon-arrow-right"></i></li>
        <li class="nav-item"><a href="<?= BASE_URL ?>admin/penilaian.php">Penilaian Alternatif</a></li>
      </ul>
    </div>

    <?php if (!$data_desa_lengkap): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Data Desa untuk periode ini belum diisi. Silakan isi dulu di menu <a href="<?= BASE_URL ?>admin/data_desa.php" class="alert-link">Data Desa</a>.
      </div>
    <?php endif; ?>

    <?php if (!empty($sinkron_peringatan)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i> <b>Perhatian pada nilai otomatis:</b>
        <ul class="mb-0">
          <?php foreach ($sinkron_peringatan as $pw): ?>
            <li><?= htmlspecialchars($pw) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if (empty($alternatif_list)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Belum ada data alternatif untuk periode ini. Silakan tambah di menu <a href="<?= BASE_URL ?>admin/alternatif.php" class="alert-link">Alternatif</a>.
      </div>
    <?php elseif (empty($sub_kriteria_all)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        Belum ada data sub kriteria untuk periode ini. Silakan tambah di menu <a href="<?= BASE_URL ?>admin/sub_kriteria.php" class="alert-link">Sub Kriteria</a>.
      </div>
    <?php else: ?>

      <!-- Pilih Alternatif Berdasarkan Bidang -->
      <?php
      $active_tab_pane = 'pills-penilaian-pembangunan';
      $active_pills_tab = 'pills-penilaian-pembangunan-tab';
      if (($aktif_alternatif && $aktif_alternatif['bidang'] === 'pemberdayaan') || $bidang_tab === 'pemberdayaan') {
        $active_tab_pane = 'pills-penilaian-pemberdayaan';
        $active_pills_tab = 'pills-penilaian-pemberdayaan-tab';
      }
      ?>
      <div class="card">
        <div class="card-header">
          <div class="d-flex align-items-center justify-content-between">
            <h4 class="card-title mb-0">Pilih Program (Alternatif) Berdasarkan Bidang</h4>
            <span class="badge bg-success rounded-pill" style="font-size: 0.75rem;">
              <i class="fas fa-calendar-check me-1"></i> <?= htmlspecialchars($periode_aktif['nama']) ?>
            </span>
          </div>

          <ul class="nav nav-pills nav-secondary mt-3" id="pills-tab-penilaian" role="tablist">
            <li class="nav-item">
              <a class="nav-link <?= ($active_pills_tab === 'pills-penilaian-pembangunan-tab') ? 'active' : '' ?>" id="pills-penilaian-pembangunan-tab" data-bs-toggle="pill" href="#pills-penilaian-pembangunan" role="tab" aria-controls="pills-penilaian-pembangunan" aria-selected="true">
                <i class="fas fa-building me-1"></i> Bidang Pembangunan Desa
              </a>
            </li>
            <li class="nav-item ms-2">
              <a class="nav-link <?= ($active_pills_tab === 'pills-penilaian-pemberdayaan-tab') ? 'active' : '' ?>" id="pills-penilaian-pemberdayaan-tab" data-bs-toggle="pill" href="#pills-penilaian-pemberdayaan" role="tab" aria-controls="pills-penilaian-pemberdayaan" aria-selected="false">
                <i class="fas fa-users me-1"></i> Bidang Pemberdayaan Masyarakat
              </a>
            </li>
          </ul>
        </div>

        <div class="card-body">
          <div class="tab-content" id="pills-tabContent-penilaian">
            <!-- Tab Pembangunan -->
            <div class="tab-pane fade <?= ($active_tab_pane === 'pills-penilaian-pembangunan') ? 'show active' : '' ?>" id="pills-penilaian-pembangunan" role="tabpanel" aria-labelledby="pills-penilaian-pembangunan-tab">
              <?php renderDaftarAlternatif($alternatif_pembangunan, 'primary', $aktif_alternatif_id, $penilaian_count, (int)$total_sub, 'list-alt-pembangunan', 'Belum ada data alternatif untuk Bidang Pembangunan.', 'pembangunan'); ?>
            </div>

            <!-- Tab Pemberdayaan -->
            <div class="tab-pane fade <?= ($active_tab_pane === 'pills-penilaian-pemberdayaan') ? 'show active' : '' ?>" id="pills-penilaian-pemberdayaan" role="tabpanel" aria-labelledby="pills-penilaian-pemberdayaan-tab">
              <?php renderDaftarAlternatif($alternatif_pemberdayaan, 'success', $aktif_alternatif_id, $penilaian_count, (int)$total_sub, 'list-alt-pemberdayaan', 'Belum ada data alternatif untuk Bidang Pemberdayaan.', 'pemberdayaan'); ?>
            </div>
          </div>
          <?php if (!$aktif_alternatif): ?>
            <p class="text-muted small mt-3 mb-0"><i class="fas fa-info-circle me-1"></i> Pilih salah satu program di atas untuk menampilkan form penilaian.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Form Penilaian -->
      <?php if ($aktif_alternatif): ?>
        <?php
        $sudah_lengkap = ($total_sub > 0) && (($penilaian_count[$aktif_alternatif_id] ?? 0) >= $total_sub);
        ?>
        <div id="formPenilaianContainer">
          <div class="card bg-light border mb-3">
            <div class="card-body py-2 d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small d-block">Sedang Menilai:</span>
                <h5 class="fw-bold mb-0 text-dark">
                  <?php if ($aktif_alternatif['bidang'] === 'pembangunan'): ?>
                    <span class="badge bg-primary me-2">Pembangunan</span>
                  <?php else: ?>
                    <span class="badge bg-success me-2">Pemberdayaan</span>
                  <?php endif; ?>
                  [<?= htmlspecialchars($aktif_alternatif['kode']) ?>] <?= htmlspecialchars($aktif_alternatif['nama_program']) ?>
                </h5>
              </div>
            </div>
          </div>

          <form method="POST" id="formPenilaian">
            <input type="hidden" name="action" value="simpan">
            <input type="hidden" name="alternatif_id" value="<?= $aktif_alternatif_id ?>">

            <fieldset id="fieldsetPenilaian" <?= $sudah_lengkap ? 'disabled' : '' ?>>
              <?php foreach ($kriteria_list as $krit): ?>
                <?php $subs = $sub_per_kriteria[$krit['id']] ?? []; ?>
                <?php if (!empty($subs)): ?>
                  <div class="card">
                    <div class="card-header">
                      <h4 class="card-title">
                        <span class="badge bg-primary me-2"><?= htmlspecialchars($krit['kode']) ?></span>
                        <?= htmlspecialchars($krit['nama']) ?>
                      </h4>
                    </div>
                    <div class="card-body">
                      <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                          <thead class="thead-light">
                            <tr>
                              <th style="width:20%">Sub Kriteria</th>
                              <th style="width:35%">Data Mentah</th>
                              <th style="width:15%" class="text-center">Hasil</th>
                              <th style="width:20%" class="text-center">Skala Otomatis</th>
                              <th style="width:10%" class="text-center">Nilai</th>
                            </tr>
                          </thead>
                          <tbody>
                            <?php foreach ($subs as $sk): ?>
                              <?php
                              $skid = $sk['id'];
                              $existing = $penilaian_existing[$skid] ?? null;
                              $konstanta_nilai = $sk['tipe_input'] === 'rasio_konstanta' ? ($data_desa[$sk['field_konstanta']] ?? 0) : null;
                              $matched_skala = null;
                              if ($existing && $existing['skala_id']) {
                                foreach (($skala_per_sub[$skid] ?? []) as $s) {
                                  if ($s['id'] == $existing['skala_id']) {
                                    $matched_skala = $s;
                                    break;
                                  }
                                }
                              }
                              $selected_pids = isset($existing['pekerjaan_ids']) ? explode(',', $existing['pekerjaan_ids']) : [];

                              // Nilai otomatis dari aturan sasaran (hanya dipakai tipe rasio_sasaran / biaya_per_penerima)
                              $auto_p = null;
                              $auto_s = null;
                              if ($sasaran_aktif) {
                                if ($sk['tipe_input'] === 'rasio_sasaran') {
                                  $auto_p = $sasaran_aktif[$sk['metrik_sasaran'] ?? ''] ?? null;
                                  $auto_s = ($sk['field_konstanta'] ?? '') === 'populasi_mp'
                                    ? $sasaran_aktif['populasi_mp']
                                    : ($data_desa[$sk['field_konstanta'] ?? ''] ?? null);
                                } elseif ($sk['tipe_input'] === 'biaya_per_penerima') {
                                  $auto_s = $sasaran_aktif['penerima'];
                                }
                              }

                              // Kunci sinkronisasi dibuat dari label data mentah, bukan nama/kode sub-kriteria.
                              // Dengan demikian, data yang sama dapat disinkronkan meskipun berada pada sub-kriteria berbeda.
                              $sync_pembilang = $sk['tipe_input'] === 'daftar'
                                ? ''
                                : strtolower(trim(preg_replace('/\\s+/', ' ', $sk['label_pembilang'] ?? '')));
                              $sync_penyebut = strtolower(trim(preg_replace('/\\s+/', ' ', $sk['label_penyebut'] ?? '')));
                              ?>
                              <tr class="baris-sub"
                                data-sub-id="<?= $skid ?>"
                                data-kode="<?= htmlspecialchars($sk['kode']) ?>"
                                data-tipe="<?= $sk['tipe_input'] ?>"
                                data-field-konstanta="<?= htmlspecialchars($sk['field_konstanta'] ?? '') ?>"
                                data-sync-pembilang="<?= htmlspecialchars($sync_pembilang, ENT_QUOTES, 'UTF-8') ?>"
                                data-sync-penyebut="<?= htmlspecialchars($sync_penyebut, ENT_QUOTES, 'UTF-8') ?>"
                                data-satuan="<?= $sk['satuan'] ?>"
                                data-konstanta="<?= $konstanta_nilai ?>"
                                data-maks-bpp-lain="<?= (float)$maks_bpp_lain ?>"
                                data-format-pembilang="<?= $sk['format_pembilang'] ?? 'angka' ?>"
                                data-format-penyebut="<?= $sk['format_penyebut'] ?? 'angka' ?>"
                                data-skalas='<?= json_encode($skala_per_sub[$skid] ?? []) ?>'>
                                <td>
                                  <span class="fw-bold"><?= htmlspecialchars($sk['kode']) ?></span>
                                  <br><small class="text-muted"><?= htmlspecialchars($sk['nama']) ?></small>
                                  <br><small class="badge bg-light text-dark"><?= htmlspecialchars($TIPE_LABEL[$sk['tipe_input']]) ?></small>
                                </td>
                                <td>
                                  <?php
                                  $isRp_p = ($sk['format_pembilang'] ?? 'angka') === 'rupiah';
                                  $isRp_s = ($sk['format_penyebut'] ?? 'angka') === 'rupiah';
                                  $valPembilang = $existing['nilai_pembilang'] ?? '';
                                  $valPenyebut = $existing['nilai_penyebut'] ?? '';
                                  $valPembilangDisp = ($isRp_p && $valPembilang !== '') ? number_format((float)$valPembilang, 0, ',', '.') : $valPembilang;
                                  $valPenyebutDisp = ($isRp_s && $valPenyebut !== '') ? number_format((float)$valPenyebut, 0, ',', '.') : $valPenyebut;
                                  $valPembilangPlain = ($valPembilang !== '') ? formatAngka($valPembilang, 2) : '';
                                  $valPenyebutPlain = ($valPenyebut !== '') ? formatAngka($valPenyebut, 2) : '';
                                  ?>
                                  <?php if ($sk['tipe_input'] === 'daftar'): ?>
                                    <?php
                                    $cara_lain = $cara_lain_existing[$skid] ?? [];
                                    $nilai_lama_tanpa_rincian = $existing
                                      && empty($cara_lain)
                                      && (float) $existing['nilai_pembilang'] > 0;
                                    $jumlah_lama = $nilai_lama_tanpa_rincian
                                      ? min(100, (int) ceil((float) $existing['nilai_pembilang']))
                                      : 0;
                                    $jumlah_input_awal = max(1, count($cara_lain), $jumlah_lama);
                                    $jumlah_cara_awal = $cara_lain
                                      ? count($cara_lain)
                                      : (int) ($existing['nilai_pembilang'] ?? 0);
                                    ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?: 'Cara lain yang tersedia') ?></label>
                                    <?php if ($nilai_lama_tanpa_rincian): ?>
                                      <div class="alert alert-warning py-2 px-3 small mb-2">
                                        Nilai lama mencatat <?= $jumlah_lama ?> cara tanpa rincian. Isi nama cara tersebut. Jika jumlah sebenarnya lebih sedikit, konfirmasi perubahan jumlah.
                                      </div>
                                      <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox"
                                          name="konfirmasi_perubahan_jumlah[<?= $skid ?>]" value="1"
                                          id="konfirmasi_perubahan_jumlah_<?= $skid ?>">
                                        <label class="form-check-label small" for="konfirmasi_perubahan_jumlah_<?= $skid ?>">
                                          Saya mengonfirmasi jumlah cara lama akan diubah
                                        </label>
                                      </div>
                                    <?php endif; ?>
                                    <div class="cara-lain-editor">
                                      <div class="cara-lain-items">
                                        <?php for ($i = 0; $i < $jumlah_input_awal; $i++): ?>
                                          <div class="input-group mb-2 cara-lain-item">
                                            <input type="text" class="form-control cara-lain-input"
                                              name="cara_lain[<?= $skid ?>][]"
                                              value="<?= htmlspecialchars($cara_lain[$i] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                              maxlength="255" placeholder="Tuliskan satu cara lain">
                                            <button type="button" class="btn btn-outline-danger btn-hapus-cara-lain" title="Hapus cara">
                                              <i class="fas fa-times"></i>
                                            </button>
                                          </div>
                                        <?php endfor; ?>
                                      </div>
                                      <button type="button" class="btn btn-sm btn-outline-primary btn-tambah-cara-lain" data-sub-id="<?= $skid ?>">
                                        <i class="fas fa-plus"></i> Tambah cara lain
                                      </button>
                                      <small class="d-block text-muted mt-2">
                                        Jumlah cara lain: <span class="jumlah-cara-lain"><?= $jumlah_cara_awal ?></span>
                                      </small>
                                    </div>
                                    <input type="hidden" class="input-pembilang" name="pembilang_<?= $skid ?>"
                                      value="<?= htmlspecialchars((string) $jumlah_cara_awal, ENT_QUOTES, 'UTF-8') ?>">

                                  <?php elseif ($sk['tipe_input'] === 'langsung'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? '') ?> (<?= $sk['satuan'] ?>)</label>
                                    <?php if ($isRp_p): ?>
                                      <div class="rp-input-wrapper">
                                        <span class="rp-prefix">Rp</span>
                                        <input type="text" inputmode="numeric" class="form-control input-pembilang input-rupiah" placeholder="-"
                                          name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangDisp) ?>" required>
                                      </div>
                                    <?php else: ?>
                                      <input type="text" inputmode="decimal" class="form-control input-pembilang"
                                        name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangPlain) ?>" required>
                                    <?php endif; ?>

                                  <?php elseif ($sk['tipe_input'] === 'rasio_konstanta'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? '') ?></label>
                                    <?php if ($isRp_p): ?>
                                      <div class="rp-input-wrapper">
                                        <span class="rp-prefix">Rp</span>
                                        <input type="text" inputmode="numeric" class="form-control input-pembilang input-rupiah" placeholder="-"
                                          name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangDisp) ?>" required>
                                      </div>
                                    <?php else: ?>
                                      <input type="text" inputmode="decimal" class="form-control input-pembilang"
                                        name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangPlain) ?>" required>
                                    <?php endif; ?>

                                    <?php if (($sk['field_konstanta'] ?? '') === 'total_usulan_bidang'): ?>
                                      <small class="text-muted d-block mt-1">Penyebut otomatis: total usulan bidang
                                        (Rp <?= number_format((float)$total_anggaran_bidang_db, 0, ',', '.') ?> dari alternatif lain + nilai ini)</small>
                                    <?php elseif ($sk['kode'] === 'S1C4' || strpos($sk['field_konstanta'] ?? '', 'anggaran') !== false): ?>
                                      <small class="text-muted d-block mt-1">Penyebut Otomatis Total Bidang</small>
                                    <?php else: ?>
                                      <small class="text-muted d-block mt-1">&divide; <?= number_format($konstanta_nilai ?? 0) ?> (<?= htmlspecialchars($sk['field_konstanta'] ?? '') ?>)</small>
                                    <?php endif; ?>

                                  <?php elseif ($sk['tipe_input'] === 'rasio_data'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? '') ?></label>
                                    <?php if ($isRp_p): ?>
                                      <div class="rp-input-wrapper mb-2">
                                        <span class="rp-prefix">Rp</span>
                                        <input type="text" inputmode="numeric" class="form-control input-pembilang input-rupiah" placeholder="-"
                                          name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangDisp) ?>" required>
                                      </div>
                                    <?php else: ?>
                                      <input type="text" inputmode="decimal" class="form-control input-pembilang mb-2"
                                        name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangPlain) ?>" required>
                                    <?php endif; ?>

                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_penyebut'] ?? '') ?></label>
                                    <?php if ($isRp_s): ?>
                                      <div class="rp-input-wrapper">
                                        <span class="rp-prefix">Rp</span>
                                        <input type="text" inputmode="numeric" class="form-control input-penyebut input-rupiah" placeholder="-"
                                          name="penyebut_<?= $skid ?>" value="<?= htmlspecialchars($valPenyebutDisp) ?>" required>
                                      </div>
                                    <?php else: ?>
                                      <input type="text" inputmode="decimal" class="form-control input-penyebut"
                                        name="penyebut_<?= $skid ?>" value="<?= htmlspecialchars($valPenyebutPlain) ?>" required>
                                    <?php endif; ?>

                                  <?php elseif ($sk['tipe_input'] === 'rasio_pekerjaan'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? 'Jumlah Warga MP Terbantu') ?></label>
                                    <input type="text" inputmode="decimal" class="form-control input-pembilang mb-2"
                                      name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangPlain) ?>" required>

                                    <label class="small fw-bold text-primary mb-1">Pilih Kelompok Mata Pencaharian Sasaran:</label>
                                    <div class="p-2 border rounded bg-white mb-1" style="max-height: 120px; overflow-y: auto;">
                                      <?php foreach ($pekerjaan_desa as $pek):
                                        $checked = in_array($pek['id'], $selected_pids) ? 'checked' : '';
                                      ?>
                                        <div class="form-check form-check-inline mb-1">
                                          <input class="form-check-input pek-checkbox" type="checkbox" name="pekerjaan_ids_<?= $skid ?>[]" value="<?= $pek['id'] ?>" data-jumlah="<?= $pek['jumlah'] ?>" <?= $checked ?>>
                                          <label class="form-check-label small"><?= htmlspecialchars($pek['nama_pekerjaan']) ?> (<?= $pek['jumlah'] ?>)</label>
                                        </div>
                                      <?php endforeach; ?>
                                    </div>
                                    <small class="text-muted d-block">Total Penyebut Terpilih: <span class="fw-bold text-dark total-penyebut-text">0</span> jiwa</small>
                                    <input type="hidden" class="input-penyebut" name="penyebut_<?= $skid ?>" value="<?= htmlspecialchars($valPenyebutPlain) ?>">

                                  <?php elseif ($sk['tipe_input'] === 'rasio_sasaran'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? '') ?></label>
                                    <div class="form-control bg-light fw-bold">
                                      <?= $auto_p !== null ? number_format((float)$auto_p, 0, ',', '.') : '-' ?>
                                      <small class="text-muted fw-normal">(otomatis)</small>
                                    </div>
                                    <small class="text-muted d-block mt-1">
                                      &divide; <?= $auto_s !== null ? number_format((float)$auto_s, 0, ',', '.') : '-' ?>
                                      (<?= htmlspecialchars($LABEL_PENYEBUT_OTOMATIS[$sk['field_konstanta'] ?? ''] ?? ($sk['field_konstanta'] ?? '')) ?>)
                                    </small>
                                    <small class="d-block"><a href="<?= BASE_URL ?>admin/alternatif.php">Atur aturan sasaran</a></small>
                                    <input type="hidden" class="auto-pembilang" value="<?= $auto_p !== null ? (float)$auto_p : '' ?>">
                                    <input type="hidden" class="auto-penyebut" value="<?= $auto_s !== null ? (float)$auto_s : '' ?>">

                                  <?php elseif ($sk['tipe_input'] === 'biaya_per_penerima'): ?>
                                    <label class="small text-muted mb-1"><?= htmlspecialchars($sk['label_pembilang'] ?? 'Nilai Investasi') ?></label>
                                    <div class="rp-input-wrapper">
                                      <span class="rp-prefix">Rp</span>
                                      <input type="text" inputmode="numeric" class="form-control input-pembilang input-rupiah" placeholder="-"
                                        name="pembilang_<?= $skid ?>" value="<?= htmlspecialchars($valPembilangDisp) ?>" required>
                                    </div>
                                    <small class="text-muted d-block mt-1">
                                      &divide; <?= $auto_s !== null ? number_format((float)$auto_s, 0, ',', '.') : '-' ?> penerima (otomatis)
                                      = Rp <span class="bpp-text">-</span> per penerima
                                    </small>
                                    <small class="text-muted d-block">
                                      Termahal di bidang (alternatif lain): Rp <?= number_format((float)$maks_bpp_lain, 0, ',', '.') ?> per penerima
                                    </small>
                                    <input type="hidden" class="auto-penyebut" value="<?= $auto_s !== null ? (float)$auto_s : '' ?>">
                                  <?php endif; ?>
                                </td>
                                <td class="text-center fw-bold hasil-cell">
                                  <?php
                                  $hasilDisp = '-';
                                  if ($existing && $existing['hasil_perhitungan'] !== null) {
                                    $hasilDisp = ($sk['satuan'] === 'Rp')
                                      ? 'Rp ' . number_format($existing['hasil_perhitungan'], 0, ',', '.')
                                      : formatAngka($existing['hasil_perhitungan'], 2) . ' ' . $sk['satuan'];
                                  }
                                  echo htmlspecialchars($hasilDisp);
                                  ?>
                                </td>
                                <td class="text-center skala-cell">
                                  <?= $matched_skala ? '<span class="badge bg-info text-dark">' . htmlspecialchars($matched_skala['nama']) . '</span>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td class="text-center fw-bold nilai-cell">
                                  <?= $matched_skala ? formatAngka($matched_skala['nilai'], 2) : '-' ?>
                                </td>
                              </tr>
                            <?php endforeach; ?>
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
            </fieldset>

            <div class="card">
              <div class="card-body text-end">
                <button type="button" class="btn btn-warning btn-round btn-lg" id="btnEditPenilaian" style="<?= $sudah_lengkap ? '' : 'display:none;' ?>">
                  <i class="fas fa-edit"></i> Edit Penilaian
                </button>
                <button type="submit" class="btn btn-primary btn-round btn-lg" id="btnSimpanPenilaian" style="<?= $sudah_lengkap ? 'display:none;' : '' ?>">
                  <i class="fas fa-save"></i> Simpan Penilaian
                </button>
              </div>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <!-- Ringkasan Penilaian Semua Alternatif (muncul setelah alternatif dipilih) -->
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
                    $stmt_semua = $pdo->prepare("
                    SELECT pa.alternatif_id, pa.sub_kriteria_id, pa.hasil_perhitungan, ss.nilai, ss.nama as skala_nama
                    FROM penilaian_alternatif pa
                    LEFT JOIN skala_sub_kriteria ss ON pa.skala_id = ss.id
                    WHERE pa.periode_id = ?
                ");
                    $stmt_semua->execute([$periode_id]);
                    $nilai_map = [];
                    foreach ($stmt_semua->fetchAll() as $sp) {
                      $nilai_map[$sp['alternatif_id']][$sp['sub_kriteria_id']] = $sp;
                    }
                    ?>
                    <?php foreach ($alternatif_list as $a): ?>
                      <tr>
                        <td>
                          <?php if ($a['bidang'] === 'pembangunan'): ?>
                            <span class="badge bg-primary"><?= htmlspecialchars($a['kode']) ?></span>
                          <?php else: ?>
                            <span class="badge bg-success"><?= htmlspecialchars($a['kode']) ?></span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ($a['bidang'] === 'pembangunan'): ?>
                            <span class="badge bg-primary">Pembangunan</span>
                          <?php else: ?>
                            <span class="badge bg-success">Pemberdayaan</span>
                          <?php endif; ?>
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
                                <span title="<?= htmlspecialchars($val['skala_nama']) ?> (hasil: <?= formatAngka($val['hasil_perhitungan'], 2) ?>)">
                                  <?= formatAngka($val['nilai'], 2) ?>
                                </span>
                                <?php $filled++; ?>
                              <?php else: ?>
                                <span class="text-muted">-</span>
                              <?php endif; ?>
                            </td>
                        <?php endforeach;
                        endforeach; ?>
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

<?php include __DIR__ . '/../layouts/footer.php'; ?>

<script src="<?= BASE_URL ?>assets/js/rupiah-format.js"></script>
<script>
  attachRupiahFormatting('.input-rupiah');

  var totalAnggaranBidangServer = <?= $total_anggaran_bidang_db ?>;

  function formatAngkaJs(num, decimals) {
    decimals = decimals || 2;
    var s = Number(num).toFixed(decimals);
    if (s.indexOf('.') !== -1) {
      s = s.replace(/0+$/, '').replace(/\.$/, '');
    }
    return s;
  }

  // Pencarian daftar alternatif + gulir ke alternatif yang sedang dipilih
  document.querySelectorAll('.alt-filter').forEach(function(input) {
    var daftar = document.querySelector(input.getAttribute('data-target'));
    if (!daftar) return;
    input.addEventListener('input', function() {
      var q = input.value.trim().toLowerCase();
      var ada = 0;
      daftar.querySelectorAll('.alt-item').forEach(function(item) {
        var cocok = q === '' || (item.getAttribute('data-text') || '').indexOf(q) !== -1;
        item.style.setProperty('display', cocok ? '' : 'none', cocok ? '' : 'important');
        if (cocok) ada++;
      });
      var kosong = daftar.querySelector('.alt-kosong');
      if (kosong) kosong.style.display = ada === 0 ? '' : 'none';
    });
  });
  document.querySelectorAll('.alt-scroll .alt-item.active').forEach(function(item) {
    var daftar = item.closest('.alt-scroll');
    if (daftar) daftar.scrollTop = item.offsetTop - (daftar.clientHeight / 2) + (item.offsetHeight / 2);
  });

  document.querySelectorAll('#pills-tab-penilaian [data-bs-toggle="pill"]').forEach(function(tab) {
    tab.addEventListener('click', function() {
      // Abaikan hanya jika alternatif yang sedang dipilih berada di tab yang diklik (tab yang sama).
      // Tidak bergantung pada urutan event Bootstrap.
      var tujuanPane = (this.getAttribute('href') || '').replace('#', '');
      var itemAktif = document.querySelector('.alt-scroll .alt-item.active');
      var paneAktif = itemAktif ? itemAktif.closest('.tab-pane') : null;
      if (paneAktif && paneAktif.id === tujuanPane) return;
      var bidang = this.getAttribute('href') === '#pills-penilaian-pemberdayaan' ?
        'pemberdayaan' :
        'pembangunan';
      var url = new URL(window.location.href);
      url.searchParams.delete('alternatif_id');
      url.searchParams.set('bidang', bidang);
      window.history.replaceState({}, '', url.toString());

      var formContainer = document.getElementById('formPenilaianContainer');
      if (formContainer) formContainer.style.display = 'none';

      var ringkasanContainer = document.getElementById('ringkasanPenilaianContainer');
      if (ringkasanContainer) ringkasanContainer.style.display = 'none';

      document.querySelectorAll('.alt-scroll .alt-item.active').forEach(function(item) {
        item.classList.remove('active');
        if (item.getAttribute('data-href-pilih')) item.setAttribute('href', item.getAttribute('data-href-pilih'));
        var kodeBadge = item.querySelector('.badge.me-2');
        if (kodeBadge) {
          kodeBadge.classList.remove('bg-white', 'text-primary', 'text-success');
          kodeBadge.classList.add(item.closest('.alt-picker').classList.contains('alt-success') ? 'bg-success' : 'bg-primary');
        }
      });
    });
  });

  var $btnEditPenilaian = document.getElementById('btnEditPenilaian');
  if ($btnEditPenilaian) {
    $btnEditPenilaian.addEventListener('click', function() {
      document.getElementById('fieldsetPenilaian').disabled = false;
      document.getElementById('btnEditPenilaian').style.display = 'none';
      document.getElementById('btnSimpanPenilaian').style.display = '';
    });
  }

  function hitungBaris($tr) {
    var tipe = $tr.data('tipe');
    var kode = $tr.data('kode');
    var fieldKonstanta = $tr.data('field-konstanta') || '';
    var satuan = $tr.data('satuan');
    var konstanta = parseFloat($tr.data('konstanta'));
    var skalas = $tr.data('skalas') || [];
    var formatPembilang = $tr.data('format-pembilang');
    var formatPenyebut = $tr.data('format-penyebut');

    var pembilangRaw = $tr.find('.input-pembilang').val();
    var penyebutRaw = $tr.find('.input-penyebut').val();
    var pembilang = formatPembilang === 'rupiah' ? parseRupiahToNumber(pembilangRaw) : parseFloat(pembilangRaw);
    var penyebut = formatPenyebut === 'rupiah' ? parseRupiahToNumber(penyebutRaw) : parseFloat(penyebutRaw);
    if (pembilangRaw === '' || pembilangRaw === undefined) pembilang = NaN;
    if (penyebutRaw === '' || penyebutRaw === undefined) penyebut = NaN;

    var hasil = null;
    var autoP = parseFloat($tr.find('.auto-pembilang').val());
    var autoS = parseFloat($tr.find('.auto-penyebut').val());
    if (tipe === 'rasio_sasaran') {
      // Pembilang dari aturan sasaran; MP dibatasi maksimum 100% seperti di Excel
      if (!isNaN(autoP)) {
        if (fieldKonstanta === 'populasi_mp') {
          hasil = (!isNaN(autoS) && autoS > 0) ? Math.min(autoP / autoS, 1) : 0;
        } else if (!isNaN(autoS) && autoS > 0) {
          hasil = autoP / autoS;
        }
        if (hasil !== null && satuan === '%') hasil *= 100;
      }
    } else if (tipe === 'biaya_per_penerima') {
      // (investasi / penerima) dibandingkan dengan biaya per penerima tertinggi di bidang
      var maksLain = parseFloat($tr.data('maks-bpp-lain')) || 0;
      if (!isNaN(pembilang) && !isNaN(autoS) && autoS > 0) {
        var bpp = pembilang / autoS;
        $tr.find('.bpp-text').text(formatRibuanRupiah(Math.round(bpp)));
        var maks = Math.max(maksLain, bpp);
        hasil = maks > 0 ? bpp / maks : null;
        if (hasil !== null && satuan === '%') hasil *= 100;
      } else {
        $tr.find('.bpp-text').text('-');
      }
    } else if (!isNaN(pembilang)) {
      if (tipe === 'langsung' || tipe === 'daftar') {
        hasil = pembilang;
      } else if (tipe === 'rasio_konstanta') {
        if (kode === 'S1C4' || fieldKonstanta.indexOf('anggaran') !== -1 || fieldKonstanta === 'total_usulan_bidang') {
          var penyebutDinamis = totalAnggaranBidangServer + pembilang;
          if (penyebutDinamis > 0) {
            hasil = (pembilang / penyebutDinamis);
            if (satuan === '%') hasil *= 100;
          }
        } else {
          if (!isNaN(konstanta) && konstanta > 0) {
            hasil = pembilang / konstanta;
            if (satuan === '%') hasil *= 100;
          }
        }
      } else if (tipe === 'rasio_data' || tipe === 'rasio_pekerjaan') {
        if (!isNaN(penyebut) && penyebut > 0) {
          hasil = pembilang / penyebut;
          if (satuan === '%') hasil *= 100;
        }
      }
    }

    if (hasil === null) {
      $tr.find('.hasil-cell').text('-');
      $tr.find('.skala-cell').html('<span class="text-muted">-</span>');
      $tr.find('.nilai-cell').text('-');
      return;
    }

    $tr.find('.hasil-cell').text(
      satuan === 'Rp' ? ('Rp ' + formatRibuanRupiah(Math.round(hasil))) : (formatAngkaJs(hasil, 2) + ' ' + satuan)
    );

    var cocok = null;
    for (var i = 0; i < skalas.length; i++) {
      var s = skalas[i];
      var bawahOk = (s.batas_bawah === null || hasil >= parseFloat(s.batas_bawah));
      var atasOk = (s.batas_atas === null || hasil < parseFloat(s.batas_atas));
      if (bawahOk && atasOk) {
        cocok = s;
        break;
      }
    }

    if (cocok) {
      $tr.find('.skala-cell').html('<span class="badge bg-info text-dark">' + cocok.nama + '</span>');
      $tr.find('.nilai-cell').text(formatAngkaJs(cocok.nilai, 2));
    } else {
      $tr.find('.skala-cell').html('<span class="badge bg-danger">Tidak cocok</span>');
      $tr.find('.nilai-cell').text('-');
    }
  }

  function hitungJumlahCaraLain($container) {
    var jumlah = $container.find('.cara-lain-input').filter(function() {
      return String($(this).val() || '').trim() !== '';
    }).length;
    var $row = $container.closest('tr.baris-sub');
    $row.find('.input-pembilang').val(jumlah);
    $container.find('.jumlah-cara-lain').text(jumlah);
    hitungBaris($row);
  }

  $(document).on('input', '.cara-lain-input', function() {
    hitungJumlahCaraLain($(this).closest('.cara-lain-editor'));
  });

  $(document).on('click', '.btn-tambah-cara-lain', function() {
    var $button = $(this);
    var subId = parseInt($button.data('sub-id'), 10);
    var $container = $button.closest('.cara-lain-editor');
    var $item = $('<div class="input-group mb-2 cara-lain-item"></div>');
    var $input = $('<input>', {
      type: 'text',
      class: 'form-control cara-lain-input',
      name: 'cara_lain[' + subId + '][]',
      maxlength: 255,
      placeholder: 'Tuliskan satu cara lain'
    });
    var $remove = $('<button type="button" class="btn btn-outline-danger btn-hapus-cara-lain" title="Hapus cara"><i class="fas fa-times"></i></button>');
    $item.append($input, $remove);
    $container.find('.cara-lain-items').append($item);
    $input.trigger('focus');
  });

  $(document).on('click', '.btn-hapus-cara-lain', function() {
    var $container = $(this).closest('.cara-lain-editor');
    var $items = $container.find('.cara-lain-item');
    if ($items.length === 1) {
      $items.find('.cara-lain-input').val('');
    } else {
      $(this).closest('.cara-lain-item').remove();
    }
    hitungJumlahCaraLain($container);
  });

  // FITUR AUTO-SYNC:
  // Sinkronisasi semua input yang menggunakan label data mentah yang sama
  // pada alternatif yang sedang dibuka, baik pembilang maupun penyebut.
  function normalisasiKunciSync(teks) {
    return String(teks || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function kunciSyncInput($input) {
    var $row = $input.closest('tr.baris-sub');
    if ($input.hasClass('input-pembilang')) {
      return normalisasiKunciSync($row.attr('data-sync-pembilang'));
    }
    if ($input.hasClass('input-penyebut')) {
      return normalisasiKunciSync($row.attr('data-sync-penyebut'));
    }
    return '';
  }

  function sinkronkanInput($source, timpaNilai) {
    var key = kunciSyncInput($source);
    if (!key) return;

    var nilai = $source.val();
    $('tr.baris-sub').each(function() {
      var $targetRow = $(this);
      $targetRow.find('.input-pembilang, .input-penyebut').each(function() {
        var $target = $(this);
        if (this === $source[0] || kunciSyncInput($target) !== key) return;

        // Saat pengguna mengubah input, semua pasangan diperbarui.
        // Saat halaman pertama dibuka, hanya input yang masih kosong yang diisi.
        if (timpaNilai || $target.val() === '' || $target.val() === '-') {
          $target.val(nilai);
          hitungBaris($targetRow);
        }
      });
    });
  }

  $(document).on('input rupiah:change', '.input-pembilang, .input-penyebut', function() {
    if (!$(this).hasClass('input-rupiah')) {
      var normalizedValue = this.value.replace(',', '.');
      if (normalizedValue !== '' && !/^\d*\.?\d*$/.test(normalizedValue)) {
        this.value = '';
      } else if (this.value !== normalizedValue) {
        this.value = normalizedValue;
      }
    }

    var $currentInput = $(this);
    sinkronkanInput($currentInput, true);
    hitungBaris($currentInput.closest('tr.baris-sub'));
  });

  $(document).on('keydown', '.input-pembilang, .input-penyebut', function(event) {
    if (event.key === '-' || event.key === 'Subtract') {
      event.preventDefault();
    }
  });

  // Event handler untuk checkbox pekerjaan
  $(document).on('change', '.pek-checkbox', function() {
    var $tr = $(this).closest('tr.baris-sub');
    var totalPenyebut = 0;

    $tr.find('.pek-checkbox:checked').each(function() {
      totalPenyebut += parseFloat($(this).data('jumlah')) || 0;
    });

    $tr.find('.input-penyebut').val(totalPenyebut);
    $tr.find('.total-penyebut-text').text(totalPenyebut);

    hitungBaris($tr);
  });

  $(function() {
    // Isi pasangan input yang masih kosong berdasarkan data tersimpan pada alternatif ini.
    // Tidak menimpa nilai tersimpan yang sudah ada saat halaman pertama kali dibuka.
    var $sumberAwal = $('.input-pembilang, .input-penyebut').filter(function() {
      return $(this).val() !== '' && $(this).val() !== '-';
    });
    $sumberAwal.each(function() {
      sinkronkanInput($(this), false);
    });

    $('tr.baris-sub').each(function() {
      var $tr = $(this);
      if ($tr.data('tipe') === 'rasio_pekerjaan') {
        var totalPenyebut = 0;
        $tr.find('.pek-checkbox:checked').each(function() {
          totalPenyebut += parseFloat($(this).data('jumlah')) || 0;
        });
        $tr.find('.total-penyebut-text').text(totalPenyebut);
      }
      hitungBaris($tr);
    });
  });

  <?php if (isset($_SESSION['flash'])): ?>
    <?php $flash = $_SESSION['flash'];
    unset($_SESSION['flash']); ?>
    swal("<?= $flash['type'] === 'success' ? 'Berhasil!' : 'Perhatian' ?>", "<?= addslashes($flash['message']) ?>", "<?= $flash['type'] === 'success' ? 'success' : 'warning' ?>");
  <?php endif; ?>
</script>