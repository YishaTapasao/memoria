<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// Fetch user data for sidebar avatar (ADDED: equipped_border)
$u_stmt = $pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$u = $u_stmt->fetch();

// Border gradient logic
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

// Fetch sidebar counts
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();

// Fetch archived vaults
$stmt = $pdo->prepare("SELECT v.*, (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) as file_count FROM vaults v WHERE v.user_id=? AND v.is_archived=1 ORDER BY v.created_at DESC");
$stmt->execute([$uid]);
$archived = $stmt->fetchAll();

$total     = count($archived);
$unlocked  = array_filter($archived, fn($v) => strtotime($v['unlock_date']) <= time());
$sealed    = $total - count($unlocked);

// Toast Notifications
$msg = $_GET['msg'] ?? '';
$toast_map = [
  'updated'  => ['♻️ Vault restored!',          'teal'],
  'purged'   => ['🗑️ Vault permanently deleted.','pink'],
  'restored' => ['♻️ Vault restored!',          'teal'],
];
$toast = $toast_map[$msg] ?? null;

$mood_ico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Archive — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════
   TOKENS (Peach & White Theme)
══════════════════════════════════════ */
:root{
  --coral:#FF6B5B; --coral-l:#FFE8E4; --coral-d:#E8503F;
  --peach:#FFF0ED; --white:#FFFFFF; --card:#FFFFFF; --surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07); --txt:#222; --txt2:#777; --txt3:#BDBDBD;
  --teal:#1D9E75; --teal-l:#E0F5EE; --gold:#F5A623; --red:#E24B4A;
  --easing:cubic-bezier(.25,1,.5,1);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none}

/* ── CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}
body:has(a:hover) #cur-dot,body:has(button:hover) #cur-dot,body:has(.clickable:hover) #cur-dot{width:14px;height:14px}

/* ════════════════════════════════
   ROOT LAYOUT (3-col)
════════════════════════════════ */
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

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
.ls-icon .ls-ibadge{margin-left:auto;background:var(--coral);color:#fff;font-size:.52rem;padding:2px 5px;border-radius:10px;font-weight:900;opacity:0;max-width:0;overflow:hidden;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-icon .ls-ibadge{opacity:1;max-width:30px}
.ls-icon.on .ls-ibadge{background:rgba(255,255,255,.3)}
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
   COL 2 — MAIN WHITE CARD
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
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

.mc-body{
  flex:1;overflow-y:auto;padding:24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column;
}
.mc-body::-webkit-scrollbar{width:5px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* Stats Strip */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px;margin-bottom:24px;animation:fadeUp .4s var(--easing) both}
.stat-box{
  background:var(--surf);border:1.5px solid var(--bdr);border-radius:24px;padding:20px;text-align:center;
  transition:all .3s var(--easing);display:flex;flex-direction:column;align-items:center;justify-content:center;
}
.stat-box:hover{transform:translateY(-5px);border-color:var(--coral-l);box-shadow:0 8px 24px rgba(255,107,91,.1)}
.sstat-val{font-family:'Sora',sans-serif;font-size:1.8rem;font-weight:800;color:var(--txt);line-height:1;margin-bottom:4px}
.sstat-lbl{font-size:.7rem;font-weight:800;color:var(--txt2);text-transform:uppercase;letter-spacing:.08em}

/* Toolbar & Layout Toggle */
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px;flex-wrap:wrap;animation:fadeUp .4s .1s var(--easing) both}
.tb-left{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.search-wrap{position:relative}
.search-ico{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--txt3);font-size:.9rem}
.search-input{
  padding:12px 16px 12px 38px;background:var(--surf);border:2px solid transparent;border-radius:100px;
  font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:600;color:var(--txt);outline:none;width:220px;transition:all .3s var(--easing);
}
.search-input:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12);width:260px}
.search-input::placeholder{color:var(--txt3)}

