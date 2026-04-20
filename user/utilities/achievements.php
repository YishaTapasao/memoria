<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';
require '../core/badge_logic.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// Run badge check on page load
checkAndAwardBadges($pdo, $uid);

// Unlocked badges
$stmt = $pdo->prepare("SELECT achievement_name, achievement_icon, unlocked_at FROM achievements WHERE user_id=? ORDER BY unlocked_at DESC");
$stmt->execute([$uid]);
$rows = $stmt->fetchAll();
$unlocked_map = [];
foreach ($rows as $r) $unlocked_map[$r['achievement_name']] = ['date'=>$r['unlocked_at'],'icon'=>$r['achievement_icon']];

$total_unlocked = count($unlocked_map);
$total_possible = count($master_achievements);
$pct = $total_possible > 0 ? round(($total_unlocked / $total_possible) * 100) : 0;

// User info
$cu = $pdo->prepare("SELECT avatar_path, equipped_border, equipped_title, total_points, streak_count, subscription_tier FROM users WHERE id=?");
$cu->execute([$uid]); $user_info = $cu->fetch();

// Sidebar counts
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();

// Group badges by tier
$by_tier = [1=>[], 2=>[], 3=>[], 4=>[]];
foreach ($master_achievements as $a) $by_tier[$a['tier']][] = $a;

// Tier meta (matching the coral/peach system)
$tier_meta = [
    1 => ['label'=>'Bronze',    'color'=>'#b45309', 'bg'=>'#FEF3C7', 'bdr'=>'rgba(180,83,9,.2)',  'ico'=>'🥉', 'pill_bg'=>'#FEF3C7', 'pill_txt'=>'#b45309'],
    2 => ['label'=>'Silver',    'color'=>'#475569', 'bg'=>'#F1F5F9', 'bdr'=>'rgba(71,85,105,.2)', 'ico'=>'🥈', 'pill_bg'=>'#F1F5F9', 'pill_txt'=>'#475569'],
    3 => ['label'=>'Gold',      'color'=>'#b45309', 'bg'=>'#FFFBEB', 'bdr'=>'rgba(245,166,35,.3)','ico'=>'🥇', 'pill_bg'=>'#FEF9C3', 'pill_txt'=>'#854d0e'],
    4 => ['label'=>'Legendary', 'color'=>'#FF6B5B', 'bg'=>'#FFF0ED', 'bdr'=>'rgba(255,107,91,.3)','ico'=>'👑', 'pill_bg'=>'#FFE8E4', 'pill_txt'=>'#E8503F'],
];

