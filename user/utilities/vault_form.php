<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);
$v        = ['title'=>'','story'=>'','mood'=>'Happy','unlock_date'=>'','visibility'=>'private','target_lat'=>'','target_lng'=>'','cover_path'=>''];
$edit_mode= false;

// Grab coordinates from map.php if they exist in the URL
$lat = htmlspecialchars($_GET['lat'] ?? '');
$lng = htmlspecialchars($_GET['lng'] ?? '');

if (isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM vaults WHERE id = ? AND user_id = ?");
    $stmt->execute([(int)$_GET['id'], $uid]);
    $res  = $stmt->fetch();
    if ($res) { 
        $v = $res; 
        $edit_mode = true; 
        
        // FIX: Only load DB coordinates if the URL doesn't already have new ones from map.php
        if (empty($lat) && !empty($v['target_lat'])) $lat = $v['target_lat'];
        if (empty($lng) && !empty($v['target_lng'])) $lng = $v['target_lng'];
        
        // Fetch existing files for editing
        $fstmt = $pdo->prepare("SELECT id, file_name, file_path FROM vault_files WHERE vault_id = ?");
        $fstmt->execute([(int)$v['id']]);
        $existing_files = $fstmt->fetchAll();
    }
} else {
    $existing_files = [];
}

// AJAX — live friend search
if (isset($_GET['search_users'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("
        SELECT u.username FROM users u
        JOIN friendships f
          ON (f.user_id = ? AND f.friend_id = u.id)
          OR (f.friend_id = ? AND f.user_id  = u.id)
        WHERE f.status = 'accepted' AND u.id != ? AND u.username LIKE ?
        LIMIT 8
    ");
    $stmt->execute([$uid, $uid, $uid, '%'.$q.'%']);
    echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));
    exit;
}

// Tier & slot info
$u_stmt = $pdo->prepare("SELECT subscription_tier FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$tier        = $u_stmt->fetchColumn() ?: 'standard';
$tier_limits = ['standard'=>10,'pro'=>50,'ultra'=>PHP_INT_MAX];
$vault_limit = $tier_limits[$tier] ?? 10;
$vc_stmt     = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id = ? AND is_archived = 0");
$vc_stmt->execute([$uid]);
$vault_count = (int)$vc_stmt->fetchColumn();
$slots_left  = $vault_limit === PHP_INT_MAX ? '∞' : max(0, $vault_limit - $vault_count);

// ADDED: Tier size limits for total vault attachments
$tier_size_limits = [
    'standard' => 50 * 1024 * 1024,   // 50 MB
    'pro'      => 250 * 1024 * 1024,  // 250 MB
    'ultra'    => 1024 * 1024 * 1024  // 1 GB
];
$max_vault_size = $tier_size_limits[$tier] ?? $tier_size_limits['standard'];
$display_size_limit = $tier === 'ultra' ? '1 GB' : ($max_vault_size / 1048576) . ' MB';

$err     = $_GET['err'] ?? '';
$err_map = [
    'missing_fields' => 'Please fill in the title and unlock date.',
    'past_date'      => 'Unlock date must be set in the future.',
    'limit_reached'  => 'Vault limit reached. Upgrade your plan to create more.',
    'size_limit'     => 'Total file size exceeds your tier limit. Please upgrade or remove some files.',
    'muted'          => 'Your account is restricted. You cannot create Public or Friends-only vaults.',
];

function ini(string $n): string { return strtoupper(substr($n,0,2)); }

$su = $pdo->prepare("SELECT * FROM users WHERE id=?");
$su->execute([$uid]); $u = $su->fetch();

// ADDED BORDER LOGIC HERE
$BORDER_CSS = [
  'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
  'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
  'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
  'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
  'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
  'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
  'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$my_brd = $BORDER_CSS[$u['equipped_border'] ?? 'border-none'] ?? $BORDER_CSS['border-none'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $edit_mode ? 'Edit Vault' : 'Seal New Vault' ?> — TimeVaulth</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=Nunito:wght@300;400;600;700;800;900&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════
   TOKENS (Matching Dashboard/Profile)
══════════════════════════════════════ */
:root{
  --coral:#FF6B5B; --coral-l:#FFE8E4; --coral-d:#E8503F;
  --peach:#FFF0ED; --white:#FFFFFF; --card:#FFFFFF; --surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07); --txt:#222; --txt2:#777; --txt3:#BDBDBD;
  --teal:#1D9E75; --teal-l:#E0F5EE; --gold:#F5A623;
  --easing:cubic-bezier(.25,1,.5,1);
}

*, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
  font-family: 'Nunito', sans-serif; background: var(--peach);
  color: var(--txt); display: flex; height: 100vh; overflow: hidden; cursor: none;
}

/* ── CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}
body:has(a:hover) #cur-dot,body:has(button:hover) #cur-dot,body:has(.clickable:hover) #cur-dot,body:has(label:hover) #cur-dot{width:14px;height:14px}

/* ════════════════════════════════
   ROOT LAYOUT (3-col)
════════════════════════════════ */
.root { display: flex; width: 100%; padding: 16px; gap: 12px; }

/* ════════════════════════════════
   COL 1 — LEFT SIDEBAR
════════════════════════════════ */
.l-sidebar{
  width:72px;min-width:72px; display:flex;flex-direction:column;align-items:center; gap:0;
  padding:0 0 12px; overflow:hidden; flex-shrink:0; transition:width .35s var(--easing),min-width .35s var(--easing);
}
.l-sidebar.wide{width:200px;min-width:200px}
.ls-top{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--bdr);flex-shrink:0;min-height:58px;width:100%}
.ls-brand{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing);flex:1}
.l-sidebar.wide .ls-brand{opacity:1;max-width:120px}
.ls-hamburger{width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:transparent;border:none;color:var(--txt2);font-size:1rem;cursor:none;transition:all .25s var(--easing)}
.ls-hamburger:hover{background:var(--coral-l);color:var(--coral)}
.ls-nav{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column;gap:2px;width:100%;padding:.4rem .5rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.ls-nav::-webkit-scrollbar{width:3px}
.ls-nav::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}
.ls-section{font-size:.55rem;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:var(--txt3);padding:.5rem .55rem .18rem;white-space:nowrap;opacity:0;max-height:0;overflow:hidden;transition:opacity .2s,max-height .3s var(--easing)}
.l-sidebar.wide .ls-section{opacity:1;max-height:24px}
.ls-icon{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;gap:0;font-size:1.1rem;text-decoration:none;color:var(--txt3);transition:all .3s var(--easing);position:relative;cursor:none;flex-shrink:0;overflow:hidden;white-space:nowrap}
.l-sidebar.wide .ls-icon{width:100%;justify-content:flex-start;padding:0 .65rem;gap:.65rem}
.ls-icon:hover{background:var(--coral-l);color:var(--coral)}
.ls-icon.on{background:var(--coral);color:#fff;box-shadow:0 6px 20px rgba(255,107,91,.35)}
.ls-icon .ls-lbl{font-size:.8rem;font-weight:700;opacity:0;max-width:0;overflow:hidden;transition:opacity .2s .05s,max-width .3s var(--easing);pointer-events:none;white-space:nowrap}
.l-sidebar.wide .ls-icon .ls-lbl{opacity:1;max-width:140px}
.ls-icon::after{content:attr(data-t);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--txt);color:#fff;font-size:.68rem;font-weight:700;padding:.22rem .6rem;border-radius:8px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .2s;z-index:999;font-family:'Nunito',sans-serif}
.l-sidebar:not(.wide) .ls-icon:hover::after{opacity:1}
.ls-div{width:36px;height:1px;background:var(--bdr);margin:6px 0}
.ls-bottom{padding:.75rem .5rem;border-top:1px solid var(--bdr);flex-shrink:0;width:100%}
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s var(--easing);overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;border:2.5px solid var(--coral-l);transition:transform .25s var(--easing)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfav-wrap:hover .ls-selfav{transform:scale(1.08)}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ════════════════════════════════
   COL 2 — MAIN WHITE CARD (Form)
════════════════════════════════ */
.main-card{
  flex:1;min-width:0; background:var(--white); border-radius:28px;
  box-shadow:0 12px 48px rgba(255,107,91,.08); display:flex;flex-direction:column; overflow:hidden;
}

.mc-top{
  display:flex;align-items:center;gap:12px; padding:18px 24px 14px; flex-shrink:0; border-bottom:1px solid rgba(0,0,0,.04);
}
.mc-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap}
.mc-spacer{flex:1}
.mc-btn{
  width:36px;height:36px;border-radius:12px;background:var(--surf);border:none;
  display:flex;align-items:center;justify-content:center;font-size:.9rem;
  cursor:none;transition:all .3s var(--easing);color:var(--txt2);text-decoration:none;
}
.mc-btn:hover{background:var(--coral-l);color:var(--coral)}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

