<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── TIME PING (with 5-minute rate limit) ─────────────────────────────────────
if (isset($_GET['action']) && $_GET['action']==='ping' && isset($_GET['id'])) {
    $ping_id = (int)$_GET['id'];
    if ($ping_id !== $uid) {
        // Check cooldown — one ping per user per 5 minutes
        $last = $pdo->prepare("SELECT created_at FROM notifications WHERE user_id=? AND actor_id=? AND message LIKE '%Ping%' ORDER BY created_at DESC LIMIT 1");
        $last->execute([$ping_id, $uid]);
        $row = $last->fetch();
        if ($row && (time() - strtotime($row['created_at'])) < 300) {
            header("Location: friends.php?msg=ping_cooldown"); exit;
        }
        $pdo->prepare("INSERT INTO notifications (user_id,actor_id,message) VALUES (?,?,?)")
            ->execute([$ping_id, $uid, "sent you a Time-Ping! ⚡"]);
    }
    header("Location: friends.php?msg=pinged"); exit;
}

// ── AJAX ──────────────────────────────────────────────────────────────────────
if (isset($_GET['search_users'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? ''); if (!$q) { echo json_encode([]); exit; }
    $s = $pdo->prepare("SELECT u.id, u.username, u.streak_count,
        (SELECT COUNT(*) FROM vaults WHERE user_id=u.id AND is_archived=0) AS vault_count,
        (SELECT status FROM friendships WHERE (user_id=? AND friend_id=u.id) OR (friend_id=? AND user_id=u.id) LIMIT 1) AS rel_status
        FROM users u WHERE u.id!=? AND u.username LIKE ? LIMIT 8");
    $s->execute([$uid,$uid,$uid,'%'.$q.'%']);
    echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}

// ── PAGE DATA ─────────────────────────────────────────────────────────────────
$fs = $pdo->prepare("
    SELECT f.id AS fid, u.id AS uid, u.username, u.avatar_path,
           u.streak_count, u.equipped_title, u.equipped_border,
           (SELECT COUNT(*) FROM vaults WHERE user_id=u.id AND is_archived=0) AS vault_count,
           f.created_at AS friends_since
    FROM friendships f
    JOIN users u ON (CASE WHEN f.user_id=? THEN f.friend_id ELSE f.user_id END)=u.id
    WHERE (f.user_id=? OR f.friend_id=?) AND f.status='accepted'
    ORDER BY u.streak_count DESC, f.created_at DESC
");
$fs->execute([$uid,$uid,$uid]); $friends = $fs->fetchAll();

// Incoming requests (add equipped_border for avatar ring)
$pi = $pdo->prepare("SELECT f.id AS fid, u.id AS uid, u.username, u.avatar_path,
    u.streak_count, u.equipped_border, f.created_at,
    (SELECT COUNT(*) FROM vaults WHERE user_id=u.id AND is_archived=0) AS vault_count
    FROM friendships f JOIN users u ON f.user_id=u.id
    WHERE f.friend_id=? AND f.status='pending' ORDER BY f.created_at DESC");
$pi->execute([$uid]); $incoming = $pi->fetchAll();

$po = $pdo->prepare("SELECT f.id AS fid, u.id AS uid, u.username, f.created_at
    FROM friendships f JOIN users u ON f.friend_id=u.id
    WHERE f.user_id=? AND f.status='pending'");
$po->execute([$uid]); $outgoing = $po->fetchAll();

$pymk = $pdo->prepare("SELECT u.id, u.username, u.avatar_path, u.streak_count,
    (SELECT COUNT(*) FROM vaults WHERE user_id=u.id AND is_archived=0) AS vault_count
    FROM users u WHERE u.id!=?
    AND u.id NOT IN (SELECT CASE WHEN f.user_id=? THEN f.friend_id ELSE f.user_id END
        FROM friendships f WHERE (f.user_id=? OR f.friend_id=?))
    ORDER BY streak_count DESC, vault_count DESC LIMIT 6");
$pymk->execute([$uid,$uid,$uid,$uid]); $suggestions = $pymk->fetchAll();

$ra = $pdo->prepare("SELECT v.id, v.title, v.mood, v.unlock_date, u.id AS owner_id, u.username
    FROM vaults v JOIN users u ON v.user_id=u.id
    JOIN friendships f ON ((f.user_id=? AND f.friend_id=u.id) OR (f.friend_id=? AND f.user_id=u.id))
    WHERE f.status='accepted' AND v.is_archived=0
    AND (v.visibility='public' OR v.visibility='friends')
    ORDER BY v.created_at DESC LIMIT 5");
$ra->execute([$uid,$uid]); $friend_activity = $ra->fetchAll();

$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();

// Sidebar user info with border
$su = $pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");
$su->execute([$uid]); $me = $su->fetch();

$friend_count   = count($friends);
$incoming_count = count($incoming);
$active_friends = count(array_filter($friends, fn($f) => $f['streak_count'] > 0));

$msg_map = [
    'sent'          => ['ok',   '✅ Friend request sent!'],
    'accepted'      => ['ok',   '✅ Now friends! 🎉'],
    'removed'       => ['warn', '👋 Connection removed.'],
    'notfound'      => ['err',  '❌ User not found.'],
    'self'          => ['err',  '❌ Cannot add yourself.'],
    'exists'        => ['err',  '❌ Request already exists.'],
    'pinged'        => ['ok',   '⚡ Time-Ping delivered!'],
    'ping_cooldown' => ['warn', '⏳ You already pinged this person recently. Try again in 5 minutes.'],
];
$flash = $msg_map[$_GET['msg'] ?? ''] ?? null;

$mood_ico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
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

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function ts(string $dt): string {
    $d = time()-strtotime($dt);
    if ($d<60) return 'just now';
    if ($d<3600) return floor($d/60).'m ago';
    if ($d<86400) return floor($d/3600).'h ago';
    if ($d<604800) return floor($d/86400).'d ago';
    return date('M j, Y', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Friends — Memoria</title>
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
.mc-plus{width:36px;height:36px;border-radius:50%;background:var(--txt);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1rem;cursor:none;transition:all .3s var(--easing);flex-shrink:0;border:none;box-shadow:0 4px 12px rgba(0,0,0,.2)}
.mc-plus:hover{background:var(--coral);transform:rotate(90deg) scale(1.1);box-shadow:0 6px 20px rgba(255,107,91,.4)}
.mc-uav-wrap{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s}
.mc-uav-wrap:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.mc-uav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav-inner img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

/* ADD FRIEND BAR */
.add-bar{display:flex;align-items:center;gap:10px;padding:12px 24px;background:var(--coral-l);border-bottom:1px solid rgba(255,107,91,.15);flex-shrink:0}
.add-bar-ico{font-size:1.2rem;flex-shrink:0}
.add-input-wrap{flex:1;position:relative}
.add-input{width:100%;padding:.5rem 1rem;background:var(--white);border:1.5px solid rgba(255,107,91,.25);border-radius:100px;font-family:'Nunito',sans-serif;font-size:.82rem;outline:none;color:var(--txt);transition:all .3s var(--easing)}
.add-input:focus{border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.add-input::placeholder{color:var(--txt3)}
.add-btn{padding:.5rem 1.2rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.78rem;font-weight:800;cursor:none;transition:all .3s var(--easing);flex-shrink:0;box-shadow:0 4px 12px rgba(255,107,91,.3)}
.add-btn:hover{background:var(--coral-d);transform:translateY(-1px)}
.search-drop{position:absolute;top:calc(100% + 6px);left:0;right:0;background:var(--white);border-radius:16px;box-shadow:0 16px 48px rgba(0,0,0,.12);border:1px solid var(--bdr);z-index:200;overflow:hidden;display:none}
.search-drop.show{display:block;animation:popIn .2s var(--easing)}
@keyframes popIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}
.sd-item{display:flex;align-items:center;gap:.7rem;padding:.7rem 1rem;transition:background .2s;cursor:none}
.sd-item:hover{background:var(--surf)}
.sd-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.65rem;color:#fff;flex-shrink:0}
.sd-name{flex:1;font-size:.8rem;font-weight:700;color:var(--txt)}
.sd-meta{font-size:.65rem;color:var(--txt3)}
.sd-action{padding:.28rem .7rem;border-radius:100px;font-size:.68rem;font-weight:800;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .2s}
.sd-add{background:var(--coral);color:#fff}
.sd-add:hover{background:var(--coral-d)}
.sd-pending{background:var(--surf);color:var(--txt3);border:1px solid var(--bdr)}
.sd-friends{background:var(--teal-l);color:var(--teal)}

/* FILTER TABS */
.mc-tabs{display:flex;align-items:center;gap:4px;padding:10px 24px 0;flex-shrink:0}
.mtab{padding:.32rem .9rem;border-radius:100px;font-size:.76rem;font-weight:700;cursor:none;border:1.5px solid var(--bdr);background:transparent;color:var(--txt2);font-family:'Nunito',sans-serif;transition:all .25s var(--easing)}
.mtab:hover{border-color:rgba(255,107,91,.3);color:var(--coral)}
.mtab.on{background:var(--coral);color:#fff;border-color:var(--coral);box-shadow:0 4px 12px rgba(255,107,91,.28)}

/* BODY */
.mc-body{flex:1;overflow-y:auto;padding:16px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* flash */
.flash{display:flex;align-items:center;gap:.5rem;padding:.65rem 1rem;border-radius:13px;font-size:.8rem;font-weight:700;margin-bottom:14px;animation:fadeUp .4s var(--easing)}
.flash.ok{background:var(--teal-l);border:1px solid rgba(29,158,117,.25);color:var(--teal)}
.flash.err{background:var(--red-l);border:1px solid rgba(226,75,74,.2);color:var(--red)}
.flash.warn{background:var(--gold-l);border:1px solid rgba(245,166,35,.25);color:#9A7200}

/* INCOMING REQUESTS */
.req-strip{display:flex;flex-direction:column;gap:8px;margin-bottom:20px}
.req-card{display:flex;align-items:center;gap:.9rem;padding:.85rem 1rem;background:var(--white);border:1.5px solid rgba(255,107,91,.2);border-radius:18px;box-shadow:0 4px 14px rgba(255,107,91,.07);animation:fadeUp .4s var(--easing) both}
.req-av{width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;}
.req-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.78rem;color:#fff;overflow:hidden}
.req-av-inner img{width:100%;height:100%;object-fit:cover}
.req-info{flex:1;min-width:0}
.req-name{font-size:.85rem;font-weight:800;color:var(--txt)}
.req-meta{font-size:.67rem;color:var(--txt3);margin-top:.06rem}
.req-btns{display:flex;gap:.4rem;flex-shrink:0}
.req-accept{padding:.38rem .9rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.74rem;font-weight:800;cursor:none;transition:all .25s var(--easing);text-decoration:none;display:inline-flex;align-items:center;gap:.25rem}
.req-accept:hover{background:var(--coral-d);transform:translateY(-1px)}
.req-decline{padding:.38rem .75rem;background:var(--surf);border:1px solid var(--bdr);border-radius:100px;color:var(--txt2);font-family:'Nunito',sans-serif;font-size:.74rem;font-weight:700;cursor:none;transition:all .25s;text-decoration:none}
.req-decline:hover{background:var(--red-l);color:var(--red);border-color:rgba(226,75,74,.2)}

/* FRIENDS GRID */
.friends-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.fc{background:var(--white);border-radius:22px;border:1.5px solid var(--bdr);box-shadow:0 4px 16px rgba(0,0,0,.05);padding:1.3rem 1rem 1rem;display:flex;flex-direction:column;align-items:center;text-align:center;position:relative;overflow:hidden;transition:all .3s var(--easing);animation:fadeUp .4s var(--easing) both;cursor:none;}
.fc:hover{transform:translateY(-5px);box-shadow:0 16px 36px rgba(255,107,91,.12);border-color:rgba(255,107,91,.25)}
.fc-strip{position:absolute;top:0;left:0;right:0;height:4px;border-radius:22px 22px 0 0}
.fc-ring{width:64px;height:64px;border-radius:50%;padding:3.5px;margin-bottom:.7rem;box-shadow:0 4px 14px rgba(255,107,91,.2);transition:transform .3s var(--easing);}
.fc:hover .fc-ring{transform:scale(1.06)}
.fc-ring-white{width:100%;height:100%;border-radius:50%;background:var(--white);padding:2px;display:flex;align-items:center;justify-content:center}
.fc-ring-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.82rem;color:#fff}
.fc-ring-in img{width:100%;height:100%;object-fit:cover}
.fc-name{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--txt);margin-bottom:.12rem}
.fc-title{font-size:.62rem;color:var(--coral);font-weight:700;margin-bottom:.5rem}
.fc-stats{display:flex;gap:.5rem;justify-content:center;margin-bottom:.75rem;flex-wrap:wrap}
.fc-stat{font-size:.62rem;font-weight:700;color:var(--txt3);display:flex;align-items:center;gap:.18rem}
.fc-streak{background:var(--coral-l);color:var(--coral);padding:.12rem .48rem;border-radius:100px;font-size:.62rem;font-weight:800;margin-bottom:.75rem;display:inline-block}
.fc-actions{display:flex;gap:.4rem;width:100%}
.fc-btn{flex:1;padding:.38rem .5rem;border-radius:100px;font-size:.68rem;font-weight:800;cursor:none;border:1px solid var(--bdr);background:var(--surf);color:var(--txt2);font-family:'Nunito',sans-serif;transition:all .25s var(--easing);text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:.2rem}
.fc-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.fc-btn.msg{background:var(--coral);color:#fff;border-color:var(--coral)}
.fc-btn.msg:hover{background:var(--coral-d)}

/* SUGGESTIONS */
.sugg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}
.sg{background:var(--white);border-radius:18px;border:1.5px dashed var(--bdr);padding:1.1rem .9rem;text-align:center;transition:all .3s var(--easing);animation:fadeUp .4s var(--easing) both}
.sg:hover{border-color:rgba(255,107,91,.35);transform:translateY(-3px);box-shadow:0 10px 26px rgba(255,107,91,.08)}
.sg-av{width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.78rem;color:#fff;margin:0 auto .55rem;overflow:hidden}
.sg-av img{width:100%;height:100%;object-fit:cover}
.sg-name{font-size:.78rem;font-weight:800;color:var(--txt);margin-bottom:.12rem}
.sg-meta{font-size:.62rem;color:var(--txt3);margin-bottom:.65rem}
.sg-add{width:100%;padding:.38rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.72rem;font-weight:800;cursor:none;transition:all .25s var(--easing)}
.sg-add:hover{background:var(--coral-d)}

/* section header */
.sec-hd{display:flex;align-items:center;gap:.6rem;margin-bottom:12px;margin-top:20px}
.sec-hd:first-child{margin-top:0}
.sec-hd-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.sec-hd-badge{background:var(--coral-l);color:var(--coral);font-size:.6rem;font-weight:900;padding:.14rem .52rem;border-radius:100px}
.sec-hd-spacer{flex:1}
.empty{text-align:center;padding:3rem;color:var(--txt3)}
.empty-ico{font-size:3rem;display:block;margin-bottom:.5rem}
.empty-t{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem}

/* RIGHT CORAL PANEL */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-head{padding:20px 18px 12px;flex-shrink:0}
.rp-head-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:.15rem}
.rp-head-sub{font-size:.7rem;color:rgba(255,255,255,.65);font-weight:600}
.rp-stats{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;padding:0 16px 14px;flex-shrink:0}
.rp-stat{background:rgba(255,255,255,.18);border-radius:14px;padding:.75rem .5rem;text-align:center;border:1px solid rgba(255,255,255,.2)}
.rp-stat-v{font-family:'Sora',sans-serif;font-size:1.3rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-l{font-size:.52rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.07em;margin-top:.12rem;display:block}
.rp-div{height:1px;background:rgba(255,255,255,.15);margin:0 16px 14px}
.rp-sec{font-size:.62rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.6);padding:0 18px 8px;flex-shrink:0}
.rp-activity{padding:0 16px 14px;display:flex;flex-direction:column;gap:8px;flex-shrink:0}
.rp-act-item{display:flex;align-items:center;gap:.65rem;padding:.65rem .8rem;background:rgba(255,255,255,.15);border-radius:14px;border:1px solid rgba(255,255,255,.18);text-decoration:none;transition:all .25s var(--easing);cursor:none}
.rp-act-item:hover{background:rgba(255,255,255,.25);transform:translateX(3px)}
.rp-act-ico{font-size:1rem;width:28px;text-align:center;flex-shrink:0}
.rp-act-info{flex:1;min-width:0}
.rp-act-name{font-size:.74rem;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rp-act-detail{font-size:.62rem;color:rgba(255,255,255,.65)}
.rp-outgoing{padding:0 16px 14px;display:flex;flex-direction:column;gap:6px;flex-shrink:0}
.rp-out-item{display:flex;align-items:center;gap:.6rem;padding:.55rem .75rem;background:rgba(255,255,255,.12);border-radius:12px;border:1px solid rgba(255,255,255,.15)}
.rp-out-name{font-size:.74rem;font-weight:700;color:#fff;flex:1}
.rp-out-cancel{background:rgba(255,255,255,.2);border:none;border-radius:100px;color:#fff;font-size:.62rem;font-weight:700;padding:.18rem .55rem;cursor:none;font-family:'Nunito',sans-serif;transition:all .2s;text-decoration:none}
.rp-out-cancel:hover{background:rgba(226,75,74,.4)}
.rp-cta{padding:0 16px 18px;margin-top:auto;flex-shrink:0;display:flex;flex-direction:column;gap:6px}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.18)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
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
    <a href="friends.php"                 class="ls-icon on" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count):?><span class="ls-ibadge"><?=$msg_count?></span><?php endif;?></a>
    <a href="notifications.php"           class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count):?><span class="ls-ibadge"><?=$notif_count?></span><?php endif;?></a>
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
    <div class="mc-title">👥 Friends</div>
    <div class="mc-spacer"></div>
    <button class="mc-plus" onclick="document.getElementById('addInput').focus()" title="Add Friend">＋</button>
    <a href="../profile.php" class="mc-uav-wrap">
      <div class="mc-uav" style="background:<?= $my_brd ?>;padding:2px">
        <div class="mc-uav-inner">
          <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt=""><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <span class="mc-uname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
    </a>
  </div>

  <div class="add-bar">
    <span class="add-bar-ico">🔍</span>
    <div class="add-input-wrap">
      <input type="text" id="addInput" class="add-input" placeholder="Search by username to add a friend…" autocomplete="off">
      <div class="search-drop" id="searchDrop"></div>
    </div>
    <form method="POST" action="../core/friends_logic.php" id="addForm" style="display:none">
      <input type="hidden" name="action" value="send">
      <input type="hidden" name="friend_username" id="addTarget">
    </form>
    <button class="add-btn" onclick="sendFromInput()">Add Friend</button>
  </div>

  <div class="mc-tabs">
    <button class="mtab on" onclick="setTab('all',this)">All Friends <span style="opacity:.6">(<?=$friend_count?>)</span></button>
    <?php if($incoming_count):?>
    <button class="mtab" onclick="setTab('requests',this)">🔔 Requests <span style="background:var(--coral);color:#fff;border-radius:100px;padding:.1rem .4rem;font-size:.65rem"><?=$incoming_count?></span></button>
    <?php endif;?>
    <button class="mtab" onclick="setTab('streak',this)">🔥 On Streak</button>
    <button class="mtab" onclick="setTab('suggestions',this)">✨ Suggestions</button>
  </div>

  <div class="mc-body">
    <?php if($flash):[$ft,$fm]=$flash;?>
    <div class="flash <?=$ft?>"><?=$fm?></div>
    <?php endif;?>

    <!-- ALL FRIENDS -->
    <div id="tab-all">
      <?php if($incoming_count):?>
      <div class="sec-hd"><span class="sec-hd-title">Friend Requests</span><span class="sec-hd-badge"><?=$incoming_count?></span></div>
      <div class="req-strip" style="margin-bottom:20px">
        <?php foreach($incoming as $r):
          $rbrd = $border_css[$r['equipped_border']??'border-none'] ?? $border_css['border-none'];
        ?>
        <div class="req-card" style="animation-delay:.03s">
          <div class="req-av" style="background:<?=$rbrd?>;padding:3px">
            <div class="req-av-inner">
              <?php if(!empty($r['avatar_path'])):?><img src="../../<?=htmlspecialchars($r['avatar_path'])?>" alt=""><?php else:?><?=ini($r['username'])?><?php endif;?>
            </div>
          </div>
          <div class="req-info">
            <div class="req-name">@<?=htmlspecialchars(explode('@',$r['username'])[0])?></div>
            <div class="req-meta"><?=$r['vault_count']?> capsules · <?=$r['streak_count']>0?'🔥 '.$r['streak_count'].'d streak · ':''?>Sent <?=ts($r['created_at'])?></div>
          </div>
          <div class="req-btns">
            <a href="../core/friends_logic.php?action=accept&id=<?=$r['fid']?>" class="req-accept">✓ Accept</a>
            <a href="../core/friends_logic.php?action=remove&id=<?=$r['fid']?>" class="req-decline">✕</a>
          </div>
        </div>
        <?php endforeach;?>
      </div>
      <?php endif;?>

      <div class="sec-hd">
        <span class="sec-hd-title">Your Friends</span>
        <span class="sec-hd-badge"><?=$friend_count?></span>
        <span class="sec-hd-spacer"></span>
        <?php if($friend_count):?>
        <input type="text" id="friendSearch" placeholder="🔍 Filter friends…" style="padding:.35rem .85rem;border-radius:100px;border:1.5px solid var(--bdr);font-family:'Nunito',sans-serif;font-size:.76rem;outline:none;color:var(--txt);background:var(--surf);transition:all .25s var(--easing)" onfocus="this.style.borderColor='var(--coral)'" onblur="this.style.borderColor='var(--bdr)'">
        <?php endif;?>
      </div>

      <?php if($friends):?>
      <div class="friends-grid" id="friendsGrid">
        <?php foreach($friends as $i=>$f):
          $brd = $border_css[$f['equipped_border']??'border-none'] ?? $border_css['border-none'];
        ?>
        <div class="fc" id="fc-<?=$f['uid']?>" data-name="<?=htmlspecialchars(strtolower($f['username']))?>" data-streak="<?=$f['streak_count']?>" style="animation-delay:<?=.04*min($i,12)?>s">
          <div class="fc-strip" style="background:<?=$brd?>"></div>
          <div class="fc-ring" style="background:<?=$brd?>">
            <div class="fc-ring-white">
              <div class="fc-ring-in">
                <?php if(!empty($f['avatar_path'])):?><img src="../../<?=htmlspecialchars($f['avatar_path'])?>" alt=""><?php else:?><?=ini($f['username'])?><?php endif;?>
              </div>
            </div>
          </div>
          <div class="fc-name">@<?=htmlspecialchars(explode('@',$f['username'])[0])?></div>
          <?php if(!empty($f['equipped_title'])):?><div class="fc-title">✨ <?=htmlspecialchars($f['equipped_title'])?></div><?php endif;?>
          <?php if($f['streak_count']>0):?><div class="fc-streak">🔥 <?=$f['streak_count']?>d streak</div><?php endif;?>
          <div class="fc-stats">
            <span class="fc-stat">🛡️ <?=$f['vault_count']?> capsules</span>
            <span class="fc-stat">👥 since <?=date('M Y',strtotime($f['friends_since']))?></span>
          </div>
          <div class="fc-actions">
            <a href="messages.php?friend_id=<?=$f['uid']?>" class="fc-btn msg">💬 Chat</a>
            <a href="user_profile.php?id=<?=$f['uid']?>" class="fc-btn">👁️ View</a>
            <a href="friends.php?action=ping&id=<?=$f['uid']?>" class="fc-btn" title="Time Ping">⚡</a>
            <a href="../core/friends_logic.php?action=remove&id=<?=$f['fid']?>" class="fc-btn" onclick="return confirm('Remove this friend?')" title="Remove">✕</a>
          </div>
        </div>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div class="empty">
        <span class="empty-ico">👥</span>
        <div class="empty-t">No friends yet</div>
        <p style="font-size:.76rem">Search above to find and add friends!</p>
      </div>
      <?php endif;?>
    </div>

    <!-- REQUESTS TAB -->
    <div id="tab-requests" style="display:none">
      <div class="sec-hd"><span class="sec-hd-title">Incoming Requests</span><span class="sec-hd-badge"><?=$incoming_count?></span></div>
      <?php if($incoming):?>
      <div class="req-strip">
        <?php foreach($incoming as $r):
          $rbrd = $border_css[$r['equipped_border']??'border-none'] ?? $border_css['border-none'];
        ?>
        <div class="req-card">
          <div class="req-av" style="background:<?=$rbrd?>;padding:3px">
            <div class="req-av-inner">
              <?php if(!empty($r['avatar_path'])):?><img src="../../<?=htmlspecialchars($r['avatar_path'])?>" alt=""><?php else:?><?=ini($r['username'])?><?php endif;?>
            </div>
          </div>
          <div class="req-info">
            <div class="req-name">@<?=htmlspecialchars(explode('@',$r['username'])[0])?></div>
            <div class="req-meta"><?=$r['vault_count']?> capsules · sent <?=ts($r['created_at'])?></div>
          </div>
          <div class="req-btns">
            <a href="../core/friends_logic.php?action=accept&id=<?=$r['fid']?>" class="req-accept">✓ Accept</a>
            <a href="../core/friends_logic.php?action=remove&id=<?=$r['fid']?>" class="req-decline">✕ Decline</a>
          </div>
        </div>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div class="empty"><span class="empty-ico">📭</span><div class="empty-t">No pending requests</div></div>
      <?php endif;?>
    </div>

    <!-- STREAK TAB -->
    <div id="tab-streak" style="display:none">
      <div class="sec-hd"><span class="sec-hd-title">Friends on a Streak</span><span class="sec-hd-badge"><?=$active_friends?></span></div>
      <?php $streakers = array_filter($friends, fn($f)=>$f['streak_count']>0);?>
      <?php if($streakers):?>
      <div class="friends-grid">
        <?php foreach($streakers as $i=>$f):
          $brd = $border_css[$f['equipped_border']??'border-none'] ?? $border_css['border-none'];
        ?>
        <div class="fc" style="animation-delay:<?=.04*$i?>s">
          <div class="fc-strip" style="background:<?=$brd?>"></div>
          <div class="fc-ring" style="background:<?=$brd?>">
            <div class="fc-ring-white"><div class="fc-ring-in">
              <?php if(!empty($f['avatar_path'])):?><img src="../../<?=htmlspecialchars($f['avatar_path'])?>" alt=""><?php else:?><?=ini($f['username'])?><?php endif;?>
            </div></div>
          </div>
          <div class="fc-name">@<?=htmlspecialchars(explode('@',$f['username'])[0])?></div>
          <div class="fc-streak">🔥 <?=$f['streak_count']?>-day streak</div>
          <div class="fc-actions">
            <a href="messages.php?friend_id=<?=$f['uid']?>" class="fc-btn msg">💬 Chat</a>
            <a href="friends.php?action=ping&id=<?=$f['uid']?>" class="fc-btn">⚡ Ping</a>
          </div>
        </div>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div class="empty"><span class="empty-ico">🔥</span><div class="empty-t">No friends on a streak yet</div></div>
      <?php endif;?>
    </div>

    <!-- SUGGESTIONS TAB -->
    <div id="tab-suggestions" style="display:none">
      <div class="sec-hd"><span class="sec-hd-title">People You May Know</span></div>
      <?php if($suggestions):?>
      <div class="sugg-grid">
        <?php foreach($suggestions as $i=>$s):?>
        <div class="sg" style="animation-delay:<?=.04*$i?>s">
          <div class="sg-av">
            <?php if(!empty($s['avatar_path'])):?><img src="../../<?=htmlspecialchars($s['avatar_path'])?>" alt=""><?php else:?><?=ini($s['username'])?><?php endif;?>
          </div>
          <div class="sg-name">@<?=htmlspecialchars(explode('@',$s['username'])[0])?></div>
          <div class="sg-meta"><?=$s['vault_count']?> capsules<?=$s['streak_count']>0?' · 🔥 '.$s['streak_count'].'d':''?></div>
          <form action="../core/friends_logic.php" method="POST">
            <input type="hidden" name="action" value="send">
            <input type="hidden" name="friend_username" value="<?=htmlspecialchars($s['username'])?>">
            <button type="submit" class="sg-add">➕ Add Friend</button>
          </form>
        </div>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div class="empty"><span class="empty-ico">🌍</span><div class="empty-t">No suggestions right now</div></div>
      <?php endif;?>
    </div>

  </div>
</div>

<!-- RIGHT CORAL PANEL -->
<div class="r-panel">
  <div class="rp-inner">
    <div class="rp-head">
      <div class="rp-head-title">Your Social Circle</div>
      <div class="rp-head-sub"><?=$friend_count?> friend<?=$friend_count!=1?'s':''?> · <?=$active_friends?> on streak</div>
    </div>
    <div class="rp-stats">
      <div class="rp-stat"><span class="rp-stat-v"><?=$friend_count?></span><span class="rp-stat-l">Friends</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$active_friends?></span><span class="rp-stat-l">Active</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$incoming_count?></span><span class="rp-stat-l">Requests</span></div>
    </div>
    <div class="rp-div"></div>
    <?php if($friend_activity):?>
    <div class="rp-sec">Recent Friend Activity</div>
    <div class="rp-activity">
      <?php foreach($friend_activity as $a):?>
      <a href="view_vault.php?id=<?=$a['id']?>" class="rp-act-item">
        <span class="rp-act-ico"><?=$mood_ico[$a['mood']]??'💜'?></span>
        <div class="rp-act-info">
          <div class="rp-act-name"><?=htmlspecialchars($a['title'])?></div>
          <div class="rp-act-detail">@<?=htmlspecialchars(explode('@',$a['username'])[0])?> · <?=ts($a['unlock_date'])?></div>
        </div>
      </a>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <?php if($outgoing):?>
    <div class="rp-sec">Pending Sent Requests</div>
    <div class="rp-outgoing">
      <?php foreach($outgoing as $o):?>
      <div class="rp-out-item">
        <span style="font-size:.9rem">⏳</span>
        <span class="rp-out-name">@<?=htmlspecialchars(explode('@',$o['username'])[0])?></span>
        <a href="../core/friends_logic.php?action=remove&id=<?=$o['fid']?>" class="rp-out-cancel">Cancel</a>
      </div>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <div class="rp-cta">
      <a href="messages.php" class="rp-btn solid">💬 Messages</a>
      <a href="group_chat.php" class="rp-btn ghost">🫂 Group Chats</a>
    </div>
  </div>
</div>

</div>

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px';});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.fc,.sg,.req-card').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px';});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px';});
});

const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

const tabs=['all','requests','streak','suggestions'];
function setTab(t,btn){
  tabs.forEach(id=>{const el=document.getElementById('tab-'+id);if(el)el.style.display='none';});
  document.getElementById('tab-'+t).style.display='';
  document.querySelectorAll('.mtab').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
}

const friendSearch=document.getElementById('friendSearch');
if(friendSearch){
  friendSearch.addEventListener('input',function(){
    const q=this.value.toLowerCase().trim();
    document.querySelectorAll('#friendsGrid .fc').forEach(c=>{
      c.style.display=(!q||c.dataset.name.includes(q))?'':'none';
    });
  });
}

const addInput=document.getElementById('addInput');
const searchDrop=document.getElementById('searchDrop');
let searchTimer;
addInput.addEventListener('input',function(){
  clearTimeout(searchTimer);
  const q=this.value.trim();
  if(!q){searchDrop.classList.remove('show');return;}
  searchTimer=setTimeout(()=>{
    fetch(`friends.php?search_users=1&q=${encodeURIComponent(q)}`)
      .then(r=>r.json()).then(data=>{
        if(!data.length){searchDrop.classList.remove('show');return;}
        searchDrop.innerHTML=data.map(u=>{
          const ini=u.username.substring(0,2).toUpperCase();
          let actionBtn='';
          if(!u.rel_status){
            actionBtn=`<button class="sd-action sd-add" onclick="sendRequest('${u.username}')">Add</button>`;
          } else if(u.rel_status==='pending'){
            actionBtn=`<span class="sd-action sd-pending">Pending</span>`;
          } else {
            actionBtn=`<span class="sd-action sd-friends">Friends</span>`;
          }
          return `<div class="sd-item">
            <div class="sd-av">${ini}</div>
            <div class="sd-name">@${u.username}</div>
            <div class="sd-meta">${u.vault_count} capsules${u.streak_count>0?' · 🔥'+u.streak_count+'d':''}</div>
            ${actionBtn}
          </div>`;
        }).join('');
        searchDrop.classList.add('show');
      });
  },300);
});

document.addEventListener('click',e=>{
  if(!e.target.closest('.add-input-wrap')) searchDrop.classList.remove('show');
});

function sendRequest(uname){
  document.getElementById('addTarget').value=uname;
  document.getElementById('addForm').submit();
}
function sendFromInput(){
  const v=addInput.value.trim();
  if(!v){addInput.focus();return;}
  sendRequest(v);
}
</script>
</body>
</html>