.sort-sel{
  padding:10px 18px;background:var(--surf);border:2px solid transparent;border-radius:100px;
  font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:700;color:var(--txt2);outline:none;cursor:none;transition:all .3s var(--easing);
}
.sort-sel:focus{border-color:var(--coral);background:#fff;color:var(--txt)}

.layout-toggle { display:inline-flex;background:var(--surf);border-radius:50px;padding:4px;gap:2px; }
.lt-btn { padding:8px 14px;border-radius:40px;font-size:.8rem;background:transparent;border:none;cursor:none;color:var(--txt3);transition:all .3s var(--easing); }
.lt-btn.on { background:var(--white);color:var(--coral);box-shadow:0 2px 8px rgba(0,0,0,.08); }
.lt-btn:hover:not(.on) { color:var(--txt); }

/* Vault Grid (Default) */
.vault-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;padding-bottom:100px}
.vcard{
  background:var(--white);border:2px solid var(--bdr);border-radius:28px;overflow:hidden;
  transition:all .3s var(--easing);position:relative;display:flex;flex-direction:column;cursor:none;
  animation:fadeUp .45s var(--easing) both;
}
.vcard:hover{transform:translateY(-6px);border-color:var(--coral-l);box-shadow:0 16px 40px rgba(0,0,0,.06)}
.vcard.selected{border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.15)}

.vcard-cover{width:100%;height:150px;object-fit:cover;border-radius:26px 26px 0 0;transition:all .3s var(--easing);}
.vcard-cover-ph{width:100%;height:150px;display:flex;align-items:center;justify-content:center;font-size:3rem;background:var(--surf);border-radius:26px 26px 0 0;transition:all .3s var(--easing);}

.vs-badge{position:absolute;top:14px;right:14px;padding:6px 14px;border-radius:100px;font-size:.7rem;font-weight:800;background:rgba(255,255,255,.9);backdrop-filter:blur(4px);box-shadow:0 4px 12px rgba(0,0,0,.08);color:var(--txt)}
.vs-open{color:var(--teal)}
.vs-archived{color:var(--txt2)}

.vcard-body{padding:20px;display:flex;flex-direction:column;gap:8px;flex:1}
.vcard-vis{font-size:.7rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.08em}
.vcard-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vcard-date{font-size:.8rem;color:var(--txt2);font-weight:600}
.vcard-files{font-size:.75rem;color:var(--txt3);font-weight:700}

/* List View Overrides */
.vault-grid.list-view { grid-template-columns: 1fr; gap: 16px; }
.vault-grid.list-view .vcard { flex-direction: row; align-items: stretch; min-height: 140px; }
.vault-grid.list-view .vcard-cover, 
.vault-grid.list-view .vcard-cover-ph { width: 220px; height: auto; border-radius: 26px 0 0 26px; }
.vault-grid.list-view .vcard-body { padding: 20px 24px; justify-content: center; }

@media(max-width: 700px){
  .vault-grid.list-view .vcard { flex-direction: column; }
  .vault-grid.list-view .vcard-cover, 
  .vault-grid.list-view .vcard-cover-ph { width: 100%; height: 150px; border-radius: 26px 26px 0 0; }
}

.empty-state{text-align:center;padding:60px 20px;grid-column:1/-1}
.empty-state h3{font-family:'Sora',sans-serif;font-size:1.4rem;font-weight:800;color:var(--txt);margin:12px 0 6px}
.btn-cute{padding:14px 28px;border-radius:30px;background:var(--coral);color:var(--white);font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;border:none;cursor:none;box-shadow:0 8px 20px rgba(255,107,91,.25);transition:all .3s var(--easing);display:inline-flex;align-items:center;gap:8px;text-decoration:none}
.btn-cute:hover{transform:translateY(-4px);box-shadow:0 14px 30px rgba(255,107,91,.4);background:var(--coral-d)}

/* ════════════════════════════════
   COL 3 — RIGHT HERO PANEL (Vault Details)
════════════════════════════════ */
.r-panel{
  width:360px;min-width:360px; background:var(--coral); border-radius:28px;
  display:flex;flex-direction:column; overflow:hidden; box-shadow:0 16px 48px rgba(255,107,91,.3); flex-shrink:0; position:relative;
  transition:transform .4s var(--easing);
}
.r-panel::before{
  content:''; position:absolute;inset:0;
  background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%), radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);
  pointer-events:none;z-index:0;
}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:30px 24px;overflow-y:auto;scrollbar-width:none;}
.rp-inner::-webkit-scrollbar{display:none}

