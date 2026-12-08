<?php
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../config/database.php';
requireRole('admin');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $cek = $pdo->prepare("SELECT id FROM periode WHERE id = ? LIMIT 1");
    $cek->execute([$id]);
    if ($cek->fetchColumn()) {
        try {
            $pdo->beginTransaction();
            $pdo->exec("UPDATE periode SET is_active = 0");
            $stmt = $pdo->prepare("UPDATE periode SET is_active = 1 WHERE id = ?");
            $stmt->execute([$id]);
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}

header('Location: ' . BASE_URL . 'admin/dashboard.php');
exit;