.mc-body{
  flex:1;overflow-y:auto;padding:24px 32px 40px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;
}
.mc-body::-webkit-scrollbar{width:5px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* Progress Strip */
.progress-strip {
  display: flex; align-items: center; gap: 1rem;
  padding: 16px 20px; background: var(--surf); border-radius: 20px;
  margin-bottom: 24px; border: 1.5px solid var(--bdr);
}
.ps-label { font-size: .75rem; font-weight: 800; color: var(--txt2); text-transform: uppercase; letter-spacing: .08em; white-space: nowrap; }
.ps-track { flex: 1; height: 6px; background: rgba(0,0,0,.05); border-radius: 100px; overflow: hidden; }
.ps-fill { height: 100%; background: var(--coral); border-radius: 100px; width: 0%; transition: width .45s var(--easing); }
.ps-pct { font-size: .8rem; font-weight: 800; color: var(--coral); min-width: 36px; text-align: right; }
.ps-dots { display: flex; gap: 6px; }
.ps-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--bdr); transition: all .3s var(--easing); }
.ps-dot.on { background: var(--coral); box-shadow: 0 0 0 3px var(--coral-l); }

/* Alerts */
.alert { display: flex; align-items: center; gap: .55rem; padding: 1rem 1.2rem; border-radius: 16px; font-size: .85rem; font-weight: 700; margin-bottom: 1.5rem; }
.alert-red  { background: var(--coral-l); border: 1px solid rgba(255,107,91,.2); color: var(--coral-d); }
.alert-gold { background: rgba(245,166,35,.15); border: 1px solid rgba(245,166,35,.3); color: #B87900; }

/* Form Cards */
.v-card {
  background: var(--white);
  border: 1.5px solid var(--bdr);
  border-radius: 24px;
  padding: 24px;
  margin-bottom: 20px;
  box-shadow: 0 4px 16px rgba(0,0,0,.02);
  transition: all .3s var(--easing);
  animation: fadeUp .45s var(--easing) both;
}
.v-card:hover { border-color: rgba(255,107,91,.3); box-shadow: 0 8px 30px rgba(255,107,91,.08); }
.v-card-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
.v-card-title { font-family: 'Sora', sans-serif; font-size: 1.05rem; font-weight: 800; color: var(--txt); display: flex; align-items: center; gap: 8px; }
.v-card-step { font-size: .65rem; font-weight: 800; padding: 4px 10px; border-radius: 100px; background: var(--surf); color: var(--txt2); border: 1px solid var(--bdr); }

/* Form Inputs */
.fg { margin-bottom: 1.2rem; }
.fg:last-child { margin-bottom: 0; }
.fg-row { display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 8px; }
.fg-label { font-size: .75rem; font-weight: 800; color: var(--txt); text-transform: uppercase; letter-spacing: .06em; }
.fg-hint  { font-size: .7rem; font-weight: 600; color: var(--txt3); }
.fg-req   { color: var(--coral); margin-left: 2px; }

.finput, .ftextarea {
  width: 100%; padding: 14px 18px; border-radius: 18px; border: 2px solid transparent; background: var(--surf);
  font-family: 'Nunito', sans-serif; font-size: .9rem; font-weight: 600; color: var(--txt); outline: none;
  transition: all .3s var(--easing);
}
.finput::placeholder, .ftextarea::placeholder { color: var(--txt3); }
.finput:focus, .ftextarea:focus { border-color: var(--coral); background: #fff; box-shadow: 0 0 0 4px rgba(255,107,91,.12); }
.ftextarea { resize: vertical; min-height: 120px; line-height: 1.6; }

.fg-footer { display: flex; align-items: center; justify-content: space-between; margin-top: 6px; }
.fg-words { font-size: .7rem; color: var(--txt3); font-weight: 700; }
.fg-count { font-size: .7rem; font-weight: 700; color: var(--txt3); transition: color .25s; }
.fg-count.warn { color: var(--gold); }
.fg-count.over { color: var(--coral); }

/* Mood Grid */
.mood-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 10px; }
.mood-btn {
  padding: 12px; border-radius: 16px; background: var(--surf); border: 2px solid transparent;
  color: var(--txt2); font-size: .85rem; font-weight: 700; cursor: none; transition: all .3s var(--easing);
  text-align: center; font-family: 'Nunito', sans-serif;
}
.mood-btn:hover { background: var(--white); border-color: var(--coral-l); color: var(--coral); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(255,107,91,.1); }
.mood-btn.picked { background: var(--coral-l); border-color: var(--coral); color: var(--coral); }
.mood-tip {
  margin-top: 12px; padding: 12px 16px; background: var(--surf); border: 1px solid var(--bdr);
  border-radius: 14px; font-size: .8rem; color: var(--txt2); display: flex; align-items: flex-start; gap: 8px; font-weight: 600;
}

/* Date Shortcuts & Countdown */
.shortcuts { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; }
.sc-btn {
  padding: 6px 14px; background: var(--surf); border: 1.5px solid transparent; border-radius: 10px;
  color: var(--txt2); font-size: .75rem; font-weight: 700; cursor: none; transition: all .2s; font-family: 'Nunito', sans-serif;
}
.sc-btn:hover { background: var(--coral-l); border-color: var(--coral); color: var(--coral); transform: translateY(-2px); }
.countdown {
  display: none; align-items: center; gap: 8px; margin-top: 10px; padding: 10px 16px;
  background: var(--teal-l); border: 1px solid rgba(29,158,117,.2); border-radius: 14px;
  font-size: .8rem; font-weight: 800; color: var(--teal);
}
.countdown.on { display: flex; }
.cd-dot { width: 8px; height: 8px; background: var(--teal); border-radius: 50%; animation: pulse 2s infinite; flex-shrink: 0; }

/* Location */
.loc-row {
  display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px;
  background: var(--surf); border: 1.5px solid var(--bdr); border-radius: 16px; font-size: .85rem;
}
.loc-coords { color: var(--teal); font-weight: 800; }
.loc-none   { color: var(--txt3); font-weight: 700; }
.loc-link { font-size: .75rem; font-weight: 800; color: var(--coral); text-decoration: none; padding: 6px 12px; border-radius: 10px; background: var(--coral-l); transition: all .2s; cursor: none; }
.loc-link:hover { background: var(--coral); color: #fff; transform: translateY(-2px); }

/* Visibility Pills */
.vis-pills { display: flex; flex-direction: column; gap: 10px; }
.vis-pill {
  display: flex; align-items: center; gap: 16px; padding: 16px; border-radius: 20px;
  background: var(--surf); border: 2px solid transparent; cursor: none; transition: all .3s var(--easing);
}
.vis-pill:hover { border-color: var(--coral-l); background: var(--white); box-shadow: 0 4px 16px rgba(0,0,0,.03); }
.vis-pill.picked { background: var(--coral-l); border-color: var(--coral); }
.vis-pill input[type=radio] { display: none; }
.vis-ico   { font-size: 1.5rem; flex-shrink: 0; }
.vis-text  { flex: 1; }
.vis-name  { font-size: .95rem; font-weight: 800; color: var(--txt); }
.vis-desc  { font-size: .75rem; color: var(--txt2); margin-top: 2px; font-weight: 600; }
.vis-check {
  width: 24px; height: 24px; border-radius: 50%; border: 2px solid var(--bdr);
  display: flex; align-items: center; justify-content: center; font-size: .8rem; color: #fff;
  transition: all .3s var(--easing); flex-shrink: 0; background: var(--white);
}
.vis-pill.picked .vis-check { background: var(--coral); border-color: var(--coral); }

.slot-bar {
  display: flex; align-items: center; justify-content: space-between; padding: 12px 16px; margin-bottom: 16px;
  background: var(--surf); border: 1.5px solid var(--bdr); border-radius: 16px; font-size: .8rem; font-weight: 700; color: var(--txt2);
}
.slot-bar.warn { background: rgba(245,166,35,.1); border-color: rgba(245,166,35,.3); color: #A06A00; }
.slot-bar.full { background: var(--coral-l); border-color: rgba(255,107,91,.3); color: var(--coral-d); }
.slot-pips { display: flex; gap: 4px; }
.slot-pip { width: 10px; height: 8px; border-radius: 3px; background: var(--coral); }
.slot-pip.empty { background: var(--bdr); }

/* Drop Zones */
.drop-zone {
  border: 2px dashed var(--bdr); border-radius: 24px; padding: 30px 20px; text-align: center;
  cursor: pointer; position: relative; background: var(--surf); transition: all .3s var(--easing);
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  min-height: 160px; overflow: hidden;
}
.drop-zone:hover, .drop-zone.over { border-color: var(--coral); background: var(--coral-l); transform: scale(1.01); }
.drop-zone.has-cover { padding: 0; border-color: transparent; }
.drop-zone.has-files { padding: 20px; justify-content: flex-start; }

.dz-content { position: relative; z-index: 5; pointer-events: none; }
.dz-ico { font-size: 2rem; margin-bottom: 8px; display: block; pointer-events: none; }
.dz-title { font-size: .9rem; font-weight: 800; color: var(--txt); margin-bottom: 4px; pointer-events: none; transition: color .2s; }
.dz-sub { font-size: .75rem; color: var(--txt3); font-weight: 600; pointer-events: none; }

.cover-preview-wrap { position: absolute; inset: 0; display: none; width: 100%; height: 100%; z-index: 5; }
.cover-preview-wrap.on { display: block; }
.cover-preview { width: 100%; height: 100%; object-fit: cover; display: block; }
.cover-rm {
  position: absolute; top: 12px; right: 12px; width: 32px; height: 32px; border-radius: 50%;
  background: rgba(0,0,0,.6); backdrop-filter: blur(4px); border: none; color: #fff; font-size: 1rem; cursor: none;
  display: flex; align-items: center; justify-content: center; transition: all .2s; z-index: 20;
}
.cover-rm:hover { background: var(--coral); transform: scale(1.1); box-shadow: 0 4px 12px rgba(255,107,91,.4); }

.file-thumbs { display: grid; grid-template-columns: repeat(auto-fill, minmax(90px, 1fr)); gap: 12px; margin-top: 16px; width: 100%; pointer-events: auto; text-align: left; }
.ft-item { border-radius: 14px; overflow: hidden; aspect-ratio: 1; position: relative; border: 1.5px solid var(--bdr); background: var(--surf); display: flex; flex-direction: column; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(0,0,0,.02); transition: all .3s; }
.ft-item:hover { transform: translateY(-3px); box-shadow: 0 8px 16px rgba(0,0,0,.06); border-color: rgba(255,107,91,.4); }
.ft-item img { width: 100%; height: 100%; object-fit: cover; position: absolute; inset: 0; z-index: 0; }
.ft-item.file { background: linear-gradient(135deg, var(--surf), var(--white)); padding: 10px; }
.ft-ico { font-size: 2rem; z-index: 1; margin-bottom: 4px; filter: drop-shadow(0 2px 4px rgba(0,0,0,.1)); pointer-events: none; }
.ft-name { font-size: .65rem; color: var(--txt2); text-align: center; word-break: break-word; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-height: 1.2; font-weight: 800; z-index: 1; pointer-events: none; }
.ft-rm { position: absolute; top: 6px; right: 6px; width: 24px; height: 24px; border-radius: 50%; background: rgba(0,0,0,.6); backdrop-filter: blur(4px); border: none; color: #fff; font-size: .8rem; cursor: none; display: flex; align-items: center; justify-content: center; transition: all .2s; z-index: 20; opacity: 0; transform: scale(.8); }
.ft-item:hover .ft-rm { opacity: 1; transform: scale(1); }
.ft-rm:hover { background: var(--coral); box-shadow: 0 4px 12px rgba(255,107,91,.4); }

.file-total { display: none; align-items: center; gap: 6px; margin-top: 12px; font-size: .85rem; color: var(--txt3); font-weight: 800; }
.file-total.on { display: flex; }

/* ════════════════════════════════
   COL 3 — RIGHT HERO PANEL (Preview)
════════════════════════════════ */
.r-panel{
  width:320px;min-width:320px; background:var(--coral); border-radius:28px;
  display:flex;flex-direction:column; overflow:hidden; box-shadow:0 16px 48px rgba(255,107,91,.3); flex-shrink:0; position:relative;
}
.r-panel::before{
  content:''; position:absolute;inset:0;
  background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%), radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);
  pointer-events:none;z-index:0;
}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:24px;overflow-y:auto;scrollbar-width:none;}
.rp-inner::-webkit-scrollbar{display:none}

.rp-header { font-family: 'Sora', sans-serif; font-size: 1rem; font-weight: 800; color: #fff; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; }
.rp-header .live-dot { width: 8px; height: 8px; background: #fff; border-radius: 50%; animation: pulse 2s infinite; }

.preview-card {
  background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.25);
  border-radius: 24px; padding: 16px; backdrop-filter: blur(10px); width: 100%;
  margin-bottom: 24px; animation: fadeUp .5s .16s var(--easing) both;
}
.preview-cover-ph {
  width: 100%; height: 160px; background: rgba(255,255,255,.1); border-radius: 16px;
  display: flex; align-items: center; justify-content: center; font-size: 3rem; margin-bottom: 16px;
}
.preview-cover { width: 100%; height: 160px; object-fit: cover; border-radius: 16px; margin-bottom: 16px; display: none; }
.preview-mood { font-size: .7rem; font-weight: 800; color: rgba(255,255,255,.9); text-transform: uppercase; letter-spacing: .08em; margin-bottom: 6px; }
.preview-title { font-family: 'Sora', sans-serif; font-size: 1.1rem; font-weight: 800; color: #fff; margin-bottom: 8px; line-height: 1.3; }
.preview-title.ph { color: rgba(255,255,255,.6); font-style: italic; }
.preview-story { font-size: .8rem; color: rgba(255,255,255,.85); display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; margin-bottom: 16px; line-height: 1.5; font-weight: 600; }
.preview-story.ph { color: rgba(255,255,255,.5); font-style: italic; }
.preview-footer { display: flex; align-items: center; justify-content: space-between; border-top: 1px solid rgba(255,255,255,.15); padding-top: 12px; }
.preview-date { font-size: .7rem; color: #fff; font-weight: 800; }
.preview-vis { font-size: .65rem; font-weight: 800; padding: 4px 10px; border-radius: 100px; background: rgba(255,255,255,.2); color: #fff; }

.submit-wrap { margin-top: auto; animation: fadeUp .5s .2s var(--easing) both; display: flex; flex-direction: column; gap: 12px; }
.btn-submit {
  width: 100%; padding: 16px; background: #fff; border: none; border-radius: 100px; color: var(--coral);
  font-family: 'Nunito', sans-serif; font-size: 1rem; font-weight: 900; cursor: none;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  box-shadow: 0 8px 24px rgba(0,0,0,.15); transition: all .3s var(--easing);
}
.btn-submit:hover { transform: translateY(-4px); box-shadow: 0 14px 32px rgba(0,0,0,.25); }
.btn-submit.loading { opacity: .7; pointer-events: none; }
.btn-cancel {
  display: block; text-align: center; font-size: .8rem; font-weight: 800; color: rgba(255,255,255,.8);
  text-decoration: none; transition: color .2s; padding: 10px; border-radius: 100px; border: 1.5px solid transparent;
}
.btn-cancel:hover { color: #fff; background: rgba(255,255,255,.15); border-color: rgba(255,255,255,.25); }

/* AUTOSAVE TOAST */
#autosaveToast {
  position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%) translateY(20px);
  background: var(--white); border: 1.5px solid var(--coral-l); border-radius: 100px; padding: 8px 20px;
  font-size: .85rem; font-weight: 800; color: var(--coral); box-shadow: 0 12px 30px rgba(255,107,91,.15);
  display: flex; align-items: center; gap: 8px; opacity: 0; pointer-events: none; z-index: 1000;
  transition: all .4s var(--easing);
}
#autosaveToast.on { opacity: 1; transform: translateX(-50%) translateY(0); }

/* ANIMATIONS */
@keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
@keyframes pulse  { 0%,100% { transform: scale(1); opacity: 1; } 50% { transform: scale(1.5); opacity: .5; } }

@media (max-width: 1000px) { .r-panel { display: none; } }
@media (max-width: 700px) { .l-sidebar { display: none; } .root { padding: 8px; gap: 8px; } .mc-body { padding: 20px; } }
</style>
</head>
<body>
<div id="cur-dot"></div>
<div id="cur-ring"></div>
<div id="autosaveToast">💾 Draft saved locally</div>

<div class="root">

<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle" title="Expand nav">☰</button>
    <span class="ls-brand">TimeVaulth</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"            class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"               class="ls-icon" data-t="My Vaults">🛡️<span class="ls-lbl">My Vaults</span></a>
    <a href="vault_form.php"              class="ls-icon on" data-t="Seal Vault">➕<span class="ls-lbl">Seal Vault</span></a>
    <a href="feeds.php"                   class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"                 class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span></a>
    <a href="notifications.php"           class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span></a>
    <a href="group_chat.php"              class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"                class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"                     class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"            class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"             class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"            class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="../profile.php"              class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../../logout.php"            class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="../profile.php" class="ls-selfav-wrap">
      
      <div class="ls-selfav" style="background:<?= $my_brd ?>; padding: 2.5px; border: none;">
        <div style="width:100%; height:100%; border-radius:50%; background:linear-gradient(135deg,var(--coral),#FF9A8B); display:flex; align-items:center; justify-content:center; overflow:hidden;">
          <?php if(!empty($u['avatar_path'])): ?><img src="../../<?= htmlspecialchars($u['avatar_path']) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><?= ini($username) ?><?php endif; ?>
        </div>
      </div>
      
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">Seal Vault</span>
      </div>
    </a>
  </div>
</aside>

<div class="main-card">
  <div class="mc-top">
    <div class="mc-title"><?= $edit_mode ? '✏️ Edit Vault' : '🛡️ Seal New Vault' ?></div>
    <div class="mc-spacer"></div>
    <a href="my_vaults.php" class="mc-btn" title="My Vaults">📂</a>
    <a href="../dashboard.php" class="mc-user">
      
      <div class="mc-uav" style="background:<?= $my_brd ?>; padding: 2.5px; border: none;">
        <div style="width:100%; height:100%; border-radius:50%; background:linear-gradient(135deg,var(--coral),#FF9A8B); display:flex; align-items:center; justify-content:center; overflow:hidden;">
          <?php if(!empty($u['avatar_path'])): ?><img src="../../<?= htmlspecialchars($u['avatar_path']) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><?= ini($username) ?><?php endif; ?>
        </div>
      </div>
      
      <span class="mc-uname">Dashboard</span>
    </a>
  </div>

  <div class="mc-body">

    <?php if ($err && isset($err_map[$err])): ?>
    <div class="alert <?= ($err==='limit_reached' || $err==='size_limit') ? 'alert-gold' : 'alert-red' ?>">
      <?= ($err==='limit_reached' || $err==='size_limit') ? '⚡' : '⚠️' ?> <?= $err_map[$err] ?>
      <?php if ($err==='limit_reached' || $err==='size_limit'): ?>
        <a href="../profile.php?tab=plan" style="color:inherit;margin-left:8px;font-weight:900;text-decoration:underline">Upgrade →</a>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="progress-strip">
      <span class="ps-label">Vault Ready</span>
      <div class="ps-track"><div class="ps-fill" id="psFill"></div></div>
      <span class="ps-pct" id="psPct">0%</span>
      <div class="ps-dots">
        <div class="ps-dot" id="pd1" title="Title"></div>
        <div class="ps-dot" id="pd2" title="Story"></div>
        <div class="ps-dot" id="pd3" title="Unlock date"></div>
        <div class="ps-dot" id="pd4" title="Cover photo"></div>
        <div class="ps-dot" id="pd5" title="Location"></div>
      </div>
    </div>

    <form id="vaultForm" action="../core/vault_logic.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action"   value="<?= $edit_mode ? 'update' : 'create' ?>">
      <?php if ($edit_mode): ?><input type="hidden" name="vault_id" value="<?= (int)$_GET['id'] ?>"><?php endif; ?>
      <input type="hidden" name="lat"      id="hiddenLat" value="<?= $lat ?>">
      <input type="hidden" name="lng"      id="hiddenLng" value="<?= $lng ?>">
      <input type="hidden" name="mood"     id="moodVal"   value="<?= htmlspecialchars($v['mood']) ?>">

      <div class="v-card" style="animation-delay:.04s">
        <div class="v-card-header">
          <div class="v-card-title">📝 Basic Info</div>
          <span class="v-card-step">Step 1</span>
        </div>

        <div class="fg">
          <div class="fg-row">
            <label class="fg-label">Title <span class="fg-req">*</span></label>
            <span class="fg-count" id="titleCount">0 / 100</span>
          </div>
          <input class="finput" id="titleInput" type="text" name="title" maxlength="100" required placeholder="Name this memory..." value="<?= htmlspecialchars($v['title']) ?>">
        </div>

        <div class="fg">
          <div class="fg-row">
            <label class="fg-label">Story / Message</label>
            <span class="fg-hint">optional but meaningful</span>
          </div>
          <textarea class="ftextarea" id="storyInput" name="story" maxlength="2000" placeholder="Write what this memory means to you..."><?= htmlspecialchars($v['story']) ?></textarea>
          <div class="fg-footer">
            <span class="fg-words" id="storyWords">0 words</span>
            <span class="fg-count" id="storyCount">0 / 2000</span>
          </div>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Mood</label></div>
          <div class="mood-grid">
            <?php foreach (['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'] as $m=>$ico): ?>
            <button type="button" class="mood-btn <?= $v['mood']===$m?'picked':'' ?>" data-mood="<?= $m ?>"><?= $ico ?><br><?= $m ?></button>
            <?php endforeach; ?>
          </div>
          <div class="mood-tip"><span>💡</span><span id="moodTip">Pick a mood that captures this memory.</span></div>
        </div>
      </div>

      <div class="v-card" style="animation-delay:.08s">
        <div class="v-card-header">
          <div class="v-card-title">⏰ Time Lock</div>
          <span class="v-card-step">Step 2</span>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Unlock Date & Time <span class="fg-req">*</span></label></div>
          <div class="shortcuts">
            <button type="button" class="sc-btn" data-offset="1d">+1 Day</button>
            <button type="button" class="sc-btn" data-offset="1w">+1 Week</button>
            <button type="button" class="sc-btn" data-offset="1m">+1 Month</button>
            <button type="button" class="sc-btn" data-offset="6m">+6 Months</button>
            <button type="button" class="sc-btn" data-offset="1y">+1 Year</button>
            <button type="button" class="sc-btn" data-offset="5y">+5 Years</button>
          </div>
          <input class="finput" id="unlockDate" type="datetime-local" name="unlock_date" required
                 value="<?= $v['unlock_date'] ? date('Y-m-d\TH:i', strtotime($v['unlock_date'])) : '' ?>"
                 min="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>">
          <div class="countdown" id="countdown">
            <span class="cd-dot"></span>
            <span id="cdText">Opens in…</span>
          </div>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">📍 Location</label><span class="fg-hint">optional geo-pin</span></div>
          <div class="loc-row">
            <?php if ($lat && $lng): ?>
              <span class="loc-coords">📍 <?= round($lat,4) ?>, <?= round($lng,4) ?></span>
              <a href="map.php?pick=1<?= $edit_mode ? '&vault_id='.(int)$_GET['id'] : '' ?>" class="loc-link" id="btnLocation">Change →</a>
            <?php else: ?>
              <span class="loc-none">No location pinned</span>
              <a href="map.php?pick=1<?= $edit_mode ? '&vault_id='.(int)$_GET['id'] : '' ?>" class="loc-link" id="btnLocation">Pin on Map →</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="v-card" style="animation-delay:.12s">
        <div class="v-card-header">
          <div class="v-card-title">👁️ Visibility</div>
          <span class="v-card-step">Step 3</span>
        </div>

        <?php if (!$edit_mode):
          $pip_max  = min($vault_limit === PHP_INT_MAX ? 10 : $vault_limit, 10);
          $pip_used = $vault_limit === PHP_INT_MAX ? 0 : min($vault_count, $pip_max);
          $bar_cls  = $vault_count >= ($vault_limit === PHP_INT_MAX ? PHP_INT_MAX : $vault_limit) ? 'full' : ($vault_count / max($vault_limit,1) >= .75 ? 'warn' : '');
        ?>
        <div class="slot-bar <?= $bar_cls ?>">
          <span><?= $vault_count ?> / <?= $vault_limit===PHP_INT_MAX?'∞':$vault_limit ?> vaults used</span>
          <div class="slot-pips">
            <?php for ($i=0;$i<$pip_max;$i++): ?>
              <div class="slot-pip <?= $i>=$pip_used?'empty':'' ?>"></div>
            <?php endfor; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="vis-pills">
        <?php
          $vis_opts = [
            'private' => ['🔒','Private','Only visible to you. Cannot be shared.'],
            'friends' => ['👥','Friends','Hidden until you manually share it with a specific friend or group from My Vaults.'],
            'public'  => ['🌍','Public', 'Visible on the global feed to everyone.'],
          ];
          foreach ($vis_opts as $val => [$ico,$name,$desc]):
            $cur_vis = in_array($v['visibility'],['private','public','friends']) ? $v['visibility'] : 'private';
        ?>
          <div class="vis-pill <?= $cur_vis===$val?'picked':'' ?>" data-val="<?= $val ?>">
            <input type="radio" name="visibility" value="<?= $val ?>" <?= $cur_vis===$val?'checked':'' ?>>
            <span class="vis-ico"><?= $ico ?></span>
            <div class="vis-text">
              <div class="vis-name"><?= $name ?></div>
              <div class="vis-desc"><?= $desc ?></div>
            </div>
            <div class="vis-check"><?= $cur_vis===$val?'✓':'' ?></div>
          </div>
        <?php endforeach; ?>
        </div>
      </div>

      <div class="v-card" style="animation-delay:.16s; margin-bottom:0;">
        <div class="v-card-header">
          <div class="v-card-title">📎 Media & Files</div>
          <span class="v-card-step">Step 4</span>
        </div>

        <div style="background: var(--surf); border: 1.5px solid var(--bdr); padding: 12px 16px; border-radius: 14px; margin-bottom: 20px; font-size: .8rem; font-weight: 700; color: var(--txt2); display: flex; align-items: center; gap: 8px;">
           <span>ℹ️</span> <span>Your <strong style="color:var(--coral);"><?= ucfirst($tier) ?> Plan</strong> allows up to <strong style="color:var(--coral);"><?= $display_size_limit ?></strong> of total media per vault.</span>
        </div>

        <div class="fg">
          <div class="fg-row">
            <label class="fg-label">Cover Photo <?= $edit_mode?'':"<span class='fg-req'>*</span>" ?></label>
            <span class="fg-hint">JPG · PNG · WEBP</span>
          </div>
          <div class="drop-zone <?= !empty($v['cover_path']) ? 'has-cover' : '' ?>" id="coverZone">
            <input type="file" name="cover_photo" id="coverInput" accept="image/*" style="display:none;" <?= $edit_mode?'':'required' ?>>
            
            <div class="dz-content" id="coverDzContent" style="<?= !empty($v['cover_path']) ? 'display:none;' : '' ?>">
                <span class="dz-ico">🖼️</span>
                <div class="dz-title">Click or drop an image</div>
                <div class="dz-sub">Counts towards <?= $display_size_limit ?> limit</div>
            </div>
            
            <div class="cover-preview-wrap <?= !empty($v['cover_path']) ? 'on' : '' ?>" id="coverWrap">
                <img class="cover-preview" id="coverPreview" src="<?= !empty($v['cover_path']) ? '../../'.htmlspecialchars($v['cover_path']) : '' ?>">
                <button type="button" class="cover-rm" id="coverRm">✕</button>
            </div>
          </div>
        </div>

        <div class="fg" style="margin-top:24px;">
          <div class="fg-row">
            <label class="fg-label">Additional Files</label>
            <span class="fg-hint">images · videos · docs</span>
          </div>
          <div class="drop-zone <?= count($existing_files)>0 ? 'has-files' : '' ?>" id="filesZone">
            <input type="file" name="vault_files[]" id="filesInput" multiple style="display:none;">
            
            <div class="dz-content" id="filesDzContent">
                <span class="dz-ico" id="filesDzIco" style="<?= count($existing_files)>0 ? 'display:none;' : '' ?>">📂</span>
                <div class="dz-title" id="filesDzTitle" style="<?= count($existing_files)>0 ? 'color:var(--coral);' : '' ?>"><?= count($existing_files)>0 ? '+ Click or drop more files' : 'Click or drop files' ?></div>
                <div class="dz-sub" id="filesDzSub" style="<?= count($existing_files)>0 ? 'display:none;' : '' ?>">Counts towards <?= $display_size_limit ?> limit</div>
            </div>
            
            <div id="deletedFilesWrap"></div>
            
            <div class="file-thumbs" id="fileThumbs">
              <?php foreach ($existing_files as $ef):
                $ext = strtoupper(pathinfo($ef['file_name'], PATHINFO_EXTENSION));
                $is_img = in_array(strtolower($ext), ['jpg','jpeg','png','gif','webp']);
                $ico = ['PDF'=>'📄','MP4'=>'🎬','MOV'=>'🎬','MP3'=>'🎵','WAV'=>'🎵','TXT'=>'📝','DOC'=>'📝','DOCX'=>'📝'][$ext] ?? '📎';
              ?>
              <div class="ft-item existing-file <?= $is_img ? '' : 'file' ?>" id="ef-<?= $ef['id'] ?>">
                <?php if ($is_img): ?>
                  <img src="../../<?= htmlspecialchars($ef['file_path']) ?>" alt="">
                <?php else: ?>
                  <span class="ft-ico"><?= $ico ?></span>
                  <span class="ft-name"><?= htmlspecialchars($ef['file_name']) ?></span>
                <?php endif; ?>
                <button type="button" class="ft-rm" title="Remove" onclick="removeExistingFile(event, <?= $ef['id'] ?>)">✕</button>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          
          <div class="file-total <?= count($existing_files)>0 ? 'on' : '' ?>" id="fileTotal">📦 <span id="fileTotalTxt"><?= count($existing_files) ?> file<?= count($existing_files)!==1?'s':'' ?></span></div>
        </div>
      </div>

    </form>
  </div></div><div class="r-panel">
  <div class="rp-inner">
    <div class="rp-header">
      <span>👁 Live Preview</span>
      <span class="live-dot"></span>
    </div>

    <div class="preview-card">
      <?php if (!empty($v['cover_path'])): ?>
        <img id="previewCover" class="preview-cover" src="../../<?= htmlspecialchars($v['cover_path']) ?>" style="display:block">
        <div id="previewCoverPh" class="preview-cover-ph" style="display:none">🛡️</div>
      <?php else: ?>
        <img id="previewCover" class="preview-cover">
        <div id="previewCoverPh" class="preview-cover-ph">🛡️</div>
      <?php endif; ?>
      
      <div class="preview-mood" id="previewMood">😊 Happy</div>
      <div class="preview-title ph" id="previewTitle"><?= $v['title'] ? htmlspecialchars($v['title']) : 'Your vault title...' ?></div>
      <div class="preview-story ph" id="previewStory"><?= $v['story'] ? htmlspecialchars($v['story']) : 'Your story will appear here...' ?></div>
      
      <div class="preview-footer">
        <span class="preview-date" id="previewDate">🔒 Set an unlock date</span>
        <span class="preview-vis" id="previewVis">🔒 Private</span>
      </div>
    </div>

    <div class="submit-wrap">
      <button type="submit" form="vaultForm" class="btn-submit" id="submitBtn">
        <span class="btn-ico"><?= $edit_mode ? '💾' : '🔒' ?></span>
        <span><?= $edit_mode ? 'Save Changes' : 'Seal This Memory' ?></span>
      </button>
      <a href="my_vaults.php" class="btn-cancel">Cancel and go back</a>
    </div>

  </div>
</div></div><script>
/* ── CURSOR ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function loop(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(loop)})();

function bindHoverCustomCursor() {
  document.querySelectorAll('a,button,.clickable,.vis-pill,.mood-btn,.drop-zone,.sc-btn,.ls-icon,.mc-btn,.mc-user,.ft-rm,.cover-rm').forEach(el=>{
    if (el.dataset.cursorBound) return;
    el.dataset.cursorBound = '1';
    el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
    el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
  });
}
bindHoverCustomCursor();

/* ── SIDEBAR ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* ── AUTOSAVE TOAST & DRAFTS ── */
const toast = document.getElementById('autosaveToast');
let saveTmr = null;
const draftKey = 'vaultDraft_' + (<?= $edit_mode ? (int)$_GET['id'] : "'new'" ?>);

function saveDraft() {
  const data = {
    title: document.getElementById('titleInput').value,
    story: document.getElementById('storyInput').value,
    mood: document.getElementById('moodVal').value,
    unlockDate: document.getElementById('unlockDate').value,
    visibility: document.querySelector('input[name="visibility"]:checked')?.value || 'private'
  };
  localStorage.setItem(draftKey, JSON.stringify(data));
  toast.classList.add('on');
  setTimeout(()=>toast.classList.remove('on'), 2000);
}

function scheduleAutosave() {
  clearTimeout(saveTmr);
  saveTmr = setTimeout(saveDraft, 1500);
}

// Ensure draft is saved right before navigating to Map
document.getElementById('btnLocation').addEventListener('click', saveDraft);

// Clear draft only when form finishes securely
document.getElementById('vaultForm').addEventListener('submit',()=>{
  localStorage.removeItem(draftKey);
  const btn=document.getElementById('submitBtn');
  btn.classList.add('loading');
  btn.innerHTML=`<span class="btn-ico">⏳</span><span><?= $edit_mode?'Saving…':'Sealing…' ?></span>`;
});


/* ── COMPLETENESS BAR ── */
function refreshProgress(){
  const checks=[
    !!document.getElementById('titleInput').value.trim(),
    !!document.getElementById('storyInput').value.trim(),
    !!document.getElementById('unlockDate').value,
    document.getElementById('coverWrap').classList.contains('on'),
    !!(document.getElementById('hiddenLat').value && document.getElementById('hiddenLng').value),
  ];
  const pct=Math.round((checks.filter(Boolean).length/checks.length)*100);
  document.getElementById('psFill').style.width=pct+'%';
  document.getElementById('psPct').textContent=pct+'%';
  checks.forEach((on,i)=>document.getElementById('pd'+(i+1)).classList.toggle('on',on));
}

/* ── TITLE COUNTER ── */
const titleInput=document.getElementById('titleInput');
titleInput.addEventListener('input',()=>{
  const n=titleInput.value.length;
  const el=document.getElementById('titleCount');
  el.textContent=n+' / 100';
  el.className='fg-count'+(n>90?' warn':n>97?' over':'');
  const pt=document.getElementById('previewTitle');
  if(titleInput.value.trim()){pt.textContent=titleInput.value;pt.classList.remove('ph');}
  else{pt.textContent='Your vault title...';pt.classList.add('ph');}
  refreshProgress(); scheduleAutosave();
});

/* ── STORY COUNTER ── */
const storyInput=document.getElementById('storyInput');
storyInput.addEventListener('input',()=>{
  const n=storyInput.value.length;
  const w=storyInput.value.trim()?storyInput.value.trim().split(/\s+/).length:0;
  const el=document.getElementById('storyCount');
  el.textContent=n+' / 2000';
  el.className='fg-count'+(n>1800?' warn':n>1950?' over':'');
  document.getElementById('storyWords').textContent=w+' word'+(w!==1?'s':'');
  const ps=document.getElementById('previewStory');
  if(storyInput.value.trim()){ps.textContent=storyInput.value;ps.classList.remove('ph');}
  else{ps.textContent='Your story will appear here...';ps.classList.add('ph');}
  scheduleAutosave();
});

/* ── MOOD ── */
const MOOD_TIPS={
  Happy:    '😊 Great mood! Capture what made today special.',
  Sad:      '😢 Even hard moments deserve to be remembered.',
  Excited:  '🎉 Channel that energy — describe what you\'re looking forward to!',
  Nostalgic:'🥹 Preserve this feeling. Future you will thank you.',
  Hopeful:  '✨ Write your hopes and dreams for the future.',
  Angry:    '😤 Sometimes we need to vent. This vault keeps it safe.',
};
const MOOD_EMO={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
function applyMood(m){
  document.getElementById('moodTip').textContent=MOOD_TIPS[m]||'Pick a mood for this memory.';
  document.getElementById('previewMood').textContent=(MOOD_EMO[m]||'💜')+' '+m;
}
document.querySelectorAll('.mood-btn').forEach(btn=>{
  btn.addEventListener('click',()=>{
    document.querySelectorAll('.mood-btn').forEach(b=>b.classList.remove('picked'));
    btn.classList.add('picked');
    document.getElementById('moodVal').value=btn.dataset.mood;
    applyMood(btn.dataset.mood);
    scheduleAutosave();
  });
});
applyMood('<?= htmlspecialchars($v['mood']) ?>');

/* ── DATE SHORTCUTS ── */
document.querySelectorAll('.sc-btn').forEach(btn=>{
  btn.addEventListener('click',()=>{
    const now=new Date(),o=btn.dataset.offset;
    if(o==='1d') now.setDate(now.getDate()+1);
    else if(o==='1w') now.setDate(now.getDate()+7);
    else if(o==='1m') now.setMonth(now.getMonth()+1);
    else if(o==='6m') now.setMonth(now.getMonth()+6);
    else if(o==='1y') now.setFullYear(now.getFullYear()+1);
    else if(o==='5y') now.setFullYear(now.getFullYear()+5);
    const p=n=>String(n).padStart(2,'0');
    document.getElementById('unlockDate').value=`${now.getFullYear()}-${p(now.getMonth()+1)}-${p(now.getDate())}T${p(now.getHours())}:${p(now.getMinutes())}`;
    updateCountdown(); refreshProgress(); scheduleAutosave();
  });
});

/* ── COUNTDOWN ── */
function updateCountdown(){
  const val=document.getElementById('unlockDate').value;
  const cd=document.getElementById('countdown');
  const pd=document.getElementById('previewDate');
  if(!val){cd.classList.remove('on');pd.textContent='🔒 Set an unlock date';return;}
  const diff=new Date(val)-new Date();
  if(diff<=0){cd.classList.remove('on');return;}
  const d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000);
  document.getElementById('cdText').textContent=d>0?`Opens in ${d}d ${h}h ${m}m`:h>0?`Opens in ${h}h ${m}m`:`Opens in ${m}m`;
  cd.classList.add('on');
  const dt=new Date(val);
  pd.textContent='🔒 Opens '+dt.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
  refreshProgress();
}
document.getElementById('unlockDate').addEventListener('input', () => { updateCountdown(); scheduleAutosave(); });

/* ── VISIBILITY ── */
document.querySelectorAll('.vis-pill').forEach(pill=>{
  pill.addEventListener('click',()=>{
    document.querySelectorAll('.vis-pill').forEach(p=>{
      p.classList.remove('picked');
      p.querySelector('.vis-check').textContent='';
      p.querySelector('input[type=radio]').checked=false;
    });
    pill.classList.add('picked');
    pill.querySelector('.vis-check').textContent='✓';
    pill.querySelector('input[type=radio]').checked=true;
    const val=pill.dataset.val;
    const MAP={private:['🔒 Private'],friends:['👥 Friends'],public:['🌍 Public']};
    const [txt]=MAP[val]||['🔒 Private'];
    const pv=document.getElementById('previewVis');
    pv.textContent=txt;
    scheduleAutosave();
  });
});

/* ── DRAG AND DROP LOGIC (NATIVE) ── */
function setupDropZone(zoneId, inputId) {
  const zone = document.getElementById(zoneId);
  const input = document.getElementById(inputId);

  zone.addEventListener('click', (e) => {
    if(e.target.closest('.cover-rm') || e.target.closest('.ft-rm')) return;
    input.click();
  });

  zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('over'); });
  zone.addEventListener('dragleave', e => { e.preventDefault(); zone.classList.remove('over'); });
  zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('over');
    if(e.dataTransfer.files.length) {
      if (inputId === 'coverInput') {
        const dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        input.files = dt.files;
      } else {
        input.files = e.dataTransfer.files;
      }
      input.dispatchEvent(new Event('change'));
    }
  });
}
setupDropZone('coverZone', 'coverInput');
setupDropZone('filesZone', 'filesInput');


