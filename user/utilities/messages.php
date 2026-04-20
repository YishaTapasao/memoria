<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid       = $_SESSION['user_id'];
$username  = htmlspecialchars($_SESSION['username']);
$friend_id = isset($_GET['friend_id']) ? (int)$_GET['friend_id'] : null;

// ── AJAX ──────────────────────────────────────────────────
if (isset($_GET['get_vaults'])) {
    header('Content-Type: application/json');
    $s = $pdo->prepare("SELECT id,title,mood,unlock_date,capsule_color,capsule_design,(unlock_date<=NOW()) AS is_open FROM vaults WHERE user_id=? AND is_archived=0 AND status IN ('sealed','opened') ORDER BY created_at DESC LIMIT 20");
    $s->execute([$uid]); echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}
if (isset($_GET['shared_vaults']) && $friend_id) {
    header('Content-Type: application/json');
    $s = $pdo->prepare("
        (SELECT v.id,v.title,v.mood,v.unlock_date,(v.unlock_date<=NOW()) AS is_open,'sent' AS dir
         FROM vault_shares vs JOIN vaults v ON vs.vault_id=v.id WHERE vs.user_id=? AND v.user_id=? AND v.is_archived=0)
        UNION
        (SELECT v.id,v.title,v.mood,v.unlock_date,(v.unlock_date<=NOW()) AS is_open,'received' AS dir
         FROM vault_shares vs JOIN vaults v ON vs.vault_id=v.id WHERE vs.user_id=? AND v.user_id=? AND v.is_archived=0)
        ORDER BY unlock_date DESC LIMIT 10");
    $s->execute([$uid,$friend_id,$friend_id,$uid]);
    echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}
// Search all accepted friends to start a chat
if (isset($_GET['search_all_friends'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if (!$q) { echo json_encode([]); exit; }
    $s = $pdo->prepare("
        SELECT u.id, u.username, u.avatar_path 
        FROM users u 
        JOIN friendships f ON ((f.user_id=? AND f.friend_id=u.id) OR (f.friend_id=? AND f.user_id=u.id))
        WHERE f.status='accepted' AND u.username LIKE ?
        LIMIT 8
    ");
    $s->execute([$uid, $uid, '%'.$q.'%']);
    echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}

// ── PAGE DATA ─────────────────────────────────────────────
// The query dynamically respects the "cleared_at" timestamp so deleted chats vanish from the list.
$fs = $pdo->prepare("
    SELECT u.id, u.username, u.avatar_path, u.streak_count, u.equipped_title,
           u.equipped_border, u.total_points,
           (SELECT m.message FROM messages m
            WHERE ((m.sender_id=? AND m.receiver_id=u.id) OR (m.sender_id=u.id AND m.receiver_id=?))
              AND m.created_at > COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=u.id AND chat_type='direct'), '1970-01-01')
            ORDER BY m.created_at DESC LIMIT 1) AS last_msg,
           (SELECT m.created_at FROM messages m
            WHERE ((m.sender_id=? AND m.receiver_id=u.id) OR (m.sender_id=u.id AND m.receiver_id=?))
              AND m.created_at > COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=u.id AND chat_type='direct'), '1970-01-01')
            ORDER BY m.created_at DESC LIMIT 1) AS last_ts,
           (SELECT COUNT(*) FROM messages m 
            WHERE m.sender_id=u.id AND m.receiver_id=? AND m.is_read=0
              AND m.created_at > COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=u.id AND chat_type='direct'), '1970-01-01')
           ) AS unread,
           (SELECT COUNT(*) FROM vaults WHERE user_id=u.id AND is_archived=0) AS vault_count
    FROM friendships f
    JOIN users u ON (CASE WHEN f.user_id=? THEN f.friend_id ELSE f.user_id END)=u.id
    WHERE (f.user_id=? OR f.friend_id=?) AND f.status='accepted'
    ORDER BY last_ts DESC, u.username ASC
");
$fs->execute([$uid,$uid,$uid, $uid,$uid,$uid, $uid,$uid, $uid,$uid,$uid]);
$all_friends = $fs->fetchAll();

// Filter: Only show friends in the left panel if we have an active chat history OR if they are currently selected.
$friends = [];
foreach ($all_friends as $f) {
    if (!empty($f['last_msg']) || (int)$f['id'] === $friend_id) {
        $friends[] = $f;
    }
}
$total_unread = array_sum(array_column($friends,'unread'));

$chat_msgs = []; $current_friend = null;
if ($friend_id) {
    $fu = $pdo->prepare("SELECT id,username,avatar_path,streak_count,equipped_title,equipped_border FROM users WHERE id=?");
    $fu->execute([$friend_id]); $current_friend = $fu->fetch();
    if ($current_friend) {
        // verify friendship
        $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (friend_id=? AND user_id=?)) AND status='accepted'");
        $fc->execute([$uid,$friend_id,$uid,$friend_id]);
        if ($fc->fetch()) {
            $pdo->prepare("UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=?")->execute([$friend_id,$uid]);
            
            // Get clear chat timestamp (Soft Delete feature)
            $cQ = $pdo->prepare("SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=? AND chat_type='direct'");
            $cQ->execute([$uid, $friend_id]);
            $cleared_at = $cQ->fetchColumn() ?: '1970-01-01 00:00:00';

            // Fetch messages respecting the clear history timestamp
            $ms = $pdo->prepare("SELECT m.*, u.username AS sender_name, u.avatar_path AS sender_av FROM messages m JOIN users u ON m.sender_id=u.id WHERE ((m.sender_id=? AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=?)) AND m.created_at >= ? ORDER BY m.created_at ASC");
            $ms->execute([$uid,$friend_id,$friend_id,$uid, $cleared_at]);
            $chat_msgs = $ms->fetchAll();
        }
    }
}

$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc2 = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc2->execute([$uid]); $msg_count_nav = (int)$mc2->fetchColumn();
$su = $pdo->prepare("SELECT avatar_path FROM users WHERE id=?");
$su->execute([$uid]); $me = $su->fetch();

