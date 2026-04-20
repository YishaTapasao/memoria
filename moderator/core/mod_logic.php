<?php
session_start();
require '../../includes/db.php';

// ── SECURITY CHECK: MODERATORS & ADMINS ONLY ──
if (!isset($_SESSION['user_id'])) { 
    header("Location: ../../login.php"); 
    exit; 
}

$uid = $_SESSION['user_id'];
$chk = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$chk->execute([$uid]);
$my_role = $chk->fetchColumn();

if (!in_array($my_role, ['moderator', 'admin'])) { 
    header("Location: ../../user/dashboard.php"); 
    exit; 
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. DISMISS REPORT (Updates status to 'dismissed')
    if ($action === 'dismiss_report') {
        $report_id = (int)$_POST['report_id'];
        $pdo->prepare("UPDATE reports SET status = 'dismissed' WHERE id = ?")->execute([$report_id]);
        header("Location: ../reports.php?msg=dismissed"); 
        exit;
    }

    // 2. TAKEDOWN VAULT (Forces visibility to 'private')
    if ($action === 'takedown_vault') {
        $report_id = (int)$_POST['report_id'];
        $vault_id  = (int)$_POST['vault_id'];
        
        // Find owner for notification
        $v_owner = $pdo->prepare("SELECT user_id FROM vaults WHERE id = ?");
        $v_owner->execute([$vault_id]);
        $owner_id = $v_owner->fetchColumn();

        // Update vault and report status
        $pdo->prepare("UPDATE vaults SET visibility = 'private' WHERE id = ?")->execute([$vault_id]);
        $pdo->prepare("UPDATE reports SET status = 'reviewed' WHERE id = ?")->execute([$report_id]);
        
        // Log the moderation action
        $pdo->prepare("INSERT INTO mod_logs (mod_id, target_vault_id, action_taken, reason) VALUES (?, ?, ?, ?)")
            ->execute([$uid, $vault_id, 'Force Private', 'Vault reported for community violation.']);

        // 🔔 Notify the user
        $msg = "System Warning: One of your capsules was forced to Private status by a Moderator due to a report violation.";
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
            ->execute([$owner_id, $uid, $msg]);
            
        header("Location: ../reports.php?msg=takedown"); 
        exit;
    }

    // 3. MUTE USER (Changes account_status to 'muted')
    if ($action === 'mute_user') {
        $target_user_id = (int)$_POST['user_id'];
        
        // Safety: Prevent muting Admins
        $t_chk = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $t_chk->execute([$target_user_id]);
        if ($t_chk->fetchColumn() === 'admin') {
            header("Location: ../reports.php?err=cannot_mute_admin"); 
            exit;
        }

        $pdo->prepare("UPDATE users SET account_status = 'muted' WHERE id = ?")->execute([$target_user_id]);
        
        $pdo->prepare("INSERT INTO mod_logs (mod_id, target_user_id, action_taken, reason) VALUES (?, ?, ?, ?)")
            ->execute([$uid, $target_user_id, 'Muted', 'User muted due to report violations.']);

        // 🔔 Notify the user
        $msg = "System Warning: Your account has been MUTED by a Moderator. You can no longer post public capsules.";
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
            ->execute([$target_user_id, $uid, $msg]);
            
        header("Location: ../reports.php?msg=muted"); 
        exit;
    }

    // 4. ESCALATE TO ADMIN (Sets escalated_for_ban flag)
    if ($action === 'escalate_user') {
        $target_user_id = (int)$_POST['user_id'];
        
        $pdo->prepare("UPDATE users SET escalated_for_ban = 1 WHERE id = ?")->execute([$target_user_id]);
        
        $pdo->prepare("INSERT INTO mod_logs (mod_id, target_user_id, action_taken, reason) VALUES (?, ?, ?, ?)")
            ->execute([$uid, $target_user_id, 'Escalated', 'Mod requested Admin to review for permanent ban.']);
            
        header("Location: ../reports.php?msg=escalated"); 
        exit;
    }
    
    // 5. RESOLVE USER CONCERN (Support Tickets)
    if ($action === 'resolve_concern') {
        $ticket_id = (int)$_POST['ticket_id'];
        
        $t_owner = $pdo->prepare("SELECT user_id FROM support_tickets WHERE id = ?");
        $t_owner->execute([$ticket_id]);
        $owner_id = $t_owner->fetchColumn();

        $pdo->prepare("UPDATE support_tickets SET status = 'resolved' WHERE id = ?")->execute([$ticket_id]);

        // 🔔 Notify the user
        $msg = "Support Update: A Moderator has successfully resolved your recent concern/ticket.";
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?, ?, ?)")
            ->execute([$owner_id, $uid, $msg]);

        header("Location: ../concerns.php?msg=resolved"); 
        exit;
    }
}

header("Location: ../dashboard.php"); 
exit;