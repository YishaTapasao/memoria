<?php
require_once __DIR__ . '/../../includes/db.php';

// ============================================================
// MASTER ACHIEVEMENT LIST — Tiered system
// tier: 1=Bronze, 2=Silver, 3=Gold, 4=Legendary
// cosmetic: optional border/title unlocked with this badge
// ============================================================
$master_achievements = [
    // ── TIER 1: BRONZE (Easy) ───────────────────────────────
    [
        'name' => 'First Seal',
        'icon' => '🛡️',
        'desc' => 'Seal your very first time vault.',
        'requirement' => 'vaults', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => 'The First Sealer',
        'cosmetic_border' => '',
    ],
    [
        'name' => 'Socialite',
        'icon' => '👥',
        'desc' => 'Add your first friend.',
        'requirement' => 'friends', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'First Step',
        'icon' => '👣',
        'desc' => 'Log in 3 days in a row.',
        'requirement' => 'streaks', 'count' => 3, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Memory Starter',
        'icon' => '📝',
        'desc' => 'Create 3 capsules.',
        'requirement' => 'vaults', 'count' => 3, 'tier' => 1,
        'cosmetic_title' => 'Memory Keeper', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Early Archivist',
        'icon' => '📦',
        'desc' => 'Archive your first vault.',
        'requirement' => 'archives', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Map Pinner',
        'icon' => '📌',
        'desc' => 'Create a vault with a geo-location.',
        'requirement' => 'geo_vaults', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    // ── NEW: Collaborative workflow — Bronze ─────────────────
    [
        'name' => 'Team Player',
        'icon' => '🤜',
        'desc' => 'Invite your first collaborator to a vault.',
        'requirement' => 'collab_vaults', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Time Messenger',
        'icon' => '📬',
        'desc' => 'Seal your first vault with a recipient.',
        'requirement' => 'recipient_vaults', 'count' => 1, 'tier' => 1,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],

    // ── TIER 2: SILVER (Medium) ─────────────────────────────
    [
        'name' => 'Time Bender',
        'icon' => '🔥',
        'desc' => 'Maintain a 5-day login streak.',
        'requirement' => 'streaks', 'count' => 5, 'tier' => 2,
        'cosmetic_title' => 'Time Bender', 'cosmetic_border' => 'border-teal',
    ],
    [
        'name' => 'Archive Master',
        'icon' => '🗄️',
        'desc' => 'Archive at least 5 capsules.',
        'requirement' => 'archives', 'count' => 5, 'tier' => 2,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Rising Star',
        'icon' => '⭐',
        'desc' => 'Earn 100 total legacy points.',
        'requirement' => 'points', 'count' => 100, 'tier' => 2,
        'cosmetic_title' => 'Nostalgic Soul', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Vault Builder',
        'icon' => '🏗️',
        'desc' => 'Create 10 capsules.',
        'requirement' => 'vaults', 'count' => 10, 'tier' => 2,
        'cosmetic_title' => 'Vault Guardian', 'cosmetic_border' => 'border-purple',
    ],
    [
        'name' => 'Circle of Trust',
        'icon' => '🤝',
        'desc' => 'Have 5 accepted friends.',
        'requirement' => 'friends', 'count' => 5, 'tier' => 2,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Map Explorer',
        'icon' => '🗺️',
        'desc' => 'Create 3 capsules with geo-locations.',
        'requirement' => 'geo_vaults', 'count' => 3, 'tier' => 2,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Badge Collector',
        'icon' => '🎖️',
        'desc' => 'Earn 5 badges.',
        'requirement' => 'badges', 'count' => 5, 'tier' => 2,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    // ── NEW: Style cosmetics — Silver ────────────────────────
    [
        'name' => 'Style Icon',
        'icon' => '🎨',
        'desc' => 'Use a non-default capsule design on a vault.',
        'requirement' => 'styled_vaults', 'count' => 1, 'tier' => 2,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],

    // ── TIER 3: GOLD (Hard) ─────────────────────────────────
    [
        'name' => 'Dedicated Keeper',
        'icon' => '🏆',
        'desc' => 'Maintain a 15-day login streak.',
        'requirement' => 'streaks', 'count' => 15, 'tier' => 3,
        'cosmetic_title' => 'Shadow Archivist', 'cosmetic_border' => 'border-gold',
    ],
    [
        'name' => 'Legacy Leader',
        'icon' => '💎',
        'desc' => 'Earn 500 total legacy points.',
        'requirement' => 'points', 'count' => 500, 'tier' => 3,
        'cosmetic_title' => 'Legend of Time', 'cosmetic_border' => 'border-pink',
    ],
    [
        'name' => 'Vault Master',
        'icon' => '🔐',
        'desc' => 'Create 20 capsules.',
        'requirement' => 'vaults', 'count' => 20, 'tier' => 3,
        'cosmetic_title' => '', 'cosmetic_border' => 'border-purple',
    ],
    [
        'name' => 'Grand Socialite',
        'icon' => '👑',
        'desc' => 'Have 10 accepted friends.',
        'requirement' => 'friends', 'count' => 10, 'tier' => 3,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Deep Archivist',
        'icon' => '📚',
        'desc' => 'Archive 10 capsules.',
        'requirement' => 'archives', 'count' => 10, 'tier' => 3,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],
    [
        'name' => 'Map Master',
        'icon' => '🌐',
        'desc' => 'Create 8 geo-tagged capsules.',
        'requirement' => 'geo_vaults', 'count' => 8, 'tier' => 3,
        'cosmetic_title' => '', 'cosmetic_border' => '',
    ],

    // ── TIER 4: LEGENDARY (Long-term grind) ─────────────────
    [
        'name' => 'Timeline Master',
        'icon' => '⏳',
        'desc' => 'Maintain a 30-day login streak.',
        'requirement' => 'streaks', 'count' => 30, 'tier' => 4,
        'cosmetic_title' => 'Legend of Time', 'cosmetic_border' => 'border-rainbow',
    ],
    [
        'name' => 'Century Keeper',
        'icon' => '🔮',
        'desc' => 'Maintain a 100-day login streak.',
        'requirement' => 'streaks', 'count' => 100, 'tier' => 4,
        'cosmetic_title' => 'Legend of Time', 'cosmetic_border' => 'border-fire',
    ],
    [
        'name' => 'Elite Archivist',
        'icon' => '🌟',
        'desc' => 'Earn 1000 total legacy points.',
        'requirement' => 'points', 'count' => 1000, 'tier' => 4,
        'cosmetic_title' => 'Legend of Time', 'cosmetic_border' => 'border-gold',
    ],
    [
        'name' => 'Vault Legend',
        'icon' => '🏰',
        'desc' => 'Have 50 or more capsules.',
        'requirement' => 'vaults', 'count' => 50, 'tier' => 4,
        'cosmetic_title' => 'Legend of Time', 'cosmetic_border' => 'border-rainbow',
    ],
];

// Tier labels and colors for display
$tier_meta = [
    1 => ['label'=>'Bronze',    'color'=>'#cd7f32', 'bg'=>'rgba(205,127,50,.15)',  'border'=>'rgba(205,127,50,.35)'],
    2 => ['label'=>'Silver',    'color'=>'#c0c0c0', 'bg'=>'rgba(192,192,192,.12)', 'border'=>'rgba(192,192,192,.3)'],
    3 => ['label'=>'Gold',      'color'=>'#ffc84a', 'bg'=>'rgba(255,200,74,.14)',  'border'=>'rgba(255,200,74,.35)'],
    4 => ['label'=>'Legendary', 'color'=>'#a882ff', 'bg'=>'rgba(168,130,255,.15)', 'border'=>'rgba(168,130,255,.4)'],
];

/**
 * Award a badge if not already owned.
 * If a cosmetic is tied to it, unlock that too (only if not already equipped).
 */
function awardBadge(PDO $pdo, int $uid, string $name, string $icon, string $desc, string $cosmetic_title='', string $cosmetic_border=''): bool {
    $check = $pdo->prepare("SELECT id FROM achievements WHERE user_id=? AND achievement_name=?");
    $check->execute([$uid, $name]);
    if ($check->fetch()) return false;

    $pdo->prepare("INSERT INTO achievements (user_id,achievement_name,achievement_icon,description) VALUES (?,?,?,?)")
        ->execute([$uid,$name,$icon,$desc]);

    // Award cosmetics if tied to this badge (only if user has none equipped yet)
    if ($cosmetic_title || $cosmetic_border) {
        $cur = $pdo->prepare("SELECT equipped_border, equipped_title FROM users WHERE id=?");
        $cur->execute([$uid]);
        $user = $cur->fetch();
        $new_border = ($cosmetic_border && empty($user['equipped_border'])) ? $cosmetic_border : ($user['equipped_border'] ?? '');
        $new_title  = ($cosmetic_title  && empty($user['equipped_title']))  ? $cosmetic_title  : ($user['equipped_title']  ?? '');
        if ($new_border !== ($user['equipped_border'] ?? '') || $new_title !== ($user['equipped_title'] ?? '')) {
            $pdo->prepare("UPDATE users SET equipped_border=?, equipped_title=? WHERE id=?")
                ->execute([$new_border, $new_title, $uid]);
        }
    }

    return true;
}

/**
 * Master badge checker — run after any user action.
 */
function checkAndAwardBadges(PDO $pdo, int $uid): void {
    global $master_achievements;

    // ── Existing counts ───────────────────────────────────────
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");
    $stmt->execute([$uid]); $vault_count = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=1");
    $stmt->execute([$uid]); $arc_count = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM friendships WHERE status='accepted' AND (user_id=? OR friend_id=?)");
    $stmt->execute([$uid, $uid]); $friend_count = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND target_lat IS NOT NULL AND target_lat!=0 AND is_archived=0");
    $stmt->execute([$uid]); $geo_count = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT total_points, streak_count FROM users WHERE id=?");
    $stmt->execute([$uid]); $user = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM achievements WHERE user_id=?");
    $stmt->execute([$uid]); $badge_count = (int)$stmt->fetchColumn();

    // ── NEW: Collaborative workflow counts ────────────────────
    // collab_vaults: number of distinct vaults this user has invited someone to collaborate on
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT vault_id)
        FROM vault_collaborators
        WHERE invited_by = ?
    ");
    $stmt->execute([$uid]); $collab_vaults = (int)$stmt->fetchColumn();

    // recipient_vaults: number of distinct sealed/opened vaults this user created that have at least one recipient
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT vr.vault_id)
        FROM vault_recipients vr
        JOIN vaults v ON vr.vault_id = v.id
        WHERE v.user_id = ?
          AND v.status IN ('sealed','opened')
    ");
    $stmt->execute([$uid]); $recipient_vaults = (int)$stmt->fetchColumn();

    // styled_vaults: vaults with a non-default capsule design
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM vaults
        WHERE user_id = ?
          AND capsule_design != 'default'
          AND is_archived = 0
    ");
    $stmt->execute([$uid]); $styled_vaults = (int)$stmt->fetchColumn();

    // ── Build counts map ──────────────────────────────────────
    $counts = [
        'vaults'          => $vault_count,
        'archives'        => $arc_count,
        'friends'         => $friend_count,
        'streaks'         => (int)($user['streak_count']  ?? 0),
        'geo_vaults'      => $geo_count,
        'points'          => (int)($user['total_points']  ?? 0),
        'badges'          => $badge_count,
        // new
        'collab_vaults'   => $collab_vaults,
        'recipient_vaults'=> $recipient_vaults,
        'styled_vaults'   => $styled_vaults,
    ];

    foreach ($master_achievements as $a) {
        $user_count = $counts[$a['requirement']] ?? 0;
        if ($user_count >= $a['count']) {
            awardBadge($pdo, $uid, $a['name'], $a['icon'], $a['desc'],
                $a['cosmetic_title'] ?? '', $a['cosmetic_border'] ?? '');
        }
    }
}