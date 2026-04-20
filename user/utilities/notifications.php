<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// Fetch notifications BEFORE marking as read so unread state is visible on page load
$stmt = $pdo->prepare("
    SELECT n.*, u.username AS actor_name, u.avatar_path AS actor_avatar,
           u.equipped_border AS actor_border
    FROM notifications n
    LEFT JOIN users u ON n.actor_id=u.id
    WHERE n.user_id=?
    ORDER BY n.created_at DESC
    LIMIT 100
");
$stmt->execute([$uid]); $notifs = $stmt->fetchAll();

// Sidebar counts
$mc=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc->execute([$uid]);$msg_count=(int)$mc->fetchColumn();
$notif_count=count(array_filter($notifs, fn($n)=>!$n['is_read']));

// User info for sidebar
$su=$pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");$su->execute([$uid]);$me=$su->fetch();

// Group by date label
$groups = [];
foreach ($notifs as $n) {
    $day = date('Y-m-d', strtotime($n['created_at']));
    $lbl = $day === date('Y-m-d') ? 'Today'
         : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday'
         : date('M j, Y', strtotime($n['created_at'])));
    $groups[$lbl][] = $n;
}

// Stats
$total    = count($notifs);
$friends  = count(array_filter($notifs, fn($n) => str_contains($n['message'],'friend') || str_contains($n['message'],'accepted')));
$shares   = count(array_filter($notifs, fn($n) => str_contains($n['message'],'shared')));
$pings    = count(array_filter($notifs, fn($n) => str_contains($n['message'],'Ping')));
$today_ct = count(array_filter($notifs, fn($n) => date('Y-m-d',strtotime($n['created_at'])) === date('Y-m-d')));

