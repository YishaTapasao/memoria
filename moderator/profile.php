<?php
session_start();
require '../includes/db.php';

// ── SECURITY CHECK ──
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];

// Fetch current mod data - FIXED: Using 'avatar_path' to match DB schema
$u_stmt = $pdo->prepare("SELECT id, role, username, email, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || !in_array($me['role'], ['moderator', 'admin'])) {
    header("Location: ../user/dashboard.php"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

// ── FETCH SIDEBAR BADGES ──
$pr = $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$pending_reports = (int)$pr->fetchColumn();
$oc = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
$open_concerns = (int)$oc->fetchColumn();

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$mod_initials = ini($me['username'] ?? 'MD');
$mod_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';

// ── HANDLE PROFILE UPDATES ──
$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $new_user = trim($_POST['username']);
    $new_email = trim($_POST['email']);
    $new_pass = $_POST['new_password'];
    
    $uploaded_pic = $me['avatar_path']; // Default to current

    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
        $tmp_name = $_FILES['profile_pic']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($ext, $allowed)) {
            $new_filename = 'mod_' . $uid . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmp_name, '../uploads/' . $new_filename)) {
                $uploaded_pic = 'uploads/' . $new_filename; 
            } else {
                $err = "Failed to save the uploaded file.";
            }
        } else {
            $err = "Invalid image type. Use JPG, PNG, or WebP.";
        }
    }

    if (empty($err)) {
        try {
            if (!empty($new_pass)) {
                $hash = password_hash($new_pass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, password=?, avatar_path=? WHERE id=?");
                $stmt->execute([$new_user, $new_email, $hash, $uploaded_pic, $uid]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, avatar_path=? WHERE id=?");
                $stmt->execute([$new_user, $new_email, $uploaded_pic, $uid]);
            }
            
            // Refresh data for current view
            $me['username'] = $new_user;
            $me['email'] = $new_email;
            $me['avatar_path'] = $uploaded_pic;
            $mod_initials = ini($new_user);
            $mod_avatar = !empty($uploaded_pic) ? '../' . htmlspecialchars($uploaded_pic) : '';
            $msg = "Profile updated successfully!";
        } catch (PDOException $e) {
            $err = "Username or Email already exists.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mod Profile | TimeVaulth</title>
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
                <div class="flex items-center"><i data-lucide="flag" class="w-5 h-5 mr-3 <?= $currentPage == 'reports.php' ? 'text-white' : 'text-theme-v3' ?>"></i> Vault Reports</div>
                <?php if($pending_reports > 0): ?><span class="bg-theme-v5 text-white text-[11px] font-extrabold px-2 py-0.5 rounded-full"><?= $pending_reports ?></span><?php endif; ?>
            </a>
            <a href="concerns.php" class="w-full flex items-center justify-between px-4 py-3.5 rounded-2xl transition-all duration-300 <?= $currentPage == 'concerns.php' ? 'bg-theme-v3 text-white font-bold shadow-md shadow-theme-v3/20' : 'text-theme-t2 hover:bg-theme-bg hover:text-theme-v4 font-semibold' ?>">
                <div class="flex items-center"><i data-lucide="mail" class="w-5 h-5 mr-3 <?= $currentPage == 'concerns.php' ? 'text-white' : 'text-theme-v3' ?>"></i> User Concerns</div>
                <?php if($open_concerns > 0): ?><span class="bg-theme-v5 text-white text-[11px] font-extrabold px-2 py-0.5 rounded-full"><?= $open_concerns ?></span><?php endif; ?>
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
            <h1 class="text-3xl font-sora font-extrabold text-theme-text">Profile Settings</h1>
            
            <div class="flex items-center gap-3 bg-white pl-4 pr-2 py-2 rounded-full shadow-cute border border-theme-v1">
                <div class="text-right">
                    <p class="text-sm font-bold text-theme-text leading-tight"><?= htmlspecialchars($me['username']) ?></p>
                    <p class="text-[10px] font-extrabold text-theme-v4 uppercase tracking-wider">Moderator</p>
                </div>
                <?php if($mod_avatar): ?>
                    <img src="<?= $mod_avatar ?>" class="w-10 h-10 rounded-full border-2 border-theme-v2 object-cover">
                <?php else: ?>
                    <div class="w-10 h-10 rounded-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-bold font-sora border-2 border-white shadow-sm"><?= $mod_initials ?></div>
                <?php endif; ?>
            </div>
        </header>

        <main class="p-8 pt-4 pb-20 max-w-4xl">
            <?php if($msg): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="check-circle" class="w-5 h-5"></i> <?= $msg ?></div>
            <?php endif; ?>
            <?php if($err): ?>
                <div class="bg-red-100 border border-red-300 text-red-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3"><i data-lucide="alert-circle" class="w-5 h-5"></i> <?= $err ?></div>
            <?php endif; ?>

            <div class="bg-white rounded-[32px] shadow-cute border border-theme-v1 overflow-hidden">
                <div class="h-40 bg-gradient-to-r from-theme-v2 to-theme-v4 relative">
                    <div class="absolute inset-0 opacity-20" style="background-image: radial-gradient(white 2px, transparent 2px); background-size: 20px 20px;"></div>
                </div>
                
                <div class="px-10 pb-10">
                    <form action="" method="POST" enctype="multipart/form-data" class="space-y-8">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="relative flex justify-between items-end -mt-16 mb-8">
                            <div class="relative group cursor-pointer" onclick="document.getElementById('profilePicInput').click()">
                                <div class="w-32 h-32 rounded-full border-[6px] border-white shadow-md overflow-hidden bg-white relative">
                                    <?php if($mod_avatar): ?>
                                        <img src="<?= $mod_avatar ?>" id="avatarPreview" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <div id="avatarFallback" class="w-full h-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-sora text-3xl font-bold"><?= $mod_initials ?></div>
                                        <img src="" id="avatarPreview" class="w-full h-full object-cover hidden">
                                    <?php endif; ?>
                                    <div class="absolute inset-0 bg-black/40 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity"><i data-lucide="camera" class="w-8 h-8 text-white"></i></div>
                                </div>
                                <input type="file" name="profile_pic" id="profilePicInput" accept="image/*" class="hidden" onchange="previewImage(this)">
                            </div>
                            <span class="px-5 py-2.5 rounded-full text-sm font-extrabold bg-theme-bg text-theme-v4 border border-theme-v1 shadow-sm uppercase tracking-widest">Moderator Account</span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-bold text-theme-t2 mb-2">Username</label>
                                <input type="text" name="username" value="<?= htmlspecialchars($me['username']) ?>" class="w-full px-5 py-4 bg-theme-bg/50 border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 transition-all" required>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-theme-t2 mb-2">Email Address</label>
                                <input type="email" name="email" value="<?= htmlspecialchars($me['email']) ?>" class="w-full px-5 py-4 bg-theme-bg/50 border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 transition-all" required>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-theme-t2 mb-2">New Password <span class="text-xs font-normal opacity-60">(Leave blank to keep current)</span></label>
                            <input type="password" name="new_password" placeholder="••••••••" class="w-full px-5 py-4 bg-theme-bg/50 border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 transition-all">
                        </div>

                        <div class="flex justify-end pt-6">
                            <button type="submit" class="px-8 py-4 bg-gradient-to-r from-theme-v3 to-theme-v4 text-white font-extrabold text-lg rounded-2xl shadow-md hover:shadow-cute transition-all transform hover:-translate-y-1">
                                Save Mod Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        lucide.createIcons();
        function previewImage(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var preview = document.getElementById('avatarPreview');
                    var fallback = document.getElementById('avatarFallback');
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                    if(fallback) fallback.classList.add('hidden');
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>