/* ── COVER PREVIEW ── */
document.getElementById('coverInput').addEventListener('change', function(){
  if(!this.files[0]) return;
  const r = new FileReader();
  r.onload = e => {
    document.getElementById('coverPreview').src = e.target.result;
    document.getElementById('coverWrap').classList.add('on');
    document.getElementById('coverDzContent').style.display = 'none';
    document.getElementById('coverZone').classList.add('has-cover');

    document.getElementById('previewCover').src = e.target.result;
    document.getElementById('previewCover').style.display = 'block';
    document.getElementById('previewCoverPh').style.display = 'none';
    refreshProgress();
  };
  r.readAsDataURL(this.files[0]);
});

document.getElementById('coverRm').addEventListener('click', (e) => {
  e.stopPropagation();
  e.preventDefault();
  document.getElementById('coverInput').value = '';
  document.getElementById('coverWrap').classList.remove('on');
  document.getElementById('coverDzContent').style.display = 'block';
  document.getElementById('coverZone').classList.remove('has-cover');
  document.getElementById('previewCover').style.display = 'none';
  document.getElementById('previewCoverPh').style.display = 'flex';
  refreshProgress();
});

/* ── ADDITIONAL FILES (Existing & New with DataTransfer) ── */
function fmtSize(b){return b<1048576?(b/1024).toFixed(1)+'KB':(b/1048576).toFixed(1)+'MB';}
const EXT_ICONS={PDF:'📄',MP4:'🎬',MOV:'🎬',MP3:'🎵',WAV:'🎵',TXT:'📝',DOC:'📝',DOCX:'📝'};

