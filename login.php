<?php
session_start();

// ── 1. Route logged-in users to their proper dashboards ──
if (isset($_SESSION['user_id'])) { 
    $role = $_SESSION['role'] ?? 'user';
    if ($role === 'admin') { header("Location: admin/dashboard.php"); exit; }
    elseif ($role === 'moderator') { header("Location: moderator/dashboard.php"); exit; }
    else { header("Location: user/dashboard.php"); exit; }
}

require 'includes/db.php';
$error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user = trim($_POST['username']);
    $pass = $_POST['password'];
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$user]);
    $u = $stmt->fetch();
    
    if ($u) {
        // ── 2. Block Banned Users ──
        if ($u['account_status'] === 'banned') {
            $error = "Your account has been banned by an administrator.";
        } 
        // ── 3. Verify Password and Route by Role ──
        elseif (password_verify($pass, $u['password'])) {
            $_SESSION['user_id'] = $u['id'];
            $_SESSION['username'] = $u['username'];
            $_SESSION['role'] = $u['role']; // Save role to session so we remember it
            
            if ($u['role'] === 'admin') {
                header("Location: admin/dashboard.php");
            } elseif ($u['role'] === 'moderator') {
                header("Location: moderator/dashboard.php");
            } else {
                header("Location: user/dashboard.php");
            }
            exit;
        } else {
            $error = "Invalid username or password.";
        }
    } else { 
        $error = "Invalid username or password."; 
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — Memoria: Time Capsule</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#FFE4DC;--bg2:#FFDDD5;--v2:#FF9A8B;--v3:#FF4F3B;--v4:#FF4F3B;--v5:#FF6B5B;--v6:#FF9A8B;--pink:#D63B28;--teal:#1D9E75;--white:#FFFFFF;--t2:#7A4A42;--t3:#B08080;--border:rgba(255,79,59,.32)}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Nunito',sans-serif;background:linear-gradient(160deg,#FFE4DC,#FFCFBF);color:#1A1A1A;min-height:100vh;display:flex;flex-direction:column;cursor:none}
#dot{position:fixed;width:9px;height:9px;background:#FF4F3B;border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%)}
#ring{position:fixed;width:30px;height:30px;border:1.5px solid #FF4F3B;border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .13s ease,top .13s ease,width .25s,height .25s,border-color .25s;opacity:.6}
.page-bg{position:fixed;inset:0;z-index:0;overflow:hidden}
.blob{position:absolute;border-radius:50%;filter:blur(80px);pointer-events:none;animation:blobMove ease-in-out infinite}
.topbar{position:fixed;top:0;left:0;right:0;z-index:100;display:flex;align-items:center;justify-content:space-between;padding:.9rem 4rem;background:rgba(255,228,220,.92);backdrop-filter:blur(18px);border-bottom:1.5px solid rgba(255,79,59,.28);box-shadow:0 2px 20px rgba(255,79,59,.1)}
.logo{display:flex;align-items:center;gap:.55rem;font-family:'Sora',sans-serif;font-size:1.25rem;font-weight:800;color:#FF4F3B;text-decoration:none}
.logo-mark{width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#FF4F3B,#D63B28);display:flex;align-items:center;justify-content:center;font-size:.9rem}
.topbar-link{color:#8C5A52;text-decoration:none;font-size:.82rem;font-weight:700;transition:color .3s}
.topbar-link:hover{color:#FF4F3B}
.auth-wrap{flex:1;display:flex;align-items:center;justify-content:center;padding:6rem 1.5rem 3rem;position:relative;z-index:1}
.auth-grid{display:grid;grid-template-columns:1fr 1fr;gap:5rem;align-items:center;max-width:1000px;width:100%}
.auth-left{animation:fadeLeft .8s .1s ease both}
.auth-brand{display:flex;align-items:center;gap:.6rem;font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:800;color:#FF4F3B;margin-bottom:2rem}
.auth-brand-ico{width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,#FF4F3B,#D63B28);display:flex;align-items:center;justify-content:center;font-size:1.1rem}
.auth-tagline{font-family:'Sora',sans-serif;font-size:clamp(1.6rem,3vw,2.4rem);font-weight:800;line-height:1.2;margin-bottom:1rem}
.auth-tagline .g{background:linear-gradient(120deg,#FF4F3B,#D63B28);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.auth-desc{font-size:.9rem;color:#7A4A42;line-height:1.8;margin-bottom:2rem}
.auth-perks{display:flex;flex-direction:column;gap:.75rem}
.perk{display:flex;align-items:center;gap:.8rem;font-size:.85rem;color:#5C3D38}
.perk-ico{width:34px;height:34px;border-radius:10px;background:rgba(255,79,59,.15);border:1.5px solid rgba(255,79,59,.3);display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0}
.auth-card{background:rgba(255,255,255,.96);border:1.5px solid rgba(255,79,59,.25);border-radius:26px;padding:2.8rem 2.5rem;box-shadow:0 30px 70px rgba(255,79,59,.18);animation:fadeRight .8s .2s ease both;width:100%}
.card-head{text-align:center;margin-bottom:2rem}
.card-head h2{font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:800;color:#1A1A1A;margin-bottom:.4rem}
.card-head p{font-size:.82rem;color:#8C6058}
.form-group{margin-bottom:1.2rem;position:relative}
.form-label{display:block;font-size:.78rem;font-weight:800;color:#FF4F3B;letter-spacing:.1em;text-transform:uppercase;margin-bottom:.5rem}
.form-input{width:100%;padding:.85rem 1.1rem .85rem 2.9rem;background:#FFF5F3;border:1.5px solid rgba(255,79,59,.3);border-radius:12px;color:#1A1A1A;font-family:'Nunito',sans-serif;font-size:.92rem;font-weight:600;outline:none;transition:border-color .3s,box-shadow .3s}
.form-input::placeholder{color:#C4A09A}
.form-input:focus{border-color:#FF4F3B;box-shadow:0 0 0 4px rgba(255,79,59,.15)}
.input-ico{position:absolute;left:.9rem;top:2.35rem;font-size:1rem;pointer-events:none}
.btn-submit{width:100%;padding:1rem;background:linear-gradient(135deg,#FF4F3B,#D63B28);border:none;border-radius:12px;color:#fff;font-family:'Nunito',sans-serif;font-size:.95rem;font-weight:800;cursor:none;letter-spacing:.05em;box-shadow:0 6px 28px rgba(255,79,59,.45);transition:all .28s;margin-top:.5rem}
.btn-submit:hover{transform:translateY(-2px);box-shadow:0 12px 40px rgba(255,79,59,.65)}
.divider{display:flex;align-items:center;gap:.8rem;margin:1.4rem 0;color:var(--t3);font-size:.78rem}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:rgba(255,79,59,.2)}
.alert-error{background:rgba(255,79,59,.1);border:1px solid rgba(255,79,59,.35);border-radius:10px;padding:.7rem 1rem;font-size:.82rem;color:#C0392B;margin-bottom:1.2rem;display:flex;align-items:center;gap:.5rem}
.alert-success{background:rgba(29,158,117,.1);border:1px solid rgba(29,158,117,.3);border-radius:10px;padding:.7rem 1rem;font-size:.82rem;color:#158060;margin-bottom:1.2rem;display:flex;align-items:center;gap:.5rem}
.card-foot{text-align:center;margin-top:1.5rem;font-size:.82rem;color:#8C6058}
.card-foot a{color:#FF4F3B;text-decoration:none;font-weight:800;transition:color .3s}
.card-foot a:hover{color:#D63B28}
.page-footer{position:relative;z-index:1;text-align:center;padding:1.5rem;font-size:.75rem;color:#B08080;border-top:1px solid rgba(255,79,59,.15)}
@keyframes blobMove{0%,100%{transform:translate(0,0) scale(1)}33%{transform:translate(30px,-22px) scale(1.07)}66%{transform:translate(-20px,16px) scale(.94)}}
@keyframes fadeLeft{from{opacity:0;transform:translateX(-28px)}to{opacity:1;transform:translateX(0)}}
@keyframes fadeRight{from{opacity:0;transform:translateX(28px)}to{opacity:1;transform:translateX(0)}}
@media(max-width:780px){.auth-grid{grid-template-columns:1fr}.auth-left{display:none}.topbar{padding:.9rem 1.5rem}}
</style>
</head>
<body>
<div id="dot"></div><div id="ring"></div>
<div class="page-bg">
  <div class="blob" style="width:500px;height:500px;background:rgba(255,79,59,.35);top:-10%;left:-10%;opacity:1;animation-duration:16s"></div>
  <div class="blob" style="width:400px;height:400px;background:rgba(255,79,59,.2);bottom:5%;right:-8%;opacity:1;animation-duration:20s;animation-delay:-7s"></div>
  <div class="blob" style="width:300px;height:300px;background:rgba(255,150,100,.22);top:40%;left:40%;opacity:1;animation-duration:14s;animation-delay:-3s"></div>
</div>
<div class="topbar">
  <a class="logo" href="index.php"><div class="logo-mark">⏳</div>TimeVaulth</a>
  <a href="register.php" class="topbar-link">New here? Create account →</a>
</div>
<div class="auth-wrap">
  <div class="auth-grid">
    <div class="auth-left">
      <div class="auth-brand"><div class="auth-brand-ico">⏳</div>TimeVaulth</div>
      <h2 class="auth-tagline">Welcome back,<br><span class="g">memory keeper.</span></h2>
      <p class="auth-desc">Your sealed vaults are waiting. Unlock the memories you saved for this very moment.</p>
      <div class="auth-perks">
        <div class="perk"><div class="perk-ico">🔐</div><span>All your vaults, perfectly preserved</span></div>
        <div class="perk"><div class="perk-ico">🔔</div><span>Get notified when a vault unlocks</span></div>
        <div class="perk"><div class="perk-ico">👥</div><span>See what friends shared with you</span></div>
        <div class="perk"><div class="perk-ico">🏆</div><span>Check your streak &amp; achievements</span></div>
      </div>
    </div>
    <div class="auth-card">
      <div class="card-head">
        <h2>🔑 Sign In</h2>
        <p>Enter your credentials to access your vaults</p>
      </div>
      <?php if ($error): ?><div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
      <?php if (isset($_GET['msg']) && $_GET['msg'] === 'registered'): ?><div class="alert-success">✅ Account created! Welcome to TimeVaulth.</div><?php endif; ?>
      <form method="POST" autocomplete="on">
        <div class="form-group">
          <label class="form-label">Username</label>
          <span class="input-ico">👤</span>
          <input class="form-input" type="text" name="username" placeholder="your_username" required autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Password</label>
          <span class="input-ico">🔒</span>
          <input class="form-input" type="password" name="password" placeholder="••••••••" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn-submit">Sign In to TimeVaulth →</button>
      </form>
      <div class="divider">or</div>
      <div class="card-foot">New traveler? <a href="register.php">Create your account</a></div>
    </div>
  </div>
</div>
<div class="page-footer">© 2025 TimeVaulth — Lock memories. Unlock joy. 🧡</div>
<script>
const dot=document.getElementById('dot'),ring=document.getElementById('ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='40px';ring.style.height='40px';ring.style.borderColor='#FF4F3B'});
  el.addEventListener('mouseleave',()=>{ring.style.width='30px';ring.style.height='30px';ring.style.borderColor='#FF4F3B'});
});
</script>
</body>
</html>