<?php
// group_logic.php — Place in user/core/group_logic.php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid    = $_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ─── CREATE GROUP ─────────────────────────────────────────────────────────────
if ($action === 'create_group') {
    $name       = mb_substr(trim($_POST['name'] ?? ''), 0, 80);
    $member_ids = array_filter(array_map('intval', explode(',', $_POST['member_ids'] ?? '')));

    if (empty($name)) {
        header("Location: ../utilities/friends.php?msg=invalid");
        exit;
    }

    // Create group
    $pdo->prepare("INSERT INTO group_chats (name, created_by) VALUES (?, ?)")
        ->execute([$name, $uid]);
    $gid = (int)$pdo->lastInsertId();

    // Add creator as member
    $pdo->prepare("INSERT INTO group_members (group_id, user_id) VALUES (?, ?)")
        ->execute([$gid, $uid]);

    // Add selected friends (only accepted friends)
    foreach ($member_ids as $mid) {
        if ($mid === $uid) continue;
        $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)) AND status='accepted'");
        $fc->execute([$uid,$mid,$mid,$uid]);
        if ($fc->fetch()) {
            $pdo->prepare("INSERT IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)")
                ->execute([$gid, $mid]);
        }
    }

    // System message — NULL sender_id marks it as a system message
    $pdo->prepare("INSERT INTO group_messages (group_id, sender_id, message) VALUES (?, NULL, ?)")
        ->execute([$gid, $_SESSION['username'].' created the group.']);

    header("Location: ../utilities/group_chat.php?id={$gid}&msg=created");
    exit;
}

// ─── SEND GROUP MESSAGE ───────────────────────────────────────────────────────
if ($action === 'send_message') {
    $gid     = (int)($_POST['group_id'] ?? 0);
    $message = mb_substr(trim($_POST['message'] ?? ''), 0, 1000);

    if (!$gid || empty($message)) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=invalid");
        exit;
    }

    // Must be an ACTIVE member (left_at IS NULL)
    $mem = $pdo->prepare("SELECT id FROM group_members WHERE group_id=? AND user_id=? AND left_at IS NULL");
    $mem->execute([$gid, $uid]);
    if (!$mem->fetch()) {
        header("Location: ../utilities/friends.php?msg=denied");
        exit;
    }

    $pdo->prepare("INSERT INTO group_messages (group_id, sender_id, message) VALUES (?,?,?)")
        ->execute([$gid, $uid, $message]);

    header("Location: ../utilities/group_chat.php?id={$gid}");
    exit;
}

// ─── UNSEND MESSAGE & AUTO-REVOKE VAULT ACCESS ──────────────────────────────
if ($action === 'unsend_message') {
    $msg_id = (int)($_POST['message_id'] ?? 0);
    $gid    = (int)($_POST['group_id']   ?? 0);

    if ($msg_id && $gid) {
        $stmt = $pdo->prepare("SELECT message FROM group_messages WHERE id = ? AND sender_id = ? AND group_id = ?");
        $stmt->execute([$msg_id, $uid, $gid]);
        $msgData = $stmt->fetch();

        if ($msgData) {
            $msgText = $msgData['message'];

            if (preg_match('/^📤 VAULT_SHARE:(\d+):/', $msgText, $matches)) {
                $vault_id = (int)$matches[1];
                $pdo->prepare("DELETE FROM group_vault_shares WHERE vault_id = ? AND group_id = ?")
                    ->execute([$vault_id, $gid]);
            }

            $pdo->prepare("DELETE FROM group_messages WHERE id = ?")->execute([$msg_id]);

            header("Location: ../utilities/group_chat.php?id={$gid}&msg=unsent");
            exit;
        }
    }

    header("Location: ../utilities/group_chat.php?id={$gid}&err=invalid");
    exit;
}

