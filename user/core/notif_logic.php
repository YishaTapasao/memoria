<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$action  = $_REQUEST['action'] ?? '';

// ─── MARK ALL AS READ ─────────────────────────────────────────────────────────
if ($action === 'mark_all_read' || isset($_POST['mark_read'])) {
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")
        ->execute([$user_id]);
    // Redirect back to wherever the user came from, not always dashboard
    $back = $_SERVER['HTTP_REFERER'] ?? '../dashboard.php';
    header("Location: {$back}");
    exit;
}

// ─── MARK SINGLE NOTIFICATION AS READ ────────────────────────────────────────
if ($action === 'mark_one') {
    $notif_id = (int)($_GET['id'] ?? 0);
    if ($notif_id) {
        // Scoped to current user — prevents marking other users' notifications
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([$notif_id, $user_id]);
    }
    $back = $_SERVER['HTTP_REFERER'] ?? '../dashboard.php';
    header("Location: {$back}");
    exit;
}

// Fallback
header("Location: ../dashboard.php");
exit;