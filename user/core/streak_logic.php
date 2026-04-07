<?php
// streak_logic.php — included by dashboard.php after session_start()
// Requires: $pdo, active session with user_id
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/badge_logic.php';

// Must have an active session — exit cleanly if not
if (!isset($_SESSION['user_id'])) {
    return;
}

$uid   = $_SESSION['user_id'];
$today = date('Y-m-d');

$stmt = $pdo->prepare("SELECT last_login_date, streak_count, total_points FROM users WHERE id = ?");
$stmt->execute([$uid]);
$user = $stmt->fetch();

if (!$user) return;

$last_login     = $user['last_login_date'];
$current_streak = (int)($user['streak_count']  ?? 0);
$current_points = (int)($user['total_points']   ?? 0);

// Only update once per day
if ($last_login === $today) {
    $streak = $current_streak;
    return;
}

$yesterday  = date('Y-m-d', strtotime('-1 day'));
$new_streak = ($last_login === $yesterday) ? $current_streak + 1 : 1;

// Points: +10 per day, +50 bonus at milestone streaks
$points_earned = 10;
if (in_array($new_streak, [5, 10, 30, 60, 100])) {
    $points_earned += 50;
}
$new_points = $current_points + $points_earned;

$pdo->prepare("UPDATE users SET last_login_date = ?, streak_count = ?, total_points = ? WHERE id = ?")
    ->execute([$today, $new_streak, $new_points, $uid]);

// Award streak badges — icons now match master_achievements list
if ($new_streak >= 5) {
    awardBadge($pdo, $uid, 'Time Bender', '🔥', 'Logged in for 5 consecutive days!');
}
if ($new_streak >= 15) {
    awardBadge($pdo, $uid, 'Dedicated Keeper', '🏆', 'Maintain a 15-day login streak.');
}
if ($new_streak >= 30) {
    awardBadge($pdo, $uid, 'Timeline Master', '⏳', 'One month of consistent time travel.');
}
if ($new_streak >= 100) {
    awardBadge($pdo, $uid, 'Century Keeper', '🔮', 'Maintain a 100-day login streak.');
}

// Run full badge check after points update
checkAndAwardBadges($pdo, $uid);

// Make streak available to the including page
$streak = $new_streak;