// ─── ADD MEMBER (FRIENDS ONLY) ────────────────────────────────────────────────
if ($action === 'add_member') {
    $gid      = (int)($_POST['group_id'] ?? 0);
    $username = trim($_POST['username']  ?? '');

    if (!$gid || empty($username)) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=invalid");
        exit;
    }

    // Must be an active member to add someone
    $mem = $pdo->prepare("SELECT id FROM group_members WHERE group_id=? AND user_id=? AND left_at IS NULL");
    $mem->execute([$gid, $uid]);
    if (!$mem->fetch()) {
        header("Location: ../utilities/friends.php");
        exit;
    }

    $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
    $fu->execute([$username]);
    $new_uid = $fu->fetchColumn();
    if (!$new_uid) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=notfound");
        exit;
    }

    // Verify friendship before adding
    $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)) AND status='accepted'");
    $fc->execute([$uid, $new_uid, $new_uid, $uid]);
    if (!$fc->fetch()) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=not_friends");
        exit;
    }

    // Re-join if left previously, otherwise insert
    $pdo->prepare("INSERT INTO group_members (group_id, user_id, left_at) VALUES (?, ?, NULL) ON DUPLICATE KEY UPDATE left_at = NULL")
        ->execute([$gid, $new_uid]);

    // System message — NULL sender_id
    $pdo->prepare("INSERT INTO group_messages (group_id, sender_id, message) VALUES (?, NULL, ?)")
        ->execute([$gid, $_SESSION['username'].' added @'.$username.' to the group.']);

    header("Location: ../utilities/group_chat.php?id={$gid}&msg=added");
    exit;
}

// ─── LEAVE GROUP ─────────────────────────────────────────────────────────────
if ($action === 'leave') {
    $gid = (int)($_GET['id'] ?? 0);
    if (!$gid) { header("Location: ../utilities/friends.php"); exit; }

    $pdo->prepare("UPDATE group_members SET left_at = CURRENT_TIMESTAMP WHERE group_id=? AND user_id=?")
        ->execute([$gid, $uid]);

    // System message — NULL sender_id
    $pdo->prepare("INSERT INTO group_messages (group_id, sender_id, message) VALUES (?, NULL, ?)")
        ->execute([$gid, $_SESSION['username'].' left the group.']);

    header("Location: ../utilities/friends.php?msg=left");
    exit;
}

// ─── CLEAR CHAT HISTORY (SOFT DELETE) ─────────────────────────────────────────
if ($action === 'clear_chat') {
    $gid = (int)($_POST['group_id'] ?? 0);

    // Must have left the group first
    $mem = $pdo->prepare("SELECT left_at FROM group_members WHERE group_id=? AND user_id=?");
    $mem->execute([$gid, $uid]);
    $member_data = $mem->fetch();

    if (!$member_data || $member_data['left_at'] === null) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=not_left");
        exit;
    }

    $pdo->prepare("INSERT INTO chat_clears (user_id, target_id, chat_type, cleared_at) VALUES (?, ?, 'group', CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE cleared_at = CURRENT_TIMESTAMP")
        ->execute([$uid, $gid]);

    header("Location: ../utilities/group_chat.php?msg=cleared");
    exit;
}

// ─── SHARE VAULT TO GROUP ─────────────────────────────────────────────────────
if ($action === 'share_vault') {
    $gid  = (int)($_POST['group_id'] ?? 0);
    $v_id = (int)($_POST['vault_id'] ?? 0);

    if (!$gid || !$v_id) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=invalid");
        exit;
    }

    // Must be active member
    $mem = $pdo->prepare("SELECT id FROM group_members WHERE group_id=? AND user_id=? AND left_at IS NULL");
    $mem->execute([$gid, $uid]);
    if (!$mem->fetch()) {
        header("Location: ../utilities/friends.php");
        exit;
    }

    // Must own vault
    $own = $pdo->prepare("SELECT title FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id, $uid]);
    $vault = $own->fetch();
    if (!$vault) {
        header("Location: ../utilities/group_chat.php?id={$gid}&err=denied");
        exit;
    }

    try {
        $pdo->prepare("INSERT IGNORE INTO group_vault_shares (vault_id, group_id, shared_by) VALUES (?,?,?)")
            ->execute([$v_id, $gid, $uid]);
    } catch (PDOException $e) {}

    $msg = "📤 VAULT_SHARE:{$v_id}:{$vault['title']}";
    $pdo->prepare("INSERT INTO group_messages (group_id, sender_id, message) VALUES (?,?,?)")
        ->execute([$gid, $uid, $msg]);

    header("Location: ../utilities/group_chat.php?id={$gid}&msg=vault_shared");
    exit;
}

header("Location: ../utilities/friends.php");
exit;