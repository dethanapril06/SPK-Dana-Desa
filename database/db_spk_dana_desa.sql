-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Waktu pembuatan: 05 Bulan Mei 2026 pada 04.39
-- Versi server: 8.0.30
-- Versi PHP: 8.3.27

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_spk_dana_desa`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `alternatif`
--

CREATE TABLE `alternatif` (
  `id` int NOT NULL,
  `periode_id` int NOT NULL COMMENT 'Scope periode untuk alternatif ini',
  `kode` varchar(10) NOT NULL COMMENT 'A1, A2...',
  `nama_program` varchar(150) NOT NULL COMMENT 'Nama program pembangunan desa',
  `keterangan` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `alternatif`
--

INSERT INTO `alternatif` (`id`, `periode_id`, `kode`, `nama_program`, `keterangan`, `created_at`, `updated_at`) VALUES
(2, 4, 'A1', 'Pembangunan Jalan Dusun', '', '2026-05-05 00:25:58', '2026-05-05 00:25:58'),
(3, 4, 'A2', 'Pembangunan Balai Rakyat', '', '2026-05-05 00:26:10', '2026-05-05 00:26:10'),
(4, 4, 'A3', 'Penyediaan Kendaraan Pengangkut Sampah', '', '2026-05-05 00:26:25', '2026-05-05 00:26:25');

-- --------------------------------------------------------

--
-- Struktur dari tabel `hasil`
--

CREATE TABLE `hasil` (
  `id` int NOT NULL,
  `periode_id` int NOT NULL COMMENT 'Scope periode untuk hasil ranking ini',
  `alternatif_id` int NOT NULL,
  `nilai_akhir` decimal(10,6) NOT NULL DEFAULT '0.000000',
  `ranking` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `hasil`
--

INSERT INTO `hasil` (`id`, `periode_id`, `alternatif_id`, `nilai_akhir`, `ranking`, `created_at`) VALUES
(4, 4, 2, 0.410472, 1, '2026-05-05 00:33:17'),
(5, 4, 4, 0.351920, 2, '2026-05-05 00:33:17'),
(6, 4, 3, 0.237608, 3, '2026-05-05 00:33:17');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kriteria`
--

