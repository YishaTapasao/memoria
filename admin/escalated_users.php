<?php
session_start();
require '../includes/db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];

// FIXED: Using 'avatar_path' to match actual DB schema
$u_stmt = $pdo->prepare("SELECT role, username, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || $me['role'] !== 'admin') {
    header("Location: ../user/dashboard.php?err=access_denied"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// ── FETCH ESCALATED USERS ──
// FIXED: Using 'avatar_path' to match DB schema
$stmt = $pdo->query("SELECT id, username, email, avatar_path, account_status, created_at FROM users WHERE escalated_for_ban = 1 ORDER BY id ASC");
$escalated_users = $stmt->fetchAll();
$escalated_count = count($escalated_users);

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$admin_initials = ini($me['username'] ?? 'AD');

// FIXED: DB already stores "uploads/...", so just prefix "../"
$admin_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';
$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Escalations | TimeVaulth</title>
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
                <h1 class="text-3xl font-sora font-extrabold text-theme-text text-theme-v5 flex items-center gap-3">
                    <i data-lucide="alert-triangle" class="w-8 h-8"></i> Escalated Issues
                </h1>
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
            <?php if($msg === 'banned'): ?>
                <div class="bg-red-100 border border-red-300 text-red-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="gavel" class="w-5 h-5"></i> User has been permanently banned.
                </div>
            <?php elseif($msg === 'dismissed'): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="check-circle" class="w-5 h-5"></i> Escalation dismissed successfully.
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if(count($escalated_users) > 0): ?>
                    <?php foreach ($escalated_users as $eu): 
                        // FIXED: Display properly using avatar_path, applying the correct prefix
                        $eu_avatar = !empty($eu['avatar_path']) ? '../' . htmlspecialchars($eu['avatar_path']) : '';
                        $eu_ini = ini($eu['username']);
                    ?>
                    <div class="bg-white rounded-3xl p-6 shadow-cute border-2 border-theme-v3 relative hover:-translate-y-1 transition-transform">
                        <div class="absolute -top-3 -right-3 w-10 h-10 bg-theme-v5 text-white rounded-full flex items-center justify-center border-4 border-theme-bg shadow-sm">
                            <i data-lucide="alert-octagon" class="w-5 h-5"></i>
                        </div>
                        
                        <div class="flex flex-col items-center text-center mb-6 mt-2">
                            <?php if($eu_avatar): ?>
                                <img src="<?= $eu_avatar ?>" class="w-20 h-20 rounded-full object-cover shadow-md border-4 border-theme-bg2 mb-4">
                            <?php else: ?>
                                <div class="w-20 h-20 rounded-full bg-slate-200 text-slate-500 flex items-center justify-center font-bold font-sora text-xl shadow-md border-4 border-theme-bg2 mb-4">
                                    <?= $eu_ini ?>
                                </div>
                            <?php endif; ?>
                            
                            <h3 class="font-sora font-extrabold text-xl text-theme-text"><?= htmlspecialchars($eu['username']) ?></h3>
                            <p class="text-sm font-bold text-theme-t2"><?= htmlspecialchars($eu['email']) ?></p>
                            <p class="text-xs font-extrabold text-theme-v4 bg-theme-bg px-3 py-1 rounded-full mt-3 inline-block uppercase">Escalated by Mods</p>
                        </div>

                        <div class="flex gap-3 mt-auto">
                            <form action="core/admin_logic.php" method="POST" class="flex-1" onsubmit="return confirm('Dismiss this escalation? The user will NOT be banned.')">
                                <input type="hidden" name="action" value="dismiss_escalation">
                                <input type="hidden" name="target_id" value="<?= $eu['id'] ?>">
                                <button type="submit" class="w-full py-3 rounded-xl bg-theme-bg text-theme-v5 font-extrabold text-sm hover:bg-theme-v1 transition-colors">
                                    Disregard
                                </button>
                            </form>
                            
                            <form action="core/admin_logic.php" method="POST" class="flex-1" onsubmit="return confirm('PERMANENTLY BAN THIS USER? They will lose all access to their vaults.')">
                                <input type="hidden" name="action" value="quick_ban">
                                <input type="hidden" name="target_id" value="<?= $eu['id'] ?>">
                                <button type="submit" class="w-full py-3 rounded-xl bg-theme-v5 text-white font-extrabold text-sm hover:bg-theme-v6 shadow-md shadow-theme-v5/30 transition-colors">
                                    Ban User
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-span-full bg-white rounded-3xl border border-dashed border-theme-v3 p-16 flex flex-col items-center justify-center text-center shadow-cute">
                        <div class="w-24 h-24 bg-theme-bg rounded-full flex items-center justify-center text-theme-teal mb-6">
                            <i data-lucide="shield-check" class="w-12 h-12"></i>
                        </div>
                        <h2 class="text-3xl font-sora font-extrabold text-theme-text mb-2">No Escalations Found</h2>
                        <p class="text-theme-t2 font-bold text-lg">The community is safe and quiet right now.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>lucide.createIcons();</script>
</body>
</html>