<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── GLOBAL LEADERBOARD — uses total_points from DB (single source of truth) ──
$global = $pdo->query("
    SELECT u.id, u.username, u.streak_count, u.avatar_path, u.total_points AS points,
           u.equipped_border, u.equipped_title, u.subscription_tier,
           (SELECT COUNT(*) FROM vaults      WHERE user_id=u.id AND is_archived=0) AS vault_count,
           (SELECT COUNT(*) FROM friendships WHERE (user_id=u.id OR friend_id=u.id) AND status='accepted') AS friend_count,
           (SELECT COUNT(*) FROM achievements WHERE user_id=u.id) AS badge_count
    FROM users u ORDER BY u.total_points DESC LIMIT 20
")->fetchAll();

// ── FRIENDS LEADERBOARD ───────────────────────────────────────────────────────
$fstmt = $pdo->prepare("
    SELECT u.id, u.username, u.streak_count, u.avatar_path, u.total_points AS points,
           u.equipped_border, u.equipped_title, u.subscription_tier,
           (SELECT COUNT(*) FROM vaults      WHERE user_id=u.id AND is_archived=0) AS vault_count,
           (SELECT COUNT(*) FROM friendships WHERE (user_id=u.id OR friend_id=u.id) AND status='accepted') AS friend_count,
           (SELECT COUNT(*) FROM achievements WHERE user_id=u.id) AS badge_count
    FROM users u
    WHERE u.id=? OR u.id IN (
        SELECT CASE WHEN f.user_id=? THEN f.friend_id ELSE f.user_id END
        FROM friendships f WHERE (f.user_id=? OR f.friend_id=?) AND status='accepted'
    )
    ORDER BY u.total_points DESC LIMIT 10
");
$fstmt->execute([$uid,$uid,$uid,$uid]);
$friends_lb = $fstmt->fetchAll();

// ── STREAK LEADERS ────────────────────────────────────────────────────────────
$streak_leaders = $pdo->query("
    SELECT username, streak_count, avatar_path FROM users
    WHERE streak_count>0 ORDER BY streak_count DESC LIMIT 5
")->fetchAll();

// ── MY STATS ─────────────────────────────────────────────────────────────────
$my_rank = 0; $me = null;
foreach ($global as $i => $r) {
    if ((int)$r['id'] === $uid) { $my_rank = $i+1; $me = $r; break; }
}
// If not in top 20, fetch separately
if (!$me) {
    $ms = $pdo->prepare("
        SELECT u.id, u.username, u.streak_count, u.avatar_path, u.subscription_tier,
               u.total_points AS points,
               (SELECT COUNT(*) FROM vaults      WHERE user_id=u.id AND is_archived=0) AS vault_count,
               (SELECT COUNT(*) FROM friendships WHERE (user_id=u.id OR friend_id=u.id) AND status='accepted') AS friend_count,
               (SELECT COUNT(*) FROM achievements WHERE user_id=u.id) AS badge_count
        FROM users u WHERE u.id=?
    ");
    $ms->execute([$uid]); $me = $ms->fetch();
    if ($me) {
        $rc = $pdo->prepare("SELECT COUNT(*)+1 FROM users WHERE total_points > ?");
        $rc->execute([$me['points']]); $my_rank = (int)$rc->fetchColumn();
    }
}

// ── SIDEBAR COUNTS ────────────────────────────────────────────────────────────
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc2 = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc2->execute([$uid]); $msg_count = (int)$mc2->fetchColumn();

// ── SIDEBAR USER INFO ─────────────────────────────────────────────────────────
$su = $pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");
$su->execute([$uid]); $sidebar_me = $su->fetch();

// ── ACTIVE TAB ────────────────────────────────────────────────────────────────
$active_tab = in_array($_GET['tab'] ?? '', ['global','friends']) ? ($_GET['tab'] ?? 'global') : 'global';

// ── BORDER CSS MAP ────────────────────────────────────────────────────────────
$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];

$my_brd = $border_css[$sidebar_me['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

function tier_badge(string $tier): string {
    return match($tier) { 'ultra'=>'💎', 'pro'=>'⭐', default=>'' };
}
function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function av_grad(string $bk): string {
    global $border_css;
    return $border_css[$bk] ?? $border_css['border-none'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Leaderboard — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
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

#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}

.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

/* SIDEBAR */
.l-sidebar{width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;transition:width .35s var(--easing),min-width .35s var(--easing);animation:fadeUp .5s var(--easing) both;}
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

/* MAIN CARD */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;animation:fadeUp .5s .08s var(--easing) both;}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04);}
.mc-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.mc-spacer{flex:1}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.mc-uav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav-inner img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-search{flex:1;max-width:280px;position:relative}
.mc-search-ico{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);font-size:.82rem;pointer-events:none;color:var(--txt3)}
.mc-search input{width:100%;padding:.44rem 1rem .44rem 2.2rem;background:var(--surf);border:1.5px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.8rem;outline:none;color:var(--txt);transition:all .3s var(--easing)}
.mc-search input::placeholder{color:var(--txt3)}
.mc-search input:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.mc-body{flex:1;overflow-y:auto;padding:22px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column;gap:18px}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* PODIUM */
.podium-section{background:linear-gradient(135deg,var(--coral) 0%,#FF9A8B 55%,#FFB4A2 100%);border-radius:22px;padding:1.4rem 1.4rem 0;position:relative;overflow:hidden;animation:fadeUp .45s var(--easing) both;}
.podium-section::before{content:'📊';position:absolute;right:-12px;top:-16px;font-size:9rem;opacity:.07;pointer-events:none;transform:rotate(10deg);}
.podium-label{font-size:.6rem;font-weight:900;letter-spacing:.18em;text-transform:uppercase;color:rgba(255,255,255,.75);margin-bottom:.9rem;display:flex;align-items:center;gap:.4rem}
.podium-stage{display:flex;align-items:flex-end;justify-content:center;gap:8px}
.p-slot{display:flex;flex-direction:column;align-items:center;width:106px}
.p-top{display:flex;flex-direction:column;align-items:center;gap:5px;padding-bottom:10px;width:100%}
.p-av-wrap{position:relative}
.p-av{border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;color:#fff;font-family:'Sora',sans-serif;overflow:hidden;flex-shrink:0;border:3px solid rgba(255,255,255,.65)}
.p-av img{width:100%;height:100%;object-fit:cover}
.slot-1 .p-av{width:72px;height:72px;font-size:1.2rem;border-color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.22)}
.slot-2 .p-av{width:56px;height:56px;font-size:.95rem;box-shadow:0 5px 16px rgba(0,0,0,.16)}
.slot-3 .p-av{width:48px;height:48px;font-size:.85rem;box-shadow:0 4px 12px rgba(0,0,0,.14)}
.p-crown{font-size:1.3rem;line-height:1;animation:bounce 2s ease-in-out infinite}
@keyframes bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
.p-name{font-size:.7rem;font-weight:800;color:#fff;text-align:center;width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:0 6px;box-sizing:border-box}
.p-pts{font-family:'Sora',sans-serif;font-size:.7rem;font-weight:900;color:rgba(255,255,255,.88);text-align:center}
.p-bar{width:100%;border-radius:10px 10px 0 0;display:flex;align-items:center;justify-content:center;font-size:1.2rem}
.slot-1 .p-bar{height:2px;background:rgba(255,255,255,.28);border:2px solid rgba(255,255,255,.4);border-bottom:none}
.slot-2 .p-bar{height:1px;background:rgba(255,255,255,.17);border:2px solid rgba(255,255,255,.22);border-bottom:none}
.slot-3 .p-bar{height:1px;background:rgba(255,255,255,.11);border:2px solid rgba(255,255,255,.16);border-bottom:none}

/* TABLE */
.board-wrap{animation:fadeUp .45s .05s var(--easing) both}
.board-controls{display:flex;align-items:center;gap:.6rem;margin-bottom:14px;flex-wrap:wrap}
.ltabs{display:flex;gap:.2rem;background:var(--surf);border:1.5px solid var(--bdr);border-radius:100px;padding:.22rem}
.ltab{padding:.3rem .9rem;border-radius:100px;font-size:.76rem;font-weight:700;cursor:none;background:transparent;border:none;color:var(--txt2);font-family:'Nunito',sans-serif;transition:all .25s var(--easing);text-decoration:none;display:inline-block;}
.ltab:hover{color:var(--coral)}
.ltab.on{background:var(--coral);color:#fff;box-shadow:0 3px 10px rgba(255,107,91,.28)}
.lb-table{width:100%;border-collapse:collapse}
.lb-thead th{font-size:.6rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--txt3);padding:.5rem .8rem;text-align:left;border-bottom:1.5px solid var(--bdr);}
.lb-thead th:last-child{text-align:right}
.lb-row{transition:all .25s var(--easing);animation:fadeUp .4s var(--easing) both;border-radius:16px;}
.lb-row:hover td{background:var(--surf)}
.lb-row:hover td:first-child{border-radius:16px 0 0 16px}
.lb-row:hover td:last-child{border-radius:0 16px 16px 0}
.lb-row.me-row td{background:var(--coral-l)!important}
.lb-row.me-row td:first-child{border-radius:16px 0 0 16px;border-left:3px solid var(--coral)}
.lb-row.me-row td:last-child{border-radius:0 16px 16px 0}
.lb-row.me-row:hover td{background:#FFD9D4!important}
.lb-row td{padding:.75rem .8rem;vertical-align:middle}
.rank-num{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;width:36px;text-align:center;}
.r1{color:var(--gold)}.r2{color:#94a3b8}.r3{color:#b45309}
.r-top{color:var(--coral)}.r-rest{color:var(--txt3)}
.medal-cell{font-size:1rem;width:24px;text-align:center}
.av-cell{width:42px}
.lb-av{width:38px;height:38px;border-radius:50%;padding:2.5px;flex-shrink:0;display:block;}
.lb-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.72rem;color:#fff;overflow:hidden;}
.lb-av-inner img{width:100%;height:100%;object-fit:cover}
.lb-name-row{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.lb-uname{font-size:.85rem;font-weight:800;color:var(--txt)}
.me-tag{font-size:.58rem;font-weight:900;padding:.14rem .5rem;border-radius:100px;background:var(--coral);color:#fff}
.tier-tag{font-size:.65rem}
.title-tag{font-size:.62rem;font-weight:700;color:var(--txt2);background:var(--surf);padding:.1rem .45rem;border-radius:100px;border:1px solid var(--bdr)}
.lb-sub{display:flex;gap:.55rem;margin-top:.2rem;flex-wrap:wrap}
.lb-sub-item{font-size:.63rem;font-weight:700;color:var(--txt3);display:flex;align-items:center;gap:.2rem}
.lb-sub-item.streak{color:var(--coral)}
.pts-cell{text-align:right}
.pts-val{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;color:var(--txt);display:block}
.pts-lbl{font-size:.56rem;font-weight:700;color:var(--txt3);text-transform:uppercase;letter-spacing:.06em}
.bar-cell{width:90px;padding-right:1rem!important}
.inline-bar{height:5px;background:var(--surf);border-radius:100px;overflow:hidden;margin-top:.3rem}
.inline-bar-fill{height:100%;background:linear-gradient(90deg,var(--coral),#FF9A8B);border-radius:100px;transition:width .9s var(--easing)}
.lb-empty{text-align:center;padding:2.5rem;color:var(--txt3)}

/* RIGHT PANEL */
.r-panel{width:272px;min-width:272px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both;}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 15%,rgba(255,255,255,.13),transparent 55%),radial-gradient(circle at 10% 85%,rgba(255,255,255,.08),transparent 45%);pointer-events:none;z-index:0;}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:20px 16px;overflow-y:auto;scrollbar-width:none;gap:14px}
.rp-inner::-webkit-scrollbar{display:none}
.my-rank-hero{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);border-radius:20px;padding:1.3rem;text-align:center;backdrop-filter:blur(4px);}
.mr-label{font-size:.58rem;font-weight:900;letter-spacing:.15em;text-transform:uppercase;color:rgba(255,255,255,.7);margin-bottom:.4rem}
.mr-rank{font-family:'Sora',sans-serif;font-size:3rem;font-weight:900;color:#fff;line-height:1;display:block}
.mr-rank-sub{font-size:.68rem;color:rgba(255,255,255,.7);font-weight:700;margin-top:.15rem}
.mr-pts{display:flex;align-items:baseline;justify-content:center;gap:.3rem;margin-top:.7rem}
.mr-pts-val{font-family:'Sora',sans-serif;font-size:1.3rem;font-weight:900;color:#fff}
.mr-pts-lbl{font-size:.6rem;font-weight:800;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.06em}
.my-stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.ms-box{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:.7rem .5rem;text-align:center;transition:background .2s var(--easing);}
.ms-box:hover{background:rgba(255,255,255,.24)}
.ms-ico{font-size:1rem;display:block;margin-bottom:.2rem}
.ms-val{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;color:#fff;display:block;line-height:1}
.ms-lbl{font-size:.55rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.06em}
.rp-div{height:1px;background:rgba(255,255,255,.15)}
.rp-sec-lbl{font-size:.6rem;font-weight:900;letter-spacing:.16em;text-transform:uppercase;color:rgba(255,255,255,.65)}
.streak-row{display:flex;align-items:center;gap:.55rem;padding:.5rem .65rem;background:rgba(255,255,255,.13);border-radius:12px;border:1px solid rgba(255,255,255,.15);transition:background .2s;}
.streak-row:hover{background:rgba(255,255,255,.22)}
.streak-rank{font-family:'Sora',sans-serif;font-size:.72rem;font-weight:900;color:rgba(255,255,255,.6);width:14px;flex-shrink:0}
.streak-av{width:28px;height:28px;border-radius:50%;background:rgba(255,255,255,.25);display:flex;align-items:center;justify-content:center;font-size:.62rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.streak-av img{width:100%;height:100%;object-fit:cover}
.streak-name{flex:1;font-size:.75rem;font-weight:700;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.streak-val{font-size:.72rem;font-weight:900;color:#fff;white-space:nowrap;display:flex;align-items:center;gap:.2rem}
.score-item{display:flex;align-items:center;gap:.55rem;padding:.45rem .55rem;border-radius:10px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.12);transition:background .2s;}
.score-item:hover{background:rgba(255,255,255,.18)}
.score-ico{font-size:.95rem;flex-shrink:0;width:22px;text-align:center}
.score-lbl{flex:1;font-size:.72rem;font-weight:700;color:rgba(255,255,255,.85)}
.score-pts{font-family:'Sora',sans-serif;font-size:.75rem;font-weight:900;color:#fff;white-space:nowrap}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;border:none;transition:all .3s var(--easing);}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.16)}
.rp-btn.ghost{background:rgba(255,255,255,.18);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.28);transform:translateY(-2px)}

@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:980px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div>
<div id="cur-ring"></div>

<div class="root">

<!-- SIDEBAR -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"   class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"      class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"     class="ls-icon" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="feeds.php"          class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"        class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"       class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count): ?><span class="ls-ibadge"><?= $msg_count ?></span><?php endif; ?></a>
    <a href="notifications.php"  class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count): ?><span class="ls-ibadge"><?= $notif_count ?></span><?php endif; ?></a>
    <a href="group_chat.php"     class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"       class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"            class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"   class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"    class="ls-icon on" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"   class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="../profile.php"     class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../../logout.php"   class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="../profile.php" class="ls-selfav-wrap">
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px;border:none;">
        <div class="ls-selfav-inner">
          <?php if(!empty($sidebar_me['avatar_path'])): ?>
            <img src="../../<?= htmlspecialchars($sidebar_me['avatar_path']) ?>" alt="">
          <?php else: ?>
            <?= ini($username) ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">Memory Keeper</span>
      </div>
    </a>
  </div>
</aside>

<!-- MAIN CARD -->
<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">📊 Leaderboard</div>
    <div class="mc-search">
      <span class="mc-search-ico">🔍</span>
      <input type="text" id="lbSearch" placeholder="Search players…" autocomplete="off">
    </div>
    <div class="mc-spacer"></div>
    <a href="../profile.php" class="mc-user">
      <div class="mc-uav" style="background:<?= $my_brd ?>;padding:2px;border:none;">
        <div class="mc-uav-inner">
          <?php if(!empty($sidebar_me['avatar_path'])): ?>
            <img src="../../<?= htmlspecialchars($sidebar_me['avatar_path']) ?>" alt="">
          <?php else: ?>
            <?= ini($username) ?>
          <?php endif; ?>
        </div>
      </div>
      <span class="mc-uname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
    </a>
  </div>

  <div class="mc-body">

    <?php
    $active_list = $active_tab === 'friends' ? $friends_lb : $global;
    $max_pts = !empty($active_list) ? max(1, max(array_column($active_list,'points'))) : 1;
    ?>

    <!-- PODIUM -->
    <?php if(count($active_list) >= 3): ?>
    <div class="podium-section" id="podiumSection">
      <div class="podium-label">🏆 Top Performers</div>
      <div class="podium-stage">

        <!-- 2nd -->
        <div class="p-slot slot-2" style="animation:fadeUp .5s .1s var(--easing) both">
          <div class="p-top">
            <div class="p-av-wrap">
              <div class="p-av" style="background:<?= av_grad($active_list[1]['equipped_border'] ?? '') ?>">
                <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,#94a3b8,#cbd5e1);display:flex;align-items:center;justify-content:center;font-size:inherit;font-weight:900;color:#fff;overflow:hidden">
                  <?php if(!empty($active_list[1]['avatar_path'])): ?><img src="../../<?= htmlspecialchars($active_list[1]['avatar_path']) ?>" style="width:100%;height:100%;object-fit:cover" alt=""><?php else: ?><?= ini($active_list[1]['username']) ?><?php endif; ?>
                </div>
              </div>
            </div>
            <div class="p-name">@<?= htmlspecialchars(explode('@',$active_list[1]['username'])[0]) ?></div>
            <div class="p-pts"><?= number_format($active_list[1]['points']) ?> pts</div>
          </div>
          <div class="p-bar">🥈</div>
        </div>

        <!-- 1st -->
        <div class="p-slot slot-1" style="animation:fadeUp .5s .05s var(--easing) both">
          <div class="p-top">
            <div class="p-crown">👑</div>
            <div class="p-av-wrap">
              <div class="p-av" style="background:<?= av_grad($active_list[0]['equipped_border'] ?? '') ?>">
                <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:inherit;font-weight:900;color:#fff;overflow:hidden">
                  <?php if(!empty($active_list[0]['avatar_path'])): ?><img src="../../<?= htmlspecialchars($active_list[0]['avatar_path']) ?>" style="width:100%;height:100%;object-fit:cover" alt=""><?php else: ?><?= ini($active_list[0]['username']) ?><?php endif; ?>
                </div>
              </div>
            </div>
            <div class="p-name">@<?= htmlspecialchars(explode('@',$active_list[0]['username'])[0]) ?></div>
            <div class="p-pts"><?= number_format($active_list[0]['points']) ?> pts</div>
          </div>
          <div class="p-bar">🥇</div>
        </div>

        <!-- 3rd -->
        <div class="p-slot slot-3" style="animation:fadeUp .5s .15s var(--easing) both">
          <div class="p-top">
            <div class="p-av-wrap">
              <div class="p-av" style="background:<?= av_grad($active_list[2]['equipped_border'] ?? '') ?>">
                <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,#b45309,#d97706);display:flex;align-items:center;justify-content:center;font-size:inherit;font-weight:900;color:#fff;overflow:hidden">
                  <?php if(!empty($active_list[2]['avatar_path'])): ?><img src="../../<?= htmlspecialchars($active_list[2]['avatar_path']) ?>" style="width:100%;height:100%;object-fit:cover" alt=""><?php else: ?><?= ini($active_list[2]['username']) ?><?php endif; ?>
                </div>
              </div>
            </div>
            <div class="p-name">@<?= htmlspecialchars(explode('@',$active_list[2]['username'])[0]) ?></div>
            <div class="p-pts"><?= number_format($active_list[2]['points']) ?> pts</div>
          </div>
          <div class="p-bar">🥉</div>
        </div>

      </div>
    </div>
    <?php endif; ?>

    <!-- TABLE -->
    <div class="board-wrap">
      <div class="board-controls">
        <div class="ltabs">
          <a href="?tab=global"  class="ltab <?= $active_tab==='global'  ? 'on' : '' ?>">🌍 Global <span style="opacity:.65">(<?= count($global) ?>)</span></a>
          <a href="?tab=friends" class="ltab <?= $active_tab==='friends' ? 'on' : '' ?>">👥 Friends <span style="opacity:.65">(<?= count($friends_lb) ?>)</span></a>
        </div>
      </div>

      <table class="lb-table" id="lbTable">
        <thead class="lb-thead">
          <tr>
            <th style="width:36px">#</th>
            <th style="width:24px"></th>
            <th style="width:42px"></th>
            <th>Player</th>
            <th style="text-align:right">Points</th>
            <th style="width:90px">Bar</th>
          </tr>
        </thead>
        <tbody id="lbBody">
        <?php
        $medals  = ['🥇','🥈','🥉'];
        $top3    = array_slice($active_list, 0, 3);
        $max_pts = !empty($top3) ? max(1, max(array_column($top3,'points'))) : 1;
        foreach($top3 as $i => $r):
          $rank    = $i + 1;
          $is_me   = (int)$r['id'] === $uid;
          $medal   = $medals[$i] ?? '';
          $pts     = (int)$r['points'];
          $bar_w   = $max_pts > 0 ? round(($pts / $max_pts) * 100) : 0;
          $rank_cls= $rank===1?'r1':($rank===2?'r2':'r3');
          $av_grad_val = av_grad($r['equipped_border'] ?? '');
          $uname_short = htmlspecialchars(explode('@',$r['username'])[0]);
        ?>
        <tr class="lb-row <?= $is_me?'me-row':'' ?>"
            data-pts="<?= $pts ?>"
            data-vaults="<?= $r['vault_count'] ?>"
            data-badges="<?= $r['badge_count'] ?>"
            data-streak="<?= $r['streak_count']??0 ?>"
            style="animation-delay:<?= $i*.05 ?>s">
          <td><span class="rank-num <?= $rank_cls ?>"><?= $rank ?></span></td>
          <td class="medal-cell"><?= $medal ?></td>
          <td class="av-cell">
            <div class="lb-av" style="background:<?= $av_grad_val ?>">
              <div class="lb-av-inner">
                <?php if(!empty($r['avatar_path'])): ?>
                  <img src="../../<?= htmlspecialchars($r['avatar_path']) ?>" alt="">
                <?php else: ?>
                  <?= ini($r['username']) ?>
                <?php endif; ?>
              </div>
            </div>
          </td>
          <td>
            <div class="lb-name-row">
              <span class="lb-uname">@<?= $uname_short ?></span>
              <?php if($is_me): ?><span class="me-tag">You</span><?php endif; ?>
              <?php $tb = tier_badge($r['subscription_tier']??''); if($tb): ?><span class="tier-tag"><?= $tb ?></span><?php endif; ?>
              <?php if(!empty($r['equipped_title'])): ?><span class="title-tag"><?= htmlspecialchars($r['equipped_title']) ?></span><?php endif; ?>
            </div>
            <div class="lb-sub">
              <span class="lb-sub-item">🛡️ <?= $r['vault_count'] ?> capsules</span>
              <span class="lb-sub-item">🏆 <?= $r['badge_count'] ?> badges</span>
              <?php if(($r['streak_count']??0) > 0): ?>
              <span class="lb-sub-item streak">🔥 <?= $r['streak_count'] ?>d streak</span>
              <?php endif; ?>
            </div>
          </td>
          <td class="pts-cell">
            <span class="pts-val"><?= number_format($pts) ?></span>
            <span class="pts-lbl">pts</span>
          </td>
          <td class="bar-cell">
            <div class="inline-bar">
              <div class="inline-bar-fill" data-w="<?= $bar_w ?>%" style="width:0%"></div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($top3)): ?>
        <tr><td colspan="6" class="lb-empty">No players yet. Be the first! 🏆</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<!-- RIGHT PANEL -->
<div class="r-panel">
  <div class="rp-inner">

    <?php if($me): ?>
    <div class="my-rank-hero">
      <div class="mr-label">Your Global Rank</div>
      <span class="mr-rank">#<?= $my_rank ?: '—' ?></span>
      <div class="mr-rank-sub">out of <?= count($global) ?> players</div>
      <div class="mr-pts">
        <span class="mr-pts-val"><?= number_format($me['points'] ?? 0) ?></span>
        <span class="mr-pts-lbl">pts</span>
      </div>
    </div>
    <div class="my-stats-grid">
      <?php foreach([
        ['🛡️',$me['vault_count'],'Capsules'],
        ['🏆',$me['badge_count'],'Badges'],
        ['🔥',($me['streak_count']??0).'d','Streak'],
        ['👥',$me['friend_count'],'Friends'],
      ] as [$ico,$val,$lbl]): ?>
      <div class="ms-box">
        <span class="ms-ico"><?= $ico ?></span>
        <span class="ms-val"><?= $val ?></span>
        <span class="ms-lbl"><?= $lbl ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="rp-div"></div>

    <?php if(!empty($streak_leaders)): ?>
    <div class="rp-sec-lbl">🔥 Streak Leaders</div>
    <?php foreach($streak_leaders as $j => $s): ?>
    <div class="streak-row">
      <span class="streak-rank"><?= $j+1 ?></span>
      <div class="streak-av">
        <?php if(!empty($s['avatar_path'])): ?>
          <img src="../../<?= htmlspecialchars($s['avatar_path']) ?>" alt="">
        <?php else: ?>
          <?= ini($s['username']) ?>
        <?php endif; ?>
      </div>
      <span class="streak-name">@<?= htmlspecialchars(explode('@',$s['username'])[0]) ?></span>
      <span class="streak-val">🔥 <?= $s['streak_count'] ?>d</span>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <div class="rp-div"></div>

    <div class="rp-sec-lbl">⭐ How Points Work</div>
    <?php foreach([
      ['📅','Daily Login',      '+10 pts'],
      ['🎯','Streak Milestone', '+50 bonus'],
      ['🛡️','Seal a Vault',    '+10 pts'],
      ['👥','Add a Friend',     '+5 pts'],
      ['🏆','Earn a Badge',     '+20 pts'],
      ['🔥','Per Streak Day',   '+2 pts'],
    ] as [$ico,$lbl,$pts]): ?>
    <div class="score-item">
      <span class="score-ico"><?= $ico ?></span>
      <span class="score-lbl"><?= $lbl ?></span>
      <span class="score-pts"><?= $pts ?></span>
    </div>
    <?php endforeach; ?>

    <div class="rp-div"></div>
    <a href="vault_form.php" class="rp-btn solid">🛡️ Seal a Vault</a>
    <a href="achievements.php" class="rp-btn ghost">🏆 Achievements →</a>

  </div>
</div>

</div>

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px';});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.lb-row,.p-slot,.ms-box,.streak-row,.score-item').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px';});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px';});
});

const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

window.addEventListener('load',()=>{
  setTimeout(()=>{
    document.querySelectorAll('.inline-bar-fill').forEach(b=>b.style.width=b.dataset.w);
  },350);
});

document.getElementById('lbSearch').addEventListener('input',function(){
  const q=this.value.toLowerCase().trim();
  document.querySelectorAll('#lbBody .lb-row').forEach(row=>{
    const name=row.querySelector('.lb-uname').textContent.toLowerCase();
    row.style.display=(!q||name.includes(q))?'':'none';
  });
});
</script>
</body>
</html>