CREATE TABLE `kriteria` (
  `id` int NOT NULL,
  `periode_id` int NOT NULL COMMENT 'Scope periode untuk kriteria ini',
  `kode` varchar(10) NOT NULL COMMENT 'C1, C2, C3...',
  `nama` varchar(100) NOT NULL,
  `keterangan` text,
  `bobot` decimal(10,6) DEFAULT '0.000000' COMMENT 'Bobot hasil perhitungan AHP',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kriteria`
--

INSERT INTO `kriteria` (`id`, `periode_id`, `kode`, `nama`, `keterangan`, `bobot`, `created_at`, `updated_at`) VALUES
(1, 4, 'C1', 'Kebutuhan', '', 0.750000, '2026-05-04 23:57:20', '2026-05-05 00:26:45'),
(2, 4, 'C2', 'Manfaat', '', 0.250000, '2026-05-05 00:13:53', '2026-05-05 00:26:45');

-- --------------------------------------------------------

--
-- Struktur dari tabel `penilaian_alternatif`
--

CREATE TABLE `penilaian_alternatif` (
  `id` int NOT NULL,
  `periode_id` int NOT NULL COMMENT 'Scope periode untuk penilaian ini',
  `alternatif_id` int NOT NULL,
  `sub_kriteria_id` int NOT NULL,
  `skala_id` int NOT NULL COMMENT 'Skala yang dipilih untuk penilaian',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `penilaian_alternatif`
--

INSERT INTO `penilaian_alternatif` (`id`, `periode_id`, `alternatif_id`, `sub_kriteria_id`, `skala_id`, `created_at`, `updated_at`) VALUES
(1, 4, 2, 2, 4, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(2, 4, 2, 3, 10, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(3, 4, 2, 4, 12, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(4, 4, 2, 5, 20, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(5, 4, 2, 6, 23, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(6, 4, 2, 7, 28, '2026-05-05 00:29:47', '2026-05-05 00:29:47'),
(7, 4, 3, 2, 2, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(8, 4, 3, 3, 7, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(9, 4, 3, 4, 12, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(10, 4, 3, 5, 18, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(11, 4, 3, 6, 23, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(12, 4, 3, 7, 27, '2026-05-05 00:30:16', '2026-05-05 00:30:16'),
(13, 4, 4, 2, 3, '2026-05-05 00:30:43', '2026-05-05 00:30:43'),
(14, 4, 4, 3, 10, '2026-05-05 00:30:43', '2026-05-05 00:30:43'),
(15, 4, 4, 4, 12, '2026-05-05 00:30:43', '2026-05-05 00:30:43'),
(16, 4, 4, 5, 19, '2026-05-05 00:30:43', '2026-05-05 00:30:43'),
(17, 4, 4, 6, 24, '2026-05-05 00:30:43', '2026-05-05 00:30:43'),
(18, 4, 4, 7, 27, '2026-05-05 00:30:43', '2026-05-05 00:30:43');

-- --------------------------------------------------------

--
-- Struktur dari tabel `perbandingan_kriteria`
--

CREATE TABLE `perbandingan_kriteria` (
  `id` int NOT NULL,
  `periode_id` int NOT NULL COMMENT 'Scope periode untuk matriks AHP ini',
  `kriteria_id_1` int NOT NULL,
  `kriteria_id_2` int NOT NULL,
  `nilai` decimal(10,4) NOT NULL COMMENT 'Skala Saaty 1/9 - 9',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `perbandingan_kriteria`
--

INSERT INTO `perbandingan_kriteria` (`id`, `periode_id`, `kriteria_id_1`, `kriteria_id_2`, `nilai`, `created_at`, `updated_at`) VALUES
(1, 4, 1, 2, 3.0000, '2026-05-05 00:26:45', '2026-05-05 00:26:45');

-- --------------------------------------------------------

--
-- Struktur dari tabel `perbandingan_sub_kriteria`
--

CREATE TABLE `perbandingan_sub_kriteria` (
  `id` int NOT NULL,
  `kriteria_id` int NOT NULL COMMENT 'Grup sub-kriteria milik kriteria mana',
  `sub_kriteria_id_1` int NOT NULL,
  `sub_kriteria_id_2` int NOT NULL,
  `nilai` decimal(10,4) NOT NULL COMMENT 'Skala Saaty 1/9 - 9',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `perbandingan_sub_kriteria`
--

INSERT INTO `perbandingan_sub_kriteria` (`id`, `kriteria_id`, `sub_kriteria_id_1`, `sub_kriteria_id_2`, `nilai`, `created_at`, `updated_at`) VALUES
(7, 1, 2, 3, 3.0000, '2026-05-05 00:28:44', '2026-05-05 00:28:44'),
(8, 1, 2, 4, 3.0000, '2026-05-05 00:28:44', '2026-05-05 00:28:44'),
(9, 1, 3, 4, 2.0000, '2026-05-05 00:28:44', '2026-05-05 00:28:44'),
(10, 2, 5, 6, 2.0000, '2026-05-05 00:29:01', '2026-05-05 00:29:01'),
(11, 2, 5, 7, 2.0000, '2026-05-05 00:29:01', '2026-05-05 00:29:01'),
(12, 2, 6, 7, 2.0000, '2026-05-05 00:29:01', '2026-05-05 00:29:01');

-- --------------------------------------------------------

--
-- Struktur dari tabel `periode`
--

CREATE TABLE `periode` (
  `id` int NOT NULL,
  `nama` varchar(100) NOT NULL COMMENT 'Misal: Periode Tahun 2025',
  `tahun` year NOT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Hanya 1 periode aktif di satu waktu',
  `keterangan` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `periode`
--

INSERT INTO `periode` (`id`, `nama`, `tahun`, `tanggal_mulai`, `tanggal_selesai`, `is_active`, `keterangan`, `created_at`, `updated_at`) VALUES
(4, 'Periode 2026', '2026', '2026-01-01', '2026-12-31', 1, 'Periode Tahun 2026', '2026-05-04 05:35:27', '2026-05-05 00:13:35');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pesan`
--

CREATE TABLE `pesan` (
  `id` int NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `nama_dusun` varchar(100) NOT NULL,
  `subjek` varchar(200) NOT NULL,
  `pesan` text NOT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `skala_sub_kriteria`
--

CREATE TABLE `skala_sub_kriteria` (
  `id` int NOT NULL,
  `sub_kriteria_id` int NOT NULL,
  `nama` varchar(50) NOT NULL COMMENT 'Sangat Rendah, Rendah, Cukup, Tinggi, Sangat Tinggi, dll',
  `keterangan` text COMMENT 'Penjelasan range / deskripsi skala',
  `nilai` decimal(10,4) NOT NULL COMMENT 'Bobot numerik skala',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `skala_sub_kriteria`
--

INSERT INTO `skala_sub_kriteria` (`id`, `sub_kriteria_id`, `nama`, `keterangan`, `nilai`, `created_at`, `updated_at`) VALUES
(1, 2, 'Sangat Rendah', '', 1.0000, '2026-05-05 00:18:31', '2026-05-05 00:18:31'),
(2, 2, 'Rendah', '', 2.0000, '2026-05-05 00:19:16', '2026-05-05 00:19:16'),
(3, 2, 'Cukup', '', 3.0000, '2026-05-05 00:19:28', '2026-05-05 00:19:28'),
(4, 2, 'Tinggi', '', 4.0000, '2026-05-05 00:19:40', '2026-05-05 00:19:40'),
(5, 2, 'Sangat Tinggi', '', 5.0000, '2026-05-05 00:19:52', '2026-05-05 00:19:52'),
(6, 3, '<10', '', 1.0000, '2026-05-05 00:20:52', '2026-05-05 00:20:52'),
(7, 3, '>10 & <100', '', 2.0000, '2026-05-05 00:21:06', '2026-05-05 00:21:06'),
(8, 3, '>100 & <300', '', 3.0000, '2026-05-05 00:21:19', '2026-05-05 00:21:19'),
(9, 3, '>300 & <500', '', 4.0000, '2026-05-05 00:21:31', '2026-05-05 00:21:31'),
(10, 3, '>500', '', 5.0000, '2026-05-05 00:21:43', '2026-05-05 00:21:43'),
(11, 4, 'Sangat Rendah', '', 1.0000, '2026-05-05 00:22:06', '2026-05-05 00:22:06'),
(12, 4, 'Rendah', '', 2.0000, '2026-05-05 00:22:14', '2026-05-05 00:22:14'),
(13, 4, 'Cukup', '', 3.0000, '2026-05-05 00:22:23', '2026-05-05 00:22:23'),
(14, 4, 'Tinggi', '', 4.0000, '2026-05-05 00:22:34', '2026-05-05 00:22:34'),
(15, 4, 'Sangat Tinggi', '', 5.0000, '2026-05-05 00:22:45', '2026-05-05 00:22:45'),
(16, 5, 'Sangat Rendah', '', 1.0000, '2026-05-05 00:23:08', '2026-05-05 00:23:08'),
(17, 5, 'Rendah', '', 2.0000, '2026-05-05 00:23:15', '2026-05-05 00:23:15'),
(18, 5, 'Cukup', '', 3.0000, '2026-05-05 00:23:29', '2026-05-05 00:23:29'),
(19, 5, 'Tinggi', '', 4.0000, '2026-05-05 00:23:37', '2026-05-05 00:23:37'),
(20, 5, 'Sangat Tinggi', '', 5.0000, '2026-05-05 00:23:47', '2026-05-05 00:23:47'),
(21, 6, 'Sangat Rendah', '', 1.0000, '2026-05-05 00:24:05', '2026-05-05 00:24:05'),
(22, 6, 'Rendah', '', 2.0000, '2026-05-05 00:24:12', '2026-05-05 00:24:12'),
(23, 6, 'Cukup', '', 3.0000, '2026-05-05 00:24:18', '2026-05-05 00:24:18'),
(24, 6, 'Tinggi', '', 4.0000, '2026-05-05 00:24:27', '2026-05-05 00:24:27'),
(25, 6, 'Sangat Tinggi', '', 5.0000, '2026-05-05 00:24:39', '2026-05-05 00:24:39'),
(26, 7, 'Sangat Rendah', '', 1.0000, '2026-05-05 00:24:54', '2026-05-05 00:24:54'),
(27, 7, 'Rendah', '', 2.0000, '2026-05-05 00:25:02', '2026-05-05 00:25:02'),
(28, 7, 'Cukup', '', 3.0000, '2026-05-05 00:25:08', '2026-05-05 00:25:08'),
(29, 7, 'Tinggi', '', 4.0000, '2026-05-05 00:25:19', '2026-05-05 00:25:19'),
(30, 7, 'Sangat Tinggi', '', 5.0000, '2026-05-05 00:25:27', '2026-05-05 00:25:27');

-- --------------------------------------------------------

--
-- Struktur dari tabel `sub_kriteria`
--

CREATE TABLE `sub_kriteria` (
  `id` int NOT NULL,
  `kriteria_id` int NOT NULL,
  `kode` varchar(10) NOT NULL COMMENT 'SC1, SC2...',
  `nama` varchar(100) NOT NULL,
  `bobot` decimal(10,6) DEFAULT '0.000000' COMMENT 'Bobot lokal hasil AHP pairwise',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `sub_kriteria`
--

INSERT INTO `sub_kriteria` (`id`, `kriteria_id`, `kode`, `nama`, `bobot`, `created_at`, `updated_at`) VALUES
(2, 1, 'S1C1', 'Tingkat Permasalahan', 0.588889, '2026-05-05 00:15:52', '2026-05-05 00:28:44'),
(3, 1, 'S2C1', 'Jumlah Warga Terdampak', 0.251852, '2026-05-05 00:16:26', '2026-05-05 00:28:44'),
(4, 1, 'S3C1', 'Ketersediaan Fasilitas', 0.159259, '2026-05-05 00:16:43', '2026-05-05 00:28:44'),
(5, 2, 'S1C2', 'Dampak Kesejahteraan', 0.490476, '2026-05-05 00:17:31', '2026-05-05 00:29:01'),
(6, 2, 'S2C2', 'Dampak Ekonomi', 0.311905, '2026-05-05 00:17:49', '2026-05-05 00:29:01'),
(7, 2, 'S3C2', 'Mencakup Bagi Kelompok Rentan', 0.197619, '2026-05-05 00:18:10', '2026-05-05 00:29:01');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) DEFAULT NULL,
  `role` enum('admin','kepala_desa') DEFAULT 'admin',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `nama_lengkap`, `role`, `created_at`) VALUES
(1, 'admin', '$2y$10$8dK4pqCKkYRzHRRZQJevn.UOhyBGRai2ra9HYSXCZK7Eu1opONqlm', 'Administrator', 'admin', '2026-02-13 08:36:15'),
(2, 'kepala_desa', '$2y$10$8dK4pqCKkYRzHRRZQJevn.UOhyBGRai2ra9HYSXCZK7Eu1opONqlm', 'Kepala Desa', 'kepala_desa', '2026-02-13 08:36:15');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `alternatif`
--
ALTER TABLE `alternatif`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_kode_periode` (`kode`,`periode_id`),
  ADD KEY `periode_id` (`periode_id`);

--
-- Indeks untuk tabel `hasil`
--
ALTER TABLE `hasil`
  ADD PRIMARY KEY (`id`),
  ADD KEY `alternatif_id` (`alternatif_id`),
  ADD KEY `periode_id` (`periode_id`);

--
-- Indeks untuk tabel `kriteria`
--
ALTER TABLE `kriteria`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_kode_periode` (`kode`,`periode_id`),
  ADD KEY `periode_id` (`periode_id`);

--
-- Indeks untuk tabel `penilaian_alternatif`
--
ALTER TABLE `penilaian_alternatif`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_penilaian_periode` (`alternatif_id`,`sub_kriteria_id`,`periode_id`),
  ADD KEY `sub_kriteria_id` (`sub_kriteria_id`),
  ADD KEY `skala_id` (`skala_id`),
  ADD KEY `periode_id` (`periode_id`);

--
-- Indeks untuk tabel `perbandingan_kriteria`
--
ALTER TABLE `perbandingan_kriteria`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_pair_periode` (`kriteria_id_1`,`kriteria_id_2`,`periode_id`),
  ADD KEY `kriteria_id_2` (`kriteria_id_2`),
  ADD KEY `periode_id` (`periode_id`);

--
-- Indeks untuk tabel `perbandingan_sub_kriteria`
--
ALTER TABLE `perbandingan_sub_kriteria`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_pair` (`kriteria_id`,`sub_kriteria_id_1`,`sub_kriteria_id_2`),
  ADD KEY `sub_kriteria_id_1` (`sub_kriteria_id_1`),
  ADD KEY `sub_kriteria_id_2` (`sub_kriteria_id_2`);

--
-- Indeks untuk tabel `periode`
--
ALTER TABLE `periode`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `pesan`
--
ALTER TABLE `pesan`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `skala_sub_kriteria`
--
ALTER TABLE `skala_sub_kriteria`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sub_kriteria_id` (`sub_kriteria_id`);

--
-- Indeks untuk tabel `sub_kriteria`
--
ALTER TABLE `sub_kriteria`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_kode_kriteria` (`kode`,`kriteria_id`),
  ADD KEY `kriteria_id` (`kriteria_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `alternatif`
--
ALTER TABLE `alternatif`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `hasil`
--
ALTER TABLE `hasil`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `kriteria`
--
ALTER TABLE `kriteria`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `penilaian_alternatif`
--
ALTER TABLE `penilaian_alternatif`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT untuk tabel `perbandingan_kriteria`
--
ALTER TABLE `perbandingan_kriteria`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `perbandingan_sub_kriteria`
--
ALTER TABLE `perbandingan_sub_kriteria`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT untuk tabel `periode`
--
ALTER TABLE `periode`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `pesan`
--
ALTER TABLE `pesan`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `skala_sub_kriteria`
--
ALTER TABLE `skala_sub_kriteria`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- AUTO_INCREMENT untuk tabel `sub_kriteria`
--
ALTER TABLE `sub_kriteria`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `alternatif`
--
ALTER TABLE `alternatif`
  ADD CONSTRAINT `alternatif_ibfk_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `hasil`
--
ALTER TABLE `hasil`
  ADD CONSTRAINT `hasil_ibfk_1` FOREIGN KEY (`alternatif_id`) REFERENCES `alternatif` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `hasil_ibfk_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kriteria`
--
ALTER TABLE `kriteria`
  ADD CONSTRAINT `kriteria_ibfk_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `penilaian_alternatif`
--
ALTER TABLE `penilaian_alternatif`
  ADD CONSTRAINT `penilaian_alternatif_ibfk_1` FOREIGN KEY (`alternatif_id`) REFERENCES `alternatif` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `penilaian_alternatif_ibfk_2` FOREIGN KEY (`sub_kriteria_id`) REFERENCES `sub_kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `penilaian_alternatif_ibfk_3` FOREIGN KEY (`skala_id`) REFERENCES `skala_sub_kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `penilaian_alternatif_ibfk_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `perbandingan_kriteria`
--
ALTER TABLE `perbandingan_kriteria`
  ADD CONSTRAINT `perbandingan_kriteria_ibfk_1` FOREIGN KEY (`kriteria_id_1`) REFERENCES `kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `perbandingan_kriteria_ibfk_2` FOREIGN KEY (`kriteria_id_2`) REFERENCES `kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `perbandingan_kriteria_ibfk_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `perbandingan_sub_kriteria`
--
ALTER TABLE `perbandingan_sub_kriteria`
  ADD CONSTRAINT `perbandingan_sub_kriteria_ibfk_1` FOREIGN KEY (`kriteria_id`) REFERENCES `kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `perbandingan_sub_kriteria_ibfk_2` FOREIGN KEY (`sub_kriteria_id_1`) REFERENCES `sub_kriteria` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `perbandingan_sub_kriteria_ibfk_3` FOREIGN KEY (`sub_kriteria_id_2`) REFERENCES `sub_kriteria` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `skala_sub_kriteria`
--
ALTER TABLE `skala_sub_kriteria`
  ADD CONSTRAINT `skala_sub_kriteria_ibfk_1` FOREIGN KEY (`sub_kriteria_id`) REFERENCES `sub_kriteria` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `sub_kriteria`
--
ALTER TABLE `sub_kriteria`
  ADD CONSTRAINT `sub_kriteria_ibfk_1` FOREIGN KEY (`kriteria_id`) REFERENCES `kriteria` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
