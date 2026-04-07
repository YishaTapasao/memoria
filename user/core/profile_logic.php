<?php
session_start();
require '../../includes/db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: ../profile.php"); exit; }

$action = $_POST['action'] ?? '';

// ── AVATAR UPLOAD ──────────────────────────────────────────────────────────
if ($action === 'avatar') {
    if (empty($_FILES['avatar']['name']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        header("Location: ../profile.php?tab=photo&msg=upload_failed"); exit;
    }
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = $finfo->file($_FILES['avatar']['tmp_name']);
    $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
    if (!in_array($mime, $allowed)) {
        header("Location: ../profile.php?tab=photo&msg=invalid_type"); exit;
    }
    if ($_FILES['avatar']['size'] > 3 * 1024 * 1024) {
        header("Location: ../profile.php?tab=photo&msg=too_large"); exit;
    }

    // Delete old avatar file
    $old = $pdo->prepare("SELECT avatar_path FROM users WHERE id=?");
    $old->execute([$uid]);
    $old_path = $old->fetchColumn();
    if ($old_path && file_exists('../../'.$old_path)) unlink('../../'.$old_path);

    $ext_map = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    $ext  = $ext_map[$mime];
    $fn   = 'avatar_'.$uid.'_'.time().'.'.$ext;
    $dest = 'uploads/'.$fn;
    if (!move_uploaded_file($_FILES['avatar']['tmp_name'], '../../'.$dest)) {
        header("Location: ../profile.php?tab=photo&msg=upload_failed"); exit;
    }
    $pdo->prepare("UPDATE users SET avatar_path=? WHERE id=?")->execute([$dest, $uid]);
    header("Location: ../profile.php?tab=photo&msg=avatar_updated"); exit;
}

// ── REMOVE AVATAR ──────────────────────────────────────────────────────────
if ($action === 'remove_avatar') {
    $old = $pdo->prepare("SELECT avatar_path FROM users WHERE id=?");
    $old->execute([$uid]);
    $old_path = $old->fetchColumn();
    if ($old_path && file_exists('../../'.$old_path)) unlink('../../'.$old_path);
    $pdo->prepare("UPDATE users SET avatar_path=NULL WHERE id=?")->execute([$uid]);
    header("Location: ../profile.php?tab=photo&msg=avatar_removed"); exit;
}

// ── BIO UPDATE ─────────────────────────────────────────────────────────────
if ($action === 'bio') {
    $bio = mb_substr(trim($_POST['bio'] ?? ''), 0, 300);
    $pdo->prepare("UPDATE users SET bio=? WHERE id=?")->execute([$bio, $uid]);
    header("Location: ../profile.php?tab=photo&msg=updated"); exit;
}

// ── USERNAME UPDATE ────────────────────────────────────────────────────────
if ($action === 'username') {
    $new_username = trim($_POST['username'] ?? '');

    if (empty($new_username) || mb_strlen($new_username) < 3) {
        header("Location: ../profile.php?tab=security&msg=invalid_username"); exit;
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $new_username)) {
        header("Location: ../profile.php?tab=security&msg=invalid_username"); exit;
    }

    $dup = $pdo->prepare("SELECT id FROM users WHERE username=? AND id!=?");
    $dup->execute([$new_username, $uid]);
    if ($dup->fetch()) {
        header("Location: ../profile.php?tab=security&msg=username_taken"); exit;
    }

    $pdo->prepare("UPDATE users SET username=? WHERE id=?")->execute([$new_username, $uid]);
    $_SESSION['username'] = $new_username;
    header("Location: ../profile.php?tab=security&msg=updated"); exit;
}

// ── SEND SUPPORT CONCERN ───────────────────────────────────────────────────
if ($action === 'send_concern') {
    $subject = trim($_POST['subject'] ?? 'General Inquiry');
    $message = trim($_POST['message'] ?? '');

    if (!empty($message)) {
        // Insert into the new support_tickets table
        $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, subject, message) VALUES (?, ?, ?)");
        $stmt->execute([$uid, $subject, $message]);
    }
    
    header("Location: ../profile.php?tab=support&msg=concern_sent");
    exit;
}

// ── EMAIL + PASSWORD ───────────────────────────────────────────────────────
if ($action === 'security' || $action === '') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../profile.php?tab=security&msg=invalid_email"); exit;
    }

    $dup = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $dup->execute([$email, $uid]);
    if ($dup->fetch()) {
        header("Location: ../profile.php?tab=security&msg=email_taken"); exit;
    }

    if (!empty($password)) {
        if (mb_strlen($password) < 6) {
            header("Location: ../profile.php?tab=security&msg=pw_too_short"); exit;
        }
        $pdo->prepare("UPDATE users SET email=?, password=? WHERE id=?")
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT), $uid]);
    } else {
        $pdo->prepare("UPDATE users SET email=? WHERE id=?")->execute([$email, $uid]);
    }
    header("Location: ../profile.php?tab=security&msg=updated"); exit;
}

// Fallback
header("Location: ../profile.php"); exit;