// Border CSS
$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$border_names = [
    'border-none'=>'Default','border-gold'=>'Gold Luxe','border-teal'=>'Teal Wave',
    'border-pink'=>'Neon Pink','border-purple'=>'Cosmic Purple',
    'border-rainbow'=>'Rainbow','border-fire'=>'Fire Storm',
];
$cur_brd_grad = $border_css[$user_info['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

// Most recently unlocked badge
$latest_badge = !empty($rows) ? $rows[0] : null;

// Per-tier progress
$tier_progress = [];
foreach ($by_tier as $tn => $badges) {
    $done = count(array_filter($badges, fn($b) => isset($unlocked_map[$b['name']])));
    $tier_progress[$tn] = ['done'=>$done, 'total'=>count($badges)];
}

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function ta(string $dt): string {
    $d = time()-strtotime($dt);
    if($d<60) return 'just now';
    if($d<3600) return floor($d/60).'m ago';
    if($d<86400) return floor($d/3600).'h ago';
    if($d<604800) return floor($d/86400).'d ago';
    return date('M j, Y', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Achievements — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════
   DESIGN TOKENS — Matching system
══════════════════════════════════════ */
:root{
  --coral:#FF6B5B; --coral-l:#FFE8E4; --coral-d:#E8503F;
  --peach:#FFF0ED; --white:#FFFFFF; --surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07); --txt:#222; --txt2:#777; --txt3:#BDBDBD;
  --teal:#1D9E75; --teal-l:#E0F5EE;
  --gold:#F5A623; --gold-l:#FEF9C3;
  --easing:cubic-bezier(.25,1,.5,1);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none}

/* ── CUSTOM CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}

/* ── ROOT LAYOUT ── */
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

/* ════════════════════════════════
   LEFT SIDEBAR (exact match)
════════════════════════════════ */
.l-sidebar{
  width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;
  gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;
  transition:width .35s var(--easing),min-width .35s var(--easing);
  animation:fadeUp .5s var(--easing) both;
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
.ls-icon::after{content:attr(data-t);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--txt);color:#fff;font-size:.68rem;font-weight:700;padding:.22rem .6rem;border-radius:8px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .2s;z-index:999;font-family:'Nunito',sans-serif}
.l-sidebar:not(.wide) .ls-icon:hover::after{opacity:1}
.ls-div{width:36px;height:1px;background:var(--bdr);margin:6px 0}
.ls-bottom{padding:.75rem .5rem;border-top:1px solid var(--bdr);flex-shrink:0;width:100%}
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s var(--easing);overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;border:2.5px solid var(--coral-l)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ════════════════════════════════
   MAIN CARD
════════════════════════════════ */
.main-card{
  flex:1;min-width:0;background:var(--white);border-radius:28px;
  box-shadow:0 12px 48px rgba(255,107,91,.08);
  display:flex;flex-direction:column;overflow:hidden;
  animation:fadeUp .5s .08s var(--easing) both;
}
.mc-top{
  display:flex;align-items:center;gap:12px;
  padding:18px 24px 14px;flex-shrink:0;
  border-bottom:1px solid rgba(0,0,0,.04);
}
.mc-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.mc-spacer{flex:1}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}

/* ── SEARCH BAR (Level 1 utility) ── */
.mc-search{flex:1;max-width:300px;position:relative}
.mc-search-ico{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);font-size:.82rem;pointer-events:none;color:var(--txt3)}
.mc-search input{
  width:100%;padding:.44rem 1rem .44rem 2.2rem;
  background:var(--surf);border:1.5px solid transparent;
  border-radius:100px;font-family:'Nunito',sans-serif;
  font-size:.8rem;outline:none;color:var(--txt);
  transition:all .3s var(--easing);
}
.mc-search input::placeholder{color:var(--txt3)}
.mc-search input:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.1)}

.mc-body{flex:1;overflow-y:auto;padding:22px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* ── HERO BANNER ── */
.ach-hero{
  background:linear-gradient(135deg,var(--coral) 0%,#FF9A8B 60%,#FFB4A2 100%);
  border-radius:22px;padding:1.6rem 1.8rem;
  display:flex;align-items:center;gap:1.5rem;
  margin-bottom:20px;position:relative;overflow:hidden;
  animation:fadeUp .45s var(--easing) both;
}
.ach-hero::before{
  content:'🏆';position:absolute;right:-10px;top:-20px;
  font-size:9rem;opacity:.08;line-height:1;pointer-events:none;
  transform:rotate(15deg);
}
.ach-hero-left{flex:1;min-width:0;z-index:1}
.ach-hero-title{font-family:'Sora',sans-serif;font-size:1.35rem;font-weight:800;color:#fff;margin-bottom:.2rem}
.ach-hero-sub{font-size:.8rem;color:rgba(255,255,255,.8);font-weight:600;margin-bottom:1rem}
/* Progress bar inside hero */
.ach-pbar-wrap{max-width:340px}
.ach-pbar-row{display:flex;justify-content:space-between;font-size:.68rem;font-weight:800;color:rgba(255,255,255,.75);margin-bottom:.38rem}
.ach-pbar{height:8px;background:rgba(255,255,255,.22);border-radius:100px;overflow:hidden}
.ach-pbar-fill{height:100%;background:#fff;border-radius:100px;transition:width 1s var(--easing)}
.ach-hero-score{text-align:center;flex-shrink:0;z-index:1}
.ach-score-ring{
  width:88px;height:88px;border-radius:50%;
  background:rgba(255,255,255,.2);border:3px solid rgba(255,255,255,.4);
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  backdrop-filter:blur(4px);
}
.ach-score-num{font-family:'Sora',sans-serif;font-size:1.8rem;font-weight:900;color:#fff;line-height:1}
.ach-score-lbl{font-size:.52rem;font-weight:800;color:rgba(255,255,255,.75);text-transform:uppercase;letter-spacing:.08em}

/* ── MINI STAT STRIP ── */
.ach-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:20px;animation:fadeUp .45s .05s var(--easing) both}
.ach-stat{
  background:var(--surf);border-radius:16px;padding:.9rem .8rem;
  text-align:center;border:1.5px solid var(--bdr);
  transition:all .25s var(--easing);cursor:default;
}
.ach-stat:hover{border-color:rgba(255,107,91,.25);background:#fff;transform:translateY(-2px);box-shadow:0 6px 18px rgba(255,107,91,.08)}
.ach-stat-ico{font-size:1.3rem;display:block;margin-bottom:.3rem}
.ach-stat-val{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:900;color:var(--txt);display:block;line-height:1;margin-bottom:.2rem}
.ach-stat-lbl{font-size:.6rem;font-weight:700;color:var(--txt3);text-transform:uppercase;letter-spacing:.06em}

/* ── CONTROLS ROW (filter tabs + sort + search) ── */
.controls-row{display:flex;align-items:center;gap:.6rem;margin-bottom:18px;flex-wrap:wrap;animation:fadeUp .45s .08s var(--easing) both}

/* Filter tabs — Level 1 utility */
.ftabs{display:flex;gap:.25rem;background:var(--surf);border:1.5px solid var(--bdr);border-radius:100px;padding:.22rem}
.ftab{
  padding:.3rem .85rem;border-radius:100px;
  font-size:.75rem;font-weight:700;cursor:none;
  background:transparent;border:none;color:var(--txt2);
  font-family:'Nunito',sans-serif;transition:all .25s var(--easing);
  white-space:nowrap;
}
.ftab:hover{color:var(--coral)}
.ftab.on{background:var(--coral);color:#fff;box-shadow:0 3px 10px rgba(255,107,91,.28)}

/* Sort toggle — Level 1 utility */
.sort-btn{
  display:flex;align-items:center;gap:.35rem;
  padding:.38rem .85rem;border-radius:100px;
  background:var(--surf);border:1.5px solid var(--bdr);
  font-size:.74rem;font-weight:700;color:var(--txt2);
  cursor:none;transition:all .25s var(--easing);
  font-family:'Nunito',sans-serif;
}
.sort-btn:hover{border-color:rgba(255,107,91,.3);color:var(--coral)}
.sort-btn.on{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}

/* Spacer */
.ctrl-spacer{flex:1}

/* ── EQUIPPED COSMETIC BANNER (Level 1 — collapsible) ── */
.eq-strip{
  display:flex;align-items:center;gap:.9rem;
  background:linear-gradient(135deg,#FEF9C3,#FFF0ED);
  border:1.5px solid rgba(245,166,35,.3);
  border-radius:16px;padding:.8rem 1.1rem;
  margin-bottom:18px;cursor:none;
  transition:all .25s var(--easing);
  animation:fadeUp .45s .06s var(--easing) both;
}
.eq-strip:hover{box-shadow:0 4px 16px rgba(245,166,35,.12)}
.eq-av{
  width:46px;height:46px;border-radius:50%;padding:3px;flex-shrink:0;
}
.eq-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-family:'Sora',sans-serif;font-size:.9rem;font-weight:900;color:#fff;overflow:hidden}
.eq-av-inner img{width:100%;height:100%;object-fit:cover}
.eq-info{flex:1;min-width:0}
.eq-tag{font-size:.58rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--gold);margin-bottom:.18rem}
.eq-title-txt{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.eq-brd-txt{font-size:.7rem;color:var(--txt2);font-weight:600;margin-top:.05rem}
.eq-cta{
  padding:.32rem .78rem;border-radius:100px;
  background:rgba(245,166,35,.15);border:1px solid rgba(245,166,35,.35);
  color:var(--gold);font-size:.7rem;font-weight:800;
  text-decoration:none;cursor:none;transition:all .22s var(--easing);
  white-space:nowrap;
}
.eq-cta:hover{background:rgba(245,166,35,.28)}

/* ── LATEST BADGE TOAST (Level 1 — auto-dismiss animation) ── */
.latest-badge{
  display:flex;align-items:center;gap:.8rem;
  background:var(--teal-l);border:1.5px solid rgba(29,158,117,.2);
  border-radius:16px;padding:.75rem 1rem;margin-bottom:18px;
  animation:slideIn .5s .2s var(--easing) both;
  cursor:none;position:relative;overflow:hidden;
}
.latest-badge::after{
  content:'';position:absolute;top:0;left:0;height:3px;
  background:var(--teal);width:100%;
  animation:shrink 6s linear 1s forwards;
}
@keyframes shrink{from{width:100%}to{width:0%}}
@keyframes slideIn{from{opacity:0;transform:translateX(-16px)}to{opacity:1;transform:none}}
.lb-ico{width:38px;height:38px;border-radius:12px;background:#fff;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.06)}
.lb-info{flex:1;min-width:0}
.lb-new{font-size:.6rem;font-weight:900;letter-spacing:.1em;text-transform:uppercase;color:var(--teal);margin-bottom:.1rem}
.lb-name{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt)}
.lb-when{font-size:.68rem;color:var(--txt2);font-weight:600}
.lb-close{width:24px;height:24px;border-radius:50%;background:rgba(0,0,0,.06);display:flex;align-items:center;justify-content:center;font-size:.7rem;cursor:none;border:none;transition:background .2s;flex-shrink:0}
.lb-close:hover{background:rgba(0,0,0,.12)}

/* ── TIER SECTIONS ── */
.tier-section{margin-bottom:26px;animation:fadeUp .5s var(--easing) both}
.tier-header{
  display:flex;align-items:center;gap:.7rem;
  margin-bottom:14px;padding-bottom:10px;
  border-bottom:1.5px solid var(--bdr);
}
.tier-ico{font-size:1.3rem}
.tier-pill{
  font-size:.68rem;font-weight:800;padding:.22rem .7rem;
  border-radius:100px;letter-spacing:.04em;
}
.tier-name{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt)}
.tier-sub{font-size:.72rem;color:var(--txt2);font-weight:600;margin-left:auto}

/* ── TIER MINI PROGRESS BAR ── */
.tier-mini-bar{width:80px;height:5px;background:var(--bdr);border-radius:100px;overflow:hidden;flex-shrink:0}
.tier-mini-fill{height:100%;background:var(--coral);border-radius:100px;transition:width .8s var(--easing)}

/* ── BADGE GRID ── */
.badge-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}

/* ── BADGE CARD ── */
.badge-card{
  border-radius:20px;padding:1.3rem 1.1rem 1.1rem;
  text-align:center;position:relative;
  border:1.5px solid var(--bdr);background:var(--white);
  transition:all .3s var(--easing);
  animation:fadeUp .45s var(--easing) both;
  cursor:default;overflow:hidden;
}
.badge-card.unlocked{background:var(--white);border-color:rgba(255,107,91,.18)}
.badge-card.unlocked:hover{transform:translateY(-5px);box-shadow:0 14px 36px rgba(255,107,91,.13);border-color:rgba(255,107,91,.35)}
.badge-card.locked{background:var(--surf);opacity:.6}
.badge-card.locked:hover{opacity:.85;transform:translateY(-2px)}

/* shimmer on unlocked hover */
.badge-card.unlocked::before{
  content:'';position:absolute;inset:0;
  background:linear-gradient(135deg,transparent 40%,rgba(255,107,91,.04) 60%,transparent 80%);
  opacity:0;transition:opacity .3s;pointer-events:none;
}
.badge-card.unlocked:hover::before{opacity:1}

/* NEW badge ribbon */
.badge-new-ribbon{
  position:absolute;top:10px;right:10px;
  background:var(--coral);color:#fff;
  font-size:.52rem;font-weight:900;padding:.15rem .5rem;
  border-radius:100px;letter-spacing:.06em;text-transform:uppercase;
  animation:pulse 2s infinite;
}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}

.badge-ico{font-size:2.8rem;display:block;margin-bottom:.6rem;line-height:1;transition:transform .3s var(--easing)}
.badge-card.unlocked:hover .badge-ico{transform:scale(1.15) rotate(-4deg)}

.badge-name{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt);display:block;margin-bottom:.3rem}
.badge-desc{font-size:.7rem;color:var(--txt2);line-height:1.5;margin-bottom:.55rem}

/* Cosmetic reward pill */
.badge-cosmetic{
  display:inline-flex;align-items:center;gap:.28rem;
  padding:.18rem .6rem;border-radius:100px;
  font-size:.6rem;font-weight:800;
  background:var(--gold-l);color:#b45309;
  border:1px solid rgba(245,166,35,.3);
  margin-bottom:.45rem;
}

/* Unlocked / locked footer */
.badge-footer{padding-top:.5rem;border-top:1px solid rgba(0,0,0,.04);margin-top:.1rem}
.badge-date{font-size:.62rem;color:var(--teal);font-weight:700;display:flex;align-items:center;justify-content:center;gap:.28rem}
.badge-locked-lbl{font-size:.62rem;color:var(--txt3);font-weight:700;display:flex;align-items:center;justify-content:center;gap:.28rem}

/* Requirement hint (Level 1 — tooltip-style) */
.badge-hint{
  position:absolute;bottom:0;left:0;right:0;
  background:var(--txt);color:#fff;
  font-size:.65rem;font-weight:700;padding:.4rem .6rem;
  text-align:center;
  transform:translateY(100%);transition:transform .25s var(--easing);
  border-radius:0 0 18px 18px;
}
.badge-card:hover .badge-hint{transform:translateY(0)}

/* ── RIGHT PANEL ── */
.r-panel{
  width:268px;min-width:268px;
  background:var(--coral);border-radius:28px;
  display:flex;flex-direction:column;overflow:hidden;
  box-shadow:0 16px 48px rgba(255,107,91,.3);
  flex-shrink:0;position:relative;
  animation:fadeUp .5s .16s var(--easing) both;
}
.r-panel::before{
  content:'';position:absolute;inset:0;
  background:radial-gradient(circle at 80% 15%,rgba(255,255,255,.13) 0%,transparent 55%),
             radial-gradient(circle at 10% 85%,rgba(255,255,255,.08) 0%,transparent 45%);
  pointer-events:none;z-index:0;
}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:20px 16px;overflow-y:auto;scrollbar-width:none;gap:16px}
.rp-inner::-webkit-scrollbar{display:none}

/* Right panel title */
.rp-title{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:#fff;margin-bottom:.1rem}
.rp-sub{font-size:.7rem;color:rgba(255,255,255,.7);font-weight:600}

/* Tier progress cards in right panel */
.rp-tier-card{
  background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);
  border-radius:16px;padding:.85rem .9rem;
  backdrop-filter:blur(4px);transition:background .22s var(--easing);
}
.rp-tier-card:hover{background:rgba(255,255,255,.22)}
.rp-tc-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem}
.rp-tc-label{font-size:.78rem;font-weight:800;color:#fff;display:flex;align-items:center;gap:.4rem}
.rp-tc-count{font-family:'Sora',sans-serif;font-size:.75rem;font-weight:900;color:rgba(255,255,255,.85)}
.rp-tc-bar{height:6px;background:rgba(255,255,255,.2);border-radius:100px;overflow:hidden}
.rp-tc-fill{height:100%;background:rgba(255,255,255,.75);border-radius:100px;transition:width .9s var(--easing)}

/* Stat strip in right panel */
.rp-stat-row{display:flex;align-items:center;gap:.55rem;padding:.6rem .8rem;background:rgba(255,255,255,.15);border-radius:12px;border:1px solid rgba(255,255,255,.15);transition:background .2s}
.rp-stat-row:hover{background:rgba(255,255,255,.22)}
.rp-stat-ico{font-size:1.1rem;flex-shrink:0}
.rp-stat-info{flex:1;min-width:0}
.rp-stat-val{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:900;color:#fff;line-height:1}
.rp-stat-lbl{font-size:.58rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.06em}

/* CTA button in right panel */
.rp-btn{
  display:flex;align-items:center;justify-content:center;gap:.38rem;
  padding:.65rem;border-radius:14px;
  font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;
  cursor:none;text-decoration:none;border:none;
  transition:all .3s var(--easing);
}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.16)}
.rp-btn.ghost{background:rgba(255,255,255,.18);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.28);transform:translateY(-2px)}

/* Divider in right panel */
.rp-div{height:1px;background:rgba(255,255,255,.15);margin:2px 0}

/* ── ANIMATIONS ── */
@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:2.5rem;color:var(--txt3)}
.empty-state span{font-size:2.8rem;display:block;margin-bottom:.6rem}
.empty-state h3{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem}

