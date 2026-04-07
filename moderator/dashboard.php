<?php
session_start();
require '../includes/db.php';

// ── SECURITY CHECK: Only Moderators & Admins allowed ──
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];
$u_stmt = $pdo->prepare("SELECT role, username, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || !in_array($me['role'], ['moderator', 'admin'])) {
    header("Location: ../user/dashboard.php?err=access_denied"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// ── FETCH MODERATOR STATS ──
// 1. Pending Reports
$pr = $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$pending_reports = (int)$pr->fetchColumn();

// 2. Open Concerns (Support Tickets)
$oc = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
$open_concerns = (int)$oc->fetchColumn();

// 3. Muted Users
$mu = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'muted'");
$muted_users = (int)$mu->fetchColumn();

// 4. Escalated Users (Waiting for Admin Ban)
$eu = $pdo->query("SELECT COUNT(*) FROM users WHERE escalated_for_ban = 1");
$escalated_users = (int)$eu->fetchColumn();

// Recent Activity Log (Just for display on dashboard)
$recent_reports = $pdo->query("
    SELECT r.reason, r.created_at, u.username as reporter 
    FROM reports r JOIN users u ON r.reporter_id = u.id 
    ORDER BY r.created_at DESC LIMIT 5
")->fetchAll();

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$mod_initials = ini($me['username'] ?? 'MD');
$mod_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mod Dashboard | TimeVaulth</title>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;600;700;800&family=Nunito:wght@300;400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sora: ['Sora', 'sans-serif'], nunito: ['Nunito', 'sans-serif'] },
                    colors: {
                        theme: {
                            bg: '#FFE4DC', bg2: '#FFDDD5', bg3: '#FFCFBF', card: '#FFFFFF',
                            v1: '#FFD0C4', v2: '#FF9A8B', v3: '#FF6B5B', v4: '#FF4F3B', v5: '#D63B28',
                            teal: '#1D9E75', text: '#1A1A1A', t2: '#7A4A42'
                        }
                    },
                    boxShadow: { 'cute': '0 10px 40px -10px rgba(255,79,59,0.15)', 'cute-hover': '0 20px 40px -10px rgba(255,79,59,0.25)' }
                }
            }
        }
    </script>
    <style>
        body { background-color: #FFE4DC; background-image: radial-gradient(#FFD0C4 1px, transparent 1px); background-size: 24px 24px; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #FF9A8B; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #FF6B5B; }
    </style>
</head>
<body class="font-nunito text-theme-text overflow-hidden flex h-screen">

    <aside class="w-72 bg-white/80 backdrop-blur-xl border-r border-theme-v1 flex flex-col shadow-cute z-20 m-4 rounded-3xl overflow-hidden">
        <div class="h-24 flex items-center px-8 border-b border-theme-bg2 bg-white">
            <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-theme-v3 to-theme-v5 flex items-center justify-center mr-3 shadow-lg shadow-theme-v3/30">
                <i data-lucide="shield-check" class="text-white w-6 h-6"></i>
            </div>
            <span class="text-2xl font-sora font-extrabold text-theme-text tracking-tight">ModPanel</span>
        </div>
        
        <div class="flex-1 py-6 px-4 space-y-2 overflow-y-auto">
            <div class="text-xs font-bold text-theme-v4 uppercase tracking-widest mb-4 px-4 font-sora">Moderator Core</div>
            
            <a href="dashboard.php" class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'dashboard.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <i data-lucide="layout-dashboard" class="w-5 h-5 mr-3 <?= $currentPage == 'dashboard.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Overview
            </a>
            
            <a href="reports.php" class="w-full flex items-center justify-between px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'reports.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <div class="flex items-center">
                    <i data-lucide="flag" class="w-5 h-5 mr-3 <?= $currentPage == 'reports.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Vault Reports
                </div>
                <?php if($pending_reports > 0): ?>
                    <span class="bg-theme-v5 text-white text-[11px] font-extrabold px-2 py-0.5 rounded-full"><?= $pending_reports ?></span>
                <?php endif; ?>
            </a>
            
            <a href="concerns.php" class="w-full flex items-center justify-between px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'concerns.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <div class="flex items-center">
                    <i data-lucide="mail" class="w-5 h-5 mr-3 <?= $currentPage == 'concerns.php' ? 'text-white' : 'text-theme-v3' ?>"></i> User Concerns
                </div>
                <?php if($open_concerns > 0): ?>
                    <span class="bg-theme-v5 text-white text-[11px] font-extrabold px-2 py-0.5 rounded-full"><?= $open_concerns ?></span>
                <?php endif; ?>
            </a>
            
            <a href="profile.php" class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'profile.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <i data-lucide="user" class="w-5 h-5 mr-3 <?= $currentPage == 'profile.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Mod Profile
            </a>
        </div>

        <div class="p-4 border-t border-theme-bg2 bg-white">
            <a href="../logout.php" class="w-full flex items-center justify-center px-4 py-3 rounded-2xl text-theme-v5 bg-theme-bg/50 hover:bg-theme-v1 hover:text-theme-v6 font-bold transition-colors">
                <i data-lucide="log-out" class="w-4 h-4 mr-2"></i> Log Out
            </a>
        </div>
    </aside>

    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <header class="h-24 px-8 flex items-center justify-between sticky top-0 z-10">
            <div>
                <h1 class="text-3xl font-sora font-extrabold text-theme-text">Moderator Overview</h1>
                <p class="text-sm font-bold text-theme-t2 mt-1">Community safety and support queue.</p>
            </div>
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-3 bg-white pl-4 pr-2 py-2 rounded-full shadow-cute border border-theme-v1">
                    <div class="text-right">
                        <p class="text-sm font-bold text-theme-text leading-tight"><?= htmlspecialchars($me['username']) ?></p>
                        <p class="text-[10px] font-extrabold text-theme-v4 uppercase tracking-wider">Moderator</p>
                    </div>
                    <?php if($mod_avatar): ?>
                        <img src="<?= $mod_avatar ?>" class="w-10 h-10 rounded-full border-2 border-theme-v2 object-cover">
                    <?php else: ?>
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-bold font-sora border-2 border-white shadow-sm">
                            <?= $mod_initials ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <main class="p-8 pt-4 pb-20">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <a href="reports.php" class="block bg-white rounded-3xl p-6 shadow-cute border-2 border-theme-v4 hover:shadow-cute-hover transition-all transform hover:-translate-y-1">
                    <div class="w-12 h-12 bg-theme-bg rounded-2xl flex items-center justify-center text-theme-v5 mb-4">
                        <i data-lucide="flag" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format($pending_reports) ?></p>
                    <p class="text-sm font-bold text-theme-v5 mt-1">Pending Reports</p>
                </a>
                
                <a href="concerns.php" class="block bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all transform hover:-translate-y-1">
                    <div class="w-12 h-12 bg-theme-teal/10 rounded-2xl flex items-center justify-center text-theme-teal mb-4">
                        <i data-lucide="mail" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format($open_concerns) ?></p>
                    <p class="text-sm font-bold text-theme-teal mt-1">Open Concerns</p>
                </a>
                
                <div class="bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all">
                    <div class="w-12 h-12 bg-orange-100 rounded-2xl flex items-center justify-center text-orange-500 mb-4">
                        <i data-lucide="mic-off" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format($muted_users) ?></p>
                    <p class="text-sm font-bold text-orange-600 mt-1">Muted Users</p>
                </div>

                <div class="bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all">
                    <div class="w-12 h-12 bg-purple-100 rounded-2xl flex items-center justify-center text-purple-600 mb-4">
                        <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format($escalated_users) ?></p>
                    <p class="text-sm font-bold text-purple-600 mt-1">Escalated to Admin</p>
                </div>
            </div>

            <div class="bg-white rounded-3xl shadow-cute border border-theme-v1 overflow-hidden">
                <div class="px-8 py-6 border-b border-theme-bg2 bg-theme-bg/30 flex items-center gap-3">
                    <i data-lucide="activity" class="w-6 h-6 text-theme-v4"></i>
                    <h3 class="text-xl font-sora font-extrabold text-theme-text">Recent Reports Feed</h3>
                </div>
                
                <div class="p-8">
                    <?php if($recent_reports): ?>
                        <div class="space-y-4">
                        <?php foreach($recent_reports as $r): ?>
                            <div class="flex items-start gap-4 p-4 rounded-2xl hover:bg-theme-bg/50 border border-transparent hover:border-theme-v1 transition-colors">
                                <div class="w-10 h-10 rounded-xl bg-theme-v1 text-theme-v5 flex items-center justify-center flex-shrink-0">
                                    <i data-lucide="alert-circle" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <p class="font-bold text-theme-text text-base">"<?= htmlspecialchars($r['reason']) ?>"</p>
                                    <p class="text-sm font-bold text-theme-t2 mt-1">
                                        Reported by <span class="text-theme-v4">@<?= htmlspecialchars($r['reporter']) ?></span> • <?= date('M j, Y g:i A', strtotime($r['created_at'])) ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-12">
                            <div class="w-20 h-20 bg-theme-bg rounded-full flex items-center justify-center text-theme-teal mx-auto mb-4">
                                <i data-lucide="shield-check" class="w-10 h-10"></i>
                            </div>
                            <h3 class="text-xl font-sora font-extrabold text-theme-text mb-2">No Recent Reports</h3>
                            <p class="text-sm font-bold text-theme-t2">The feed is safe and quiet right now!</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <script>lucide.createIcons();</script>
</body>
</html>