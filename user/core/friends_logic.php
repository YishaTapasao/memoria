<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$action  = $_REQUEST['action'] ?? '';

// ─── SEND REQUEST ─────────────────────────────────────────────────────────────
if ($action === 'send') {
    $target_user = trim($_POST['friend_username'] ?? '');

    if (empty($target_user)) {
        header("Location: ../utilities/friends.php?msg=invalid");
        exit;
    }

    // Block sending to yourself
    if (strtolower($target_user) === strtolower($_SESSION['username'])) {
        header("Location: ../utilities/friends.php?msg=self");
        exit;
    }

    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$target_user]);
    $target_id = $stmt->fetchColumn();

    if (!$target_id) {
        header("Location: ../utilities/friends.php?msg=notfound");
        exit;
    }

    // Check for existing relationship in either direction
    $check = $pdo->prepare("
        SELECT status FROM friendships
        WHERE (user_id = ? AND friend_id = ?)
           OR (user_id = ? AND friend_id = ?)
    ");
    $check->execute([$user_id, $target_id, $target_id, $user_id]);
    $existing = $check->fetch();

    if ($existing) {
        header("Location: ../utilities/friends.php?msg=exists");
        exit;
    }

    $pdo->prepare("INSERT INTO friendships (user_id, friend_id, status) VALUES (?, ?, 'pending')")
        ->execute([$user_id, $target_id]);

    // Notify the target user of the friend request
    $msg = htmlspecialchars($_SESSION['username']) . ' sent you a friend request!';
    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
        ->execute([$target_id, $user_id, $msg]);

    header("Location: ../utilities/friends.php?msg=sent");
    exit;

// ─── ACCEPT REQUEST ───────────────────────────────────────────────────────────
} elseif ($action === 'accept') {
    $friendship_id = (int)($_GET['id'] ?? 0);

    if (!$friendship_id) {
        header("Location: ../utilities/friends.php");
        exit;
    }

    // Only the recipient (friend_id) can accept — prevents bypass
    $pdo->prepare("UPDATE friendships SET status = 'accepted' WHERE id = ? AND friend_id = ?")
        ->execute([$friendship_id, $user_id]);

    // Notify the sender that their request was accepted
    $req = $pdo->prepare("SELECT user_id FROM friendships WHERE id = ?");
    $req->execute([$friendship_id]);
    $sender_id = $req->fetchColumn();

    if ($sender_id) {
        $msg = htmlspecialchars($_SESSION['username']) . ' accepted your friend request!';
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
            ->execute([$sender_id, $user_id, $msg]);
    }

    header("Location: ../utilities/friends.php?msg=accepted");
    exit;

// ─── REMOVE / DECLINE ─────────────────────────────────────────────────────────
} elseif ($action === 'remove') {
    $friendship_id = (int)($_GET['id'] ?? 0);

    if (!$friendship_id) {
        header("Location: ../utilities/friends.php");
        exit;
    }

    // Only the two parties involved can remove the friendship
    $pdo->prepare("DELETE FROM friendships WHERE id = ? AND (user_id = ? OR friend_id = ?)")
        ->execute([$friendship_id, $user_id, $user_id]);

    header("Location: ../utilities/friends.php?msg=removed");
    exit;
}

// Fallback
header("Location: ../utilities/friends.php");
exit;