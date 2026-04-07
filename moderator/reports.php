<?php
session_start();
require '../includes/db.php';

// ── SECURITY CHECK ──
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];
$u_stmt = $pdo->prepare("SELECT role, username, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || !in_array($me['role'], ['moderator', 'admin'])) {
    header("Location: ../user/dashboard.php"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// ── FETCH PENDING REPORTS ──
$stmt = $pdo->query("
    SELECT 
        r.id as report_id, r.reason, r.created_at,
        v.id as vault_id, v.title as vault_title, v.visibility,
        rep.username as reporter_name,
        own.id as owner_id, own.username as owner_name, own.account_status, own.escalated_for_ban
    FROM reports r
    JOIN vaults v ON r.vault_id = v.id
    JOIN users rep ON r.reporter_id = rep.id
    JOIN users own ON v.user_id = own.id
    WHERE r.status = 'pending'
    ORDER BY r.created_at ASC
");
$reports = $stmt->fetchAll();

// Badges
$pr = $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$pending_reports = (int)$pr->fetchColumn();
$oc = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
$open_concerns = (int)$oc->fetchColumn();

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$mod_initials = ini($me['username'] ?? 'MD');
$mod_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | TimeVaulth ModPanel</title>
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
                <h1 class="text-3xl font-sora font-extrabold text-theme-text text-theme-v5 flex items-center gap-3">
                    <i data-lucide="flag" class="w-8 h-8"></i> Pending Reports Queue
                </h1>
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
            <?php if($msg === 'dismissed'): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="check-circle" class="w-5 h-5"></i> Report dismissed safely.</div>
            <?php elseif($msg === 'takedown'): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="shield" class="w-5 h-5"></i> Vault taken down (forced private).</div>
            <?php elseif($msg === 'muted'): ?>
                <div class="bg-orange-100 border border-orange-300 text-orange-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="mic-off" class="w-5 h-5"></i> User has been muted from public posting.</div>
            <?php elseif($msg === 'escalated'): ?>
                <div class="bg-purple-100 border border-purple-300 text-purple-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="alert-triangle" class="w-5 h-5"></i> User escalated to Admin for ban review.</div>
            <?php endif; ?>
            
            <?php if($err === 'cannot_mute_admin'): ?>
                <div class="bg-red-100 border border-red-300 text-red-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="x-circle" class="w-5 h-5"></i> Error: You cannot take disciplinary action against an Admin.</div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php if($reports): foreach($reports as $r): ?>
                <div class="bg-white rounded-3xl p-6 shadow-cute border-2 border-theme-v2 flex flex-col relative hover:-translate-y-1 transition-transform">
                    
                    <div class="absolute -top-3 -right-3 px-3 py-1 bg-theme-bg text-theme-t2 text-xs font-extrabold rounded-full border-2 border-theme-v1 shadow-sm">
                        ID #<?= $r['report_id'] ?>
                    </div>

                    <div class="flex items-start gap-4 border-b border-theme-bg2 pb-4 mb-4">
                        <div class="w-12 h-12 bg-red-100 text-red-500 rounded-2xl flex items-center justify-center flex-shrink-0">
                            <i data-lucide="flag" class="w-6 h-6"></i>
                        </div>
                        <div>
                            <h3 class="font-sora font-extrabold text-xl text-theme-v5"><?= htmlspecialchars($r['reason']) ?></h3>
                            <p class="text-sm font-bold text-theme-t2 mt-1">Reported by <span class="text-theme-v4">@<?= htmlspecialchars($r['reporter_name']) ?></span> on <?= date('M j, Y g:i A', strtotime($r['created_at'])) ?></p>
                        </div>
                    </div>
                    
                    <div class="bg-theme-bg/50 rounded-2xl p-4 mb-6 space-y-3 border border-theme-v1 flex-1">
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-extrabold text-theme-t2 uppercase tracking-wide text-xs">Target Vault</span>
                            <a href="../user/utilities/view_vault.php?id=<?= $r['vault_id'] ?>" target="_blank" class="font-bold text-theme-v4 bg-white px-3 py-1 rounded-lg border border-theme-v1 hover:bg-theme-v1 transition-colors">
                                "<?= htmlspecialchars($r['vault_title']) ?>" <i data-lucide="external-link" class="w-3 h-3 inline"></i>
                            </a>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-extrabold text-theme-t2 uppercase tracking-wide text-xs">Vault Owner</span>
                            <span class="font-bold text-theme-text">@<?= htmlspecialchars($r['owner_name']) ?></span>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-extrabold text-theme-t2 uppercase tracking-wide text-xs">Owner Status</span>
                            <div class="flex items-center gap-2">
                                <?php 
                                if($r['account_status'] === 'muted') echo '<span class="bg-orange-100 text-orange-600 px-2 py-1 rounded-md text-xs font-bold">Muted</span>';
                                elseif($r['account_status'] === 'banned') echo '<span class="bg-red-100 text-red-600 px-2 py-1 rounded-md text-xs font-bold">Banned</span>';
                                else echo '<span class="bg-theme-teal/20 text-theme-teal px-2 py-1 rounded-md text-xs font-bold">Active</span>';
                                
                                if($r['escalated_for_ban']) echo '<span class="bg-purple-100 text-purple-600 px-2 py-1 rounded-md text-xs font-bold shadow-sm">Escalated</span>';
                                ?>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2 mt-auto">
                        <form action="core/mod_logic.php" method="POST" class="flex-1 min-w-[120px]">
                            <input type="hidden" name="action" value="dismiss_report">
                            <input type="hidden" name="report_id" value="<?= $r['report_id'] ?>">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-white border-2 border-theme-v1 text-theme-t2 font-extrabold text-sm hover:bg-theme-bg transition-colors flex items-center justify-center gap-2">
                                <i data-lucide="check" class="w-4 h-4"></i> Dismiss
                            </button>
                        </form>

                        <form action="core/mod_logic.php" method="POST" class="flex-1 min-w-[120px]" onsubmit="return confirm('Force this vault to Private?')">
                            <input type="hidden" name="action" value="takedown_vault">
                            <input type="hidden" name="report_id" value="<?= $r['report_id'] ?>">
                            <input type="hidden" name="vault_id" value="<?= $r['vault_id'] ?>">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-theme-v5 text-white font-extrabold text-sm hover:bg-theme-v6 shadow-md shadow-theme-v5/30 transition-colors flex items-center justify-center gap-2">
                                <i data-lucide="eye-off" class="w-4 h-4"></i> Force Private
                            </button>
                        </form>

                        <?php if($r['account_status'] !== 'muted' && $r['account_status'] !== 'banned'): ?>
                        <form action="core/mod_logic.php" method="POST" class="flex-1 min-w-[120px]" onsubmit="return confirm('Mute this user? They will not be able to post public vaults.')">
                            <input type="hidden" name="action" value="mute_user">
                            <input type="hidden" name="user_id" value="<?= $r['owner_id'] ?>">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-orange-100 text-orange-600 border-2 border-orange-200 font-extrabold text-sm hover:bg-orange-200 transition-colors flex items-center justify-center gap-2">
                                <i data-lucide="mic-off" class="w-4 h-4"></i> Mute
                            </button>
                        </form>
                        <?php endif; ?>

                        <?php if(!$r['escalated_for_ban']): ?>
                        <form action="core/mod_logic.php" method="POST" class="flex-1 min-w-[120px]" onsubmit="return confirm('Escalate to Admin for a permanent ban?')">
                            <input type="hidden" name="action" value="escalate_user">
                            <input type="hidden" name="user_id" value="<?= $r['owner_id'] ?>">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-purple-100 text-purple-600 border-2 border-purple-200 font-extrabold text-sm hover:bg-purple-200 transition-colors flex items-center justify-center gap-2">
                                <i data-lucide="alert-triangle" class="w-4 h-4"></i> Escalate
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; else: ?>
                    <div class="col-span-full bg-white rounded-3xl border border-dashed border-theme-v3 p-16 flex flex-col items-center justify-center text-center shadow-cute">
                        <div class="w-24 h-24 bg-theme-bg rounded-full flex items-center justify-center text-theme-teal mb-6">
                            <i data-lucide="shield-check" class="w-12 h-12"></i>
                        </div>
                        <h2 class="text-3xl font-sora font-extrabold text-theme-text mb-2">No Pending Reports</h2>
                        <p class="text-theme-t2 font-bold text-lg">The community is safe and peaceful today.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>lucide.createIcons();</script>
</body>
</html>