<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

$owner_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['share_vault'])) {

    $vault_id  = (int)($_POST['vault_id']  ?? 0);
    $friend_id = (int)($_POST['friend_id'] ?? 0);

    if (!$vault_id || !$friend_id) {
        header("Location: ../utilities/my_vaults.php?err=invalid");
        exit;
    }

    // Prevent sharing with yourself
    if ($friend_id === $owner_id) {
        header("Location: ../utilities/my_vaults.php?err=self_share");
        exit;
    }

    // Security: confirm YOU own this vault
    $stmt = $pdo->prepare("SELECT id FROM vaults WHERE id = ? AND user_id = ?");
    $stmt->execute([$vault_id, $owner_id]);

    if (!$stmt->fetch()) {
        header("Location: ../utilities/my_vaults.php?err=denied");
        exit;
    }

    // Confirm friend_id is actually a friend (accepted friendship)
    $fcheck = $pdo->prepare("
        SELECT id FROM friendships
        WHERE status = 'accepted'
          AND (
            (user_id = ? AND friend_id = ?) OR
            (user_id = ? AND friend_id = ?)
          )
    ");
    $fcheck->execute([$owner_id, $friend_id, $friend_id, $owner_id]);

    if (!$fcheck->fetch()) {
        header("Location: ../utilities/my_vaults.php?err=not_friend");
        exit;
    }

    // Grant access — INSERT IGNORE prevents duplicate shares
    $pdo->prepare("INSERT IGNORE INTO vault_shares (vault_id, user_id) VALUES (?, ?)")
        ->execute([$vault_id, $friend_id]);

    // Notify the friend
    $msg = htmlspecialchars($_SESSION['username']) . ' shared a vault with you!';
    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
        ->execute([$friend_id, $owner_id, $msg]);

    header("Location: ../utilities/my_vaults.php?msg=shared");
    exit;
}

// Fallback — nothing matched
header("Location: ../utilities/my_vaults.php");
exit;