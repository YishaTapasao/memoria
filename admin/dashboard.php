<?php
session_start();
require '../includes/db.php';

// ── SECURITY CHECK: STRICTLY ADMIN ONLY ──
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];

// FIXED: Reverted to 'avatar_path' to match actual DB schema
$u_stmt = $pdo->prepare("SELECT role, username, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || $me['role'] !== 'admin') {
    header("Location: ../user/dashboard.php?err=access_denied"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// ── FETCH SYSTEM ANALYTICS ──

// 1. User Statistics
$user_stats = $pdo->query("
    SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN subscription_tier = 'standard' THEN 1 ELSE 0 END) as std_users,
        SUM(CASE WHEN subscription_tier = 'pro' THEN 1 ELSE 0 END) as pro_users,
        SUM(CASE WHEN subscription_tier = 'ultra' THEN 1 ELSE 0 END) as ult_users
    FROM users
")->fetch();

// 2. Vault Statistics
$vault_stats = $pdo->query("
    SELECT 
        COUNT(*) as total_vaults,
        SUM(CASE WHEN visibility = 'public' THEN 1 ELSE 0 END) as pub_vaults,
        SUM(CASE WHEN visibility = 'friends' THEN 1 ELSE 0 END) as fr_vaults,
        SUM(CASE WHEN visibility = 'private' THEN 1 ELSE 0 END) as priv_vaults
    FROM vaults
")->fetch();

// Calculate Percentages safely
$tot = (int)$vault_stats['total_vaults'];
$pct_pub = $tot > 0 ? round(((int)$vault_stats['pub_vaults'] / $tot) * 100) : 0;
$pct_fr  = $tot > 0 ? round(((int)$vault_stats['fr_vaults'] / $tot) * 100) : 0;
$pct_priv = $tot > 0 ? round(((int)$vault_stats['priv_vaults'] / $tot) * 100) : 0;

// Notification Badge
$esc_stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE escalated_for_ban = 1");
$escalated_count = $esc_stmt->fetchColumn() ?: 0;

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$admin_initials = ini($me['username'] ?? 'AD');

// FIXED: The DB already stores "uploads/...", so we just prefix "../"
$admin_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | TimeVaulth</title>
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
                <i data-lucide="infinity" class="text-white w-6 h-6"></i>
            </div>
            <span class="text-2xl font-sora font-extrabold text-theme-text tracking-tight">TimeVaulth</span>
        </div>
        
        <div class="flex-1 py-6 px-4 space-y-2 overflow-y-auto">
            <div class="text-xs font-bold text-theme-v4 uppercase tracking-widest mb-4 px-4 font-sora">Admin Core</div>
            
            <a href="dashboard.php" class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'dashboard.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <i data-lucide="layout-dashboard" class="w-5 h-5 mr-3 <?= $currentPage == 'dashboard.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Overview
            </a>
            <a href="manage_users.php" class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'manage_users.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <i data-lucide="users" class="w-5 h-5 mr-3 <?= $currentPage == 'manage_users.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Manage Users
            </a>
            <a href="escalated_users.php" class="w-full flex items-center justify-between px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'escalated_users.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <div class="flex items-center">
                    <i data-lucide="alert-octagon" class="w-5 h-5 mr-3 <?= $currentPage == 'escalated_users.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Escalations
                </div>
                <?php if($escalated_count > 0): ?>
                    <span class="bg-theme-v5 text-white text-[11px] font-extrabold px-2 py-0.5 rounded-full"><?= $escalated_count ?></span>
                <?php endif; ?>
            </a>
            <a href="profile.php" class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'profile.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <i data-lucide="shield-check" class="w-5 h-5 mr-3 <?= $currentPage == 'profile.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Admin Profile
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
                <h1 class="text-3xl font-sora font-extrabold text-theme-text">Dashboard</h1>
            </div>
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-3 bg-white pl-4 pr-2 py-2 rounded-full shadow-cute border border-theme-v1">
                    <div class="text-right">
                        <p class="text-sm font-bold text-theme-text leading-tight"><?= htmlspecialchars($me['username']) ?></p>
                        <p class="text-[10px] font-extrabold text-theme-v4 uppercase tracking-wider">Super Admin</p>
                    </div>
                    <?php if($admin_avatar): ?>
                        <img src="<?= $admin_avatar ?>" class="w-10 h-10 rounded-full border-2 border-theme-v2 object-cover">
                    <?php else: ?>
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-bold font-sora border-2 border-white shadow-sm">
                            <?= $admin_initials ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <main class="p-8 pt-4 pb-20">
            <div class="mb-6 flex items-center justify-between">
                <h2 class="text-xl font-sora font-bold text-theme-text">User Base Network</h2>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <div class="bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all">
                    <div class="w-12 h-12 bg-theme-bg rounded-2xl flex items-center justify-center text-theme-v4 mb-4">
                        <i data-lucide="users" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format((int)$user_stats['total_users']) ?></p>
                    <p class="text-sm font-bold text-theme-t2 mt-1">Total Users</p>
                </div>
                
                <div class="bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all">
                    <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center text-slate-500 mb-4">
                        <i data-lucide="user" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format((int)$user_stats['std_users']) ?></p>
                    <p class="text-sm font-bold text-theme-t2 mt-1">Standard Accounts</p>
                </div>
                
                <div class="bg-white rounded-3xl p-6 shadow-cute border border-theme-v1 hover:shadow-cute-hover transition-all">
                    <div class="w-12 h-12 bg-indigo-50 rounded-2xl flex items-center justify-center text-indigo-500 mb-4">
                        <i data-lucide="zap" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-theme-text"><?= number_format((int)$user_stats['pro_users']) ?></p>
                    <p class="text-sm font-bold text-theme-t2 mt-1">Pro Users</p>
                </div>

                <div class="bg-gradient-to-br from-theme-text to-slate-800 rounded-3xl p-6 shadow-cute border border-slate-900 hover:shadow-cute-hover transition-all relative overflow-hidden">
                    <div class="absolute -right-4 -bottom-4 opacity-10"><i data-lucide="crown" class="w-32 h-32 text-white"></i></div>
                    <div class="w-12 h-12 bg-white/10 rounded-2xl flex items-center justify-center text-yellow-400 mb-4 backdrop-blur-sm relative z-10">
                        <i data-lucide="crown" class="w-6 h-6"></i>
                    </div>
                    <p class="text-4xl font-sora font-extrabold text-white relative z-10"><?= number_format((int)$user_stats['ult_users']) ?></p>
                    <p class="text-sm font-bold text-slate-300 mt-1 relative z-10">Ultra Users</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <div class="bg-white rounded-3xl p-8 shadow-cute border border-theme-v1">
                    <div class="flex items-center gap-3 mb-8">
                        <div class="w-10 h-10 bg-theme-v1 rounded-full flex items-center justify-center text-theme-v5">
                            <i data-lucide="box" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-sora font-bold text-theme-text">Vault Analytics</h3>
                            <p class="text-xs font-bold text-theme-t2 uppercase tracking-wide">Privacy Distribution</p>
                        </div>
                    </div>

                    <div class="space-y-6">
                        <div>
                            <div class="flex justify-between text-sm font-bold mb-2">
                                <span class="text-theme-text flex items-center gap-2"><i data-lucide="globe" class="w-4 h-4 text-theme-teal"></i> Public Feed</span>
                                <span class="text-theme-t2"><?= number_format((int)$vault_stats['pub_vaults']) ?> <span class="text-theme-v3">(<?= $pct_pub ?>%)</span></span>
                            </div>
                            <div class="w-full bg-theme-bg rounded-full h-3">
                                <div class="bg-gradient-to-r from-[#00E5B0] to-[#00B4D8] h-3 rounded-full" style="width: <?= $pct_pub ?>%"></div>
                            </div>
                        </div>
                        
                        <div>
                            <div class="flex justify-between text-sm font-bold mb-2">
                                <span class="text-theme-text flex items-center gap-2"><i data-lucide="users" class="w-4 h-4 text-theme-v3"></i> Friends Only</span>
                                <span class="text-theme-t2"><?= number_format((int)$vault_stats['fr_vaults']) ?> <span class="text-theme-v3">(<?= $pct_fr ?>%)</span></span>
                            </div>
                            <div class="w-full bg-theme-bg rounded-full h-3">
                                <div class="bg-gradient-to-r from-[#FF6B5B] to-[#FF9A8B] h-3 rounded-full" style="width: <?= $pct_fr ?>%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm font-bold mb-2">
                                <span class="text-theme-text flex items-center gap-2"><i data-lucide="lock" class="w-4 h-4 text-theme-text"></i> Strictly Private</span>
                                <span class="text-theme-t2"><?= number_format((int)$vault_stats['priv_vaults']) ?> <span class="text-theme-v3">(<?= $pct_priv ?>%)</span></span>
                            </div>
                            <div class="w-full bg-theme-bg rounded-full h-3">
                                <div class="bg-gradient-to-r from-theme-text to-slate-600 h-3 rounded-full" style="width: <?= $pct_priv ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gradient-to-br from-theme-v4 to-theme-v6 rounded-3xl p-8 shadow-cute text-white flex flex-col justify-center relative overflow-hidden">
                    <div class="absolute right-0 bottom-0 opacity-10 transform translate-x-1/4 translate-y-1/4">
                        <i data-lucide="database" class="w-64 h-64"></i>
                    </div>
                    <div class="relative z-10">
                        <h3 class="text-2xl font-sora font-extrabold mb-2">Total Memories Stored</h3>
                        <p class="text-6xl font-sora font-black drop-shadow-md mb-4"><?= number_format((int)$vault_stats['total_vaults']) ?></p>
                        <p class="text-theme-bg bg-black/20 inline-block px-4 py-2 rounded-xl font-bold backdrop-blur-md">Across the entire TimeVaulth network</p>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>lucide.createIcons();</script>
</body>
</html>