/* Default empty state */
.rp-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;text-align:center;color:rgba(255,255,255,.8)}
.rp-empty-ico{font-size:4rem;margin-bottom:16px;opacity:.8}
.rp-empty-txt{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;margin-bottom:8px;color:#fff}

/* Populated state */
.rp-cover{width:100%;height:220px;object-fit:cover;border-radius:24px;margin-bottom:20px;box-shadow:0 12px 30px rgba(0,0,0,.15);border:2px solid rgba(255,255,255,.2)}
.rp-cover-ph{width:100%;height:220px;border-radius:24px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:4rem;margin-bottom:20px;border:2px solid rgba(255,255,255,.2)}
.rp-mood-pill{display:inline-flex;padding:6px 14px;border-radius:100px;background:rgba(255,255,255,.2);color:#fff;font-size:.75rem;font-weight:800;backdrop-filter:blur(8px);margin-bottom:12px;border:1px solid rgba(255,255,255,.3)}
.rp-title{font-family:'Sora',sans-serif;font-size:1.4rem;font-weight:800;color:#fff;margin-bottom:12px;line-height:1.2}

.rp-stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:20px}
.rp-sbox{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);border-radius:16px;padding:12px;backdrop-filter:blur(8px)}
.rp-sbox-lbl{font-size:.65rem;font-weight:800;color:rgba(255,255,255,.7);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px}
.rp-sbox-val{font-size:.85rem;font-weight:800;color:#fff}

.rp-story{background:rgba(0,0,0,.15);border-radius:16px;padding:16px;font-size:.85rem;color:rgba(255,255,255,.9);line-height:1.6;margin-bottom:24px;font-weight:600}

.rp-actions{display:flex;flex-direction:column;gap:10px;margin-top:auto}
.rp-btn{
  width:100%;padding:14px;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.9rem;font-weight:800;
  display:flex;align-items:center;justify-content:center;gap:8px;cursor:none;transition:all .3s var(--easing);text-decoration:none;border:none;
}
.rp-btn-main{background:#fff;color:var(--coral);box-shadow:0 8px 24px rgba(0,0,0,.15)}
.rp-btn-main:hover{transform:translateY(-3px);box-shadow:0 12px 30px rgba(0,0,0,.25)}
.rp-btn-warn{background:rgba(255,255,255,.1);color:#fff;border:1.5px solid rgba(255,255,255,.2)}
.rp-btn-warn:hover{background:rgba(255,255,255,.2);color:#FFD700;border-color:#FFD700}
.rp-btn.disabled{opacity:.5;pointer-events:none}

.rp-close-mobile{display:none;position:absolute;top:20px;right:20px;width:40px;height:40px;border-radius:50%;background:rgba(255,255,255,.2);color:#fff;font-size:1.2rem;align-items:center;justify-content:center;border:none;z-index:10}

/* MODALS */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.3);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;z-index:1000}
.modal-overlay.open{opacity:1;pointer-events:all}
.modal-box{background:var(--white);padding:40px;border-radius:35px;text-align:center;max-width:400px;width:90%;transform:scale(.9);transition:transform .4s var(--easing);box-shadow:0 30px 60px rgba(0,0,0,.15)}
.modal-overlay.open .modal-box{transform:scale(1)}
.modal-icon{font-size:3.5rem;margin-bottom:15px;display:block}
.modal-title{font-family:'Sora';font-size:1.4rem;font-weight:800;margin-bottom:10px;color:var(--txt)}
.modal-desc{font-size:.9rem;color:var(--txt2);margin-bottom:30px;line-height:1.5;font-weight:600}
.modal-btns{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}

/* TOAST */
.toast{
  position:fixed;bottom:24px;right:24px;padding:16px 24px;border-radius:20px;font-size:.9rem;font-weight:800;
  z-index:9999;animation:fadeUp .4s var(--easing);display:flex;align-items:center;gap:10px;box-shadow:0 12px 32px rgba(0,0,0,.15);
}
.toast-teal{background:var(--teal-l);color:var(--teal);border:1px solid rgba(29,158,117,.3)}
.toast-pink{background:var(--coral-l);color:var(--coral);border:1px solid rgba(255,107,91,.3)}

@keyframes fadeUp{from{opacity:0;transform:translateY(25px)}to{opacity:1;transform:translateY(0)}}

/* Mobile Right Panel Overlay */
@media(max-width:1050px){
  .r-panel{position:fixed;right:0;top:0;height:100vh;z-index:500;border-radius:0;transform:translateX(100%);box-shadow:-10px 0 40px rgba(0,0,0,.2)}
  .r-panel.mobile-open{transform:translateX(0)}
  .rp-close-mobile{display:flex}
  #rpOverlay{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:499;opacity:0;pointer-events:none;transition:opacity .4s;backdrop-filter:blur(4px)}
  #rpOverlay.open{opacity:1;pointer-events:all}
}
@media(max-width:700px){
  .l-sidebar{display:none} .root{padding:8px;gap:8px} .mc-body{padding:16px}
  .stats-grid{grid-template-columns:1fr 1fr} .toolbar-left{width:100%} .search-input{width:100%}
  .r-panel{width:100%;min-width:100%}
}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle" title="Expand nav">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"            class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"               class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"              class="ls-icon" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="feeds.php"                   class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"                 class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count): ?><span class="ls-ibadge"><?= $msg_count ?></span><?php endif; ?></a>
    <a href="notifications.php"           class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count): ?><span class="ls-ibadge"><?= $notif_count ?></span><?php endif; ?></a>
    <a href="group_chat.php"              class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"                class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"                     class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"            class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"             class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"            class="ls-icon on" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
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
        <span class="ls-selfrole">Archive</span>
      </div>
    </a>
  </div>
</aside>

<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">📦 Archive</div>
    <div class="mc-spacer"></div>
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
    
    <div class="stats-grid">
      <div class="stat-box"><span class="sstat-val"><?= $total ?></span><span class="sstat-lbl">Total Archived</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--teal)"><?= count($unlocked) ?></span><span class="sstat-lbl">🔓 Unlocked</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--txt3)"><?= $sealed ?></span><span class="sstat-lbl">🔒 Sealed</span></div>
    </div>

    <div class="toolbar">
      <div class="tb-left">
        <div class="search-wrap">
          <span class="search-ico">🔍</span>
          <input class="search-input" id="archiveSearch" type="text" placeholder="Search archive…">
        </div>
        <select class="sort-sel" id="sortSel">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
          <option value="title">A–Z</option>
          <option value="unlock">Unlock Date</option>
        </select>
        
        <div class="layout-toggle">
          <button class="lt-btn on" id="btnGrid" title="Grid View">🔲</button>
          <button class="lt-btn" id="btnList" title="List View">📄</button>
        </div>
      </div>
    </div>

    <div class="vault-grid" id="archiveGrid">
      <?php if ($archived): foreach ($archived as $i => $v):
        $ready  = strtotime($v['unlock_date']) <= time();
        $mico   = $mood_ico[$v['mood']] ?? '💜';
        $vis_ico= ['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']] ?? '🔒';
      ?>
      <div class="vcard clickable"
           id="vcard-<?= $v['id'] ?>"
           data-id="<?= $v['id'] ?>"
           data-title="<?= htmlspecialchars(strtolower($v['title'])) ?>"
           data-rawtitle="<?= htmlspecialchars($v['title']) ?>"
           data-unlock="<?= strtotime($v['unlock_date']) ?>"
           data-created="<?= strtotime($v['created_at']) ?>"
           data-mood="<?= htmlspecialchars($v['mood']) ?>"
           data-story="<?= htmlspecialchars($v['story'] ?? '') ?>"
           data-files="<?= $v['file_count'] ?>"
           data-cover="<?= htmlspecialchars($v['cover_path'] ?? '') ?>"
           data-vis="<?= htmlspecialchars($v['visibility']) ?>"
           data-state="<?= $ready ? 'open' : 'locked' ?>"
           onclick="showArchivedDetails(this, event)">

        <div class="vs-badge <?= $ready?'vs-open':'vs-archived' ?>"><?= $ready ? '🔓 Open' : '📦 Archived' ?></div>

        <?php if (!empty($v['cover_path'])): ?>
          <img class="vcard-cover" src="../../<?= htmlspecialchars($v['cover_path']) ?>" onerror="this.style.display='none'">
        <?php else: ?>
          <div class="vcard-cover-ph"><?= $mico ?></div>
        <?php endif; ?>

        <div class="vcard-body">
          <div class="vcard-vis"><?= $vis_ico ?> <?= strtoupper($v['visibility']) ?></div>
          <div class="vcard-title"><?= htmlspecialchars($v['title']) ?></div>
          <div class="vcard-date">🔓 <?= date('M j, Y · g:ia', strtotime($v['unlock_date'])) ?></div>
          <div class="vcard-files">📎 <?= $v['file_count'] ?> files attached</div>
        </div>
      </div>
      <?php endforeach; else: ?>
        <div class="empty-state">
          <span style="font-size:4rem;display:block;margin-bottom:10px">📦</span>
          <h3>Archive is empty</h3>
          <p style="font-size:.9rem;color:var(--txt2);margin-bottom:20px;font-weight:600">Archived capsules will appear here.</p>
        </div>
      <?php endif; ?>
      <div class="empty-state" id="noResults" style="display:none">
        <span style="font-size:4rem;display:block;margin-bottom:10px">🔍</span>
        <h3>No results found</h3>
        <p style="font-size:.9rem;color:var(--txt2);font-weight:600">Try a different search term.</p>
      </div>
    </div>

  </div></div><div id="rpOverlay"></div>
<div class="r-panel" id="rPanel">
  <button class="rp-close-mobile" onclick="closeRPanel()">✕</button>
  <div class="rp-inner" id="rpInner">
    <div class="rp-empty">
      <div class="rp-empty-ico">👈</div>
      <div class="rp-empty-txt">Select a Vault</div>
      <p style="font-size:.85rem;font-weight:600">Click any archived vault to view details, restore, or purge it forever.</p>
    </div>
  </div>
</div>

</div><div class="modal-overlay" id="purgeModal">
  <div class="modal-box">
    <span class="modal-icon">🗑️</span>
    <h3 class="modal-title">Purge this vault?</h3>
    <p class="modal-desc" style="color:var(--red)">This will permanently delete the vault and all its files. This cannot be undone.</p>
    <div class="modal-btns">
      <button class="btn-cute" style="background:var(--red);color:#fff" id="confirmPurgeBtn">Yes, Purge Forever</button>
      <button class="btn-cute secondary clickable" onclick="closeM('purgeModal')">Cancel</button>
    </div>
  </div>
</div>

<?php if ($toast): ?>
<div class="toast toast-<?= $toast[1] ?>" id="toastEl">✅ <?= $toast[0] ?></div>
<?php endif; ?>

<script>
/* ── CURSOR ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.clickable,.ls-icon,.mc-user,.lt-btn').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});

/* ── SIDEBAR ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* ── MODALS ── */
function openM(id){document.getElementById(id).classList.add('open');}
function closeM(id){document.getElementById(id).classList.remove('open');}
document.querySelectorAll('.modal-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)m.classList.remove('open');}));

/* ── LAYOUT FORMAT TOGGLE ── */
const btnGrid = document.getElementById('btnGrid');
const btnList = document.getElementById('btnList');
const vaultGrid = document.getElementById('archiveGrid');

if (localStorage.getItem('archive-layout') === 'list') { setListLayout(); }

btnGrid.addEventListener('click', setGridLayout);
btnList.addEventListener('click', setListLayout);

function setGridLayout() {
  vaultGrid.classList.remove('list-view');
  btnGrid.classList.add('on'); btnList.classList.remove('on');
  localStorage.setItem('archive-layout', 'grid');
}
function setListLayout() {
  vaultGrid.classList.add('list-view');
  btnList.classList.add('on'); btnGrid.classList.remove('on');
  localStorage.setItem('archive-layout', 'list');
}

/* ── VAULT SEARCH ── */
const vSearch=document.getElementById('archiveSearch'), vCards=document.querySelectorAll('.vcard'), noRes=document.getElementById('noResults');
vSearch.addEventListener('input', function() {
  const q=this.value.toLowerCase(); let vis=0;
  vCards.forEach(c=>{
    const match=!q||c.dataset.title.includes(q);
    c.style.display=match?'flex':'none';
    if(match) vis++;
  });
  noRes.style.display=vis===0?'block':'none';
});

/* ── SORT ── */
document.getElementById('sortSel').addEventListener('change',function(){
  const grid=document.getElementById('archiveGrid');
  const cards=[...grid.querySelectorAll('.vcard')];
  cards.sort((a,b)=>{
    if(this.value==='newest') return b.dataset.created-a.dataset.created;
    if(this.value==='oldest') return a.dataset.created-b.dataset.created;
    if(this.value==='unlock') return a.dataset.unlock-b.dataset.unlock;
    if(this.value==='title')  return a.dataset.title.localeCompare(b.dataset.title);
    return 0;
  });
  cards.forEach(c=>grid.appendChild(c));
});

/* ── DYNAMIC RIGHT PANEL (Archived Details) ── */
const MOOD_ICOS={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
const VIS_ICOS={private:'🔒',public:'🌍',friends:'👥'};

function showArchivedDetails(card, event) {
  if(event && event.target.closest('.stop-prop')) return;

  // Highlight active card
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  card.classList.add('selected');

  const d = card.dataset;
  const isOpen = d.state === 'open';
  const unlockDate = new Date(parseInt(d.unlock)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const createdDate = new Date(parseInt(d.created)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});

  const inner = document.getElementById('rpInner');
  inner.innerHTML = `
    ${d.cover 
      ? `<img src="../../${d.cover}" class="rp-cover" onerror="this.style.display='none'">` 
      : `<div class="rp-cover-ph">${MOOD_ICOS[d.mood]||'💜'}</div>`
    }
    <div><span class="rp-mood-pill">${MOOD_ICOS[d.mood]||'💜'} ${d.mood}</span></div>
    <div class="rp-title">${d.rawtitle}</div>
    
    <div class="rp-stats-grid">
      <div class="rp-sbox"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val" style="color:var(--txt3)">📦 Archived</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'🔒'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">📎 ${d.files} attached</div></div>
    </div>

    <div class="rp-story">${d.story ? d.story.replace(/\n/g, '<br>') : '<em style="opacity:.6">No story attached to this memory.</em>'}</div>

    <div class="rp-actions">
      <a href="../core/vault_logic.php?action=archive&status=0&id=${d.id}" class="rp-btn rp-btn-main">♻️ Restore Vault</a>
      <button class="rp-btn rp-btn-warn" style="color:var(--red);border-color:rgba(226,75,74,.4)" onclick="confirmPurge(${d.id})">🗑️ Permanently Delete</button>
    </div>
  `;

  // Mobile slide-in
  if(window.innerWidth <= 1050) {
    document.getElementById('rPanel').classList.add('mobile-open');
    document.getElementById('rpOverlay').classList.add('open');
  }
}

function closeRPanel() {
  document.getElementById('rPanel').classList.remove('mobile-open');
  document.getElementById('rpOverlay').classList.remove('open');
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  document.getElementById('rpInner').innerHTML = `
    <div class="rp-empty">
      <div class="rp-empty-ico">👈</div>
      <div class="rp-empty-txt">Select a Vault</div>
      <p style="font-size:.85rem;font-weight:600">Click any archived vault to view details, restore, or purge it forever.</p>
    </div>
  `;
}
document.getElementById('rpOverlay').addEventListener('click', closeRPanel);

/* ── PURGE CONFIRM ── */
let purgeId=null;
function confirmPurge(id){purgeId=id; if(window.innerWidth<=1050) closeRPanel(); openM('purgeModal')}
document.getElementById('confirmPurgeBtn').addEventListener('click',()=>{
  if(purgeId) window.location.href=`../core/vault_logic.php?action=delete&id=${purgeId}`;
});

/* ── TOAST ── */
const toastEl=document.getElementById('toastEl');
if(toastEl) setTimeout(()=>{toastEl.style.opacity='0';toastEl.style.transform='translateY(10px)';setTimeout(()=>toastEl.remove(),400)},3500);
</script>
</body>
</html>