<?php
session_start();
require '../../includes/db.php';

// ── SECURITY CHECK: STRICTLY ADMIN ONLY ──
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
$uid = $_SESSION['user_id'];
$chk = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$chk->execute([$uid]);
if ($chk->fetchColumn() !== 'admin') { header("Location: ../../user/dashboard.php"); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $target_id = (int)($_POST['target_id'] ?? 0);

    if (!$target_id || $target_id === $uid) {
        header("Location: ../manage_users.php?err=invalid_target"); exit;
    }

    // 1. FULL UPDATE (From Manage Users Modal)
    if ($action === 'update_user') {
        $new_role   = in_array($_POST['role'], ['user','moderator','admin']) ? $_POST['role'] : 'user';
        $new_tier   = in_array($_POST['tier'], ['standard','pro','ultra']) ? $_POST['tier'] : 'standard';
        $new_status = in_array($_POST['status'], ['active','muted','banned']) ? $_POST['status'] : 'active';

        // Get old data so we know exactly WHAT changed
        $old_stmt = $pdo->prepare("SELECT role, subscription_tier, account_status FROM users WHERE id = ?");
        $old_stmt->execute([$target_id]);
        $old = $old_stmt->fetch();

        $escalated_clear = "";
        if (isset($_POST['clear_escalation']) && $_POST['clear_escalation'] == '1') {
            $escalated_clear = ", escalated_for_ban = 0";
        }

        $stmt = $pdo->prepare("UPDATE users SET role = ?, subscription_tier = ?, account_status = ? {$escalated_clear} WHERE id = ?");
        $stmt->execute([$new_role, $new_tier, $new_status, $target_id]);

        // 🔔 SEND SYSTEM NOTIFICATIONS TO THE USER
        if ($old['subscription_tier'] !== $new_tier) {
            $msg = "System Notice: Your plan has been updated to " . ucfirst($new_tier) . "!";
            $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")->execute([$target_id, $uid, $msg]);
        }
        if ($old['account_status'] !== $new_status) {
            $msg = "System Notice: Your account status is now " . ucfirst($new_status) . ".";
            $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")->execute([$target_id, $uid, $msg]);
        }
        if ($old['role'] !== $new_role) {
            $msg = "System Notice: Your system role was changed to " . ucfirst($new_role) . " by the Admin.";
            $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")->execute([$target_id, $uid, $msg]);
        }

        header("Location: ../manage_users.php?msg=user_updated"); exit;
    }
    
    // 2. QUICK BAN (From Escalated Users Panel)
    if ($action === 'quick_ban') {
        $pdo->prepare("UPDATE users SET account_status = 'banned', escalated_for_ban = 0 WHERE id = ?")->execute([$target_id]);
        
        // 🔔 They can't login anyway, but let's record it just in case they get unbanned
        $msg = "System Alert: Your account was permanently BANNED by an Administrator.";
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")->execute([$target_id, $uid, $msg]);

        header("Location: ../escalated_users.php?msg=banned"); exit;
    }
    
    // 3. DISMISS ESCALATION (From Escalated Users Panel)
    if ($action === 'dismiss_escalation') {
        $pdo->prepare("UPDATE users SET escalated_for_ban = 0 WHERE id = ?")->execute([$target_id]);
        header("Location: ../escalated_users.php?msg=dismissed"); exit;
    }
}

header("Location: ../manage_users.php"); exit;