let dtFiles = new DataTransfer();
const filesInput = document.getElementById('filesInput');
const thumbsContainer = document.getElementById('fileThumbs');

function toggleFilesDzState() {
  const visibleThumbs = document.querySelectorAll('.ft-item').length - document.querySelectorAll('.ft-item[style*="display: none"]').length;
  const zone = document.getElementById('filesZone');
  const ico = document.getElementById('filesDzIco');
  const sub = document.getElementById('filesDzSub');
  const title = document.getElementById('filesDzTitle');

  if(visibleThumbs > 0) {
    zone.classList.add('has-files');
    ico.style.display = 'none';
    sub.style.display = 'none';
    title.textContent = '+ Click or drop more files';
    title.style.color = 'var(--coral)';
  } else {
    zone.classList.remove('has-files');
    ico.style.display = 'block';
    sub.style.display = 'block';
    title.textContent = 'Click or drop files';
    title.style.color = 'var(--txt)';
  }
}

filesInput.addEventListener('change', function() {
  if(!this.files.length) return;
  
  Array.from(this.files).forEach(f => {
    let exists = false;
    for(let i=0; i<dtFiles.items.length; i++) {
        const existingFile = dtFiles.items[i].getAsFile();
        if (existingFile && existingFile.name === f.name && existingFile.size === f.size) {
            exists = true; break;
        }
    }
    if(!exists) dtFiles.items.add(f);
  });
  
  this.files = dtFiles.files;
  renderNewFiles();
});