/* ── RESPONSIVE ── */
@media(max-width:960px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div>
<div id="cur-ring"></div>

<div class="root">

<!-- ════ LEFT SIDEBAR ════ -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"          class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"             class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"            class="ls-icon" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="feeds.php"                 class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"               class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"              class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count): ?><span class="ls-ibadge"><?= $msg_count ?></span><?php endif; ?></a>
    <a href="notifications.php"         class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count): ?><span class="ls-ibadge"><?= $notif_count ?></span><?php endif; ?></a>
    <a href="group_chat.php"            class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"              class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"                   class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"          class="ls-icon on" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"           class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"          class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="../profile.php"            class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../../logout.php"          class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="../profile.php" class="ls-selfav-wrap">
      <div class="ls-selfav">
        <?php if(!empty($user_info['avatar_path'])): ?>
          <img src="../../<?= htmlspecialchars($user_info['avatar_path']) ?>" alt="">
        <?php else: ?>
          <?= ini($username) ?>
        <?php endif; ?>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">Memory Keeper</span>
      </div>
    </a>
  </div>
</aside>

<!-- ════ MAIN CARD ════ -->
<div class="main-card">

  <!-- Topbar -->
  <div class="mc-top">
    <div class="mc-title">🏆 Achievements</div>

    <!-- Level 1: Live search bar -->
    <div class="mc-search">
      <span class="mc-search-ico">🔍</span>
      <input type="text" id="badgeSearch" placeholder="Search badges…" autocomplete="off">
    </div>

    <div class="mc-spacer"></div>

    <a href="../profile.php" class="mc-user">
      <div class="mc-uav">
        <?php if(!empty($user_info['avatar_path'])): ?>
          <img src="../../<?= htmlspecialchars($user_info['avatar_path']) ?>" alt="">
        <?php else: ?>
          <?= ini($username) ?>
        <?php endif; ?>
      </div>
      <span class="mc-uname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
    </a>
  </div>

  <!-- Body -->
  <div class="mc-body">

    <!-- ── HERO BANNER ── -->
    <div class="ach-hero" style="animation-delay:0s">
      <div class="ach-hero-left">
        <div class="ach-hero-title">Your Badge Hall 🏅</div>
        <div class="ach-hero-sub"><?= $total_unlocked ?> of <?= $total_possible ?> badges earned · Keep going!</div>
        <div class="ach-pbar-wrap">
          <div class="ach-pbar-row"><span>Overall Progress</span><span><?= $pct ?>%</span></div>
          <div class="ach-pbar"><div class="ach-pbar-fill" style="width:0%" id="heroPbar"></div></div>
        </div>
      </div>
      <div class="ach-hero-score">
        <div class="ach-score-ring">
          <span class="ach-score-num"><?= $total_unlocked ?></span>
          <span class="ach-score-lbl">Badges</span>
        </div>
      </div>
    </div>

    <!-- ── MINI STATS ── -->
    <div class="ach-stats">
      <?php
      $stats = [
        ['🥉','Bronze', $tier_progress[1]['done'].'/'.$tier_progress[1]['total'],'Tier 1'],
        ['🥈','Silver', $tier_progress[2]['done'].'/'.$tier_progress[2]['total'],'Tier 2'],
        ['🥇','Gold',   $tier_progress[3]['done'].'/'.$tier_progress[3]['total'],'Tier 3'],
        ['👑','Legend', $tier_progress[4]['done'].'/'.$tier_progress[4]['total'],'Tier 4'],
      ];
      foreach($stats as $s): ?>
      <div class="ach-stat">
        <span class="ach-stat-ico"><?= $s[0] ?></span>
        <span class="ach-stat-val"><?= $s[2] ?></span>
        <span class="ach-stat-lbl"><?= $s[1] ?></span>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ── EQUIPPED COSMETICS STRIP ── -->
    <div class="eq-strip">
      <div class="eq-av" style="background:<?= $cur_brd_grad ?>;">
        <div class="eq-av-inner">
          <?php if(!empty($user_info['avatar_path'])): ?>
            <img src="../../<?= htmlspecialchars($user_info['avatar_path']) ?>" alt="">
          <?php else: ?>
            <?= ini($username) ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="eq-info">
        <div class="eq-tag">✨ Currently Equipped</div>
        <div class="eq-title-txt"><?= !empty($user_info['equipped_title']) ? htmlspecialchars($user_info['equipped_title']) : 'No title equipped' ?></div>
        <div class="eq-brd-txt"><?= !empty($user_info['equipped_border']) ? ($border_names[$user_info['equipped_border']] ?? $user_info['equipped_border']).' border' : 'No border equipped' ?></div>
      </div>
      <a href="../profile.php?tab=cosmetics" class="eq-cta">⚙️ Customize</a>
    </div>

    <!-- ── LATEST BADGE TOAST ── -->
    <?php if($latest_badge): ?>
    <div class="latest-badge" id="latestBadge">
      <div class="lb-ico"><?= htmlspecialchars($latest_badge['achievement_icon']) ?></div>
      <div class="lb-info">
        <div class="lb-new">🎉 Latest Earned</div>
        <div class="lb-name"><?= htmlspecialchars($latest_badge['achievement_name']) ?></div>
        <div class="lb-when"><?= ta($latest_badge['unlocked_at']) ?></div>
      </div>
      <button class="lb-close" onclick="document.getElementById('latestBadge').style.display='none'">✕</button>
    </div>
    <?php endif; ?>

    <!-- ── CONTROLS ROW ── -->
    <div class="controls-row">
      <!-- Filter tabs (Level 1) -->
      <div class="ftabs" id="filterTabs">
        <button class="ftab on" data-f="all">All <span style="opacity:.65">(<?= $total_possible ?>)</span></button>
        <button class="ftab" data-f="unlocked">✅ Unlocked <span style="opacity:.65">(<?= $total_unlocked ?>)</span></button>
        <button class="ftab" data-f="locked">🔒 Locked <span style="opacity:.65">(<?= $total_possible - $total_unlocked ?>)</span></button>
      </div>
      <div class="ctrl-spacer"></div>
      <!-- Sort toggle (Level 1) -->
      <button class="sort-btn" id="sortBtn" title="Toggle sort order">⇅ Newest First</button>
    </div>

    <!-- ── BADGE SECTIONS BY TIER ── -->
    <div id="badgeContainer">
    <?php foreach($by_tier as $tier_num => $badges):
      $tm = $tier_meta[$tier_num];
      $done = $tier_progress[$tier_num]['done'];
      $tot  = $tier_progress[$tier_num]['total'];
      $tp   = $tot > 0 ? round($done/$tot*100) : 0;
    ?>
    <div class="tier-section" data-tier="tier-<?= $tier_num ?>" style="animation-delay:<?= ($tier_num-1)*.06 ?>s">
      <div class="tier-header">
        <span class="tier-ico"><?= $tm['ico'] ?></span>
        <span class="tier-name"><?= $tm['label'] ?></span>
        <span class="tier-pill" style="background:<?= $tm['pill_bg'] ?>;color:<?= $tm['pill_txt'] ?>"><?= $done ?>/<?= $tot ?></span>
        <div class="tier-mini-bar" title="<?= $tp ?>% complete">
          <div class="tier-mini-fill" style="width:0%" data-w="<?= $tp ?>%"></div>
        </div>
        <span class="tier-sub"><?= $tp ?>% complete</span>
      </div>

      <div class="badge-grid">
        <?php foreach($badges as $i => $m):
          $is_unlocked = isset($unlocked_map[$m['name']]);
          $has_cosmetic = !empty($m['cosmetic_title']) || !empty($m['cosmetic_border']);
          $is_new = $is_unlocked && (time() - strtotime($unlocked_map[$m['name']]['date'])) < 86400;
          // Build requirement hint
          $req_hints = ['vaults'=>'Create vaults','friends'=>'Add friends','streaks'=>'Login streaks','archives'=>'Archive vaults','geo_vaults'=>'Geo-tagged vaults','points'=>'Earn legacy points','badges'=>'Earn badges'];
          $hint = ($req_hints[$m['requirement']] ?? 'Complete tasks').' · Need '.$m['count'];
        ?>
        <div class="badge-card <?= $is_unlocked ? 'unlocked' : 'locked' ?>"
             data-state="<?= $is_unlocked ? 'unlocked' : 'locked' ?>"
             data-tier="tier-<?= $tier_num ?>"
             data-name="<?= strtolower(htmlspecialchars($m['name'])) ?>"
             style="animation-delay:<?= ($i*.04) ?>s">

          <?php if($is_new): ?><span class="badge-new-ribbon">New!</span><?php endif; ?>

          <span class="badge-ico"><?= htmlspecialchars($m['icon']) ?></span>
          <span class="badge-name"><?= htmlspecialchars($m['name']) ?></span>
          <p class="badge-desc"><?= htmlspecialchars($m['desc']) ?></p>

          <?php if($has_cosmetic): ?>
          <span class="badge-cosmetic">
            🎨 <?= !empty($m['cosmetic_title']) ? '"'.htmlspecialchars($m['cosmetic_title']).'"' : '' ?><?= (!empty($m['cosmetic_title'])&&!empty($m['cosmetic_border']))?' + ':'' ?><?= !empty($m['cosmetic_border']) ? htmlspecialchars($m['cosmetic_border']) : '' ?>
          </span>
          <?php endif; ?>

          <div class="badge-footer">
            <?php if($is_unlocked): ?>
              <div class="badge-date">✅ <?= date('M j, Y', strtotime($unlocked_map[$m['name']]['date'])) ?></div>
            <?php else: ?>
              <div class="badge-locked-lbl">🔒 Not yet earned</div>
            <?php endif; ?>
          </div>

          <!-- Level 1: Hover hint tooltip -->
          <?php if(!$is_unlocked): ?>
          <div class="badge-hint"><?= htmlspecialchars($hint) ?></div>
          <?php endif; ?>

        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
    </div><!-- /badgeContainer -->

    <!-- Empty search state -->
    <div class="empty-state" id="emptySearch" style="display:none">
      <span>🔍</span>
      <h3>No badges match your search</h3>
      <p style="font-size:.76rem">Try a different keyword.</p>
    </div>

  </div><!-- /mc-body -->
