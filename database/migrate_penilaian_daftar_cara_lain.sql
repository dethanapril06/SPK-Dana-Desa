ALTER TABLE `sub_kriteria`
  MODIFY `tipe_input` ENUM(
    'langsung',
    'daftar',
    'rasio_konstanta',
    'rasio_data',
    'rasio_pekerjaan',
    'rasio_sasaran',
    'biaya_per_penerima'
  ) NOT NULL DEFAULT 'langsung'
  COMMENT 'Jenis input nilai sub kriteria';

CREATE TABLE IF NOT EXISTS `penilaian_cara_lain` (
  `id` int NOT NULL AUTO_INCREMENT,
  `penilaian_id` int NOT NULL,
  `urutan` int NOT NULL,
  `deskripsi` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_penilaian_cara_lain_urutan` (`penilaian_id`, `urutan`),
  CONSTRAINT `penilaian_cara_lain_ibfk_1`
    FOREIGN KEY (`penilaian_id`) REFERENCES `penilaian_alternatif` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
