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

// ── FETCH USERS WITH SEARCH ──
$search = trim($_GET['q'] ?? '');
// FIXED: Selecting avatar_path to match actual DB schema
$query = "SELECT id, username, email, avatar_path, role, subscription_tier, account_status, created_at, escalated_for_ban FROM users";
$params = [];

if ($search !== '') {
    $query .= " WHERE username LIKE ? OR email LIKE ?";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$query .= " ORDER BY id DESC LIMIT 100"; 

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

$esc_stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE escalated_for_ban = 1");
$escalated_count = $esc_stmt->fetchColumn() ?: 0;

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
    <title>Manage Users | TimeVaulth</title>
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
        .modal-open { overflow: hidden; }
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

    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto relative">
        <header class="h-24 px-8 flex items-center justify-between sticky top-0 z-10">
            <div>
                <h1 class="text-3xl font-sora font-extrabold text-theme-text">User Base</h1>
            </div>
            
            <form method="GET" class="flex items-center gap-3">
                <div class="relative w-72">
                    <i data-lucide="search" class="w-5 h-5 absolute left-4 top-1/2 transform -translate-y-1/2 text-theme-v4"></i>
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search users by name/email" class="w-full pl-11 pr-4 py-3 rounded-full bg-white border border-theme-v1 focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 shadow-sm font-bold text-theme-text placeholder-theme-v3/50 transition-all">
                </div>
                <button type="submit" class="bg-gradient-to-r from-theme-v3 to-theme-v4 text-white p-3 rounded-full shadow-md hover:shadow-cute transition-all"><i data-lucide="arrow-right" class="w-5 h-5"></i></button>
            </form>
        </header>

        <main class="p-8 pt-4 pb-20">
            <?php if($msg === 'user_updated'): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="check-circle" class="w-5 h-5"></i> User updated successfully.
                </div>
            <?php endif; ?>

            <div class="bg-white rounded-3xl shadow-cute border border-theme-v1 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-theme-bg border-b border-theme-v1">
                            <tr>
                                <th class="px-6 py-5 text-sm font-sora font-extrabold text-theme-text uppercase tracking-wider">User</th>
                                <th class="px-6 py-5 text-sm font-sora font-extrabold text-theme-text uppercase tracking-wider">Role</th>
                                <th class="px-6 py-5 text-sm font-sora font-extrabold text-theme-text uppercase tracking-wider">Tier</th>
                                <th class="px-6 py-5 text-sm font-sora font-extrabold text-theme-text uppercase tracking-wider">Status</th>
                                <th class="px-6 py-5 text-sm font-sora font-extrabold text-theme-text uppercase tracking-wider text-right">Edit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme-bg2">
                            <?php foreach ($users as $u): 
                                // FIXED: Display properly using avatar_path, applying correct prefix
                                $u_avatar = !empty($u['avatar_path']) ? '../' . htmlspecialchars($u['avatar_path']) : '';
                                $u_ini = ini($u['username']);
                            ?>
                            <tr class="hover:bg-theme-bg/30 transition-colors">
                                <td class="px-6 py-4 flex items-center gap-4">
                                    <div class="relative">
                                        <?php if($u_avatar): ?>
                                            <img src="<?= $u_avatar ?>" class="w-12 h-12 rounded-2xl object-cover shadow-sm border border-theme-v1">
                                        <?php else: ?>
                                            <div class="w-12 h-12 rounded-2xl bg-theme-v2 text-white flex items-center justify-center font-bold font-sora shadow-sm border border-theme-v1">
                                                <?= $u_ini ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if($u['escalated_for_ban']): ?>
                                            <div class="absolute -top-1 -right-1 w-4 h-4 bg-theme-v5 rounded-full border-2 border-white flex items-center justify-center animate-pulse" title="Escalated for Ban"></div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <p class="font-bold text-theme-text text-base"><?= htmlspecialchars($u['username']) ?></p>
                                        <p class="text-xs font-bold text-theme-t2"><?= htmlspecialchars($u['email']) ?></p>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-600 rounded-lg text-xs font-extrabold uppercase tracking-wide">
                                        <?= htmlspecialchars($u['role']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <?php 
                                        $tColor = 'bg-slate-100 text-slate-600';
                                        if($u['subscription_tier'] == 'pro') $tColor = 'bg-indigo-100 text-indigo-700';
                                        if($u['subscription_tier'] == 'ultra') $tColor = 'bg-gradient-to-r from-theme-text to-slate-800 text-yellow-400';
                                    ?>
                                    <span class="px-3 py-1 <?= $tColor ?> rounded-lg text-xs font-extrabold uppercase tracking-wide">
                                        <?= htmlspecialchars($u['subscription_tier']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <?php 
                                        $sColor = 'bg-theme-teal/20 text-theme-teal';
                                        if($u['account_status'] == 'banned') $sColor = 'bg-theme-v5/20 text-theme-v5';
                                        if($u['account_status'] == 'muted') $sColor = 'bg-orange-100 text-orange-600';
                                    ?>
                                    <span class="px-3 py-1 <?= $sColor ?> rounded-lg text-xs font-extrabold uppercase tracking-wide">
                                        <?= htmlspecialchars($u['account_status']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <button onclick='openManageModal(<?= json_encode($u) ?>)' class="w-10 h-10 rounded-2xl bg-white border border-theme-v1 text-theme-v4 hover:bg-theme-v3 hover:text-white hover:shadow-md transition-all flex items-center justify-center ml-auto">
                                        <i data-lucide="settings-2" class="w-5 h-5"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <div id="manageModal" class="fixed inset-0 bg-theme-text/40 backdrop-blur-sm z-50 hidden flex items-center justify-center opacity-0 transition-opacity duration-300">
        <div class="bg-white rounded-[32px] w-[90%] max-w-md shadow-2xl border border-theme-v1 transform scale-95 transition-transform duration-300 overflow-hidden" id="modalCard">
            <div class="px-8 py-6 border-b border-theme-bg2 flex justify-between items-center bg-theme-bg/50">
                <h3 class="font-sora font-extrabold text-xl text-theme-text" id="mTitle">Manage User</h3>
                <button onclick="closeModal()" class="text-theme-v4 hover:bg-theme-v1 p-2 rounded-full transition-colors"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
            
            <div class="p-8">
                <form action="core/admin_logic.php" method="POST" class="space-y-5">
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="target_id" id="mUserId" value="">
                    
                    <div>
                        <label class="block text-sm font-bold text-theme-t2 mb-2">System Role</label>
                        <select name="role" id="mRole" class="w-full px-4 py-3 bg-theme-bg border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 appearance-none">
                            <option value="user">User</option>
                            <option value="moderator">Moderator</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-theme-t2 mb-2">Subscription Tier</label>
                        <select name="tier" id="mTier" class="w-full px-4 py-3 bg-theme-bg border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 appearance-none">
                            <option value="standard">Standard</option>
                            <option value="pro">Pro</option>
                            <option value="ultra">Ultra</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-theme-t2 mb-2">Account Status</label>
                        <select name="status" id="mStatus" class="w-full px-4 py-3 bg-theme-bg border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 appearance-none">
                            <option value="active">Active</option>
                            <option value="muted">Muted</option>
                            <option value="banned">Banned</option>
                        </select>
                    </div>

                    <div id="escWrap" class="p-4 bg-theme-v1/30 border border-theme-v3 rounded-2xl hidden">
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="checkbox" name="clear_escalation" value="1" checked class="w-5 h-5 text-theme-v5 rounded focus:ring-theme-v5 border-theme-v3">
                            <span class="text-sm font-bold text-theme-v5">Clear "Escalated for Ban" flag</span>
                        </label>
                    </div>

                    <button type="submit" class="w-full mt-4 bg-gradient-to-r from-theme-v3 to-theme-v4 text-white font-extrabold text-lg py-4 rounded-2xl shadow-md hover:shadow-cute transition-all transform hover:-translate-y-1">
                        Apply Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
        
        const modal = document.getElementById('manageModal');
        const modalCard = document.getElementById('modalCard');

        function openManageModal(user) {
            document.getElementById('mTitle').textContent = 'Manage @' + user.username;
            document.getElementById('mUserId').value = user.id;
            document.getElementById('mRole').value = user.role;
            document.getElementById('mTier').value = user.subscription_tier;
            document.getElementById('mStatus').value = user.account_status;

            const escWrap = document.getElementById('escWrap');
            if (user.escalated_for_ban == 1) { escWrap.classList.remove('hidden'); } 
            else { escWrap.classList.add('hidden'); }

            document.body.classList.add('modal-open');
            modal.classList.remove('hidden');
            setTimeout(() => {
                modal.classList.remove('opacity-0');
                modalCard.classList.remove('scale-95');
            }, 10);
        }

        function closeModal() {
            modal.classList.add('opacity-0');
            modalCard.classList.add('scale-95');
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.classList.remove('modal-open');
            }, 300);
        }
    </script>
</body>
</html>