$border_css = [
    'border-gold'   =>'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'   =>'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'   =>'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple' =>'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow'=>'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF)',
    'border-fire'   =>'linear-gradient(135deg,#FF4500,#FFD700)',
    'border-none'   =>'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
];

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function tlabel(string $dt): string {
    $d=time()-strtotime($dt);
    if($d<60) return 'now'; if($d<3600) return floor($d/60).'m';
    if($d<86400) return floor($d/3600).'h'; return date('M j',strtotime($dt));
}
function datesep(string $dt): string {
    $day=date('Y-m-d',strtotime($dt)); $t=date('Y-m-d'); $y=date('Y-m-d',strtotime('-1 day'));
    if($day===$t) return 'Today'; if($day===$y) return 'Yesterday';
    return date('M j, Y',strtotime($dt));
}
function vault_bubble(PDO $pdo, int $vid, string $vtitle): string {
    $s=$pdo->prepare("SELECT id,title,mood,unlock_date,capsule_color,capsule_design,(unlock_date<=NOW()) AS is_open FROM vaults WHERE id=? AND is_archived=0");
    $s->execute([$vid]); $v=$s->fetch(PDO::FETCH_ASSOC);
    $mi=['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
    if(!$v) return '<div class="vb vb-gone"><span class="vb-ico">❌</span><div class="vb-info"><span class="vb-tag">📤 Shared Vault</span><span class="vb-name">'.htmlspecialchars($vtitle).'</span><span class="vb-st">No longer available</span></div></div>';
    $ico=$mi[$v['mood']]??'💜';
    $title=htmlspecialchars($v['title']);
    $color=htmlspecialchars($v['capsule_color']??'#FF6B5B');
    $unlock_ts=strtotime($v['unlock_date']);
    if((int)$v['is_open'])
        return '<a href="view_vault.php?id='.(int)$v['id'].'" class="vb vb-open" style="border-top:3px solid '.$color.'"><span class="vb-ico">'.$ico.'</span><div class="vb-info"><span class="vb-tag" style="color:'.$color.'">📤 Shared Vault</span><span class="vb-name">'.$title.'</span><span class="vb-st vb-st-open">🔓 Open · View →</span></div></a>';
    $diff=max(0,$unlock_ts-time());
    $d=str_pad((int)floor($diff/86400),2,'0',STR_PAD_LEFT);
    $h=str_pad((int)floor(($diff%86400)/3600),2,'0',STR_PAD_LEFT);
    $m=str_pad((int)floor(($diff%3600)/60),2,'0',STR_PAD_LEFT);
    $sec=str_pad((int)($diff%60),2,'0',STR_PAD_LEFT);
    return '<div class="vb vb-locked" data-unlock="'.$unlock_ts.'" style="border-top:3px solid '.$color.'"><span class="vb-ico">🔒</span><div class="vb-info"><span class="vb-tag" style="color:'.$color.'">📤 Shared Vault</span><span class="vb-name">'.$title.'</span><div class="vb-cd"><span class="vb-cu"><b>'.$d.'</b><small>D</small></span><span class="vb-cu"><b>'.$h.'</b><small>H</small></span><span class="vb-cu"><b>'.$m.'</b><small>M</small></span><span class="vb-cu"><b>'.$sec.'</b><small>S</small></span></div></div></div>';
}

$toast = '';
if(isset($_GET['msg'])) {
    $msgs = [
        'cleared' => '🧹 Conversation deleted!',
        'unsent'  => '🗑️ Message unsent!'
    ];
    $toast = $msgs[$_GET['msg']] ?? '';
}
if(isset($_GET['err'])) {
    if($_GET['err'] == 'too_long') $toast = '❌ Message is too long!';
    if($_GET['err'] == 'denied') $toast = '❌ You are not friends with this user.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Messages — Memoria</title>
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
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none;display:flex}
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s;opacity:.45}

/* ════ ROOT ════ */
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px;width:100%}

/* ════ SIDEBAR ════ */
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
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s;overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;border:2.5px solid var(--coral-l)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ════ CONTACTS COLUMN ════ */
.contacts-col{width:280px;min-width:280px;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;flex-shrink:0;animation:fadeUp .5s .06s var(--easing) both;position:relative;}
.cc-head{padding:18px 18px 12px;border-bottom:1px solid rgba(0,0,0,.04);flex-shrink:0}
.cc-head-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}
.cc-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt)}
.cc-unread{background:var(--coral);color:#fff;font-size:.58rem;font-weight:900;padding:.14rem .52rem;border-radius:100px}

/* SEARCH & DROPDOWN */
.cc-search{position:relative}
.cc-search-ico{position:absolute;left:.75rem;top:50%;transform:translateY(-50%);font-size:.8rem;pointer-events:none;color:var(--txt3)}
.cc-search input{width:100%;padding:.48rem .9rem .48rem 2.2rem;background:var(--surf);border:1.5px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.78rem;outline:none;color:var(--txt);transition:all .25s var(--easing)}
.cc-search input:focus{border-color:var(--coral);background:var(--white);box-shadow:0 0 0 3px rgba(255,107,91,.1)}
.cc-search input::placeholder{color:var(--txt3)}

.search-drop{position:absolute;top:calc(100% + 6px);left:0;right:0;background:var(--white);border-radius:16px;box-shadow:0 16px 48px rgba(0,0,0,.12);border:1px solid var(--bdr);z-index:200;overflow:hidden;display:none}
.search-drop.show{display:block;animation:popIn .2s var(--easing)}
@keyframes popIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}
.sd-item{display:flex;align-items:center;gap:.7rem;padding:.7rem 1rem;transition:background .2s;cursor:none;text-decoration:none}
.sd-item:hover{background:var(--surf)}
.sd-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.65rem;color:#fff;flex-shrink:0;overflow:hidden;}
.sd-av img{width:100%;height:100%;object-fit:cover;}
.sd-name{flex:1;font-size:.8rem;font-weight:700;color:var(--txt)}