function renderNewFiles() {
  document.querySelectorAll('.ft-item.new-file').forEach(e => e.remove());
  
  Array.from(dtFiles.files).forEach((f, index) => {
    const isImg = f.type.startsWith('image/');
    const div = document.createElement('div');
    div.className = 'ft-item new-file' + (isImg ? '' : ' file');
    
    if(isImg) {
      const r = new FileReader();
      r.onload = e => {
        const img = document.createElement('img');
        img.src = e.target.result;
        div.insertBefore(img, div.firstChild);
      };
      r.readAsDataURL(f);
    } else {
      const ext = f.name.split('.').pop().toUpperCase();
      div.innerHTML = `<span class="ft-ico">${EXT_ICONS[ext]||'📎'}</span><span class="ft-name">${f.name}</span>`;
    }
    
    const rmBtn = document.createElement('button');
    rmBtn.className = 'ft-rm';
    rmBtn.type = 'button';
    rmBtn.innerHTML = '✕';
    rmBtn.title = 'Remove';
    rmBtn.onclick = (e) => {
      e.stopPropagation();
      e.preventDefault();
      dtFiles.items.remove(index);
      filesInput.files = dtFiles.files;
      renderNewFiles();
    };
    
    div.appendChild(rmBtn);
    thumbsContainer.appendChild(div);
  });
  
  bindHoverCustomCursor();
  updateFileTotal();
  toggleFilesDzState();
}

