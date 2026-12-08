<?php

function kepala_desa_periode(PDO $pdo): ?array
{
    $selectedValue = $_SESSION['kepala_desa_periode_id'] ?? null;
    $selectedId = is_scalar($selectedValue) ? filter_var($selectedValue, FILTER_VALIDATE_INT) : false;
    if ($selectedId && $selectedId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM periode WHERE id = ? LIMIT 1');
        $stmt->execute([$selectedId]);
        $periode = $stmt->fetch();
        if ($periode) {
            return $periode;
        }
        unset($_SESSION['kepala_desa_periode_id']);
    }

    $periode = $pdo->query('SELECT * FROM periode WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
    if (!$periode) {
        $periode = $pdo->query('SELECT * FROM periode ORDER BY tahun DESC, nama DESC, id DESC LIMIT 1')->fetch();
    }

    if ($periode) {
        $_SESSION['kepala_desa_periode_id'] = (int)$periode['id'];
    }

    return $periode ?: null;
}

function kepala_desa_pilih_periode(PDO $pdo, int $periodeId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM periode WHERE id = ? LIMIT 1');
    $stmt->execute([$periodeId]);
    if (!$stmt->fetchColumn()) {
        return false;
    }

    $_SESSION['kepala_desa_periode_id'] = $periodeId;
    return true;
}