</div><!-- /main-card -->

<!-- ════ RIGHT PANEL ════ -->
<div class="r-panel">
  <div class="rp-inner">

    <div>
      <div class="rp-title">🗺️ Tier Roadmap</div>
      <div class="rp-sub">Your progress per tier</div>
    </div>

    <!-- Tier progress cards -->
    <?php foreach($tier_progress as $tn => $tp_data):
      $tm = $tier_meta[$tn];
      $pct_t = $tp_data['total'] > 0 ? round($tp_data['done']/$tp_data['total']*100) : 0;
    ?>
    <div class="rp-tier-card">
      <div class="rp-tc-head">
        <span class="rp-tc-label"><?= $tm['ico'] ?> <?= $tm['label'] ?></span>
        <span class="rp-tc-count"><?= $tp_data['done'] ?>/<?= $tp_data['total'] ?></span>
      </div>
      <div class="rp-tc-bar">
        <div class="rp-tc-fill" style="width:0%" data-w="<?= $pct_t ?>%"></div>
      </div>
    </div>
    <?php endforeach; ?>

    <div class="rp-div"></div>

    <!-- Quick stats -->
    <div class="rp-stat-row">
      <span class="rp-stat-ico">⭐</span>
      <div class="rp-stat-info">
        <span class="rp-stat-val"><?= number_format($user_info['total_points'] ?? 0) ?></span>
        <span class="rp-stat-lbl">Legacy Points</span>
      </div>
    </div>
    <div class="rp-stat-row">
      <span class="rp-stat-ico">🔥</span>
      <div class="rp-stat-info">
        <span class="rp-stat-val"><?= $user_info['streak_count'] ?? 0 ?> days</span>
        <span class="rp-stat-lbl">Current Streak</span>
      </div>
    </div>
    <div class="rp-stat-row">
      <span class="rp-stat-ico">🏆</span>
      <div class="rp-stat-info">
        <span class="rp-stat-val"><?= $pct ?>%</span>
        <span class="rp-stat-lbl">Completion</span>
      </div>
    </div>

    <div class="rp-div"></div>

    <!-- CTAs -->
    <a href="../profile.php?tab=cosmetics" class="rp-btn solid">🎨 Manage Cosmetics</a>
    <a href="leaderboard.php" class="rp-btn ghost">📊 Leaderboard →</a>

  </div>