function removeExistingFile(e, id) {
  e.stopPropagation();
  e.preventDefault();
  document.getElementById('ef-' + id).style.display = 'none';
  document.getElementById('deletedFilesWrap').innerHTML += `<input type="hidden" name="delete_files[]" value="${id}">`;
  updateFileTotal();
  toggleFilesDzState();
}

// Pass the PHP size limit to Javascript
const MAX_VAULT_SIZE = <?= $max_vault_size ?>;

function updateFileTotal() {
  let count = 0;
  let newSize = 0;
  
  document.querySelectorAll('.ft-item.existing-file').forEach(el => {
    if (el.style.display !== 'none') count++;
  });
  
  Array.from(dtFiles.files).forEach(f => {
    count++;
    newSize += f.size;
  });

  const total = document.getElementById('fileTotal');
  const txt = document.getElementById('fileTotalTxt');
  const submitBtn = document.getElementById('submitBtn'); // Grab the submit button

  if(count > 0) {
    let sizeStr = newSize > 0 ? ` (+ ${fmtSize(newSize)} total)` : '';
    txt.innerHTML = `${count} file${count!==1?'s':''} ${sizeStr}`;
    total.classList.add('on');
    
    // SIZE VALIDATION LOGIC
    if (newSize > MAX_VAULT_SIZE) {
        txt.innerHTML = `⚠️ <span style="color:var(--red)">Total size (${fmtSize(newSize)}) exceeds your tier limit of ${fmtSize(MAX_VAULT_SIZE)}!</span>`;
        submitBtn.classList.add('disabled');
        submitBtn.style.pointerEvents = 'none';
        submitBtn.style.opacity = '0.5';
    } else {
        submitBtn.classList.remove('disabled');
        submitBtn.style.pointerEvents = 'auto';
        submitBtn.style.opacity = '1';
    }
  } else {
    total.classList.remove('on');
    submitBtn.classList.remove('disabled');
    submitBtn.style.pointerEvents = 'auto';
    submitBtn.style.opacity = '1';
  }
}

