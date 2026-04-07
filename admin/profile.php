<?php
session_start();
require '../includes/db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$uid = $_SESSION['user_id'];

// FIXED: Selected 'avatar_path' from users table to match schema
$u_stmt = $pdo->prepare("SELECT id, role, username, email, avatar_path FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$me = $u_stmt->fetch();

if (!$me || $me['role'] !== 'admin') {
    header("Location: ../user/dashboard.php?err=access_denied"); exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

$esc_stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE escalated_for_ban = 1");
$escalated_count = $esc_stmt->fetchColumn() ?: 0;

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
$admin_initials = ini($me['username'] ?? 'AD');

// FIXED: DB already stores "uploads/...", so just prefix "../"
$admin_avatar = !empty($me['avatar_path']) ? '../' . htmlspecialchars($me['avatar_path']) : '';

// ── HANDLE PROFILE UPDATES & PICTURE UPLOADS ──
$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $new_user = trim($_POST['username']);
    $new_email = trim($_POST['email']);
    $new_pass = $_POST['new_password'];
    
    $uploaded_pic = $me['avatar_path']; // keep existing picture by default

    // Process image if user selected a new file
    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
        $tmp_name = $_FILES['profile_pic']['tmp_name'];
        $filename = $_FILES['profile_pic']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (in_array($ext, $allowed_exts)) {
            $new_filename = 'admin_' . $uid . '_' . time() . '.' . $ext;
            $destination = '../uploads/' . $new_filename;
            
            if (move_uploaded_file($tmp_name, $destination)) {
                // FIXED: Save exactly as "uploads/filename.ext" to match DB format
                $uploaded_pic = 'uploads/' . $new_filename; 
            } else {
                $err = "Failed to save the uploaded file to directory.";
            }
        } else {
            $err = "Invalid image. Only JPG, PNG, GIF, or WebP allowed.";
        }
    }

    if (empty($err)) {
        try {
            if (!empty($new_pass)) {
                $hash = password_hash($new_pass, PASSWORD_DEFAULT);
                // FIXED: Using avatar_path
                $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, password=?, avatar_path=? WHERE id=?");
                $stmt->execute([$new_user, $new_email, $hash, $uploaded_pic, $uid]);
            } else {
                // FIXED: Using avatar_path
                $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, avatar_path=? WHERE id=?");
                $stmt->execute([$new_user, $new_email, $uploaded_pic, $uid]);
            }
            
            // Refresh session variables
            $me['username'] = $new_user;
            $me['email'] = $new_email;
            $me['avatar_path'] = $uploaded_pic;
            $admin_initials = ini($new_user);
            $admin_avatar = !empty($uploaded_pic) ? '../' . htmlspecialchars($uploaded_pic) : '';
            
            $msg = "Profile information updated successfully!";
        } catch (PDOException $e) {
            $err = "Update failed. The username or email may already be taken.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile | TimeVaulth</title>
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
                <h1 class="text-3xl font-sora font-extrabold text-theme-text">Profile Settings</h1>
            </div>
            
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-3 bg-white pl-4 pr-2 py-2 rounded-full shadow-cute border border-theme-v1">
                    <div class="text-right">
                        <p class="text-sm font-bold text-theme-text leading-tight"><?= htmlspecialchars($me['username']) ?></p>
                        <p class="text-[10px] font-extrabold text-theme-v4 uppercase tracking-wider">Super Admin</p>
                    </div>
                    <?php if($admin_avatar): ?>
                        <img src="<?= $admin_avatar ?>" class="w-10 h-10 rounded-full border-2 border-theme-v2 object-cover" id="headerAvatar">
                    <?php else: ?>
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-bold font-sora border-2 border-white shadow-sm" id="headerAvatarFallback">
                            <?= $admin_initials ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <main class="p-8 pt-4 pb-20 max-w-4xl">
            <?php if($msg): ?>
                <div class="bg-theme-teal/10 border border-theme-teal text-theme-teal px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="check-circle" class="w-5 h-5"></i> <?= $msg ?>
                </div>
            <?php endif; ?>
            <?php if($err): ?>
                <div class="bg-red-100 border border-red-300 text-red-700 px-6 py-4 rounded-2xl font-bold mb-6 flex items-center gap-3">
                    <i data-lucide="alert-triangle" class="w-5 h-5"></i> <?= $err ?>
                </div>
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
                                    <?php if($admin_avatar): ?>
                                        <img src="<?= $admin_avatar ?>" id="avatarPreview" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <div id="avatarFallback" class="w-full h-full bg-gradient-to-br from-theme-v3 to-theme-v5 text-white flex items-center justify-center font-sora text-3xl font-bold">
                                            <?= $admin_initials ?>
                                        </div>
                                        <img src="" id="avatarPreview" class="w-full h-full object-cover hidden">
                                    <?php endif; ?>
                                    
                                    <div class="absolute inset-0 bg-black/40 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <i data-lucide="upload" class="w-8 h-8 text-white"></i>
                                    </div>
                                </div>
                                <button type="button" class="absolute bottom-1 right-1 p-2 bg-theme-v4 rounded-full border-2 border-white shadow-md text-white hover:bg-theme-v5 transition-colors">
                                    <i data-lucide="camera" class="w-4 h-4"></i>
                                </button>
                                <input type="file" name="profile_pic" id="profilePicInput" accept="image/*" class="hidden" onchange="previewImage(this)">
                            </div>
                            <span class="px-5 py-2.5 rounded-full text-sm font-extrabold bg-theme-bg text-theme-v4 border border-theme-v1 shadow-sm uppercase tracking-widest">
                                Administrator
                            </span>
                        </div>

                        <div>
                            <h3 class="font-sora font-extrabold text-xl text-theme-text mb-4 border-b border-theme-bg2 pb-2">Account Info</h3>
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
                        </div>

                        <div>
                            <h3 class="font-sora font-extrabold text-xl text-theme-text mb-4 border-b border-theme-bg2 pb-2 mt-8">Change Password</h3>
                            <p class="text-sm font-bold text-theme-v3 mb-4">Leave this blank if you do not want to change your current password.</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-bold text-theme-t2 mb-2">New Password</label>
                                    <input type="password" name="new_password" placeholder="••••••••" class="w-full px-5 py-4 bg-theme-bg/50 border border-theme-v1 rounded-2xl font-bold text-theme-text focus:outline-none focus:border-theme-v4 focus:ring-2 focus:ring-theme-v1 transition-all">
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end pt-6">
                            <button type="submit" class="px-8 py-4 bg-gradient-to-r from-theme-v3 to-theme-v4 text-white font-extrabold text-lg rounded-2xl shadow-md hover:shadow-cute transition-all transform hover:-translate-y-1">
                                Save Profile Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        lucide.createIcons();

        // Image preview logic for immediate feedback when uploading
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