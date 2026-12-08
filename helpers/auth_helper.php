<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }
}

function requireRole(string $role) {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        $label = $role === 'admin' ? 'Admin' : ($role === 'kepala_desa' ? 'Kepala Desa' : $role);
        exit('Akses ditolak. Halaman ini hanya untuk ' . $label . '.');
    }
}

function redirectIfLoggedIn() {
    if (isLoggedIn()) {
        $role = $_SESSION['role'] ?? '';

        if ($role === 'admin') {
            header("Location: " . BASE_URL . "admin/dashboard.php");
            exit;
        } else if ($role === 'kepala_desa') {
            header("Location: " . BASE_URL . "kepala-desa/dashboard.php");
            exit;
        } else {
            header("Location: " . BASE_URL . "index.php");
            exit;
        }
    }
}
?>
