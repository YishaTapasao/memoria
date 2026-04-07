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

// ── FETCH OPEN CONCERNS ──
$stmt = $pdo->query("
    SELECT t.id, t.subject, t.message, t.created_at, t.status,
           u.id as user_id, u.username, u.avatar_path
    FROM support_tickets t
    JOIN users u ON t.user_id = u.id
    WHERE t.status = 'open'
    ORDER BY t.created_at ASC
");
$concerns = $stmt->fetchAll();

// Badges
$pr = $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$pending_reports = (int)$pr->fetchColumn();
$oc = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
$open_concerns = (int)$oc->fetchColumn();

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$mod_initials = ini($me['username'] ?? 'MD');
$mod_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';

$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Concerns | TimeVaulth ModPanel</title>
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
                <h1 class="text-3xl font-sora font-extrabold text-theme-text text-theme-teal flex items-center gap-3">
                    <i data-lucide="inbox" class="w-8 h-8"></i> User Support Inbox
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
            <?php if($msg === 'resolved'): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="check-circle" class="w-5 h-5"></i> Ticket marked as resolved and removed from the queue.
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if($concerns): foreach($concerns as $c): 
                    $user_avatar = !empty($c['avatar_path']) ? '../' . htmlspecialchars($c['avatar_path']) : '';
                    $user_ini = ini($c['username']);
                ?>
                <div class="bg-white rounded-3xl p-6 shadow-cute border-2 border-theme-v1 flex flex-col hover:-translate-y-1 transition-transform relative overflow-hidden">
                    <div class="absolute top-0 left-0 w-full h-1 bg-theme-teal"></div>
                    
                    <div class="flex items-center gap-4 mb-6">
                        <div class="w-12 h-12 rounded-full overflow-hidden border-2 border-theme-bg2 flex-shrink-0 bg-theme-bg flex items-center justify-center font-bold text-theme-t2">
                            <?php if($user_avatar): ?>
                                <img src="<?= $user_avatar ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <?= $user_ini ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h3 class="font-sora font-extrabold text-theme-text text-base">@<?= htmlspecialchars($c['username']) ?></h3>
                            <p class="text-[11px] font-bold text-theme-t2 uppercase tracking-wide"><?= date('M j, Y • g:i A', strtotime($c['created_at'])) ?></p>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <span class="inline-block px-3 py-1 rounded-lg bg-theme-teal/10 text-theme-teal text-[10px] font-extrabold uppercase tracking-widest mb-2 border border-theme-teal/20">
                            🏷️ <?= htmlspecialchars($c['subject']) ?>
                        </span>
                        <div class="bg-theme-bg/30 rounded-2xl p-4 border border-theme-v1 text-sm leading-relaxed text-theme-text italic">
                            "<?= htmlspecialchars($c['message']) ?>"
                        </div>
                    </div>

                    <div class="mt-auto pt-4">
                        <form action="core/mod_logic.php" method="POST" class="m-0">
                            <input type="hidden" name="action" value="resolve_concern">
                            <input type="hidden" name="ticket_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="w-full py-3 rounded-xl bg-white border-2 border-theme-teal text-theme-teal font-extrabold text-sm hover:bg-theme-teal hover:text-white transition-all flex items-center justify-center gap-2 shadow-sm">
                                <i data-lucide="check-circle-2" class="w-4 h-4"></i> Mark as Resolved
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; else: ?>
                    <div class="col-span-full bg-white rounded-3xl border border-dashed border-theme-teal p-16 flex flex-col items-center justify-center text-center shadow-cute">
                        <div class="w-24 h-24 bg-theme-bg rounded-full flex items-center justify-center text-theme-teal mb-6">
                            <i data-lucide="mail-check" class="w-12 h-12"></i>
                        </div>
                        <h2 class="text-3xl font-sora font-extrabold text-theme-text mb-2">Inbox Zero!</h2>
                        <p class="text-theme-t2 font-bold text-lg">No users need support at the moment. Excellent work!</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>lucide.createIcons();</script>
</body>
</html>