/* ── LOAD DRAFT FUNCTION ── */
function loadDraft() {
  const draftStr = localStorage.getItem(draftKey);
  if(draftStr) {
    try {
      const data = JSON.parse(draftStr);
      
      // Load inputs & artificially trigger 'input' events so counters update
      if (data.title) {
          const ti = document.getElementById('titleInput');
          ti.value = data.title;
          ti.dispatchEvent(new Event('input'));
      }
      if (data.story) {
          const si = document.getElementById('storyInput');
          si.value = data.story;
          si.dispatchEvent(new Event('input'));
      }
      if (data.unlockDate) {
          const ud = document.getElementById('unlockDate');
          ud.value = data.unlockDate;
          ud.dispatchEvent(new Event('input'));
      }
      if (data.mood) {
          document.getElementById('moodVal').value = data.mood;
          document.querySelectorAll('.mood-btn').forEach(b => {
              b.classList.toggle('picked', b.dataset.mood === data.mood);
          });
          applyMood(data.mood);
      }
      if (data.visibility) {
          document.querySelectorAll('.vis-pill').forEach(p => {
              const isMatch = p.dataset.val === data.visibility;
              p.classList.toggle('picked', isMatch);
              p.querySelector('.vis-check').textContent = isMatch ? '✓' : '';
              p.querySelector('input[type=radio]').checked = isMatch;
          });
          const MAP = {private:['🔒 Private'],friends:['👥 Friends'],public:['🌍 Public']};
          document.getElementById('previewVis').textContent = (MAP[data.visibility] || MAP.private)[0];
      }
    } catch(e) { console.error("Draft load failed", e); }
  }
}

/* init */
loadDraft();
titleInput.dispatchEvent(new Event('input'));
storyInput.dispatchEvent(new Event('input'));
updateCountdown();
refreshProgress();
updateFileTotal();
</script>
</body>
</html>