/* contact list */
.contact-list{flex:1;overflow-y:auto;padding:.5rem .6rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.contact-list::-webkit-scrollbar{width:3px}
.contact-list::-webkit-scrollbar-thumb{background:var(--coral-l)}
.contact-item{display:flex;align-items:center;gap:.75rem;padding:.75rem .85rem;border-radius:16px;text-decoration:none;transition:all .25s var(--easing);cursor:none;margin-bottom:3px;position:relative;overflow:hidden;}
.contact-item:hover{background:var(--surf)}
.contact-item.active{background:var(--coral-l);border:1px solid rgba(255,107,91,.18)}
/* avatar with ring */
.ci-av-wrap{position:relative;flex-shrink:0}
.ci-ring{width:44px;height:44px;border-radius:50%;padding:2.5px;background:linear-gradient(135deg,var(--coral),#FF9A8B);flex-shrink:0}
.ci-ring-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.72rem;color:#fff}
.ci-ring-in img{width:100%;height:100%;object-fit:cover}
.ci-streak{position:absolute;bottom:-1px;right:-1px;width:16px;height:16px;background:var(--gold-l);border:2px solid var(--white);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.52rem}
/* info */
.ci-info{flex:1;min-width:0}
.ci-name{font-size:.82rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.1rem}
.ci-last{font-size:.68rem;color:var(--txt3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ci-meta{display:flex;align-items:center;gap:.4rem;flex-shrink:0;flex-direction:column;align-items:flex-end;transition:transform 0.2s;}
.ci-time{font-size:.6rem;color:var(--txt3)}
.ci-badge{min-width:18px;height:18px;background:var(--coral);color:#fff;border-radius:100px;font-size:.56rem;font-weight:900;display:flex;align-items:center;justify-content:center;padding:0 4px}

/* Delete Icon on Hover */
.contact-item .ci-del {
    position:absolute; right:10px; top:50%; transform:translateY(-50%);
    background:var(--red-l); color:var(--red); border:none; border-radius:50%;
    width:32px; height:32px; display:flex; align-items:center; justify-content:center;
    opacity:0; transition:all 0.2s; z-index:10; cursor:pointer; font-size:0.9rem;
}
.contact-item:hover .ci-del { opacity:1; }
.contact-item .ci-del:hover { background:var(--red); color:#fff; }
.contact-item:hover .ci-meta { transform:translateX(-38px); }

/* empty state */
.cc-empty{text-align:center;padding:3rem 1rem;color:var(--txt3)}
.cc-empty-ico{font-size:2.5rem;display:block;margin-bottom:.5rem}

/* ════ CHAT MAIN ════ */
.chat-main{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;animation:fadeUp .5s .12s var(--easing) both}

/* no chat selected */
.no-chat{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2rem;text-align:center;color:var(--txt3)}
.no-chat-ico{font-size:4rem;display:block;margin-bottom:.8rem}
.no-chat-t{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt2);margin-bottom:.4rem}
.no-chat-sub{font-size:.78rem;line-height:1.6}

/* chat header */
.chat-head{display:flex;align-items:center;gap:.9rem;padding:14px 20px 12px;border-bottom:1px solid rgba(0,0,0,.04);flex-shrink:0}
.ch-ring{width:44px;height:44px;border-radius:50%;padding:3px;flex-shrink:0;box-shadow:0 3px 10px rgba(255,107,91,.2)}
.ch-ring-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.78rem;color:#fff}
.ch-ring-in img{width:100%;height:100%;object-fit:cover}
.ch-info{flex:1;min-width:0}
.ch-name{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:var(--txt)}
.ch-sub{font-size:.64rem;color:var(--txt3);margin-top:.06rem}
.ch-actions{display:flex;gap:.4rem;flex-shrink:0}
.ch-btn{display:inline-flex;align-items:center;gap:.28rem;padding:.38rem .85rem;background:var(--surf);border:1.5px solid var(--bdr);border-radius:100px;font-size:.72rem;font-weight:800;cursor:none;transition:all .25s var(--easing);color:var(--txt2);font-family:'Nunito',sans-serif;text-decoration:none}
.ch-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.ch-btn.share{background:var(--coral);color:#fff;border-color:var(--coral)}
.ch-btn.share:hover{background:var(--coral-d)}
.ch-btn.danger{color:var(--red); border-color:var(--red-l);}
.ch-btn.danger:hover{background:var(--red-l); color:var(--red); border-color:var(--red-l);}

/* messages */
.msg-area{flex:1;overflow-y:auto;padding:16px 20px;display:flex;flex-direction:column;gap:8px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.msg-area::-webkit-scrollbar{width:4px}
.msg-area::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}
.date-sep{text-align:center;margin:.35rem 0;flex-shrink:0}
.date-sep span{font-size:.62rem;color:var(--txt3);background:var(--surf);padding:.18rem .7rem;border-radius:100px;border:1px solid var(--bdr)}
.msg-row{display:flex;align-items:flex-end;gap:.5rem;max-width:70%;animation:fadeUp .2s var(--easing)}
.msg-row.mine{align-self:flex-end;flex-direction:row-reverse}
.msg-row.theirs{align-self:flex-start}
.msg-av{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.msg-av img{width:100%;height:100%;object-fit:cover}
.msg-col{display:flex;flex-direction:column;max-width:100%}
.msg-bubble{padding:.62rem .95rem;border-radius:18px;font-size:.83rem;line-height:1.55;word-break:break-word}
.msg-row.mine .msg-bubble{background:var(--coral);color:#fff;border-radius:18px 18px 4px 18px}
.msg-row.theirs .msg-bubble{background:var(--surf);border:1px solid var(--bdr);border-radius:18px 18px 18px 4px;color:var(--txt)}

/* Message Metadata & Unsend Button */
.msg-meta{display:flex;align-items:center;gap:8px;margin-top:3px;}
.msg-row.mine .msg-meta{justify-content:flex-end;}
.msg-row.theirs .msg-meta{justify-content:flex-start;}
.msg-time{font-size:.58rem;color:var(--txt3);}
.btn-unsend{background:none;border:none;color:var(--red);font-size:.65rem;cursor:none;font-weight:800;font-family:'Nunito',sans-serif;opacity:0;transition:opacity .2s;display:inline-flex;align-items:center;gap:3px;padding:0;}
.msg-row:hover .btn-unsend{opacity:0.6;}
.btn-unsend:hover{opacity:1 !important;text-decoration:underline;}

/* vault bubble in chat */
.vb{display:flex;align-items:center;gap:.7rem;padding:.7rem .9rem;border-radius:14px;max-width:240px;text-decoration:none;border-top:3px solid var(--coral)}
.vb-open{background:var(--coral-l);border:1.5px solid rgba(255,107,91,.25);transition:all .25s var(--easing)}
.vb-open:hover{border-color:var(--coral);transform:translateY(-2px);box-shadow:0 4px 14px rgba(255,107,91,.15)}
.vb-locked{background:var(--surf);border:1.5px solid var(--bdr)}
.vb-gone{background:var(--surf);border:1.5px dashed var(--bdr);opacity:.6}
.vb-ico{font-size:1.6rem;flex-shrink:0}
.vb-info{display:flex;flex-direction:column;gap:.12rem;min-width:0}
.vb-tag{font-size:.56rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--coral)}
.vb-name{font-family:'Sora',sans-serif;font-size:.78rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vb-st{font-size:.64rem;font-weight:700}
.vb-st-open{color:var(--teal)}
.vb-st-lock{color:var(--txt3)}
.vb-cd{display:flex;gap:4px;margin-top:4px}
.vb-cu{background:rgba(0,0,0,.06);border-radius:6px;padding:2px 5px;text-align:center;min-width:28px}
.vb-cu b{font-family:'Sora',sans-serif;font-size:.72rem;font-weight:800;color:var(--txt);display:block;line-height:1}
.vb-cu small{font-size:.48rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.05em}

/* input */
.input-area{padding:.85rem 1.2rem 1rem;border-top:1px solid rgba(0,0,0,.04);flex-shrink:0}
.input-row{display:flex;align-items:flex-end;gap:.6rem; position:relative;}
.input-wrap{flex:1;position:relative}
.msg-input{width:100%;padding:.65rem 2.5rem .65rem 1rem;background:var(--surf);border:1.5px solid transparent;border-radius:16px;color:var(--txt);font-family:'Nunito',sans-serif;font-size:.85rem;outline:none;resize:none;line-height:1.45;transition:all .25s var(--easing);max-height:120px;overflow-y:auto}
.msg-input:focus{border-color:var(--coral);background:var(--white);box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.msg-input::placeholder{color:var(--txt3)}
.send-btn{width:40px;height:40px;border-radius:14px;background:var(--coral);border:none;color:#fff;font-size:1rem;cursor:none;transition:all .25s var(--easing);flex-shrink:0;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(255,107,91,.3)}
.send-btn:hover{background:var(--coral-d);transform:translateY(-2px)}
.send-btn:disabled{opacity:.35;pointer-events:none}

/* emoji picker */
.emoji-btn{position:absolute; right:10px; bottom:10px; background:none; border:none; font-size:1.2rem; cursor:pointer; opacity:0.7; transition:opacity 0.2s; z-index:10;}
.emoji-btn:hover{opacity:1;}
.emoji-picker{display:none; position:absolute; bottom:55px; right:45px; background:var(--white); border:1px solid var(--bdr); border-radius:12px; padding:10px; box-shadow:0 10px 25px rgba(0,0,0,0.1); grid-template-columns:repeat(6, 1fr); gap:6px; z-index:100; animation:fadeUp 0.2s var(--easing);}
.emoji-picker span{cursor:pointer; font-size:1.3rem; padding:4px; text-align:center; border-radius:8px; transition:background 0.2s;}
.emoji-picker span:hover{background:var(--surf);}

/* toast */
.toast{position:fixed;bottom:1.5rem;right:1.5rem;padding:.65rem 1.2rem;border-radius:14px;font-size:.8rem;font-weight:800;z-index:9999;background:var(--teal-l);border:1px solid rgba(29,158,117,.25);color:var(--teal);display:none;align-items:center;gap:.4rem;box-shadow:0 8px 24px rgba(0,0,0,.1)}
.toast.show{display:flex;animation:fadeUp .3s var(--easing)}

/* ════ RIGHT CORAL PANEL ════ */
.r-panel{width:240px;min-width:240px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .18s var(--easing) both;transition:width .35s var(--easing),min-width .35s var(--easing)}
.r-panel.mini{width:52px;min-width:52px}
.r-panel.mini .rp-body{display:none}
.r-panel.mini .rp-head{padding:12px 0 0;flex-direction:column;align-items:center;justify-content:flex-start;gap:0}
.r-panel.mini .rp-head-text{display:none}
.r-panel.mini .rp-toggle{margin:0}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-head{padding:14px 14px 10px;flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:.5rem}
.rp-head-text{flex:1;min-width:0}
.rp-head-t{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.rp-head-s{font-size:.64rem;color:rgba(255,255,255,.65);font-weight:600;margin-top:.08rem;display:block}
.rp-toggle{width:28px;height:28px;min-width:28px;border-radius:9px;background:rgba(255,255,255,.22);border:1.5px solid rgba(255,255,255,.35);display:flex;align-items:center;justify-content:center;font-size:.72rem;cursor:none;transition:all .25s var(--easing);color:#fff;flex-shrink:0}
.rp-toggle:hover{background:rgba(255,255,255,.38)}
/* body fill */
.rp-body{display:flex;flex-direction:column;flex:1;overflow-y:auto;scrollbar-width:none}
.rp-body::-webkit-scrollbar{display:none}

/* friend profile in panel */
.rp-profile{display:flex;flex-direction:column;align-items:center;padding:0 14px 12px;flex-shrink:0}
.rp-av-ring{width:72px;height:72px;border-radius:50%;padding:4px;margin-bottom:.8rem;box-shadow:0 0 0 2px rgba(255,255,255,.3),0 8px 24px rgba(0,0,0,.15)}
.rp-av-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-family:'Sora',sans-serif;font-size:1.4rem;font-weight:900;color:#fff}
.rp-av-in img{width:100%;height:100%;object-fit:cover}
.rp-fn{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:#fff;margin-bottom:.12rem;text-align:center}
.rp-ft{font-size:.65rem;color:rgba(255,255,255,.75);font-weight:700;margin-bottom:.6rem}
.rp-stat-row{display:flex;gap:.5rem;width:100%}
.rp-stat{flex:1;background:rgba(255,255,255,.18);border-radius:12px;padding:.6rem .4rem;text-align:center;border:1px solid rgba(255,255,255,.2)}
.rp-stat-v{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-l{font-size:.52rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.06em;margin-top:.1rem;display:block}

.rp-div{height:1px;background:rgba(255,255,255,.15);margin:0 14px 12px}
.rp-sec{font-size:.58rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.6);padding:0 16px 7px;flex-shrink:0}

/* shared vaults in panel */
.rp-vaults{padding:0 12px 10px;display:flex;flex-direction:column;gap:5px}
.rp-vault-item{display:flex;align-items:center;gap:.55rem;padding:.55rem .7rem;background:rgba(255,255,255,.15);border-radius:12px;border:1px solid rgba(255,255,255,.18);text-decoration:none;transition:all .22s var(--easing);cursor:none}
.rp-vault-item:hover{background:rgba(255,255,255,.25);transform:translateX(2px)}
.rp-vault-ico{font-size:.9rem;flex-shrink:0}
.rp-vault-name{font-size:.72rem;font-weight:700;color:#fff;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rp-vault-tag{font-size:.58rem;font-weight:800;padding:.1rem .38rem;border-radius:100px;flex-shrink:0}
.rvt-open{background:rgba(255,255,255,.2);color:#fff}
.rvt-locked{background:rgba(0,0,0,.15);color:rgba(255,255,255,.6)}

/* CTAs */
.rp-cta{padding:0 12px 14px;flex-shrink:0;display:flex;flex-direction:column;gap:5px}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.62rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.78rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 14px rgba(0,0,0,.1)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,.16)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}

/* vault share modal */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.28);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .25s;backdrop-filter:blur(6px)}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:26px;padding:1.8rem;max-width:420px;width:92%;max-height:80vh;display:flex;flex-direction:column;transform:scale(.94);transition:transform .25s var(--easing);box-shadow:0 28px 60px rgba(0,0,0,.14)}
.modal-bg.open .modal{transform:scale(1)}
.modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.1rem;flex-shrink:0}
.modal-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt)}
.modal-close{width:30px;height:30px;border-radius:9px;background:var(--surf);border:none;cursor:none;font-size:.85rem;display:flex;align-items:center;justify-content:center;color:var(--txt2);transition:all .22s}
.modal-close:hover{background:var(--coral-l);color:var(--coral)}
.vp-list{flex:1;overflow-y:auto;display:flex;flex-direction:column;gap:.6rem;margin-bottom:1rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.vp-item{display:flex;align-items:center;gap:.8rem;padding:.72rem .9rem;border-radius:14px;border:1.5px solid var(--bdr);cursor:none;transition:all .25s var(--easing)}
.vp-item:hover,.vp-item.sel{border-color:var(--coral);background:var(--coral-l)}
.vp-ico{font-size:1.4rem;width:36px;text-align:center;flex-shrink:0}
.vp-info{flex:1;min-width:0}
.vp-title{font-size:.82rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vp-meta{font-size:.66rem;color:var(--txt3)}
.vp-st{font-size:.62rem;font-weight:800;padding:.14rem .48rem;border-radius:100px;flex-shrink:0}
.vps-open{background:var(--teal-l);color:var(--teal)}
.vps-lock{background:var(--surf);color:var(--txt3)}
.modal-btns{display:flex;gap:.5rem;justify-content:flex-end;flex-shrink:0}
.mbt{padding:.5rem 1.2rem;border-radius:100px;font-size:.78rem;font-weight:800;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .22s}
.mbt-ok{background:var(--coral);color:#fff}
.mbt-ok:hover{background:var(--coral-d)}
.mbt-ok:disabled{opacity:.4;pointer-events:none}
.mbt-c{background:var(--surf);color:var(--txt2);border:1px solid var(--bdr)}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:1100px){.r-panel{display:none}}
@media(max-width:800px){.contacts-col{display:none}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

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
    <a href="messages.php"                class="ls-icon on" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count_nav):?><span class="ls-ibadge"><?=$msg_count_nav?></span><?php endif;?></a>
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
      <div class="ls-selfav"><?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt=""><?php else:?><?=ini($username)?><?php endif;?></div>
      <div class="ls-selfinfo"><span class="ls-selfname"><?=htmlspecialchars(explode('@',$username)[0])?></span><span class="ls-selfrole">Memory Keeper</span></div>
    </a>
  </div>
</aside>

<div class="contacts-col">
  <div class="cc-head">
    <div class="cc-head-row">
      <span class="cc-title">💬 Messages</span>
      <?php if($total_unread):?><span class="cc-unread"><?=$total_unread?> new</span><?php endif;?>
    </div>
    <div class="cc-search">
      <span class="cc-search-ico">🔍</span>
      <input type="text" id="contactSearch" placeholder="Search friends to chat…" autocomplete="off">
      <div class="search-drop" id="contactSearchDrop"></div>
    </div>
  </div>
  <div class="contact-list" id="contactList">
    <?php if($friends): foreach($friends as $f):
      $brd = $border_css[$f['equipped_border']??'border-none'] ?? $border_css['border-none'];
      $active = $friend_id && (int)$f['id'] === $friend_id;
    ?>
    <a href="messages.php?friend_id=<?=$f['id']?>"
       class="contact-item <?=$active?'active':''?>"
       data-name="<?=htmlspecialchars(strtolower($f['username']))?>">
      <div class="ci-av-wrap">
        <div class="ci-ring" style="background:<?=$brd?>">
          <div class="ci-ring-in">
            <?php if(!empty($f['avatar_path'])):?><img src="../../<?=htmlspecialchars($f['avatar_path'])?>" alt=""><?php else:?><?=ini($f['username'])?><?php endif;?>
          </div>
        </div>
        <?php if($f['streak_count']>0):?><div class="ci-streak">🔥</div><?php endif;?>
      </div>
      <div class="ci-info">
        <div class="ci-name">@<?=htmlspecialchars(explode('@',$f['username'])[0])?></div>
        <div class="ci-last"><?= !empty($f['last_msg']) ? htmlspecialchars(mb_substr($f['last_msg'],0,30)) : 'Start a conversation…' ?></div>
      </div>
      <div class="ci-meta">
        <?php if(!empty($f['last_ts'])):?><span class="ci-time"><?=tlabel($f['last_ts'])?></span><?php endif;?>
        <?php if($f['unread']>0):?><span class="ci-badge"><?=$f['unread']?></span><?php endif;?>
      </div>
      <button class="ci-del" onclick="deleteChatFromList(event, <?=$f['id']?>)" title="Delete Conversation">🗑️</button>
    </a>
    <?php endforeach; else:?>
    <div class="cc-empty">
      <span class="cc-empty-ico">👥</span>
      <div style="font-size:.8rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem">No active chats</div>
      <div style="font-size:.72rem">Search above to find a friend and start messaging!</div>
    </div>
    <?php endif;?>
  </div>
</div>

<div class="chat-main">
  <?php if(!$friend_id || !$current_friend):?>
  <div class="no-chat">
    <span class="no-chat-ico">💬</span>
    <div class="no-chat-t">Select a conversation</div>
    <div class="no-chat-sub">Choose a friend from the list<br>to start chatting.</div>
  </div>

  <?php else:
    $brd_f = $border_css[$current_friend['equipped_border']??'border-none'] ?? $border_css['border-none'];
  ?>
  <div class="chat-head">
    <div class="ch-ring" style="background:<?=$brd_f?>">
      <div class="ch-ring-in">
        <?php if(!empty($current_friend['avatar_path'])):?><img src="../../<?=htmlspecialchars($current_friend['avatar_path'])?>" alt=""><?php else:?><?=ini($current_friend['username'])?><?php endif;?>
      </div>
    </div>
    <div class="ch-info">
      <div class="ch-name">@<?=htmlspecialchars(explode('@',$current_friend['username'])[0])?></div>
      <div class="ch-sub">
        <?php if(!empty($current_friend['equipped_title'])):?>✨ <?=htmlspecialchars($current_friend['equipped_title'])?> · <?php endif;?>
        <?php if($current_friend['streak_count']>0):?>🔥 <?=$current_friend['streak_count']?>d streak · <?php endif;?>
        <a href="user_profile.php?id=<?=$friend_id?>" style="color:var(--coral);text-decoration:none;font-weight:700;cursor:none">View profile</a>
      </div>
    </div>
    <div class="ch-actions">
      <form action="../core/chat_logic.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this conversation entirely?');">
          <input type="hidden" name="action" value="clear_chat">
          <input type="hidden" name="friend_id" value="<?=$friend_id?>">
          <button type="submit" class="ch-btn danger">🗑️ Delete</button>
      </form>
      <button class="ch-btn share" onclick="openShareModal()">📤 Share Vault</button>
      <a href="user_profile.php?id=<?=$friend_id?>" class="ch-btn">👁️ Profile</a>
    </div>
  </div>

  <div class="msg-area" id="msgArea">
    <?php if(!$chat_msgs):?>
    <div style="text-align:center;padding:3rem;color:var(--txt3);font-size:.8rem">No messages yet. Say hello! 👋</div>
    <?php else:
      $last_day='';
      foreach($chat_msgs as $m):
        $day = date('Y-m-d', strtotime($m['created_at']));
        if($day !== $last_day): $last_day=$day;?>
        <div class="date-sep"><span><?=datesep($m['created_at'])?></span></div>
        <?php endif;
        $is_mine = (int)$m['sender_id'] === $uid;
        // vault share detection
        if(preg_match('/^📤 VAULT_SHARE:(\d+):(.+)$/', $m['message'], $mt)):
    ?>
    <div class="msg-row <?=$is_mine?'mine':'theirs'?>">
      <?php if(!$is_mine):?><div class="msg-av"><?php if(!empty($m['sender_av'])):?><img src="../../<?=htmlspecialchars($m['sender_av'])?>" alt=""><?php else:?><?=ini($m['sender_name'])?><?php endif;?></div><?php endif;?>
      <div class="msg-col">
        <?=vault_bubble($pdo,(int)$mt[1],$mt[2])?>
        <div class="msg-meta">
            <?php if($is_mine): ?>
                <button type="button" class="btn-unsend" onclick="unsendMessage(<?=$m['id']?>)">🗑️ Unsend</button>
            <?php endif; ?>
            <span class="msg-time"><?=tlabel($m['created_at'])?></span>
        </div>
      </div>
    </div>
    <?php else:?>
    <div class="msg-row <?=$is_mine?'mine':'theirs'?>">
      <?php if(!$is_mine):?><div class="msg-av"><?php if(!empty($m['sender_av'])):?><img src="../../<?=htmlspecialchars($m['sender_av'])?>" alt=""><?php else:?><?=ini($m['sender_name'])?><?php endif;?></div><?php endif;?>
      <div class="msg-col">
        <div class="msg-bubble"><?=nl2br(htmlspecialchars($m['message']))?></div>
        <div class="msg-meta">
            <?php if($is_mine): ?>
                <button type="button" class="btn-unsend" onclick="unsendMessage(<?=$m['id']?>)">🗑️ Unsend</button>
            <?php endif; ?>
            <span class="msg-time"><?=tlabel($m['created_at'])?></span>
        </div>
      </div>
    </div>
    <?php endif; endforeach; endif;?>
  </div>

  <div class="input-area">
    <form action="../core/chat_logic.php" method="POST" id="msgForm">
      <input type="hidden" name="action" value="send">
      <input type="hidden" name="receiver_id" value="<?=$friend_id?>">
      <div class="input-row">
        <div class="input-wrap">
          <textarea name="message" id="msgInput" class="msg-input" placeholder="Type a message…" rows="1" required></textarea>
          
          <button type="button" id="emojiBtn" class="emoji-btn">😀</button>
          <div id="emojiPicker" class="emoji-picker"></div>
          
        </div>
        <button type="submit" class="send-btn" id="sendBtn">➤</button>
      </div>
    </form>
  </div>
  <?php endif;?>
</div>

<div class="r-panel" id="rpanel">
  <div class="rp-inner">
    <div class="rp-head">
      <div class="rp-head-text">
        <span class="rp-head-t"><?= $current_friend ? '@'.htmlspecialchars(explode('@',$current_friend['username'])[0]) : 'Messages' ?></span>
        <span class="rp-head-s"><?= $current_friend ? 'Direct message' : count($friends).' friends · '.$total_unread.' unread' ?></span>
      </div>
      <button class="rp-toggle" id="rpToggleBtn" onclick="toggleRP()">◀</button>
    </div>
    <div class="rp-body">

    <?php if($current_friend):
      $brd_rp = $border_css[$current_friend['equipped_border']??'border-none'] ?? $border_css['border-none'];
    ?>
    <div class="rp-profile">
      <div class="rp-av-ring" style="background:<?=$brd_rp?>">
        <div class="rp-av-in">
          <?php if(!empty($current_friend['avatar_path'])):?><img src="../../<?=htmlspecialchars($current_friend['avatar_path'])?>" alt=""><?php else:?><?=ini($current_friend['username'])?><?php endif;?>
        </div>
      </div>
      <div class="rp-fn">@<?=htmlspecialchars(explode('@',$current_friend['username'])[0])?></div>
      <?php if(!empty($current_friend['equipped_title'])):?>
      <div class="rp-ft">✨ <?=htmlspecialchars($current_friend['equipped_title'])?></div>
      <?php endif;?>
      <div class="rp-stat-row">
        <div class="rp-stat"><span class="rp-stat-v"><?=$current_friend['streak_count']?>d</span><span class="rp-stat-l">Streak</span></div>
        <div class="rp-stat"><span class="rp-stat-v"><?=count($chat_msgs)?></span><span class="rp-stat-l">Msgs</span></div>
      </div>
    </div>
    <div class="rp-div"></div>

    <div class="rp-sec" id="sharedSecTitle">Shared Capsules</div>
    <div class="rp-vaults" id="sharedVaultsList">
      <div style="text-align:center;padding:.8rem;font-size:.72rem;color:rgba(255,255,255,.5)">Loading…</div>
    </div>
    <div class="rp-div"></div>

    <div class="rp-cta">
      <a href="user_profile.php?id=<?=$friend_id?>" class="rp-btn solid">👁️ View Profile</a>
      <a href="friends.php" class="rp-btn ghost">👥 Friends</a>
    </div>

    <?php else:?>
    <div style="padding:0 16px;display:flex;flex-direction:column;gap:8px">
      <?php foreach($friends as $i=>$f): if($i>=5) break;
        $brd_rp = $border_css[$f['equipped_border']??'border-none'] ?? $border_css['border-none'];
      ?>
      <a href="messages.php?friend_id=<?=$f['id']?>" style="display:flex;align-items:center;gap:.6rem;padding:.6rem .8rem;background:rgba(255,255,255,.18);border-radius:14px;border:1px solid rgba(255,255,255,.2);text-decoration:none;transition:all .22s;cursor:none" onmouseenter="this.style.background='rgba(255,255,255,.28)'" onmouseleave="this.style.background='rgba(255,255,255,.18)'">
        <div style="width:32px;height:32px;border-radius:50%;padding:2.5px;background:<?=$brd_rp?>;flex-shrink:0">
          <div style="width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.62rem;color:#fff">
            <?php if(!empty($f['avatar_path'])):?><img src="../../<?=htmlspecialchars($f['avatar_path'])?>" style="width:100%;height:100%;object-fit:cover" alt=""><?php else:?><?=ini($f['username'])?><?php endif;?>
          </div>
        </div>
        <span style="font-size:.76rem;font-weight:700;color:#fff;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">@<?=htmlspecialchars(explode('@',$f['username'])[0])?></span>
        <?php if($f['unread']>0):?><span style="background:rgba(255,255,255,.3);color:#fff;font-size:.56rem;font-weight:900;padding:.1rem .4rem;border-radius:100px"><?=$f['unread']?></span><?php endif;?>
      </a>
      <?php endforeach;?>
    </div>
    <div class="rp-cta" style="margin-top:auto">
      <a href="friends.php" class="rp-btn solid">👥 Find Friends</a>
      <a href="group_chat.php" class="rp-btn ghost">💬 Group Chats</a>
    </div>
    <?php endif;?>
    </div></div></div></div><div class="modal-bg" id="shareModal" onclick="if(event.target===this)closeShareModal()">
  <div class="modal">
    <div class="modal-head">
      <span class="modal-title">📤 Share a Vault</span>
      <button class="modal-close" onclick="closeShareModal()">✕</button>
    </div>
    <div class="vp-list" id="vaultPickList"><div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">Loading capsules…</div></div>
    <div class="modal-btns">
      <button class="mbt mbt-c" onclick="closeShareModal()">Cancel</button>
      <button class="mbt mbt-ok" id="shareConfirmBtn" disabled onclick="shareVault()">📤 Share</button>
    </div>
  </div>
</div>

<?php if($toast):?>
<div class="toast show" id="toast"><?=$toast?></div>
<?php endif;?>

<script>
/* cursor */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.contact-item,.vp-item').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});

/* sidebar */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰'}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* Dynamic Contact Search (AJAX + Local Filter) */
const contactSearch = document.getElementById('contactSearch');
const contactSearchDrop = document.getElementById('contactSearchDrop');
let contactSearchTimer;

if (contactSearch && contactSearchDrop) {
    contactSearch.addEventListener('input', function() {
        clearTimeout(contactSearchTimer);
        const q = this.value.trim();
        
        // 1. Local filter: Hide/show existing contacts in the list
        const qLower = q.toLowerCase();
        document.querySelectorAll('.contact-item').forEach(c => {
            c.style.display = (!qLower || c.dataset.name.includes(qLower)) ? '' : 'none';
        });

        // 2. Stop here if input is empty
        if (!q) { contactSearchDrop.classList.remove('show'); return; }
        
        // 3. AJAX: Search ALL accepted friends from DB
        contactSearchTimer = setTimeout(() => {
            fetch(`messages.php?search_all_friends=1&q=${encodeURIComponent(q)}`)
                .then(r => r.json()).then(data => {
                    if (!data.length) { 
                        contactSearchDrop.innerHTML = '<div style="padding:.8rem; text-align:center; color:var(--txt3); font-size:.7rem;">No friends found.</div>';
                    } else {
                        contactSearchDrop.innerHTML = data.map(u => {
                            const ini = u.username.substring(0,2).toUpperCase();
                            const av = u.avatar_path ? `<img src="../../${u.avatar_path}" alt="">` : ini;
                            return `<a href="messages.php?friend_id=${u.id}" class="sd-item">
                                <div class="sd-av">${av}</div>
                                <div class="sd-name">@${u.username}</div>
                            </a>`;
                        }).join('');
                    }
                    contactSearchDrop.classList.add('show');
                });
        }, 300);
    });

    // Close dropdown if clicking outside
    document.addEventListener('click', e => {
        if (!e.target.closest('.cc-search')) {
            contactSearchDrop.classList.remove('show');
        }
    });
}

/* delete chat from list */
function deleteChatFromList(e, friendId) {
    e.preventDefault(); 
    e.stopPropagation();
    if(!confirm('Delete this entire conversation? It will be removed from your list.')) return;
    
    const form = document.createElement('form');
    form.method = 'POST'; 
    form.action = '../core/chat_logic.php';
    form.innerHTML = `<input type="hidden" name="action" value="clear_chat"><input type="hidden" name="friend_id" value="${friendId}">`;
    document.body.appendChild(form);
    form.submit();
}

/* unsend specific message */
function unsendMessage(msgId) {
    if(!confirm('Unsend this message? It will be permanently removed for everyone.')) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '../core/chat_logic.php';
    form.innerHTML = `<input type="hidden" name="action" value="unsend"><input type="hidden" name="message_id" value="${msgId}">`;
    document.body.appendChild(form);
    form.submit();
}

/* scroll to bottom */
const msgArea=document.getElementById('msgArea');
if(msgArea) {
    msgArea.style.scrollBehavior = 'smooth';
    msgArea.scrollTop=msgArea.scrollHeight;
}

/* auto-resize textarea */
const msgInput=document.getElementById('msgInput');
if(msgInput){
  msgInput.addEventListener('input',function(){
    this.style.height='auto';
    this.style.height=Math.min(this.scrollHeight,120)+'px';
  });
  msgInput.addEventListener('keydown',e=>{
    if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();document.getElementById('msgForm').submit();}
  });
}

/* Emoji Picker Logic */
const emojiBtn = document.getElementById('emojiBtn');
const emojiPicker = document.getElementById('emojiPicker');
const emojis = ['😀','😂','🥰','😎','🤔','😡','👍','👎','🔥','✨','🎉','💔','💯','👀','💀','🚀','🌟','😊'];

if (emojiBtn && emojiPicker && msgInput) {
    emojiPicker.innerHTML = emojis.map(e => `<span onclick="addEmoji('${e}')">${e}</span>`).join('');
    
    emojiBtn.addEventListener('click', (e) => {
        e.preventDefault();
        emojiPicker.style.display = emojiPicker.style.display === 'grid' ? 'none' : 'grid';
    });
    
    // Close picker when clicking outside
    document.addEventListener('click', e => {
        if (!e.target.closest('.input-wrap')) {
            emojiPicker.style.display = 'none';
        }
    });
}

function addEmoji(emoji) {
    if (msgInput) {
        msgInput.value += emoji;
        msgInput.focus();
    }
    emojiPicker.style.display = 'none';
}

/* right panel minimize/maximize — starts minimized */
const rpanel   = document.getElementById('rpanel');
const rpToggle = document.getElementById('rpToggleBtn');
let rpMini = localStorage.getItem('rp-mini-msg') !== '0';
function applyRP(){
  if(!rpanel) return;
  rpanel.classList.toggle('mini', rpMini);
  if(rpToggle){ rpToggle.textContent = rpMini ? '▶' : '◀'; rpToggle.title = rpMini ? 'Expand' : 'Minimize'; }
}
function toggleRP(){ rpMini=!rpMini; localStorage.setItem('rp-mini-msg',rpMini?'1':'0'); applyRP(); }
applyRP();
<?php if($friend_id && $current_friend):?>
fetch('messages.php?shared_vaults=1&friend_id=<?=$friend_id?>')
  .then(r=>r.json()).then(data=>{
    const mico={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
    const el=document.getElementById('sharedVaultsList');
    if(!el) return;
    if(!data.length){el.innerHTML='<div style="text-align:center;padding:.8rem;font-size:.72rem;color:rgba(255,255,255,.5)">No shared capsules yet</div>';return;}
    el.innerHTML=data.map(v=>`
      <a href="view_vault.php?id=${v.id}" class="rp-vault-item">
        <span class="rp-vault-ico">${mico[v.mood]||'💜'}</span>
        <span class="rp-vault-name">${v.title.replace(/</g,'&lt;')}</span>
        <span class="rp-vault-tag ${v.is_open?'rvt-open':'rvt-locked'}">${v.is_open?'🔓':'🔒'}</span>
      </a>`).join('');
  });
<?php endif;?>

/* vault share modal */
let selectedVid=null;
function openShareModal(){
  document.getElementById('shareModal').classList.add('open');
  selectedVid=null;
  document.getElementById('shareConfirmBtn').disabled=true;
  document.getElementById('vaultPickList').innerHTML='<div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">Loading…</div>';
  fetch('messages.php?get_vaults=1')
    .then(r=>r.json()).then(data=>{
      const mico={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
      if(!data.length){document.getElementById('vaultPickList').innerHTML='<div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">No capsules to share.</div>';return;}
      document.getElementById('vaultPickList').innerHTML=data.map(v=>`
        <div class="vp-item" onclick="selVault(${v.id},this)" style="border-left:3px solid ${v.capsule_color||'#FF6B5B'}">
          <span class="vp-ico">${mico[v.mood]||'💜'}</span>
          <div class="vp-info">
            <div class="vp-title">${v.title.replace(/</g,'&lt;')}</div>
            <div class="vp-meta">Unlocks ${new Date(v.unlock_date).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'})}</div>
          </div>
          <span class="vp-st ${v.is_open?'vps-open':'vps-lock'}">${v.is_open?'🔓 Open':'🔒 Sealed'}</span>
        </div>`).join('');
    });
}
function closeShareModal(){document.getElementById('shareModal').classList.remove('open')}
function selVault(id,el){
  selectedVid=id;
  document.querySelectorAll('.vp-item').forEach(i=>i.classList.remove('sel'));
  el.classList.add('sel');
  document.getElementById('shareConfirmBtn').disabled=false;
}
function shareVault(){
  if(!selectedVid) return;
  const form=document.createElement('form');
  form.method='POST';form.action='../core/vault_logic.php';
  [['action','share'],['vault_id',selectedVid],['friend_username','<?= addslashes($current_friend['username'] ?? '') ?>'],['from','messages']].forEach(([n,v])=>{
    const i=document.createElement('input');i.type='hidden';i.name=n;i.value=v;form.appendChild(i);
  });
  document.body.appendChild(form);form.submit();
}

/* vault bubble countdown ticker */
(function vbTick(){
  document.querySelectorAll('.vb-locked[data-unlock]').forEach(el=>{
    const unlock=parseInt(el.dataset.unlock)*1000;
    const diff=Math.max(0,Math.floor((unlock-Date.now())/1000));
    const cups=el.querySelectorAll('.vb-cu b');
    if(cups.length===4){
      cups[0].textContent=String(Math.floor(diff/86400)).padStart(2,'0');
      cups[1].textContent=String(Math.floor((diff%86400)/3600)).padStart(2,'0');
      cups[2].textContent=String(Math.floor((diff%3600)/60)).padStart(2,'0');
      cups[3].textContent=String(diff%60).padStart(2,'0');
    }
  });
  setTimeout(vbTick,1000);
})();
</script>
</body>
</html>