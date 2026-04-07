<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }

$user_id = $_SESSION['user_id'];
$action  = $_REQUEST['action'] ?? '';

// Vault limits per tier (UPDATED: 10 for Standard, 50 for Pro)
$tier_limits = ['standard'=>10, 'pro'=>50, 'ultra'=>PHP_INT_MAX];

// Vault Size Limits (Bytes)
$tier_size_limits = [
    'standard' => 50 * 1024 * 1024,   // 50 MB
    'pro'      => 250 * 1024 * 1024,  // 250 MB
    'ultra'    => 1024 * 1024 * 1024  // 1 GB
];

// Allowed file types
$allowed_types = [
    'image/jpeg','image/png','image/gif','image/webp',
    'video/mp4','video/quicktime','video/webm',
    'audio/mpeg','audio/wav','audio/ogg',
    'application/pdf','text/plain'
];

function is_allowed_file(string $tmp, string $name, array $types): bool {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmp);
    $ext   = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $blocked = ['php','php3','php4','php5','phtml','phar','exe','sh','bat','js'];
    if (in_array($ext, $blocked)) return false;
    return in_array($mime, $types);
}

// ─── CREATE ──────────────────────────────────────────────────────────────────
if ($action === 'create') {

    // Fetch tier AND account status
    $u = $pdo->prepare("SELECT subscription_tier, account_status FROM users WHERE id=?");
    $u->execute([$user_id]);
    $u_data = $u->fetch();
    $tier   = $u_data['subscription_tier'] ?? 'standard';
    $status = $u_data['account_status'] ?? 'active';
    $limit  = $tier_limits[$tier] ?? 10;

    // Check Vault Count Limit
    $vc = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");
    $vc->execute([$user_id]);
    if ((int)$vc->fetchColumn() >= $limit) {
        header("Location: ../utilities/vault_form.php?err=limit_reached&tier=".urlencode($tier));
        exit;
    }

    // Check Total Upload Size Limit
    $max_vault_size = $tier_size_limits[$tier] ?? $tier_size_limits['standard'];
    $total_uploaded_size = 0;
    if (!empty($_FILES['cover_photo']['size'])) {
        $total_uploaded_size += $_FILES['cover_photo']['size'];
    }
    if (!empty($_FILES['vault_files']['size'][0])) {
        $total_uploaded_size += array_sum($_FILES['vault_files']['size']);
    }
    if ($total_uploaded_size > $max_vault_size) {
        header("Location: ../utilities/vault_form.php?err=size_limit");
        exit;
    }

    $title       = trim($_POST['title']       ?? '');
    $mood        = trim($_POST['mood']        ?? 'Happy');
    $story       = trim($_POST['story']       ?? '');
    $unlock_date = trim($_POST['unlock_date'] ?? '');
    $raw_vis     = $_POST['visibility'] ?? 'private';
    $visibility  = in_array($raw_vis, ['private','public','friends']) ? $raw_vis : 'private';
    $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
    $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;

    // MODERATOR PROTECTION: Block muted users from posting publicly
    if ($status === 'muted' && $visibility !== 'private') {
        header("Location: ../utilities/vault_form.php?err=muted"); 
        exit;
    }

    if (empty($title) || empty($unlock_date)) {
        header("Location: ../utilities/vault_form.php?err=missing_fields"); exit;
    }
    if (strtotime($unlock_date) <= time()) {
        header("Location: ../utilities/vault_form.php?err=past_date"); exit;
    }

    // Cover photo
    $cover_path = null;
    if (!empty($_FILES['cover_photo']['name']) && $_FILES['cover_photo']['error'] === UPLOAD_ERR_OK) {
        if (is_allowed_file($_FILES['cover_photo']['tmp_name'], $_FILES['cover_photo']['name'], $allowed_types)) {
            $cn   = time().'_'.bin2hex(random_bytes(4)).'_cover_'.basename($_FILES['cover_photo']['name']);
            $dest = 'uploads/'.$cn;
            if (move_uploaded_file($_FILES['cover_photo']['tmp_name'], '../../'.$dest))
                $cover_path = $dest;
        }
    }

    $ins = $pdo->prepare("INSERT INTO vaults (user_id,title,mood,story,cover_path,unlock_date,visibility,target_lat,target_lng) VALUES (?,?,?,?,?,?,?,?,?)");
    $ins->execute([$user_id,$title,$mood,$story,$cover_path,$unlock_date,$visibility,$lat,$lng]);
    $v_id = (int)$pdo->lastInsertId();

    // Gallery files
    if (!empty($_FILES['vault_files']['name'][0])) {
        foreach ($_FILES['vault_files']['tmp_name'] as $k => $tmp) {
            if ($_FILES['vault_files']['error'][$k] !== UPLOAD_ERR_OK) continue;
            $orig = $_FILES['vault_files']['name'][$k];
            if (!is_allowed_file($tmp, $orig, $allowed_types)) continue;
            $fn   = time().'_'.bin2hex(random_bytes(4)).'_'.basename($orig);
            $dest = 'uploads/'.$fn;
            if (move_uploaded_file($tmp, '../../'.$dest))
                $pdo->prepare("INSERT INTO vault_files (vault_id,file_name,file_path) VALUES (?,?,?)")
                    ->execute([$v_id,$orig,$dest]);
        }
    }

    header("Location: ../utilities/my_vaults.php?msg=sealed"); exit;

// ─── UPDATE ───────────────────────────────────────────────────────────────────
} elseif ($action === 'update') {

    // Fetch tier AND account status
    $u = $pdo->prepare("SELECT subscription_tier, account_status FROM users WHERE id=?");
    $u->execute([$user_id]);
    $u_data = $u->fetch();
    $tier   = $u_data['subscription_tier'] ?? 'standard';
    $status = $u_data['account_status'] ?? 'active';

    $v_id        = (int)($_POST['vault_id']   ?? 0);
    $title       = trim($_POST['title']       ?? '');
    $mood        = trim($_POST['mood']        ?? 'Happy');
    $story       = trim($_POST['story']       ?? '');
    $unlock_date = trim($_POST['unlock_date'] ?? '');
    $raw_vis     = $_POST['visibility'] ?? 'private';
    $visibility  = in_array($raw_vis, ['private','public','friends']) ? $raw_vis : 'private';
    $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
    $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;

    if (!$v_id || empty($title) || empty($unlock_date)) {
        header("Location: ../utilities/my_vaults.php?err=invalid"); exit;
    }

    // MODERATOR PROTECTION: Block muted users from changing visibility to public
    if ($status === 'muted' && $visibility !== 'private') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=muted"); 
        exit;
    }

    // Check Total Upload Size Limit for Update
    $max_vault_size = $tier_size_limits[$tier] ?? $tier_size_limits['standard'];
    $total_uploaded_size = 0;
    if (!empty($_FILES['cover_photo']['size'])) {
        $total_uploaded_size += $_FILES['cover_photo']['size'];
    }
    if (!empty($_FILES['vault_files']['size'][0])) {
        $total_uploaded_size += array_sum($_FILES['vault_files']['size']);
    }
    if ($total_uploaded_size > $max_vault_size) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=size_limit");
        exit;
    }

    $own = $pdo->prepare("SELECT id, created_at, unlock_date FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id,$user_id]);
    $vault = $own->fetch();
    if (!$vault) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    // Hard lock: vault is already open
    if (strtotime($vault['unlock_date']) <= time()) {
        header("Location: ../utilities/my_vaults.php?err=vault_open"); exit;
    }

    // 24hr edit window
    $deadline = strtotime($vault['created_at']) + (24 * 3600);
    if (time() > $deadline) {
        header("Location: ../utilities/my_vaults.php?err=edit_expired"); exit;
    }

    $cover_sql = ''; $cover_params = [];
    if (!empty($_FILES['cover_photo']['name']) && $_FILES['cover_photo']['error'] === UPLOAD_ERR_OK) {
        if (is_allowed_file($_FILES['cover_photo']['tmp_name'], $_FILES['cover_photo']['name'], $allowed_types)) {
            $cn   = time().'_'.bin2hex(random_bytes(4)).'_cover_'.basename($_FILES['cover_photo']['name']);
            $dest = 'uploads/'.$cn;
            if (move_uploaded_file($_FILES['cover_photo']['tmp_name'], '../../'.$dest)) {
                $cover_sql    = ', cover_path=?';
                $cover_params = [$dest];
            }
        }
    }

    $params = array_merge([$title,$mood,$story,$unlock_date,$visibility,$lat,$lng], $cover_params, [$v_id,$user_id]);
    $pdo->prepare("UPDATE vaults SET title=?,mood=?,story=?,unlock_date=?,visibility=?,target_lat=?,target_lng=?{$cover_sql} WHERE id=? AND user_id=?")
        ->execute($params);

    // Handle file deletions
    if (!empty($_POST['delete_files']) && is_array($_POST['delete_files'])) {
        foreach ($_POST['delete_files'] as $df_id) {
            $df_id = (int)$df_id;
            $ck = $pdo->prepare("SELECT file_path FROM vault_files WHERE id=? AND vault_id=?");
            $ck->execute([$df_id, $v_id]);
            $f = $ck->fetch();
            if ($f) {
                $p = '../../'.$f['file_path'];
                if (file_exists($p)) unlink($p);
                $pdo->prepare("DELETE FROM vault_files WHERE id=?")->execute([$df_id]);
            }
        }
    }

    // Handle new additional files
    if (!empty($_FILES['vault_files']['name'][0])) {
        foreach ($_FILES['vault_files']['tmp_name'] as $k => $tmp) {
            if ($_FILES['vault_files']['error'][$k] !== UPLOAD_ERR_OK) continue;
            $orig = $_FILES['vault_files']['name'][$k];
            if (!is_allowed_file($tmp, $orig, $allowed_types)) continue;
            $fn   = time().'_'.bin2hex(random_bytes(4)).'_'.basename($orig);
            $dest = 'uploads/'.$fn;
            if (move_uploaded_file($tmp, '../../'.$dest)) {
                $pdo->prepare("INSERT INTO vault_files (vault_id,file_name,file_path) VALUES (?,?,?)")
                    ->execute([$v_id,$orig,$dest]);
            }
        }
    }

    header("Location: ../utilities/my_vaults.php?msg=updated"); exit;

// ─── SHARE ───────────────────────────────────────────────────────────────────
} elseif ($action === 'share') {

    $v_id     = (int)($_POST['vault_id']       ?? 0);
    $friend_u = trim($_POST['friend_username'] ?? '');

    if (!$v_id || empty($friend_u)) {
        header("Location: ../utilities/my_vaults.php?err=invalid"); exit;
    }

    $own = $pdo->prepare("SELECT id FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id,$user_id]);
    if (!$own->fetch()) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
    $fu->execute([$friend_u]);
    $f_id = $fu->fetchColumn();
    if (!$f_id || (int)$f_id === $user_id) {
        header("Location: ../utilities/my_vaults.php?err=notfound"); exit;
    }

    $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)) AND status='accepted'");
    $fc->execute([$user_id,$f_id,$f_id,$user_id]);
    if (!$fc->fetch()) { header("Location: ../utilities/my_vaults.php?err=not_friend"); exit; }

    $pdo->prepare("INSERT IGNORE INTO vault_shares (vault_id,user_id) VALUES (?,?)")
        ->execute([$v_id,$f_id]);

    $notif = $_SESSION['username'].' shared a vault with you!';
    $pdo->prepare("INSERT INTO notifications (user_id,actor_id,message) VALUES (?,?,?)")
        ->execute([$f_id,$user_id,$notif]);

    $from = $_POST['from'] ?? 'my_vaults';
    if ($from === 'messages') {
        header("Location: ../utilities/messages.php?friend_id={$f_id}&msg=vault_shared"); exit;
    }
    header("Location: ../utilities/my_vaults.php?msg=shared"); exit;