</div>

</div><!-- /root -->

<script>
/* ── Custom cursor ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.badge-card,.ach-stat,.rp-tier-card,.eq-strip').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});

/* ── Sidebar expand/collapse ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰'}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* ── Animate progress bars on load ── */
window.addEventListener('load',()=>{
  setTimeout(()=>{
    document.getElementById('heroPbar').style.width='<?= $pct ?>%';
    document.querySelectorAll('.tier-mini-fill,.rp-tc-fill').forEach(el=>{
      el.style.width=el.dataset.w||'0%';
    });
  },300);
});

/* ── Filter tabs (Level 1) ── */
document.querySelectorAll('.ftab').forEach(tab=>{
  tab.addEventListener('click',()=>{
    document.querySelectorAll('.ftab').forEach(t=>t.classList.remove('on'));
    tab.classList.add('on');
    const f=tab.dataset.f;
    document.querySelectorAll('.tier-section').forEach(sec=>sec.style.display='');
    document.querySelectorAll('.badge-card').forEach(c=>{
      if(f==='all') c.style.display='';
      else if(f==='unlocked') c.style.display=c.dataset.state==='unlocked'?'':'none';
      else if(f==='locked')   c.style.display=c.dataset.state==='locked'?'':'none';
    });
    // Hide empty tier sections
    document.querySelectorAll('.tier-section').forEach(sec=>{
      const visible=[...sec.querySelectorAll('.badge-card')].some(c=>c.style.display!=='none');
      sec.style.display=visible?'':'none';
    });
  });
});