$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$my_brd = $border_css[$me['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

function ts(string $dt): string {
    $d=time()-strtotime($dt);
    if($d<60) return 'just now'; if($d<3600) return floor($d/60).'m ago';
    if($d<86400) return floor($d/3600).'h ago'; if($d<604800) return floor($d/86400).'d ago';
    return date('M j, Y', strtotime($dt));
}
function ni_ico(string $m): string {
    if(str_contains($m,'friend')||str_contains($m,'accepted')) return '👥';
    if(str_contains($m,'shared')) return '📤';
    if(str_contains($m,'Ping')) return '⚡';
    if(str_contains($m,'plan')||str_contains($m,'upgraded')) return '💳';
    if(str_contains($m,'badge')||str_contains($m,'achievement')) return '🏆';
    return '🔔';
}
function ni_type(string $m): string {
    if(str_contains($m,'friend')||str_contains($m,'accepted')) return 'friends';
    if(str_contains($m,'shared')) return 'shares';
    if(str_contains($m,'Ping')) return 'pings';
    return 'other';
}
function ni_color(string $type): array {
    return match($type) {
        'friends' => ['#E0F5EE','#1D9E75'],
        'shares'  => ['#FFE8E4','#FF6B5B'],
        'pings'   => ['#FFF8E1','#F5A623'],
        default   => ['#F0EBFF','#9B59B6'],
    };
}
function ini(string $n): string { return strtoupper(substr($n,0,2)); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Notifications — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
:root{
  --coral:#FF6B5B;--coral-l:#FFE8E4;--coral-d:#E8503F;
  --peach:#FFF0ED;--white:#FFFFFF;--surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07);--txt:#222;--txt2:#777;--txt3:#BDBDBD;
  --teal:#1D9E75;--teal-l:#E0F5EE;--gold:#F5A623;--gold-l:#FFF8E1;
  --red:#E24B4A;--red-l:#FFF0F0;
  --easing:cubic-bezier(.25,1,.5,1);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none}
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s;opacity:.45}
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

/* SIDEBAR */
.l-sidebar{width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;padding:0 0 12px;overflow:hidden;flex-shrink:0;transition:width .35s var(--easing),min-width .35s var(--easing);animation:fadeUp .5s var(--easing) both}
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
.ls-icon::after{content:attr(data-t);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--txt);color:#fff;font-size:.68rem;font-weight:700;padding:.22rem .6rem;border-radius:8px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .2s;z-index:999;font-family:'Nunito',sans-serif}
.l-sidebar:not(.wide) .ls-icon:hover::after{opacity:1}
.ls-div{width:36px;height:1px;background:var(--bdr);margin:6px 0}
.ls-bottom{padding:.75rem .5rem;border-top:1px solid var(--bdr);flex-shrink:0;width:100%}
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s var(--easing);overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.ls-selfav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden}
.ls-selfav-inner img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* MAIN WHITE CARD */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;animation:fadeUp .5s .08s var(--easing) both}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04)}
.mc-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.mc-spacer{flex:1}
.mc-uav-wrap{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s}
.mc-uav-wrap:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.mc-uav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav-inner img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-filters{display:flex;align-items:center;gap:4px;padding:12px 24px 0;flex-shrink:0;flex-wrap:wrap}
.ftab{padding:.34rem .9rem;border-radius:100px;font-size:.76rem;font-weight:700;cursor:none;border:1.5px solid var(--bdr);background:transparent;color:var(--txt2);font-family:'Nunito',sans-serif;transition:all .25s var(--easing);white-space:nowrap}
.ftab:hover{border-color:rgba(255,107,91,.3);color:var(--coral)}
.ftab.on{background:var(--coral);color:#fff;border-color:var(--coral);box-shadow:0 4px 12px rgba(255,107,91,.28)}
.mc-feed{flex:1;overflow-y:auto;padding:14px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column;gap:0}
.mc-feed::-webkit-scrollbar{width:4px}
.mc-feed::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}
.day-label{font-size:.65rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--txt3);padding:.8rem 0 .5rem;display:flex;align-items:center;gap:.6rem}
.day-label::after{content:'';flex:1;height:1px;background:var(--bdr)}
.ni-row{display:flex;align-items:center;gap:.9rem;padding:.85rem 1rem;border-radius:16px;margin-bottom:4px;transition:all .25s var(--easing);border:1.5px solid transparent;cursor:none;animation:fadeUp .35s var(--easing) both;}
.ni-row:hover{background:var(--surf);border-color:var(--bdr)}
.ni-row.unread{background:#FFF9F8;border-color:rgba(255,107,91,.1)}
.ni-ico-wrap{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;}
.ni-av{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.65rem;color:#fff;flex-shrink:0;overflow:hidden;border:2px solid var(--white);}
.ni-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.65rem;color:#fff;overflow:hidden}
.ni-av-inner img{width:100%;height:100%;object-fit:cover}
.ni-content{flex:1;min-width:0}
.ni-msg{font-size:.82rem;font-weight:700;color:var(--txt);line-height:1.45}
.ni-msg strong{color:var(--coral)}
.ni-time{font-size:.62rem;color:var(--txt3);margin-top:.1rem;display:block}
.ni-action{flex-shrink:0}
.ni-btn{padding:.3rem .75rem;border-radius:100px;font-size:.7rem;font-weight:800;cursor:none;text-decoration:none;transition:all .22s var(--easing);display:inline-flex;align-items:center;gap:.22rem;border:1.5px solid var(--bdr);color:var(--txt2);background:transparent;font-family:'Nunito',sans-serif}
.ni-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.ni-btn.primary{background:var(--coral);color:#fff;border-color:var(--coral);box-shadow:0 3px 10px rgba(255,107,91,.25)}
.ni-btn.primary:hover{background:var(--coral-d)}
.ni-unread-dot{width:8px;height:8px;border-radius:50%;background:var(--coral);flex-shrink:0}
.empty{text-align:center;padding:4rem 2rem;color:var(--txt3)}
.empty-ico{font-size:3.5rem;display:block;margin-bottom:.7rem}
.empty-t{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:var(--txt2);margin-bottom:.3rem}

/* RIGHT CORAL PANEL */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-head{padding:20px 18px 12px;flex-shrink:0}
.rp-head-t{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:.15rem}
.rp-head-s{font-size:.68rem;color:rgba(255,255,255,.65);font-weight:600}
.rp-stats{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:0 16px 14px;flex-shrink:0}
.rp-stat{background:rgba(255,255,255,.18);border-radius:14px;padding:.8rem .5rem;text-align:center;border:1px solid rgba(255,255,255,.2)}
.rp-stat-v{font-family:'Sora',sans-serif;font-size:1.35rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-l{font-size:.52rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.08em;margin-top:.12rem;display:block}
.rp-div{height:1px;background:rgba(255,255,255,.15);margin:0 16px 14px}
.rp-sec{font-size:.6rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.6);padding:0 18px 8px;flex-shrink:0}
.rp-list{padding:0 14px 12px;display:flex;flex-direction:column;gap:7px;flex-shrink:0}
.rp-item{display:flex;align-items:center;gap:.6rem;padding:.6rem .8rem;background:rgba(255,255,255,.15);border-radius:13px;border:1px solid rgba(255,255,255,.18);transition:all .22s var(--easing);cursor:none}
.rp-item:hover{background:rgba(255,255,255,.25)}
.rp-item-ico{font-size:.95rem;flex-shrink:0}
.rp-item-msg{font-size:.72rem;font-weight:700;color:#fff;flex:1;min-width:0;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.rp-item-time{font-size:.58rem;color:rgba(255,255,255,.6);flex-shrink:0}
.rp-breakdown{padding:0 16px 14px;flex-shrink:0}
.rp-bar-row{display:flex;align-items:center;gap:.6rem;margin-bottom:7px}
.rp-bar-label{font-size:.7rem;font-weight:700;color:#fff;width:70px;flex-shrink:0;display:flex;align-items:center;gap:.3rem}
.rp-bar-wrap{flex:1;height:6px;background:rgba(255,255,255,.15);border-radius:100px;overflow:hidden}
.rp-bar-fill{height:100%;border-radius:100px;background:rgba(255,255,255,.8);transition:width .8s var(--easing)}
.rp-bar-count{font-size:.64rem;font-weight:800;color:rgba(255,255,255,.7);width:22px;text-align:right;flex-shrink:0}
.rp-cta{padding:0 14px 16px;margin-top:auto;flex-shrink:0;display:flex;flex-direction:column;gap:6px}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.18)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}

@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:900px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

<!-- SIDEBAR -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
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
    <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count):?><span class="ls-ibadge"><?=$msg_count?></span><?php endif;?></a>
    <a href="notifications.php"           class="ls-icon on" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span></a>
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
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px">
        <div class="ls-selfav-inner">
          <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt=""><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
        <span class="ls-selfrole">Memory Keeper</span>
      </div>
    </a>
  </div>
</aside>

<!-- MAIN WHITE CARD -->
<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">🔔 Notifications</div>
    <div class="mc-spacer"></div>
    <?php if($total):?>
    <a href="../core/notif_logic.php?action=mark_all_read" style="font-size:.74rem;font-weight:700;color:var(--coral);text-decoration:none;cursor:none;padding:.3rem .75rem;border-radius:100px;transition:all .25s;border:1.5px solid rgba(255,107,91,.25)" onmouseenter="this.style.background='var(--coral-l)'" onmouseleave="this.style.background=''">✓ Mark all read</a>
    <?php endif;?>
    <a href="../profile.php" class="mc-uav-wrap">
      <div class="mc-uav" style="background:<?= $my_brd ?>;padding:2px">
        <div class="mc-uav-inner">
          <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt=""><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <span class="mc-uname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
    </a>
  </div>

  <div class="mc-filters">
    <button class="ftab on" onclick="setFilter('all',this)">All <span style="opacity:.6">(<?=$total?>)</span></button>
    <button class="ftab" onclick="setFilter('friends',this)">👥 Friends</button>
    <button class="ftab" onclick="setFilter('shares',this)">📤 Shares</button>
    <button class="ftab" onclick="setFilter('pings',this)">⚡ Pings</button>
    <button class="ftab" onclick="setFilter('other',this)">🔔 Other</button>
  </div>

  <div class="mc-feed" id="feedList">
    <?php if($groups): foreach($groups as $day=>$items):?>
    <div class="day-label" data-day="<?=$day?>"><?=$day?></div>
    <?php foreach($items as $idx=>$n):
      $type  = ni_type($n['message']);
      $ico   = ni_ico($n['message']);
      [$bg,$clr] = ni_color($type);
      $actor = $n['actor_name'] ? htmlspecialchars(explode('@',$n['actor_name'])[0]) : null;
      $msg = htmlspecialchars($n['message']);
      if($actor) {
        $msg = preg_replace('/^('.preg_quote($n['actor_name'],'/').'\\s*)/i',
               '<strong>@'.htmlspecialchars(explode('@',$n['actor_name'])[0]).'</strong> ', $msg);
      }
      $abrd = $border_css[$n['actor_border']??'border-none'] ?? $border_css['border-none'];
    ?>
    <div class="ni-row <?= !$n['is_read'] ? 'unread' : '' ?>" data-type="<?=$type?>" style="animation-delay:<?=.025*min($idx,16)?>s">
      <div class="ni-ico-wrap" style="background:<?=$bg?>;color:<?=$clr?>"><?=$ico?></div>
      <?php if($n['actor_id'] && $n['actor_id'] != $n['user_id']):?>
      <div class="ni-av" style="background:<?=$abrd?>;padding:2px">
        <div class="ni-av-inner">
          <?php if(!empty($n['actor_avatar'])):?><img src="../../<?=htmlspecialchars($n['actor_avatar'])?>" alt=""><?php else:?><?=$actor?ini($actor):'🔔'?><?php endif;?>
        </div>
      </div>
      <?php endif;?>
      <div class="ni-content">
        <div class="ni-msg"><?=$msg?></div>
        <span class="ni-time"><?=ts($n['created_at'])?></span>
      </div>
      <div class="ni-action">
        <?php if($type==='friends' && $actor):?>
          <a href="friends.php" class="ni-btn">👥 Friends</a>
        <?php elseif($type==='shares'):?>
          <a href="my_vaults.php" class="ni-btn">🛡️ My Capsules </a>
        <?php elseif($type==='pings' && $n['actor_id']):?>
          <a href="messages.php?friend_id=<?=$n['actor_id']?>" class="ni-btn primary">💬 Reply</a>
        <?php elseif($type==='other' && str_contains($n['message'],'plan')):?>
          <a href="../profile.php?tab=plan" class="ni-btn">💳 Plan</a>
        <?php endif;?>
      </div>
      <?php if(!$n['is_read']):?><div class="ni-unread-dot"></div><?php endif;?>
    </div>
    <?php endforeach; endforeach; else:?>
    <div class="empty">
      <span class="empty-ico">🔔</span>
      <div class="empty-t">No notifications yet</div>
      <p style="font-size:.76rem">Add friends and seal capsules to get started!</p>
    </div>
    <?php endif;?>
  </div>
</div>

<!-- RIGHT CORAL PANEL -->
<div class="r-panel">
  <div class="rp-inner">
    <div class="rp-head">
      <div class="rp-head-t">Activity Summary</div>
      <div class="rp-head-s"><?=$today_ct?> new today · <?=$total?> total</div>
    </div>
    <div class="rp-stats">
      <div class="rp-stat"><span class="rp-stat-v"><?=$total?></span><span class="rp-stat-l">Total</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$today_ct?></span><span class="rp-stat-l">Today</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$friends?></span><span class="rp-stat-l">Friends</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$pings?></span><span class="rp-stat-l">Pings</span></div>
    </div>
    <div class="rp-div"></div>
    <?php if($total):
      $max=max($friends,$shares,$pings,max(1,$total-$friends-$shares-$pings));
      $bars=[['👥','Friends',$friends],['📤','Shares',$shares],['⚡','Pings',$pings],['🔔','Other',max(0,$total-$friends-$shares-$pings)]];
    ?>
    <div class="rp-sec">Type Breakdown</div>
    <div class="rp-breakdown">
      <?php foreach($bars as [$bi,$bl,$bv]): $pct=$max>0?round(($bv/$max)*100):0;?>
      <div class="rp-bar-row">
        <span class="rp-bar-label"><?=$bi?> <?=$bl?></span>
        <div class="rp-bar-wrap"><div class="rp-bar-fill" style="width:<?=$pct?>%"></div></div>
        <span class="rp-bar-count"><?=$bv?></span>
      </div>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <?php if($notifs):?>
    <div class="rp-sec">Most Recent</div>
    <div class="rp-list">
      <?php foreach(array_slice($notifs,0,5) as $n):?>
      <div class="rp-item">
        <span class="rp-item-ico"><?=ni_ico($n['message'])?></span>
        <span class="rp-item-msg"><?=htmlspecialchars(mb_substr($n['message'],0,55))?></span>
        <span class="rp-item-time"><?=ts($n['created_at'])?></span>
      </div>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <div class="rp-cta">
      <a href="friends.php" class="rp-btn solid">👥 Friends</a>
      <a href="messages.php" class="rp-btn ghost">💬 Messages</a>
    </div>
  </div>
</div>

</div>

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px';});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.ni-row').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px';});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px';});
});

const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

function setFilter(type,btn){
  document.querySelectorAll('.ftab').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
  document.querySelectorAll('.ni-row').forEach(r=>{
    r.style.display=(type==='all'||r.dataset.type===type)?'':'none';
  });
  document.querySelectorAll('.day-label').forEach(dl=>{
    let sib=dl.nextElementSibling;
    let hasVisible=false;
    while(sib&&!sib.classList.contains('day-label')){
      if(sib.classList.contains('ni-row')&&sib.style.display!=='none') hasVisible=true;
      sib=sib.nextElementSibling;
    }
    dl.style.display=hasVisible?'':'none';
  });
}

// Mark all as read after 2 seconds — user has seen them by then
setTimeout(function(){
  fetch('../core/notif_logic.php?action=mark_all_read',{method:'POST'});
  // Remove unread styling smoothly
  document.querySelectorAll('.ni-row.unread').forEach(r=>{
    r.classList.remove('unread');
  });
  document.querySelectorAll('.ni-unread-dot').forEach(d=>d.remove());
},2000);
</script>
</body>
</html>