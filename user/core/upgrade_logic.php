<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid    = $_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── UPGRADE / DOWNGRADE ──────────────────────────────────────────────────────
if ($action === 'upgrade') {
    $allowed = ['standard', 'pro', 'ultra'];
    $tier    = in_array($_POST['tier'] ?? '', $allowed) ? $_POST['tier'] : 'standard';

    $cur = $pdo->prepare("SELECT subscription_tier FROM users WHERE id=?");
    $cur->execute([$uid]);
    $current = $cur->fetchColumn() ?: 'standard';

    if ($current === $tier) {
        header("Location: ../profile.php?tab=plan&msg=same_plan");
        exit;
    }

    $pdo->prepare("UPDATE users SET subscription_tier=? WHERE id=?")
        ->execute([$tier, $uid]);

    $tier_labels = ['standard'=>'Standard (Free)', 'pro'=>'Pro ⭐', 'ultra'=>'Ultra 💎'];
    $label = $tier_labels[$tier] ?? $tier;
    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, message) VALUES (?,?,?)")
        ->execute([$uid, $uid, "Your plan has been upgraded to {$label}!"]);

    header("Location: ../profile.php?tab=plan&msg=upgraded");
    exit;
}

// ── EQUIP BORDER / TITLE (cosmetics) ────────────────────────────────────────
if ($action === 'equip') {
    $border = trim($_POST['border'] ?? '');
    $title  = trim($_POST['title']  ?? '');

    $allowed_borders = [
        'border-none', 'border-gold', 'border-teal', 'border-pink',
        'border-purple', 'border-rainbow', 'border-fire'
    ];
    $allowed_titles = [
        '', 'Memory Keeper', 'Time Bender', 'Vault Guardian',
        'Shadow Archivist', 'Nostalgic Soul', 'Legend of Time', 'The First Sealer'
    ];

    $border = in_array($border, $allowed_borders) ? $border : 'border-none';
    $title  = in_array($title,  $allowed_titles)  ? $title  : '';

    // Badge required to unlock each border
    $BADGE_REQ = [
        'border-none'    => '',
        'border-gold'    => 'Dedicated Keeper',
        'border-teal'    => 'Time Bender',
        'border-pink'    => 'Legacy Leader',
        'border-purple'  => 'Vault Builder',
        'border-rainbow' => 'Timeline Master',
        'border-fire'    => 'Century Keeper',
    ];

    // Verify user has actually earned the badge required for this border
    $req = $BADGE_REQ[$border] ?? '';
    if ($req) {
        $chk = $pdo->prepare("SELECT id FROM achievements WHERE user_id=? AND achievement_name=?");
        $chk->execute([$uid, $req]);
        if (!$chk->fetch()) {
            header("Location: ../profile.php?tab=plan&err=not_unlocked");
            exit;
        }
    }

    // Badge required to unlock each title
    $TITLE_REQ = [
        ''                 => '',
        'Memory Keeper'    => 'Memory Starter',
        'Time Bender'      => 'Time Bender',
        'Vault Guardian'   => 'Vault Builder',
        'Nostalgic Soul'   => 'Rising Star',
        'Shadow Archivist' => 'Dedicated Keeper',
        'Legend of Time'   => 'Timeline Master',
        'The First Sealer' => 'First Seal',
    ];

    // Verify user has earned the badge required for this title
    $title_req = $TITLE_REQ[$title] ?? '';
    if ($title_req) {
        $tchk = $pdo->prepare("SELECT id FROM achievements WHERE user_id=? AND achievement_name=?");
        $tchk->execute([$uid, $title_req]);
        if (!$tchk->fetch()) {
            header("Location: ../profile.php?tab=plan&err=not_unlocked");
            exit;
        }
    }

    $pdo->prepare("UPDATE users SET equipped_border=?, equipped_title=? WHERE id=?")
        ->execute([$border, $title, $uid]);

    header("Location: ../profile.php?tab=plan&msg=equipped");
    exit;
}

// Fallback
header("Location: ../profile.php?tab=plan");
exit;