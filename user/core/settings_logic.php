<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

$uid    = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';
$id     = (int)($_GET['id'] ?? 0);

if (!$id) {
    header("Location: ../profile.php?tab=trash");
    exit;
}

// ─── RESTORE ─────────────────────────────────────────────────────────────────
if ($action === 'restore') {
    $pdo->prepare("UPDATE vaults SET is_archived = 0 WHERE id = ? AND user_id = ?")
        ->execute([$id, $uid]);
    header("Location: ../profile.php?tab=trash&msg=restored");
    exit;

// ─── PURGE (Permanent Delete) ─────────────────────────────────────────────────
} elseif ($action === 'purge') {

    // Ownership check before any file ops
    $own = $pdo->prepare("SELECT cover_path FROM vaults WHERE id = ? AND user_id = ?");
    $own->execute([$id, $uid]);
    $vault = $own->fetch();

    if (!$vault) {
        header("Location: ../profile.php?tab=trash&err=denied");
        exit;
    }

    // Delete physical gallery files
    $f_stmt = $pdo->prepare("SELECT file_path FROM vault_files WHERE vault_id = ?");
    $f_stmt->execute([$id]);
    foreach ($f_stmt->fetchAll() as $f) {
        $path = '../../' . $f['file_path'];
        if (file_exists($path)) unlink($path);
    }

    // Delete cover photo
    if (!empty($vault['cover_path'])) {
        $cpath = '../../' . $vault['cover_path'];
        if (file_exists($cpath)) unlink($cpath);
    }

    // DB cascade (FK ON DELETE CASCADE) handles vault_files & vault_shares
    $pdo->prepare("DELETE FROM vaults WHERE id = ? AND user_id = ?")
        ->execute([$id, $uid]);

    header("Location: ../profile.php?tab=trash&msg=purged");
    exit;
}

// Fallback
header("Location: ../profile.php?tab=trash");
exit;