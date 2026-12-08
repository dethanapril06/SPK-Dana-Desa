<?php
session_start();
require_once 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php#kontak");
    exit;
}

$nama = trim($_POST['nama'] ?? '');
$email = trim($_POST['email'] ?? '');
$nama_dusun = trim($_POST['nama_dusun'] ?? '');
$subjek = trim($_POST['subjek'] ?? '');
$pesan = trim($_POST['pesan'] ?? '');

// Validasi
if (empty($nama) || empty($email) || empty($nama_dusun) || empty($subjek) || empty($pesan)) {
    $_SESSION['contact_error'] = 'Semua kolom wajib diisi.';
    header("Location: index.php#kontak");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['contact_error'] = 'Format email tidak valid.';
    header("Location: index.php#kontak");
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO pesan (nama, email, nama_dusun, subjek, pesan) VALUES (:nama, :email, :nama_dusun, :subjek, :pesan)");
    $stmt->execute([
        'nama' => $nama,
        'email' => $email,
        'nama_dusun' => $nama_dusun,
        'subjek' => $subjek,
        'pesan' => $pesan,
    ]);

    $_SESSION['contact_success'] = 'Pesan Anda berhasil dikirim! Terima kasih.';
} catch (PDOException $e) {
    $_SESSION['contact_error'] = 'Gagal mengirim pesan. Silakan coba lagi nanti.';
}

header("Location: index.php#kontak");
exit;
