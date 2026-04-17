<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }

$user_id = $_SESSION['user_id'];
$action  = $_REQUEST['action'] ?? '';

// ── Tier limits ───────────────────────────────────────────────────────────────
$tier_limits      = ['standard'=>10, 'pro'=>50, 'ultra'=>PHP_INT_MAX];
$tier_size_limits = [
    'standard' => 50  * 1024 * 1024,
    'pro'      => 250 * 1024 * 1024,
    'ultra'    => 1024 * 1024 * 1024,
];

// ── Capsule designs per tier ──────────────────────────────────────────────────
// standard: default only | pro: + classic, pastel | ultra: all
$capsule_designs = [
    'standard' => ['default'],
    'pro'      => ['default','classic','pastel','midnight'],
    'ultra'    => ['default','classic','pastel','midnight','aurora','obsidian','sakura'],
];

// ── Allowed file types ────────────────────────────────────────────────────────
$allowed_types = [
    'image/jpeg','image/png','image/gif','image/webp',
    'video/mp4','video/quicktime','video/webm',
    'audio/mpeg','audio/wav','audio/ogg',
    'application/pdf','text/plain',
];

function is_allowed_file(string $tmp, string $name, array $types): bool {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmp);
    $ext   = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $blocked = ['php','php3','php4','php5','phtml','phar','exe','sh','bat','js'];
    if (in_array($ext, $blocked)) return false;
    return in_array($mime, $types);
}

/**
 * Helper: get vault + verify creator ownership.
 * Returns the vault row or redirects with error.
 */
function get_own_vault(PDO $pdo, int $vault_id, int $user_id, string $redirect = '../utilities/my_vaults.php') {
    $s = $pdo->prepare("SELECT * FROM vaults WHERE id=? AND user_id=?");
    $s->execute([$vault_id, $user_id]);
    $v = $s->fetch();
    if (!$v) { header("Location: {$redirect}?err=denied"); exit; }
    return $v;
}

/**
 * Helper: notify a user.
 */
function notify(PDO $pdo, int $to, int $from, string $msg): void {
    $pdo->prepare("INSERT INTO notifications (user_id,actor_id,message) VALUES (?,?,?)")
        ->execute([$to, $from, $msg]);
}

