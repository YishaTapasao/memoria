<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

$sender_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'send';

    // ─── CLEAR CHAT (SOFT DELETE) ─────────────────────────────────────────
    if ($action === 'clear_chat') {
        $friend_id = (int)($_POST['friend_id'] ?? 0);
        
        if ($friend_id) {
            // Upsert the clear marker for this user and this specific direct chat
            $pdo->prepare("
                INSERT INTO chat_clears (user_id, target_id, chat_type, cleared_at) 
                VALUES (?, ?, 'direct', CURRENT_TIMESTAMP) 
                ON DUPLICATE KEY UPDATE cleared_at = CURRENT_TIMESTAMP
            ")->execute([$sender_id, $friend_id]);
        }
        
        header("Location: ../utilities/messages.php?msg=cleared");
        exit;
    }

    // ─── UNSEND MESSAGE & AUTO-REVOKE VAULT ACCESS ────────────────────────
    if ($action === 'unsend') {
        $msg_id = (int)($_POST['message_id'] ?? 0);

        if ($msg_id) {
            // Verify ownership and get message details
            $stmt = $pdo->prepare("SELECT receiver_id, message FROM messages WHERE id = ? AND sender_id = ?");
            $stmt->execute([$msg_id, $sender_id]);
            $msgData = $stmt->fetch();

            if ($msgData) {
                $receiver_id = (int)$msgData['receiver_id'];
                $msgText     = $msgData['message'];

                // Detect if this message was a Vault Share
                if (preg_match('/^📤 VAULT_SHARE:(\d+):/', $msgText, $matches)) {
                    $vault_id = (int)$matches[1];
                    
                    // Revoke the friend's access to this vault
                    $pdo->prepare("DELETE FROM vault_shares WHERE vault_id = ? AND user_id = ?")
                        ->execute([$vault_id, $receiver_id]);
                }

                // Permanently delete the message for both users
                $pdo->prepare("DELETE FROM messages WHERE id = ?")->execute([$msg_id]);

                header("Location: ../utilities/messages.php?friend_id={$receiver_id}&msg=unsent");
                exit;
            }
        }
        
        header("Location: ../utilities/messages.php?err=invalid");
        exit;
    }

    // ─── SEND MESSAGE ─────────────────────────────────────────────────────
    if ($action === 'send') {
        $receiver_id = (int)($_POST['receiver_id'] ?? 0);
        $message     = trim($_POST['message'] ?? '');

        // Validate inputs
        if (!$receiver_id || empty($message)) {
            header("Location: ../utilities/messages.php?err=invalid");
            exit;
        }

        // Cap message length to prevent abuse
        if (mb_strlen($message) > 1000) {
            header("Location: ../utilities/messages.php?friend_id={$receiver_id}&err=too_long");
            exit;
        }

        // Prevent messaging yourself
        if ($receiver_id === $sender_id) {
            header("Location: ../utilities/messages.php?err=self_msg");
            exit;
        }

        // Security: only friends can message each other
        $check = $pdo->prepare("
            SELECT id FROM friendships
            WHERE status = 'accepted'
              AND (
                (user_id = ? AND friend_id = ?) OR
                (user_id = ? AND friend_id = ?)
              )
        ");
        $check->execute([$sender_id, $receiver_id, $receiver_id, $sender_id]);

        if (!$check->fetch()) {
            header("Location: ../utilities/messages.php?err=denied");
            exit;
        }

        $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message, is_read) VALUES (?, ?, ?, 0)")
            ->execute([$sender_id, $receiver_id, $message]);

        header("Location: ../utilities/messages.php?friend_id={$receiver_id}");
        exit;
    }
}

// Fallback
header("Location: ../utilities/messages.php");
exit;