// ─── UNSHARE ─────────────────────────────────────────────────────────────────
} elseif ($action === 'unshare') {

    $v_id = (int)($_GET['vault_id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    $own = $pdo->prepare("SELECT id FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id,$user_id]);
    if (!$own->fetch()) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    if (!empty($_GET['group_id'])) {
        $g_id = (int)$_GET['group_id'];
        $pdo->prepare("DELETE FROM group_vault_shares WHERE vault_id=? AND group_id=?")
            ->execute([$v_id, $g_id]);
    } else {
        $f_id = null;
        if (!empty($_GET['username'])) {
            $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
            $fu->execute([trim($_GET['username'])]);
            $f_id = (int)($fu->fetchColumn() ?: 0);
        } elseif (!empty($_GET['user_id'])) {
            $f_id = (int)$_GET['user_id'];
        }
        if ($f_id) {
            $pdo->prepare("DELETE FROM vault_shares WHERE vault_id=? AND user_id=?")
                ->execute([$v_id, $f_id]);
        }
    }

    header("Location: ../utilities/my_vaults.php?msg=unshared"); exit;

// ─── CANCEL ──────────────────────────────────────────────────────────────────
} elseif ($action === 'cancel') {

    $v_id = (int)($_GET['id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/my_vaults.php"); exit; }

    $own = $pdo->prepare("SELECT cover_path, created_at, unlock_date FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id,$user_id]);
    $vault = $own->fetch();
    if (!$vault) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    if (strtotime($vault['unlock_date']) <= time()) {
        header("Location: ../utilities/my_vaults.php?err=vault_open"); exit;
    }
    $deadline = strtotime($vault['created_at']) + (24 * 3600);
    if (time() > $deadline) {
        header("Location: ../utilities/my_vaults.php?err=edit_expired"); exit;
    }

    $fs = $pdo->prepare("SELECT file_path FROM vault_files WHERE vault_id=?");
    $fs->execute([$v_id]);
    foreach ($fs->fetchAll() as $f) {
        $p = '../../'.$f['file_path'];
        if (file_exists($p)) unlink($p);
    }
    if (!empty($vault['cover_path'])) {
        $cp = '../../'.$vault['cover_path'];
        if (file_exists($cp)) unlink($cp);
    }

    $pdo->prepare("DELETE FROM vaults WHERE id=? AND user_id=?")->execute([$v_id,$user_id]);
    header("Location: ../utilities/my_vaults.php?msg=cancelled"); exit;

// ─── ARCHIVE ─────────────────────────────────────────────────────────────────
} elseif ($action === 'archive') {

    $v_id   = (int)($_GET['id']     ?? 0);
    $status = (int)($_GET['status'] ?? 0) === 1 ? 1 : 0;
    if (!$v_id) { header("Location: ../utilities/my_vaults.php"); exit; }

    $pdo->prepare("UPDATE vaults SET is_archived=? WHERE id=? AND user_id=?")
        ->execute([$status,$v_id,$user_id]);

    $loc = $status === 1 ? 'my_vaults.php' : 'archive_view.php';
    header("Location: ../utilities/{$loc}?msg=updated"); exit;

// ─── DELETE ───────────────────────────────────────────────────────────────────
} elseif ($action === 'delete') {

    $v_id = (int)($_GET['id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/archive_view.php"); exit; }

    $own = $pdo->prepare("SELECT cover_path FROM vaults WHERE id=? AND user_id=?");
    $own->execute([$v_id,$user_id]);
    $v = $own->fetch();
    if (!$v) { header("Location: ../utilities/archive_view.php?err=denied"); exit; }

    $fs = $pdo->prepare("SELECT file_path FROM vault_files WHERE vault_id=?");
    $fs->execute([$v_id]);
    foreach ($fs->fetchAll() as $f) {
        $p = '../../'.$f['file_path'];
        if (file_exists($p)) unlink($p);
    }
    if (!empty($v['cover_path'])) {
        $cp = '../../'.$v['cover_path'];
        if (file_exists($cp)) unlink($cp);
    }

    $pdo->prepare("DELETE FROM vaults WHERE id=? AND user_id=?")->execute([$v_id,$user_id]);
    header("Location: ../utilities/archive_view.php?msg=purged"); exit;

} else {
    header("Location: ../utilities/my_vaults.php"); exit;
}