/* ── Live badge search (Level 1) ── */
const badgeSearch=document.getElementById('badgeSearch');
const emptySearch=document.getElementById('emptySearch');
badgeSearch.addEventListener('input',function(){
  const q=this.value.toLowerCase().trim();
  let anyVisible=false;
  document.querySelectorAll('.badge-card').forEach(c=>{
    const match=!q||c.dataset.name.includes(q)||c.querySelector('.badge-desc').textContent.toLowerCase().includes(q);
    c.style.display=match?'':'none';
    if(match) anyVisible=true;
  });
  document.querySelectorAll('.tier-section').forEach(sec=>{
    const vis=[...sec.querySelectorAll('.badge-card')].some(c=>c.style.display!=='none');
    sec.style.display=vis?'':'none';
  });
  emptySearch.style.display=anyVisible?'none':'block';
  // Reset filter tabs on search
  if(q) document.querySelectorAll('.ftab').forEach(t=>t.classList.remove('on'));
});

/* ── Sort toggle (Level 1) ── */
let sortAsc=false;
const sortBtn=document.getElementById('sortBtn');
sortBtn.addEventListener('click',()=>{
  sortAsc=!sortAsc;
  sortBtn.textContent=sortAsc?'⇅ Oldest First':'⇅ Newest First';
  sortBtn.classList.toggle('on',sortAsc);
  document.querySelectorAll('.badge-grid').forEach(grid=>{
    const cards=[...grid.querySelectorAll('.badge-card')];
    cards.sort((a,b)=>{
      // unlocked always come before locked in same dir
      const au=a.dataset.state==='unlocked', bu=b.dataset.state==='unlocked';
      if(au&&!bu) return -1; if(!au&&bu) return 1;
      return sortAsc?1:-1;
    });
    cards.forEach(c=>grid.appendChild(c));
  });
});
</script>
</body>
</html>