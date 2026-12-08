CREATE DATABASE IF NOT EXISTS db_spk_dana_desa;
USE db_spk_dana_desa;

-- ============================================
-- TABEL USERS
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) DEFAULT NULL,
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Insert default admin user (password: admin123)
INSERT INTO users (username, password, nama_lengkap, role) VALUES 
('admin', '$2y$10$UMm.1YKMM1DDxkQqMZ5LyOsZJsOMsv4VtoVhFJvUtOaaju5hqASki', 'Administrator', 'admin');

-- ============================================
-- TABEL KRITERIA
-- ============================================
CREATE TABLE IF NOT EXISTS kriteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(10) NOT NULL UNIQUE COMMENT 'C1, C2, C3...',
    nama VARCHAR(100) NOT NULL,
    keterangan TEXT DEFAULT NULL,
    bobot DECIMAL(10,6) DEFAULT 0 COMMENT 'Bobot hasil perhitungan AHP',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- TABEL SUB KRITERIA
-- ============================================
CREATE TABLE IF NOT EXISTS sub_kriteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kriteria_id INT NOT NULL,
    kode VARCHAR(10) NOT NULL UNIQUE COMMENT 'SC1, SC2...',
    nama VARCHAR(100) NOT NULL,
    bobot DECIMAL(10,6) DEFAULT 0 COMMENT 'Bobot lokal hasil AHP pairwise',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL SKALA SUB KRITERIA
-- Setiap sub kriteria punya skala penilaian masing-masing
-- ============================================
CREATE TABLE IF NOT EXISTS skala_sub_kriteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sub_kriteria_id INT NOT NULL,
    nama VARCHAR(50) NOT NULL COMMENT 'Sangat Rendah, Rendah, Cukup, Tinggi, Sangat Tinggi, dll',
    keterangan TEXT DEFAULT NULL COMMENT 'Penjelasan range / deskripsi skala',
    nilai DECIMAL(10,4) NOT NULL COMMENT 'Bobot numerik skala',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sub_kriteria_id) REFERENCES sub_kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL ALTERNATIF (Program Pembangunan Desa)
-- ============================================
CREATE TABLE IF NOT EXISTS alternatif (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(10) NOT NULL UNIQUE COMMENT 'A1, A2...',
    nama_program VARCHAR(150) NOT NULL COMMENT 'Nama program pembangunan desa',
    keterangan TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- TABEL PERBANDINGAN KRITERIA (Pairwise Comparison)
-- Matriks segitiga atas: kriteria_id_1 < kriteria_id_2
-- Nilai > 1 berarti kriteria_1 lebih penting dari kriteria_2
-- Nilai < 1 (1/n) berarti kriteria_2 lebih penting
-- ============================================
CREATE TABLE IF NOT EXISTS perbandingan_kriteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kriteria_id_1 INT NOT NULL,
    kriteria_id_2 INT NOT NULL,
    nilai DECIMAL(10,4) NOT NULL COMMENT 'Skala Saaty 1/9 - 9',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_pair (kriteria_id_1, kriteria_id_2),
    FOREIGN KEY (kriteria_id_1) REFERENCES kriteria(id) ON DELETE CASCADE,
    FOREIGN KEY (kriteria_id_2) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL PERBANDINGAN SUB KRITERIA (Pairwise Comparison)
-- Per grup kriteria, sub_kriteria_id_1 < sub_kriteria_id_2
-- ============================================
CREATE TABLE IF NOT EXISTS perbandingan_sub_kriteria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kriteria_id INT NOT NULL COMMENT 'Grup sub-kriteria milik kriteria mana',
    sub_kriteria_id_1 INT NOT NULL,
    sub_kriteria_id_2 INT NOT NULL,
    nilai DECIMAL(10,4) NOT NULL COMMENT 'Skala Saaty 1/9 - 9',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_pair (kriteria_id, sub_kriteria_id_1, sub_kriteria_id_2),
    FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE,
    FOREIGN KEY (sub_kriteria_id_1) REFERENCES sub_kriteria(id) ON DELETE CASCADE,
    FOREIGN KEY (sub_kriteria_id_2) REFERENCES sub_kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL PENILAIAN ALTERNATIF
-- Setiap desa dinilai per sub-kriteria dengan memilih skala
-- ============================================
CREATE TABLE IF NOT EXISTS penilaian_alternatif (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alternatif_id INT NOT NULL,
    sub_kriteria_id INT NOT NULL,
    skala_id INT NOT NULL COMMENT 'Skala yang dipilih untuk penilaian',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_penilaian (alternatif_id, sub_kriteria_id),
    FOREIGN KEY (alternatif_id) REFERENCES alternatif(id) ON DELETE CASCADE,
    FOREIGN KEY (sub_kriteria_id) REFERENCES sub_kriteria(id) ON DELETE CASCADE,
    FOREIGN KEY (skala_id) REFERENCES skala_sub_kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL HASIL PERHITUNGAN
-- ============================================
CREATE TABLE IF NOT EXISTS hasil (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alternatif_id INT NOT NULL,
    nilai_akhir DECIMAL(10,6) NOT NULL DEFAULT 0,
    ranking INT NOT NULL DEFAULT 0,
    periode VARCHAR(20) DEFAULT NULL COMMENT 'Periode perhitungan, misal: 2026-01',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (alternatif_id) REFERENCES alternatif(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- TABEL PESAN & PENGADUAN
-- ============================================
CREATE TABLE IF NOT EXISTS pesan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    nama_dusun VARCHAR(100) NOT NULL,
    subjek VARCHAR(200) NOT NULL,
    pesan TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
