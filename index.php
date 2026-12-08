<?php
session_start();
require_once 'config/database.php';

// ======== AMBIL PERIODE AKTIF ========
$periode_aktif = $pdo->query("SELECT * FROM periode WHERE is_active = 1 LIMIT 1")->fetch();
$periode_id = $periode_aktif ? $periode_aktif['id'] : 0;
$nama_periode = $periode_aktif ? $periode_aktif['nama'] : 'Belum Ada Periode Aktif';

// ======== AMBIL DATA UNTUK BERANDA (Hanya Periode Aktif) ========
$kriteria_list = [];
$perbandingan_kriteria = [];
$hasil_ranking = [];

if ($periode_id) {
    // Ambil kriteria + bobot
    $stmt_krit = $pdo->prepare("SELECT id, kode, nama, bobot FROM kriteria WHERE periode_id = ? ORDER BY kode ASC");
    $stmt_krit->execute([$periode_id]);
    $kriteria_list = $stmt_krit->fetchAll();

    // Ambil perbandingan kriteria
    $stmt_pk = $pdo->prepare("
        SELECT pk.*, k1.kode as kode1, k1.nama as nama1, k2.kode as kode2, k2.nama as nama2
        FROM perbandingan_kriteria pk
        JOIN kriteria k1 ON pk.kriteria_id_1 = k1.id
        JOIN kriteria k2 ON pk.kriteria_id_2 = k2.id
        WHERE pk.periode_id = ?
        ORDER BY k1.kode ASC, k2.kode ASC
    ");
    $stmt_pk->execute([$periode_id]);
    $perbandingan_kriteria = $stmt_pk->fetchAll();

    // Ambil hasil ranking terbaru disertai informasi bidang dan diurutkan per bidang
    $stmt_hasil = $pdo->prepare("
        SELECT h.*, a.kode, a.nama_program, a.bidang
        FROM hasil h 
        JOIN alternatif a ON h.alternatif_id = a.id 
        WHERE h.periode_id = ? 
        ORDER BY FIELD(a.bidang, 'pembangunan', 'pemberdayaan'), h.nilai_akhir DESC
    ");
    $stmt_hasil->execute([$periode_id]);
    $hasil_ranking_raw = $stmt_hasil->fetchAll();

    // Susun ulang nomor ranking per bidang
    $hasil_ranking = [];
    $ranking_pembangunan = 1;
    $ranking_pemberdayaan = 1;

    foreach ($hasil_ranking_raw as $r) {
        if ($r['bidang'] === 'pembangunan') {
            $r['ranking_bidang'] = $ranking_pembangunan++;
        } else {
            $r['ranking_bidang'] = $ranking_pemberdayaan++;
        }
        $hasil_ranking[] = $r;
    }
}

// Definisikan skala nilai Saaty
$nilai_opsi = [
    1 => '1 - Sama penting',
    2 => '2 - Mendekati sedikit lebih penting',
    3 => '3 - Sedikit lebih penting',
    4 => '4 - Mendekati jelas lebih penting',
    5 => '5 - Jelas lebih penting',
    6 => '6 - Mendekati sangat penting',
    7 => '7 - Sangat penting',
    8 => '8 - Mendekati mutlak lebih penting',
    9 => '9 - Mutlak lebih penting'
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Desa Mbali Lendeiki - SPK Dana Desa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css" integrity="sha512-1cK78a1o+ht2JcaW6g8OXYwqpev9+6GqOkz9xmBN9iUUhIndKtxwILGWYOSibOKjLsEdjyjZvYDq/cZwNeak0w==" crossorigin="anonymous">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link
        rel="icon"
        href="assets/img/kaiadmin/favicon.ico"
        type="image/x-icon" />
    <style>
        /* ===== Base ===== */
        body,
        html {
            height: 100%;
            margin: 0;
            font-family: 'Poppins', sans-serif;
            background: #fff;
            color: #222;
        }

        /* ===== Navbar ===== */
        .navbar {
            background: #fff !important;
            box-shadow: 0 2px 12px 0 rgba(31, 38, 135, 0.04);
            padding: 0.5rem 0;
        }

        .navbar-brand {
            font-weight: 700;
            letter-spacing: 1px;
            color: #222 !important;
        }

        .nav-link {
            color: #222 !important;
            font-weight: 500;
            margin-left: 15px;
            border-bottom: 2px solid transparent;
            transition: border-color 0.2s, color 0.2s;
        }

        .nav-link:hover,
        .nav-link.active {
            color: #0077ff !important;
            border-bottom: 2px solid #0077ff;
        }

        /* ===== Hero Section ===== */
        .hero {
            min-height: 90vh;
            background: linear-gradient(to right, #f8fbff, #ffffff);
            display: flex;
            align-items: center;
            padding-top: 100px;
            overflow: hidden;
        }

        .hero h1 {
            font-size: 2.7rem;
            line-height: 1.3;
            font-weight: 800;
        }

        .hero p {
            font-size: 1.15rem;
            max-width: 500px;
            color: #444;
        }

        /* ===== Button Mulai ===== */
        .btn-mulai {
            background: #e3f0ff;
            color: #0077ff;
            padding: 14px 40px;
            border-radius: 32px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: none;
            margin-top: 2rem;
            font-size: 1rem;
            box-shadow: 0 2px 12px 0 rgba(0, 119, 255, 0.06);
            transition: background 0.2s, color 0.2s, box-shadow 0.2s;
        }

        .btn-mulai:hover {
            background: #0077ff;
            color: #fff;
            box-shadow: 0 4px 24px 0 rgba(0, 119, 255, 0.10);
        }

        /* ===== Ranking Section ===== */
        #ranking {
            background: linear-gradient(180deg, #ffffff 0%, #f8faff 100%);
            padding: 80px 0;
            position: relative;
            overflow: hidden;
        }

        #ranking::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(0, 119, 255, 0.1), transparent);
        }

        /* ===== Table ===== */
        .table {
            margin: 0;
            background: white;
            border: none;
            border-radius: 12px;
            overflow: hidden;
            box-shadow:
                0 2px 4px rgba(7, 89, 171, 0.02),
                0 12px 24px rgba(7, 89, 171, 0.04);
        }

        .table th {
            background: #f8faff;
            border: none;
            padding: 16px;
            font-weight: 700;
            color: #0457a6;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table td {
            padding: 16px;
            border: none;
            border-bottom: 1px solid rgba(0, 0, 0, 0.04);
            vertical-align: middle;
            font-size: 1rem;
            color: #444;
        }

        .table tr:last-child td {
            border-bottom: none;
        }

        .table tbody tr {
            transition: all 0.2s ease;
        }

        .table tbody tr:hover {
            background: rgba(0, 119, 255, 0.02);
            transform: translateY(-1px);
        }

        /* ===== CSS Variables ===== */
        :root {
            --blue-100: #e6f3ff;
            --blue-200: #b3d9ff;
            --blue-300: #80bfff;
            --blue-400: #4da6ff;
            --blue-500: #1a8cff;
            --blue-600: #0073e6;
            --blue-700: #0059b3;
            --blue-800: #004080;
            --blue-900: #002752;
        }

        /* ===== Badge Rank ===== */
        .badge-rank {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            font-weight: 700;
            color: #fff;
            font-size: 0.9rem;
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }

        tr:hover .badge-rank {
            transform: scale(1.1);
        }

        .badge-rank.rank-1 {
            background: linear-gradient(135deg, #ffc107, #ff9800);
            box-shadow: 0 4px 12px rgba(255, 193, 7, 0.3);
        }

        .badge-rank.rank-2 {
            background: linear-gradient(135deg, #6c757d, #495057);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.2);
        }

        .badge-rank.rank-3 {
            background: linear-gradient(135deg, #fd7e14, #d9534f);
            box-shadow: 0 4px 12px rgba(253, 126, 20, 0.2);
        }

        .badge-rank.rank-default {
            background: linear-gradient(135deg, var(--blue-300), var(--blue-200));
            box-shadow: 0 4px 12px rgba(128, 191, 255, 0.2);
        }

        .small-code {
            font-family: monospace;
            background: rgba(0, 0, 0, 0.02);
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 0.9rem;
            color: #666;
            letter-spacing: -0.5px;
        }

        /* ===== Hero Carousel ===== */
        .hero-carousel-img {
            max-height: 380px;
            object-fit: contain;
            border-radius: 16px;
        }

        #heroCarousel {
            padding: 20px 0;
        }

        /* ===== Feature Card ===== */
        .feature-card {
            background-color: #ffffff;
            border: 1px solid #e5e9f2;
            transition: all 0.3s ease-in-out;
            cursor: pointer;
        }

        .feature-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 25px rgba(0, 0, 0, 0.12);
            border-color: transparent;
        }

        .feature-card i {
            transition: transform 0.3s ease;
        }

        .feature-card:hover i {
            transform: scale(1.15) rotate(5deg);
        }

        .feature-card h4 {
            font-weight: 600;
            margin-top: 1rem;
        }

        /* ===== Scroll Down ===== */
        .scroll-down {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e3f0ff;
            color: #0077ff;
            animation: bounce 2s infinite;
        }

        @keyframes bounce {

            0%,
            20%,
            50%,
            80%,
            100% {
                transform: translateY(0);
            }

            40% {
                transform: translateY(-10px);
            }

            60% {
                transform: translateY(-5px);
            }
        }

        /* ===== Responsive ===== */
        @media (max-width: 991px) {
            .hero {
                text-align: center;
                padding-top: 70px;
            }

            .hero img {
                margin-top: 30px;
                max-height: 300px;
            }

            .hero p {
                margin-left: auto;
                margin-right: auto;
            }
        }

        @media (max-width: 767px) {
            #ranking {
                padding: 60px 0;
            }

            .table td,
            .table th {
                padding: 12px;
                font-size: 0.9rem;
            }

            .hero h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>

<body>
    <?php if (isset($_SESSION['logout_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show position-fixed top-0 start-50 translate-middle-x mt-4" style="z-index: 1050;" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= htmlspecialchars($_SESSION['logout_message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php unset($_SESSION['logout_message']);
    endif; ?>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="#">Desa Mbali Lendeiki</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#">Beranda</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#features">Fitur</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#perbandingan-kriteria">Hasil</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#kontak">Kontak</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php">Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6" data-aos="fade-right">
                    <h1>Sistem Pendukung Keputusan<br>Prioritas Program Desa</h1>
                    <p>Optimalkan pembangunan dan pemberdayaan desa dengan sistem pendukung keputusan yang akurat dan transparan
                        untuk kesejahteraan masyarakat Desa Mbali Lendeiki.</p>
                    <a href="#ranking" class="btn btn-mulai mb-3">Lihat Hasil Ranking</a>
                </div>
                <div class="col-lg-6 text-center" data-aos="fade-left">
                    <div id="heroCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="4000">
                        <div class="carousel-inner">
                            <div class="carousel-item active">
                                <img src="assets/img/hero/hero-1.jpeg" class="d-block mx-auto img-fluid hero-carousel-img" alt="Pembangunan Desa">
                            </div>
                            <div class="carousel-item">
                                <img src="assets/img/hero/hero-2.jpeg" class="d-block mx-auto img-fluid hero-carousel-img" alt="Perencanaan Pembangunan">
                            </div>
                            <div class="carousel-item">
                                <img src="assets/img/hero/hero-3.png" class="d-block mx-auto img-fluid hero-carousel-img" alt="Gotong Royong Desa">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 text-center">
                    <a href="#features"
                        class="scroll-down d-inline-flex align-items-center justify-content-center text-decoration-none">
                        <i class="fas fa-chevron-down"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Fitur Utama -->
    <section id="features" class="py-5" style="background-color: #f8fbff;">
        <div class="container">
            <div class="row text-center mb-5 py-5">
                <h2 class="fw-bold">Fitur Utama</h2>
                <p class="text-secondary">
                    Tiga fitur utama yang memudahkan Anda dalam mengelola prioritas penggunaan dana desa.
                </p>
            </div>

            <div class="row g-4">
                <!-- Analisis AHP -->
                <div class="col-md-4" data-aos="fade-up" data-aos-delay="100">
                    <div class="feature-card p-4 border rounded shadow-sm text-center">
                        <i class="fas fa-chart-line text-primary fs-1 mb-3"></i>
                        <h4>Analisis AHP</h4>
                        <p>Menggunakan metode Analytic Hierarchy Process untuk pengambilan keputusan yang akurat.</p>
                    </div>
                </div>

                <!-- Prioritas Program -->
                <div class="col-md-4" data-aos="fade-up" data-aos-delay="200">
                    <div class="feature-card p-4 border rounded shadow-sm text-center">
                        <i class="fas fa-tasks text-primary fs-1 mb-3"></i>
                        <h4>Prioritas Program</h4>
                        <p>Menentukan prioritas program pembangunan dan pemberdayaan desa berdasarkan kriteria terukur.</p>
                    </div>
                </div>

                <!-- Laporan Terperinci -->
                <div class="col-md-4" data-aos="fade-up" data-aos-delay="300">
                    <div class="feature-card p-4 border rounded shadow-sm text-center">
                        <i class="fas fa-chart-pie text-primary fs-1 mb-3"></i>
                        <h4>Laporan Terperinci</h4>
                        <p>Menghasilkan laporan detail untuk transparansi penggunaan dana desa yang lebih baik.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Perbandingan Kriteria -->
    <section id="perbandingan-kriteria" class="py-5 bg-white">
        <div class="container py-5">
            <div class="row text-center mb-5">
                <div class="col">
                    <h2 class="fw-bold">Hasil Perbandingan Kriteria</h2>
                    <p class="text-secondary">
                        Hasil perbandingan berpasangan antar kriteria menggunakan skala Saaty (Periode: <?= htmlspecialchars($nama_periode) ?>).
                    </p>
                </div>
            </div>
            <div class="row">
                <div class="col-lg-10 mx-auto">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <div class="accordion" id="accordionPerbandingan">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseKriteria" aria-expanded="true">
                                            <i class="fas fa-sitemap me-2"></i>
                                            <strong>Perbandingan Antar Kriteria</strong>
                                        </button>
                                    </h2>
                                    <div id="collapseKriteria" class="accordion-collapse collapse show" data-bs-parent="#accordionPerbandingan">
                                        <div class="accordion-body">
                                            <div class="table-responsive">
                                                <table class="table table-hover align-middle text-center">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Kriteria yang Lebih Penting</th>
                                                            <th>Relasi</th>
                                                            <th>Kriteria Lainnya</th>
                                                            <th>Tingkat Kepentingan</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php if (count($perbandingan_kriteria) > 0): ?>
                                                            <?php foreach ($perbandingan_kriteria as $row):
                                                                $nilai_db = (float) $row['nilai'];
                                                                if ($nilai_db <= 0) {
                                                                    continue;
                                                                }

                                                                if ($nilai_db >= 1) {
                                                                    $k_penting_kode = htmlspecialchars($row['kode1']);
                                                                    $k_penting_nama = htmlspecialchars($row['nama1']);
                                                                    $k_kurang_kode  = htmlspecialchars($row['kode2']);
                                                                    $k_kurang_nama  = htmlspecialchars($row['nama2']);
                                                                    $nilai_int      = (int) round($nilai_db);
                                                                } else {
                                                                    $k_penting_kode = htmlspecialchars($row['kode2']);
                                                                    $k_penting_nama = htmlspecialchars($row['nama2']);
                                                                    $k_kurang_kode  = htmlspecialchars($row['kode1']);
                                                                    $k_kurang_nama  = htmlspecialchars($row['nama1']);
                                                                    $nilai_int      = (int) round(1 / $nilai_db);
                                                                }

                                                                $relasi_teks = ($nilai_int === 1) ? 'sama penting dengan' : 'lebih penting dari';
                                                                $keterangan = $nilai_opsi[$nilai_int] ?? 'Nilai tidak valid';
                                                            ?>
                                                                <tr>
                                                                    <td>
                                                                        <span class="small-code"><?= $k_penting_kode ?></span>
                                                                        <strong class="ms-2 d-none d-md-inline"><?= $k_penting_nama ?></strong>
                                                                    </td>
                                                                    <td><em><?= $relasi_teks ?></em></td>
                                                                    <td>
                                                                        <span class="small-code"><?= $k_kurang_kode ?></span>
                                                                        <strong class="ms-2 d-none d-md-inline"><?= $k_kurang_nama ?></strong>
                                                                    </td>
                                                                    <td><?= $keterangan ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php else: ?>
                                                            <tr>
                                                                <td colspan="4" class="text-muted">
                                                                    Belum ada data perbandingan kriteria pada periode ini.
                                                                </td>
                                                            </tr>
                                                        <?php endif; ?>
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
        </div>
    </section>

    <!-- Bobot Kriteria -->
    <?php
    $bobot_ada = false;
    foreach ($kriteria_list as $k) {
        if ($k['bobot'] > 0) {
            $bobot_ada = true;
            break;
        }
    }
    ?>

    <?php if ($bobot_ada && count($kriteria_list) > 0): ?>
        <section class="py-5" style="background-color: #f8fbff;">
            <div class="container py-5">
                <div class="row text-center mb-5">
                    <h2 class="fw-bold">Bobot Kriteria</h2>
                    <p class="text-secondary">
                        Bobot prioritas masing-masing kriteria hasil perhitungan AHP.
                    </p>
                </div>
                <div class="row">
                    <div class="col-lg-8 mx-auto">
                        <div class="card shadow-sm border-0">
                            <div class="card-body p-4">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle text-center">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Kode</th>
                                                <th>Nama Kriteria</th>
                                                <th>Bobot</th>
                                                <th style="width: 35%;">Proporsi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $max_bobot = max(array_column($kriteria_list, 'bobot'));
                                            foreach ($kriteria_list as $k):
                                                $persen = round($k['bobot'] * 100, 2);
                                                $bar_persen = ($max_bobot > 0) ? ($k['bobot'] / $max_bobot) * 100 : 0;
                                            ?>
                                                <tr>
                                                    <td>
                                                        <span class="small-code">
                                                            <?= htmlspecialchars($k['kode']) ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-start">
                                                        <?= htmlspecialchars($k['nama']) ?>
                                                    </td>
                                                    <td>
                                                        <strong><?= number_format($k['bobot'], 4) ?></strong>
                                                        <small class="text-muted">(<?= $persen ?>%)</small>
                                                    </td>
                                                    <td>
                                                        <div class="progress" style="height: 10px;">
                                                            <div class="progress-bar bg-primary" style="width: <?= $bar_persen ?>%"></div>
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
        </section>
    <?php endif; ?>

    <!-- Hasil Ranking -->
    <section id="ranking" class="py-5 bg-white">
        <div class="container">
            <div class="row text-center py-5">
                <div class="col-md-12 d-flex flex-column align-items-center justify-content-center">
                    <h3 class="fw-bold mb-2">
                        Hasil Perankingan - <?= htmlspecialchars($nama_periode) ?>
                    </h3>
                    <p class="text-secondary mb-4">
                        Daftar program desa beserta nilai akhir dan peringkat berdasarkan metode AHP (Dipisahkan Berdasarkan Bidang).
                    </p>
                    <!-- Opsi Filter Tombol Bidang -->
                    <div class="btn-group btn-group-sm mb-3 shadow-sm" role="group" aria-label="Filter Bidang">
                        <button type="button" class="btn btn-outline-primary active" data-filter="semua">Semua Bidang</button>
                        <button type="button" class="btn btn-outline-primary" data-filter="pembangunan">Bidang 1 (Pembangunan)</button>
                        <button type="button" class="btn btn-outline-primary" data-filter="pemberdayaan">Bidang 2 (Pemberdayaan)</button>
                    </div>
                </div>
            </div>

            <?php if (empty($hasil_ranking)): ?>
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle me-2"></i>
                    Belum ada data perankingan untuk periode ini. Silakan hubungi admin desa.
                </div>
            <?php else: ?>
                <!-- Rekomendasi Utama per Bidang -->
                <?php
                $rekomendasi_bidang = [];
                foreach ($hasil_ranking as $hr) {
                    if ($hr['ranking_bidang'] == 1 && !isset($rekomendasi_bidang[$hr['bidang']])) {
                        $rekomendasi_bidang[$hr['bidang']] = $hr;
                    }
                }
                foreach ($rekomendasi_bidang as $bidang_key => $top_item):
                    $label_bidang_rek = ($bidang_key === 'pembangunan') ? 'Pembangunan' : 'Pemberdayaan';
                ?>
                <div class="alert alert-light border text-center mb-3 shadow-sm rekomendasi-bidang-item" data-bidang="<?= htmlspecialchars($bidang_key) ?>" data-aos="fade-up">
                    <i class="fas fa-trophy text-warning me-2"></i>
                    <strong>Rekomendasi Utama (<?= $label_bidang_rek ?>):</strong> Program <strong><?= htmlspecialchars($top_item['nama_program']) ?></strong>
                    (<?= htmlspecialchars($top_item['kode']) ?>) mendapat prioritas tertinggi dengan nilai
                    <strong><?= number_format($top_item['nilai_akhir'], 4) ?></strong>
                    dan direkomendasikan sebagai prioritas utama penerima dana desa.
                </div>
                <?php endforeach; ?>

                <div class="table-responsive" data-aos="fade-up" data-aos-delay="100">
                    <table class="table table-hover align-middle" id="tabelRankingPublik">
                        <thead class="table-light">
                            <tr>
                                <th style="width:90px;" class="text-center">Ranking</th>
                                <th>Bidang</th>
                                <th>Kode</th>
                                <th>Nama Program</th>
                                <th style="width:140px;" class="text-center">Nilai Akhir</th>
                                <th style="width:25%;">Proporsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ($hasil_ranking as $r):
                                $is_pembangunan = ($r['bidang'] === 'pembangunan');
                                $badge_bidang_class = $is_pembangunan ? 'bg-primary' : 'bg-success';
                                $nama_bidang = $is_pembangunan ? 'Pembangunan' : 'Pemberdayaan';

                                $rankNum = (int) $r['ranking_bidang'];
                                if ($rankNum == 1)      $badgeClass = 'rank-1';
                                elseif ($rankNum == 2)  $badgeClass = 'rank-2';
                                elseif ($rankNum == 3)  $badgeClass = 'rank-3';
                                else                    $badgeClass = 'rank-default';

                                // Hitung persentase proporsi relatif maksimal
                                $max_nilai = 1;
                                foreach ($hasil_ranking as $hr) {
                                    if ($hr['bidang'] === $r['bidang'] && $hr['ranking_bidang'] == 1) {
                                        $max_nilai = $hr['nilai_akhir'];
                                        break;
                                    }
                                }
                                $persen = ($max_nilai > 0) ? ($r['nilai_akhir'] / $max_nilai) * 100 : 0;
                            ?>
                                <tr data-bidang="<?= htmlspecialchars($r['bidang']) ?>">
                                    <td class="text-center">
                                        <span class="badge-rank <?= $badgeClass ?>">
                                            #<?= $rankNum ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $badge_bidang_class ?>"><?= $nama_bidang ?></span>
                                    </td>
                                    <td>
                                        <span class="small-code">
                                            <?= htmlspecialchars($r['kode']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($r['nama_program']) ?>
                                    </td>
                                    <td class="text-center">
                                        <strong><?= number_format($r['nilai_akhir'], 4) ?></strong>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="progress flex-grow-1 me-2" style="height: 10px;">
                                                <div class="progress-bar bg-primary" style="width: <?= $persen ?>%"></div>
                                            </div>
                                            <small class="text-muted"><?= number_format($persen, 1) ?>%</small>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Kontak -->
    <section id="kontak" class="py-5" style="background-color: #f8fbff;">
        <div class="container">
            <h2 class="text-center mb-5 py-5 fw-bold" data-aos="fade-up">Hubungi Kami</h2>
            <div class="row g-4 justify-content-center">
                <div class="col-md-6" data-aos="fade-right">
                    <div class="card h-100 border-0 shadow">
                        <div class="card-body p-4">
                            <h4 class="card-title mb-4">
                                <i class="fas fa-map-marker-alt text-primary me-2"></i>
                                Lokasi Kantor
                            </h4>
                            <div class="ratio ratio-16x9 mb-4">
                                <iframe
                                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3056.520751252905!2d122.65861577378686!3d-10.820645420282498!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2c511f6f2b70dab3%3A0xd6d336b9e3c2b570!2sKantor%20Desa%20Mbali%20Lendeiki!5e1!3m2!1sen!2sid!4v1758380206620!5m2!1sen!2sid"
                                    width="600"
                                    height="450"
                                    style="border:0;"
                                    allowfullscreen=""
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade">
                                </iframe>
                            </div>
                            <ul class="list-unstyled mb-0">
                                <li class="mb-3">
                                    <i class="fas fa-map-marker-alt text-primary me-2"></i>
                                    Jl. Mbali Lendeiki, Kec. Ndao Nuse, Kab. Rote Ndao
                                </li>
                                <li class="mb-3">
                                    <i class="fas fa-phone text-primary me-2"></i>
                                    (0123) 456-7890
                                </li>
                                <li class="mb-3">
                                    <i class="fas fa-envelope text-primary me-2"></i>
                                    info@desambalilendeiki.go.id
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="col-md-6" data-aos="fade-left">
                    <div class="card h-100 border-0 shadow">
                        <div class="card-body p-4">
                            <h4 class="card-title mb-4">
                                <i class="fas fa-paper-plane text-primary me-2"></i>
                                Kirim Pesan / Pengaduan
                            </h4>
                            <?php if (isset($_SESSION['contact_success'])): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <?= htmlspecialchars($_SESSION['contact_success']) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                                <?php unset($_SESSION['contact_success']); ?>
                            <?php endif; ?>
                            <?php if (isset($_SESSION['contact_error'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-circle me-2"></i>
                                    <?= htmlspecialchars($_SESSION['contact_error']) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                                <?php unset($_SESSION['contact_error']); ?>
                            <?php endif; ?>

                            <form action="contact_submit.php" method="POST">
                                <div class="mb-3">
                                    <label for="nama" class="form-label">Nama Lengkap</label>
                                    <input type="text" class="form-control" id="nama" name="nama" required>
                                </div>
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                                <div class="mb-3">
                                    <label for="nama_dusun" class="form-label">Dusun</label>
                                    <select class="form-select" id="nama_dusun" name="nama_dusun" required>
                                        <option value="">-- Pilih Dusun --</option>
                                        <?php
                                        $dusunList = ['Dusun Lendeiki', 'Dusun Darapadoa', 'Dusun Daramakei', 'Dusun Rae Hiu'];
                                        foreach ($dusunList as $dusun): ?>
                                            <option value="<?= htmlspecialchars($dusun) ?>"><?= htmlspecialchars($dusun) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="subjek" class="form-label">Subjek</label>
                                    <input type="text" class="form-control" id="subjek" name="subjek" required>
                                    <small class="text-muted">Contoh: Pengaduan Jalan Rusak, Usulan Pembangunan, dll.</small>
                                </div>
                                <div class="mb-3">
                                    <label for="pesan" class="form-label">Pesan</label>
                                    <textarea class="form-control" id="pesan" name="pesan" rows="4" required></textarea>
                                    <small class="text-muted">Jelaskan secara detail pesan atau pengaduan Anda agar dapat ditindaklanjuti oleh pihak desa.</small>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-paper-plane me-2"></i>
                                    Kirim Pesan
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-dark text-white text-center py-4">
        <small>&copy; <?= date('Y') ?> Desa Mbali Lendeiki. All rights reserved.</small>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js" integrity="sha512-A7AYk1fGKX6S2SsHywmPkrnzTZHrgiVT7GcQkLGDe2ev0aWb8zejytzS8wjo7PGEXKqJOrjQ4oORtnimIRZBtw==" crossorigin="anonymous"></script>
    <script>
        AOS.init({
            duration: 1000,
            once: true
        });

        // Script Interaktif Filter Bidang pada Tabel Perankingan Publik
        document.addEventListener('DOMContentLoaded', function() {
            const filterButtons = document.querySelectorAll('#ranking .btn-group button');
            const rankingRows = document.querySelectorAll('#tabelRankingPublik tbody tr');
            const rekomendasiItems = document.querySelectorAll('#ranking .rekomendasi-bidang-item');

            filterButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Update tombol aktif
                    filterButtons.forEach(btn => btn.classList.remove('active'));
                    this.classList.add('active');

                    const filterValue = this.getAttribute('data-filter');

                    rankingRows.forEach(row => {
                        const rowBidang = row.getAttribute('data-bidang');
                        if (filterValue === 'semua' || rowBidang === filterValue) {
                            row.style.display = '';
                        } else {
                            row.style.display = 'none';
                        }
                    });

                    rekomendasiItems.forEach(item => {
                        const itemBidang = item.getAttribute('data-bidang');
                        if (filterValue === 'semua' || itemBidang === filterValue) {
                            item.style.display = '';
                        } else {
                            item.style.display = 'none';
                        }
                    });
                });
            });
        });

        // Auto-dismiss alert logout setelah 3 detik
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert-dismissible');
            alerts.forEach(function(alert) {
                var bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                bsAlert.close();
            });
        }, 3000);

        // Scrollspy - aktifkan navbar sesuai section yang terlihat
        (function() {
            const sections = [{
                    id: 'hero',
                    el: document.querySelector('.hero')
                },
                {
                    id: 'features',
                    el: document.getElementById('features')
                },
                {
                    id: 'perbandingan-kriteria',
                    el: document.getElementById('perbandingan-kriteria')
                },
                {
                    id: 'ranking',
                    el: document.getElementById('ranking')
                },
                {
                    id: 'kontak',
                    el: document.getElementById('kontak')
                }
            ];

            const navLinks = document.querySelectorAll('.navbar-nav .nav-link');

            const linkMap = {};
            navLinks.forEach(function(link) {
                const href = link.getAttribute('href');
                if (href === '#') linkMap['hero'] = link;
                else if (href.startsWith('#')) linkMap[href.substring(1)] = link;
            });

            function setActive(sectionId) {
                navLinks.forEach(function(l) {
                    l.classList.remove('active');
                });
                var mapId = (sectionId === 'ranking') ? 'perbandingan-kriteria' : sectionId;
                if (linkMap[mapId]) linkMap[mapId].classList.add('active');
            }

            window.addEventListener('scroll', function() {
                var scrollPos = window.scrollY + 120;
                var current = 'hero';

                for (var i = sections.length - 1; i >= 0; i--) {
                    if (sections[i].el && sections[i].el.offsetTop <= scrollPos) {
                        current = sections[i].id;
                        break;
                    }
                }

                setActive(current);
            });
        })();
    </script>
</body>

</html>