// ─────────────────────────────────────────────────────────────────────────────
// PHASE 1 — CREATE DRAFT
// Creates a vault with status='draft'. No files uploaded yet.
// Redirects to my_vaults.php?tab=drafts so user can open the editor.
// ─────────────────────────────────────────────────────────────────────────────
if ($action === 'create') {

    $u = $pdo->prepare("SELECT subscription_tier, account_status FROM users WHERE id=?");
    $u->execute([$user_id]);
    $u_data = $u->fetch();
    $tier   = $u_data['subscription_tier'] ?? 'standard';
    $status = $u_data['account_status']    ?? 'active';
    $limit  = $tier_limits[$tier] ?? 10;

    // Vault count check (drafts + sealed + opened, not archived)
    $vc = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");
    $vc->execute([$user_id]);
    if ((int)$vc->fetchColumn() >= $limit) {
        header("Location: ../utilities/vault_form.php?err=limit_reached&tier=".urlencode($tier)); exit;
    }

    $title       = mb_substr(trim($_POST['title']       ?? ''), 0, 100);
    $mood        = trim($_POST['mood']        ?? 'Happy');
    $story       = mb_substr(trim($_POST['story']       ?? ''), 0, 2000);
    $unlock_date = trim($_POST['unlock_date'] ?? '');
    $raw_vis     = $_POST['visibility'] ?? 'private';
    $visibility  = in_array($raw_vis, ['private','public','friends']) ? $raw_vis : 'private';
    $lat         = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
    $lng         = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;

    // Capsule cosmetics — validate against tier
    $raw_color  = trim($_POST['capsule_color']  ?? '#FF6B5B');
    $raw_design = trim($_POST['capsule_design'] ?? 'default');
    $capsule_color  = preg_match('/^#[0-9A-Fa-f]{6}$/', $raw_color) ? $raw_color : '#FF6B5B';
    $allowed_designs = $capsule_designs[$tier] ?? ['default'];
    $capsule_design  = in_array($raw_design, $allowed_designs) ? $raw_design : 'default';

    // Muted users cannot create public/friends vaults
    if ($status === 'muted' && $visibility !== 'private') {
        header("Location: ../utilities/vault_form.php?err=muted"); exit;
    }

    if (empty($title) || empty($unlock_date)) {
        header("Location: ../utilities/vault_form.php?err=missing_fields"); exit;
    }
    if (strtotime($unlock_date) <= time()) {
        header("Location: ../utilities/vault_form.php?err=past_date"); exit;
    }

    // Cover photo (optional at draft stage)
    $cover_path = null;
    if (!empty($_FILES['cover_photo']['name']) && $_FILES['cover_photo']['error'] === UPLOAD_ERR_OK) {
        if (is_allowed_file($_FILES['cover_photo']['tmp_name'], $_FILES['cover_photo']['name'], $allowed_types)) {
            $cn   = time().'_'.bin2hex(random_bytes(4)).'_cover_'.basename($_FILES['cover_photo']['name']);
            $dest = 'uploads/'.$cn;
            if (move_uploaded_file($_FILES['cover_photo']['tmp_name'], '../../'.$dest))
                $cover_path = $dest;
        }
    }

    // Insert as DRAFT
    $ins = $pdo->prepare("
        INSERT INTO vaults
            (user_id,title,mood,story,cover_path,unlock_date,visibility,
             target_lat,target_lng,status,capsule_color,capsule_design)
        VALUES (?,?,?,?,?,?,?,?,?,'draft',?,?)
    ");
    $ins->execute([
        $user_id,$title,$mood,$story,$cover_path,$unlock_date,$visibility,
        $lat,$lng,$capsule_color,$capsule_design,
    ]);
    $v_id = (int)$pdo->lastInsertId();

    // Badge check on draft creation (counts toward vault badges)
    require_once __DIR__ . '/badge_logic.php';
    checkAndAwardBadges($pdo, $user_id);

    header("Location: ../utilities/my_vaults.php?tab=drafts&msg=drafted"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// SAVE DRAFT — Update draft settings (creator only, draft phase only)
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'save_draft') {

    $v_id  = (int)($_POST['vault_id'] ?? 0);
    $vault = get_own_vault($pdo, $v_id, $user_id);

    if ($vault['status'] !== 'draft') {
        header("Location: ../utilities/my_vaults.php?err=not_draft"); exit;
    }

    $u = $pdo->prepare("SELECT subscription_tier, account_status FROM users WHERE id=?");
    $u->execute([$user_id]);
    $u_data = $u->fetch();
    $tier   = $u_data['subscription_tier'] ?? 'standard';
    $status = $u_data['account_status']    ?? 'active';

    $title       = mb_substr(trim($_POST['title']       ?? ''), 0, 100);
    $mood        = trim($_POST['mood']        ?? 'Happy');
    $story       = mb_substr(trim($_POST['story']       ?? ''), 0, 2000);
    $unlock_date = trim($_POST['unlock_date'] ?? '');
    $raw_vis     = $_POST['visibility'] ?? 'private';
    $visibility  = in_array($raw_vis, ['private','public','friends']) ? $raw_vis : 'private';
    $lat         = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
    $lng         = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;

    $raw_color  = trim($_POST['capsule_color']  ?? '#FF6B5B');
    $raw_design = trim($_POST['capsule_design'] ?? 'default');
    $capsule_color  = preg_match('/^#[0-9A-Fa-f]{6}$/', $raw_color) ? $raw_color : '#FF6B5B';
    $allowed_designs = $capsule_designs[$tier] ?? ['default'];
    $capsule_design  = in_array($raw_design, $allowed_designs) ? $raw_design : 'default';

    if ($status === 'muted' && $visibility !== 'private') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=muted"); exit;
    }
    if (empty($title) || empty($unlock_date)) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=missing_fields"); exit;
    }
    if (strtotime($unlock_date) <= time()) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=past_date"); exit;
    }

    // If switching to private, remove all collaborators and recipients
    if ($visibility === 'private') {
        $pdo->prepare("DELETE FROM vault_collaborators WHERE vault_id=?")->execute([$v_id]);
        $pdo->prepare("DELETE FROM vault_recipients   WHERE vault_id=?")->execute([$v_id]);
    }

    // New cover photo
    $cover_sql = ''; $cover_params = [];
    if (!empty($_FILES['cover_photo']['name']) && $_FILES['cover_photo']['error'] === UPLOAD_ERR_OK) {
        if (is_allowed_file($_FILES['cover_photo']['tmp_name'], $_FILES['cover_photo']['name'], $allowed_types)) {
            // Delete old cover
            if (!empty($vault['cover_path'])) {
                $old = '../../'.$vault['cover_path'];
                if (file_exists($old)) unlink($old);
            }
            $cn   = time().'_'.bin2hex(random_bytes(4)).'_cover_'.basename($_FILES['cover_photo']['name']);
            $dest = 'uploads/'.$cn;
            if (move_uploaded_file($_FILES['cover_photo']['tmp_name'], '../../'.$dest)) {
                $cover_sql    = ', cover_path=?';
                $cover_params = [$dest];
            }
        }
    }

    $params = array_merge(
        [$title,$mood,$story,$unlock_date,$visibility,$lat,$lng,
         $capsule_color,$capsule_design],
        $cover_params,
        [$v_id,$user_id]
    );
    $pdo->prepare("
        UPDATE vaults
        SET title=?,mood=?,story=?,unlock_date=?,visibility=?,
            target_lat=?,target_lng=?,capsule_color=?,capsule_design=?{$cover_sql}
        WHERE id=? AND user_id=?
    ")->execute($params);

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=draft_saved"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// UPLOAD FILES TO DRAFT
// Creator OR collaborator can upload. Draft phase only.
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'upload_files') {

    $v_id = (int)($_POST['vault_id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    // Check access: must be creator or active collaborator
    $vs = $pdo->prepare("SELECT * FROM vaults WHERE id=?");
    $vs->execute([$v_id]);
    $vault = $vs->fetch();
    if (!$vault) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    $is_creator      = ((int)$vault['user_id'] === $user_id);
    $is_collaborator = false;
    if (!$is_creator) {
        $cc = $pdo->prepare("SELECT id FROM vault_collaborators WHERE vault_id=? AND user_id=?");
        $cc->execute([$v_id, $user_id]);
        $is_collaborator = (bool)$cc->fetch();
    }
    if (!$is_creator && !$is_collaborator) {
        header("Location: ../utilities/my_vaults.php?err=denied"); exit;
    }

    // Only allowed during draft phase
    if ($vault['status'] !== 'draft') {
        header("Location: ../utilities/my_vaults.php?err=not_draft"); exit;
    }

    // Size limit check
    $u = $pdo->prepare("SELECT subscription_tier FROM users WHERE id=?");
    $u->execute([$vault['user_id']]); // always owner's tier governs the vault
    $owner_tier      = $u->fetchColumn() ?: 'standard';
    $max_vault_size  = $tier_size_limits[$owner_tier] ?? $tier_size_limits['standard'];
    $new_upload_size = !empty($_FILES['vault_files']['size'][0])
        ? array_sum($_FILES['vault_files']['size']) : 0;
    if ($new_upload_size > $max_vault_size) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=size_limit"); exit;
    }

    if (!empty($_FILES['vault_files']['name'][0])) {
        $files_uploaded = 0;
        foreach ($_FILES['vault_files']['tmp_name'] as $k => $tmp) {
            if ($_FILES['vault_files']['error'][$k] !== UPLOAD_ERR_OK) continue;
            $orig = $_FILES['vault_files']['name'][$k];
            if (!is_allowed_file($tmp, $orig, $allowed_types)) continue;
            $fn   = time().'_'.bin2hex(random_bytes(4)).'_'.basename($orig);
            $dest = 'uploads/'.$fn;
            if (move_uploaded_file($tmp, '../../'.$dest)) {
                $pdo->prepare("INSERT INTO vault_files (vault_id,file_name,file_path,uploaded_by) VALUES (?,?,?,?)")
                    ->execute([$v_id, $orig, $dest, $user_id]);
                $files_uploaded++;
            }
        }
        // Notify creator if a collaborator uploaded files
        if ($is_collaborator && $files_uploaded > 0) {
            notify($pdo, (int)$vault['user_id'], $user_id,
                htmlspecialchars($_SESSION['username']).' uploaded '.$files_uploaded.' file'.($files_uploaded!==1?'s':'').' to your vault "'.htmlspecialchars($vault['title']).'"');
        }
    }

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=files_uploaded"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// DELETE FILE — UAC enforced
// Creator: can delete any file on their vault (draft phase or grace period)
// Collaborator: can only delete their own uploaded files (draft phase only)
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'delete_file') {

    $file_id = (int)($_GET['file_id'] ?? $_POST['file_id'] ?? 0);
    $v_id    = (int)($_GET['vault_id'] ?? $_POST['vault_id'] ?? 0);
    if (!$file_id || !$v_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    $vs = $pdo->prepare("SELECT * FROM vaults WHERE id=?");
    $vs->execute([$v_id]);
    $vault = $vs->fetch();
    if (!$vault) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    $is_creator = ((int)$vault['user_id'] === $user_id);

    // Determine edit permission window
    $in_grace = ($vault['status'] === 'sealed' && !empty($vault['sealed_at'])
        && time() <= strtotime($vault['sealed_at']) + (24 * 3600));
    $can_edit = ($vault['status'] === 'draft') || ($is_creator && $in_grace);

    if (!$can_edit) {
        header("Location: ../utilities/my_vaults.php?err=edit_expired"); exit;
    }

    // Fetch the file
    $fs = $pdo->prepare("SELECT * FROM vault_files WHERE id=? AND vault_id=?");
    $fs->execute([$file_id, $v_id]);
    $file = $fs->fetch();
    if (!$file) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }

    // UAC: collaborators can only delete their own files
    if (!$is_creator) {
        $cc = $pdo->prepare("SELECT id FROM vault_collaborators WHERE vault_id=? AND user_id=?");
        $cc->execute([$v_id, $user_id]);
        if (!$cc->fetch()) { header("Location: ../utilities/my_vaults.php?err=denied"); exit; }
        if ((int)$file['uploaded_by'] !== $user_id) {
            header("Location: ../utilities/vault_form.php?id={$v_id}&err=uac_denied"); exit;
        }
    }

    // Delete physical file + DB row
    $path = '../../'.$file['file_path'];
    if (file_exists($path)) unlink($path);
    $pdo->prepare("DELETE FROM vault_files WHERE id=?")->execute([$file_id]);

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=file_deleted"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// ADD COLLABORATOR — Creator only, draft phase, non-private vaults, friends only
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'add_collaborator') {

    $v_id    = (int)($_POST['vault_id'] ?? 0);
    $collab_u = trim($_POST['username'] ?? '');
    if (!$v_id || empty($collab_u)) {
        header("Location: ../utilities/my_vaults.php?err=invalid"); exit;
    }

    $vault = get_own_vault($pdo, $v_id, $user_id);

    if ($vault['status'] !== 'draft') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=not_draft"); exit;
    }
    if ($vault['visibility'] === 'private') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=private_no_collab"); exit;
    }

    // Resolve username
    $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
    $fu->execute([$collab_u]);
    $collab_id = (int)($fu->fetchColumn() ?: 0);
    if (!$collab_id || $collab_id === $user_id) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=notfound"); exit;
    }

    // Must be a friend
    $fc = $pdo->prepare("
        SELECT id FROM friendships
        WHERE status='accepted'
        AND ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?))
    ");
    $fc->execute([$user_id,$collab_id,$collab_id,$user_id]);
    if (!$fc->fetch()) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=not_friend"); exit;
    }

    $pdo->prepare("INSERT IGNORE INTO vault_collaborators (vault_id,user_id,invited_by) VALUES (?,?,?)")
        ->execute([$v_id, $collab_id, $user_id]);

    // Notify collaborator
    notify($pdo, $collab_id, $user_id,
        htmlspecialchars($_SESSION['username']).' invited you to collaborate on a vault!');

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=collab_added"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// REMOVE COLLABORATOR — Creator only
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'remove_collaborator') {

    $v_id      = (int)($_GET['vault_id'] ?? 0);
    $collab_id = (int)($_GET['user_id']  ?? 0);
    if (!$v_id || !$collab_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    get_own_vault($pdo, $v_id, $user_id); // ownership check

    $pdo->prepare("DELETE FROM vault_collaborators WHERE vault_id=? AND user_id=?")
        ->execute([$v_id, $collab_id]);

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=collab_removed"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// ADD RECIPIENT — Creator only, non-private, friends only
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'add_recipient') {

    $v_id    = (int)($_POST['vault_id'] ?? 0);
    $rec_u   = trim($_POST['username']  ?? '');
    if (!$v_id || empty($rec_u)) {
        header("Location: ../utilities/my_vaults.php?err=invalid"); exit;
    }

    $vault = get_own_vault($pdo, $v_id, $user_id);

    if ($vault['visibility'] === 'private') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=private_no_recipient"); exit;
    }

    $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
    $fu->execute([$rec_u]);
    $rec_id = (int)($fu->fetchColumn() ?: 0);
    if (!$rec_id || $rec_id === $user_id) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=notfound"); exit;
    }

    // Must be a friend
    $fc = $pdo->prepare("
        SELECT id FROM friendships
        WHERE status='accepted'
        AND ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?))
    ");
    $fc->execute([$user_id,$rec_id,$rec_id,$user_id]);
    if (!$fc->fetch()) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=not_friend"); exit;
    }

    $pdo->prepare("INSERT IGNORE INTO vault_recipients (vault_id,user_id) VALUES (?,?)")
        ->execute([$v_id, $rec_id]);

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=recipient_added"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// REMOVE RECIPIENT — Creator only
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'remove_recipient') {

    $v_id   = (int)($_GET['vault_id'] ?? 0);
    $rec_id = (int)($_GET['user_id']  ?? 0);
    if (!$v_id || !$rec_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    get_own_vault($pdo, $v_id, $user_id);

    $pdo->prepare("DELETE FROM vault_recipients WHERE vault_id=? AND user_id=?")
        ->execute([$v_id, $rec_id]);

    header("Location: ../utilities/vault_form.php?id={$v_id}&msg=recipient_removed"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// SEAL — Creator only. Transitions draft → sealed. Starts 24hr grace period.
// Notifies all recipients.
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'seal') {

    $v_id  = (int)($_POST['vault_id'] ?? 0);
    $vault = get_own_vault($pdo, $v_id, $user_id);

    if ($vault['status'] !== 'draft') {
        header("Location: ../utilities/my_vaults.php?err=already_sealed"); exit;
    }
    if (strtotime($vault['unlock_date']) <= time()) {
        header("Location: ../utilities/my_vaults.php?err=past_date"); exit;
    }

    // Seal it
    $pdo->prepare("UPDATE vaults SET status='sealed', sealed_at=NOW() WHERE id=? AND user_id=?")
        ->execute([$v_id, $user_id]);

    // Notify all recipients
    $recs = $pdo->prepare("SELECT user_id FROM vault_recipients WHERE vault_id=?");
    $recs->execute([$v_id]);
    foreach ($recs->fetchAll(PDO::FETCH_COLUMN) as $rec_uid) {
        notify($pdo, (int)$rec_uid, $user_id,
            htmlspecialchars($_SESSION['username'])
            .' has sealed a vault for you! It will unlock on '
            .date('M j, Y', strtotime($vault['unlock_date'])).'.');
    }

    // Also notify collaborators
    $collabs = $pdo->prepare("SELECT user_id FROM vault_collaborators WHERE vault_id=?");
    $collabs->execute([$v_id]);
    foreach ($collabs->fetchAll(PDO::FETCH_COLUMN) as $col_uid) {
        notify($pdo, (int)$col_uid, $user_id,
            'A vault you collaborated on has been sealed by '
            .htmlspecialchars($_SESSION['username']).'!');
    }

    // Badge check — sealing counts as a vault action
    require_once __DIR__ . '/badge_logic.php';
    checkAndAwardBadges($pdo, $user_id);

    header("Location: ../utilities/my_vaults.php?tab=sealed&msg=sealed"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// UPDATE — Grace period edits (creator only, within 24hr of sealed_at)
// Also handles legacy vaults that have no sealed_at (fallback to created_at)
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'update') {

    $u = $pdo->prepare("SELECT subscription_tier, account_status FROM users WHERE id=?");
    $u->execute([$user_id]);
    $u_data = $u->fetch();
    $tier   = $u_data['subscription_tier'] ?? 'standard';
    $status = $u_data['account_status']    ?? 'active';

    $v_id        = (int)($_POST['vault_id']   ?? 0);
    $title       = mb_substr(trim($_POST['title']       ?? ''), 0, 100);
    $mood        = trim($_POST['mood']        ?? 'Happy');
    $story       = mb_substr(trim($_POST['story']       ?? ''), 0, 2000);
    $unlock_date = trim($_POST['unlock_date'] ?? '');
    $raw_vis     = $_POST['visibility'] ?? 'private';
    $visibility  = in_array($raw_vis, ['private','public','friends']) ? $raw_vis : 'private';
    $lat         = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
    $lng         = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;

    if (!$v_id || empty($title) || empty($unlock_date)) {
        header("Location: ../utilities/my_vaults.php?err=invalid"); exit;
    }
    if ($status === 'muted' && $visibility !== 'private') {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=muted"); exit;
    }

    $vault = get_own_vault($pdo, $v_id, $user_id);

    // Opened vaults are locked
    if ($vault['status'] === 'opened' || strtotime($vault['unlock_date']) <= time()) {
        header("Location: ../utilities/my_vaults.php?err=vault_open"); exit;
    }

    // Grace period: 24hr from sealed_at (new) or created_at (legacy fallback)
    $grace_start = !empty($vault['sealed_at']) ? $vault['sealed_at'] : $vault['created_at'];
    $deadline    = strtotime($grace_start) + (24 * 3600);
    if ($vault['status'] === 'sealed' && time() > $deadline) {
        header("Location: ../utilities/my_vaults.php?err=edit_expired"); exit;
    }

    // Size check
    $max_vault_size      = $tier_size_limits[$tier] ?? $tier_size_limits['standard'];
    $total_uploaded_size = 0;
    if (!empty($_FILES['cover_photo']['size'])) $total_uploaded_size += $_FILES['cover_photo']['size'];
    if (!empty($_FILES['vault_files']['size'][0])) $total_uploaded_size += array_sum($_FILES['vault_files']['size']);
    if ($total_uploaded_size > $max_vault_size) {
        header("Location: ../utilities/vault_form.php?id={$v_id}&err=size_limit"); exit;
    }

    $cover_sql = ''; $cover_params = [];
    if (!empty($_FILES['cover_photo']['name']) && $_FILES['cover_photo']['error'] === UPLOAD_ERR_OK) {
        if (is_allowed_file($_FILES['cover_photo']['tmp_name'], $_FILES['cover_photo']['name'], $allowed_types)) {
            if (!empty($vault['cover_path'])) {
                $old = '../../'.$vault['cover_path'];
                if (file_exists($old)) unlink($old);
            }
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

    // File deletions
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

    // New files during grace period
    if (!empty($_FILES['vault_files']['name'][0])) {
        foreach ($_FILES['vault_files']['tmp_name'] as $k => $tmp) {
            if ($_FILES['vault_files']['error'][$k] !== UPLOAD_ERR_OK) continue;
            $orig = $_FILES['vault_files']['name'][$k];
            if (!is_allowed_file($tmp, $orig, $allowed_types)) continue;
            $fn   = time().'_'.bin2hex(random_bytes(4)).'_'.basename($orig);
            $dest = 'uploads/'.$fn;
            if (move_uploaded_file($tmp, '../../'.$dest)) {
                $pdo->prepare("INSERT INTO vault_files (vault_id,file_name,file_path,uploaded_by) VALUES (?,?,?,?)")
                    ->execute([$v_id, $orig, $dest, $user_id]);
            }
        }
    }

    header("Location: ../utilities/my_vaults.php?msg=updated"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// SHARE — existing, unchanged
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'share') {

    $v_id     = (int)($_POST['vault_id']       ?? 0);
    $friend_u = trim($_POST['friend_username'] ?? '');
    if (!$v_id || empty($friend_u)) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    get_own_vault($pdo, $v_id, $user_id);

    $fu = $pdo->prepare("SELECT id FROM users WHERE username=?");
    $fu->execute([$friend_u]);
    $f_id = (int)($fu->fetchColumn() ?: 0);
    if (!$f_id || $f_id === $user_id) { header("Location: ../utilities/my_vaults.php?err=notfound"); exit; }

    $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)) AND status='accepted'");
    $fc->execute([$user_id,$f_id,$f_id,$user_id]);
    if (!$fc->fetch()) { header("Location: ../utilities/my_vaults.php?err=not_friend"); exit; }

    $pdo->prepare("INSERT IGNORE INTO vault_shares (vault_id,user_id) VALUES (?,?)")->execute([$v_id,$f_id]);
    notify($pdo, $f_id, $user_id, htmlspecialchars($_SESSION['username']).' shared a vault with you!');

    $from = $_POST['from'] ?? 'my_vaults';
    if ($from === 'messages') { header("Location: ../utilities/messages.php?friend_id={$f_id}&msg=vault_shared"); exit; }
    header("Location: ../utilities/my_vaults.php?msg=shared"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// UNSHARE — existing, unchanged
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'unshare') {

    $v_id = (int)($_GET['vault_id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/my_vaults.php?err=invalid"); exit; }

    get_own_vault($pdo, $v_id, $user_id);

    if (!empty($_GET['group_id'])) {
        $pdo->prepare("DELETE FROM group_vault_shares WHERE vault_id=? AND group_id=?")
            ->execute([$v_id, (int)$_GET['group_id']]);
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
            $pdo->prepare("DELETE FROM vault_shares WHERE vault_id=? AND user_id=?")->execute([$v_id,$f_id]);
        }
    }
    header("Location: ../utilities/my_vaults.php?msg=unshared"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// CANCEL DRAFT — deletes draft vault + all its files (draft phase only)
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'cancel') {

    $v_id  = (int)($_GET['id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/my_vaults.php"); exit; }

    $vault = get_own_vault($pdo, $v_id, $user_id);

    // Can only cancel drafts or sealed vaults still within grace
    $in_grace = ($vault['status'] === 'sealed' && !empty($vault['sealed_at'])
        && time() <= strtotime($vault['sealed_at']) + (24 * 3600));
    if ($vault['status'] !== 'draft' && !$in_grace) {
        header("Location: ../utilities/my_vaults.php?err=vault_open"); exit;
    }

    // Delete physical files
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

// ─────────────────────────────────────────────────────────────────────────────
// ARCHIVE — existing, unchanged
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'archive') {

    $v_id      = (int)($_GET['id']     ?? 0);
    $arc_status = (int)($_GET['status'] ?? 0) === 1 ? 1 : 0;
    if (!$v_id) { header("Location: ../utilities/my_vaults.php"); exit; }

    $pdo->prepare("UPDATE vaults SET is_archived=? WHERE id=? AND user_id=?")
        ->execute([$arc_status, $v_id, $user_id]);

    $loc = $arc_status === 1 ? 'my_vaults.php' : 'archive_view.php';
    header("Location: ../utilities/{$loc}?msg=updated"); exit;

// ─────────────────────────────────────────────────────────────────────────────
// DELETE — existing, unchanged (archived vaults)
// ─────────────────────────────────────────────────────────────────────────────
} elseif ($action === 'delete') {

    $v_id = (int)($_GET['id'] ?? 0);
    if (!$v_id) { header("Location: ../utilities/archive_view.php"); exit; }

    $vault = get_own_vault($pdo, $v_id, $user_id, '../utilities/archive_view.php');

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
    header("Location: ../utilities/archive_view.php?msg=purged"); exit;

} else {
    header("Location: ../utilities/my_vaults.php"); exit;
}