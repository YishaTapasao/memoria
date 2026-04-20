<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);
$gid      = (int)($_GET['id'] ?? 0);

// ── AJAX: get vaults for share picker ─────────────────────
if (isset($_GET['get_vaults'])) {
    header('Content-Type: application/json');
    $s = $pdo->prepare("SELECT id,title,mood,unlock_date,capsule_color,capsule_design,(unlock_date<=NOW()) AS is_open FROM vaults WHERE user_id=? AND is_archived=0 AND status IN ('sealed','opened') ORDER BY created_at DESC LIMIT 20");
    $s->execute([$uid]); echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}

// ── AJAX: search friends for adding to group ────────────────
if (isset($_GET['search_friends_for_group'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $search_gid = (int)$_GET['gid'];
    if (!$q || !$search_gid) { echo json_encode([]); exit; }
    
    // Find friends who are NOT currently active members of this group
    $s = $pdo->prepare("
        SELECT u.id, u.username, u.avatar_path 
        FROM users u 
        JOIN friendships f ON ((f.user_id=? AND f.friend_id=u.id) OR (f.friend_id=? AND f.user_id=u.id))
        WHERE f.status='accepted' 
          AND u.username LIKE ?
          AND u.id NOT IN (SELECT user_id FROM group_members WHERE group_id=? AND left_at IS NULL)
        LIMIT 5
    ");
    $s->execute([$uid, $uid, '%'.$q.'%', $search_gid]);
    echo json_encode($s->fetchAll(PDO::FETCH_ASSOC)); exit;
}

// ── VAULT BUBBLE HELPER ───────────────────────────────────
function vault_bubble(PDO $pdo, int $vid, string $vtitle): string {
    $s = $pdo->prepare("SELECT id,title,mood,unlock_date,capsule_color,capsule_design,(unlock_date<=NOW()) AS is_open FROM vaults WHERE id=? AND is_archived=0");
    $s->execute([$vid]); $v = $s->fetch(PDO::FETCH_ASSOC);
    $mico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
    if (!$v) return '<div class="vb vb-gone"><span class="vb-label">📤 Shared Vault</span><span class="vb-ico">❌</span><span class="vb-title">'.htmlspecialchars($vtitle).'</span><span class="vb-meta">No longer available</span></div>';
    $ico    = $mico[$v['mood']] ?? '💜';
    $title  = htmlspecialchars($v['title']);
    $color  = htmlspecialchars($v['capsule_color'] ?? '#FF6B5B');
    $unlock_ts = strtotime($v['unlock_date']);
    if ((int)$v['is_open'])
        return '<a href="view_vault.php?id='.(int)$v['id'].'" class="vb vb-open" style="border-top:3px solid '.$color.'"><span class="vb-label" style="color:'.$color.'">📤 Shared Vault</span><span class="vb-ico">'.$ico.'</span><span class="vb-title">'.$title.'</span><span class="vb-meta">🔓 Open · Click to view →</span></a>';
    $diff=max(0,$unlock_ts-time());
    $d=str_pad((int)floor($diff/86400),2,'0',STR_PAD_LEFT);
    $h=str_pad((int)floor(($diff%86400)/3600),2,'0',STR_PAD_LEFT);
    $m=str_pad((int)floor(($diff%3600)/60),2,'0',STR_PAD_LEFT);
    $sec=str_pad((int)($diff%60),2,'0',STR_PAD_LEFT);
    return '<div class="vb vb-locked" data-unlock="'.$unlock_ts.'" style="border-top:3px solid '.$color.'"><span class="vb-label" style="color:'.$color.'">📤 Shared Vault</span><span class="vb-ico">🔒</span><span class="vb-title">'.$title.'</span><div class="vb-cd"><span class="vb-cu"><b>'.$d.'</b><small>D</small></span><span class="vb-cu"><b>'.$h.'</b><small>H</small></span><span class="vb-cu"><b>'.$m.'</b><small>M</small></span><span class="vb-cu"><b>'.$sec.'</b><small>S</small></span></div></div>';
}

// ── MY GROUPS (Dynamically hide cleared chats) ────────────
$myg = $pdo->prepare("
    SELECT gc.id, gc.name, gc.created_by, gc.created_at AS group_created_at, gm.left_at,
    (SELECT COUNT(*) FROM group_members WHERE group_id=gc.id AND left_at IS NULL) AS member_count,
    COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=gc.id AND chat_type='group'), '1970-01-01') AS cleared_time,
    (SELECT gm2.message FROM group_messages gm2 
     WHERE gm2.group_id=gc.id 
       AND gm2.created_at > COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=gc.id AND chat_type='group'), '1970-01-01')
     ORDER BY gm2.created_at DESC LIMIT 1) AS last_msg,
    (SELECT gm3.created_at FROM group_messages gm3
     WHERE gm3.group_id=gc.id 
       AND gm3.created_at > COALESCE((SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=gc.id AND chat_type='group'), '1970-01-01')
     ORDER BY gm3.created_at DESC LIMIT 1) AS last_ts
    FROM group_chats gc 
    JOIN group_members gm ON gm.group_id=gc.id AND gm.user_id=?
    ORDER BY COALESCE(last_ts, gc.created_at) DESC
");
$myg->execute([$uid, $uid, $uid, $uid]); 
$raw_groups = $myg->fetchAll();

$my_groups = [];
foreach ($raw_groups as $g) {
    $cleared_time = $g['cleared_time'];
    $has_msg = !empty($g['last_msg']);
    $recent = $g['group_created_at'] > $cleared_time; // True if never cleared
    
    // Only show if it has new messages, hasn't been cleared, or is currently being viewed
    if ($has_msg || $recent || (int)$g['id'] === $gid) {
        $my_groups[] = $g;
    }
}

// ── SIDEBAR COUNTS ────────────────────────────────────────
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();
$su = $pdo->prepare("SELECT avatar_path FROM users WHERE id=?");
$su->execute([$uid]); $me = $su->fetch();

// ── MY FRIENDS (for create group modal) ──────────────────
$mf = $pdo->prepare("SELECT u.id, u.username FROM users u
    JOIN friendships f ON ((f.user_id=? AND f.friend_id=u.id) OR (f.friend_id=? AND f.user_id=u.id))
    WHERE f.status='accepted' ORDER BY u.username ASC");
$mf->execute([$uid,$uid]); $my_friends = $mf->fetchAll();

// ── IF GROUP SELECTED: load its data ─────────────────────
$group = null; $members = []; $messages = []; $is_creator = false; $has_left = false; $left_at_time = null;
if ($gid) {
    // Check membership and status
    $mem = $pdo->prepare("SELECT left_at FROM group_members WHERE group_id=? AND user_id=?");
    $mem->execute([$gid,$uid]);
    $my_member_data = $mem->fetch();
    
    if (!$my_member_data) { header("Location: group_chat.php"); exit; }
    
    $has_left = $my_member_data['left_at'] !== null;
    $left_at_time = $my_member_data['left_at'];

    $gi = $pdo->prepare("SELECT gc.*, u.username AS creator_name FROM group_chats gc JOIN users u ON gc.created_by=u.id WHERE gc.id=?");
    $gi->execute([$gid]); $group = $gi->fetch();
    if (!$group) { header("Location: group_chat.php"); exit; }

    // Get clear chat timestamp (Soft Delete)
    $cQ = $pdo->prepare("SELECT cleared_at FROM chat_clears WHERE user_id=? AND target_id=? AND chat_type='group'");
    $cQ->execute([$uid, $gid]);
    $cleared_at = $cQ->fetchColumn() ?: '1970-01-01 00:00:00';

    // Fetch Messages: Apply Clear History & Graceful Leave bounds
    $ms_query = "
        SELECT u.id AS sender_id, u.username AS sender_name, u.avatar_path, gm.* FROM group_messages gm 
        LEFT JOIN users u ON gm.sender_id=u.id 
        WHERE gm.group_id=? AND gm.created_at >= ?
    ";
    $params = [$gid, $cleared_at];
    
    // If they left, they can only see messages up to their leave time
    if ($has_left) {
        $ms_query .= " AND gm.created_at <= ?";
        $params[] = $left_at_time;
    }
    
    $ms_query .= " ORDER BY gm.created_at ASC";
    $ms = $pdo->prepare($ms_query);
    $ms->execute($params); 
    $messages = $ms->fetchAll();

    // Fetch members (including those who left, visually distinguished later)
    $mbs = $pdo->prepare("SELECT u.id, u.username, u.avatar_path, u.streak_count, gm.left_at FROM group_members gm JOIN users u ON gm.user_id=u.id WHERE gm.group_id=? ORDER BY gm.joined_at ASC");
    $mbs->execute([$gid]); $members = $mbs->fetchAll();
    $active_members_count = count(array_filter($members, fn($m) => $m['left_at'] === null));

    $is_creator = (int)$group['created_by'] === $uid;
}

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function tlabel(string $dt): string {
    $d=time()-strtotime($dt);
    if($d<60) return 'Just now'; 
    if($d<3600) return floor($d/60).' mins ago';
    if($d<86400) return floor($d/3600).' hrs ago'; 
    return date('M j, g:i A',strtotime($dt));
}
function datesep(string $dt): string {
    $day=date('Y-m-d',strtotime($dt)); $today=date('Y-m-d'); $yest=date('Y-m-d',strtotime('-1 day'));
    if($day===$today) return 'Today'; if($day===$yest) return 'Yesterday';
    return date('M j, Y',strtotime($dt));
}

$toast = '';
if(isset($_GET['msg'])) {
    $msgs = [
        'created' => '✅ Group created!',
        'added' => '✅ Member added!',
        'vault_shared' => '📤 Vault shared!',
        'cleared' => '🧹 Conversation deleted!',
        'unsent' => '🗑️ Message unsent!'
    ];
    $toast = $msgs[$_GET['msg']] ?? '';
}
if(isset($_GET['err']) && $_GET['err'] === 'not_left') $toast = '❌ You must leave the group first!';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $group ? htmlspecialchars($group['name']).' — ' : 'Group Chats — ' ?>Memoria</title>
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

/* ════ ROOT LAYOUT ════ */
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

/* ════ GROUP LIST COLUMN ════ */
.group-col{width:260px;min-width:260px;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;flex-shrink:0;animation:fadeUp .5s .06s var(--easing) both}
.gc-head{display:flex;align-items:center;justify-content:space-between;padding:18px 16px 14px;border-bottom:1px solid rgba(0,0,0,.04);flex-shrink:0}
.gc-head-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt)}
.gc-new-btn{display:flex;align-items:center;gap:.28rem;padding:.35rem .8rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.72rem;font-weight:800;cursor:none;transition:all .25s var(--easing);box-shadow:0 3px 10px rgba(255,107,91,.3)}
.gc-new-btn:hover{background:var(--coral-d);transform:translateY(-1px)}
.group-list{flex:1;overflow-y:auto;padding:.5rem .6rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.group-list::-webkit-scrollbar{width:3px}
.group-list::-webkit-scrollbar-thumb{background:var(--coral-l)}

/* List Item with Delete Icon */
.gl-item{display:flex;align-items:center;gap:.7rem;padding:.75rem .85rem;border-radius:16px;text-decoration:none;transition:all .25s var(--easing);cursor:none;margin-bottom:4px;position:relative;overflow:hidden;}
.gl-item:hover{background:var(--surf)}
.gl-item.active{background:var(--coral-l);border:1px solid rgba(255,107,91,.2)}
.gl-ico{width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;box-shadow:0 3px 10px rgba(255,107,91,.2)}
.gl-info{flex:1;min-width:0; transition:transform 0.2s;}
.gl-name{font-size:.82rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.1rem}
.gl-meta{font-size:.63rem;color:var(--txt3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* Delete Icon on Hover (Only for left groups) */
.gl-item .gl-del {
    position:absolute; right:10px; top:50%; transform:translateY(-50%);
    background:var(--red-l); color:var(--red); border:none; border-radius:50%;
    width:30px; height:30px; display:flex; align-items:center; justify-content:center;
    opacity:0; transition:all 0.2s; z-index:10; cursor:pointer; font-size:0.85rem;
}
.gl-item:hover .gl-del { opacity:1; }
.gl-item .gl-del:hover { background:var(--red); color:#fff; }
.gl-item:hover .gl-info.can-delete { transform:translateX(-35px); }

.gl-empty{text-align:center;padding:2.5rem 1rem;color:var(--txt3)}
.gl-empty-ico{font-size:2.5rem;display:block;margin-bottom:.5rem}
.gl-empty-t{font-size:.82rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem}
.gl-empty-sub{font-size:.72rem;margin-bottom:1rem}

/* ════ CHAT AREA ════ */
.chat-area{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;animation:fadeUp .5s .12s var(--easing) both}

/* no group selected */
.chat-empty{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2rem;text-align:center;color:var(--txt3)}
.chat-empty-ico{font-size:4rem;display:block;margin-bottom:.8rem}
.chat-empty-t{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt2);margin-bottom:.4rem}
.chat-empty-sub{font-size:.78rem;margin-bottom:1.5rem;line-height:1.6}
.btn-new{display:inline-flex;align-items:center;gap:.35rem;padding:.62rem 1.4rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;transition:all .3s var(--easing);box-shadow:0 4px 14px rgba(255,107,91,.3)}
.btn-new:hover{background:var(--coral-d);transform:translateY(-2px)}

/* chat header */
.chat-header{display:flex;align-items:center;gap:.9rem;padding:14px 20px 12px;border-bottom:1px solid rgba(0,0,0,.04);flex-shrink:0}
.ch-ico{width:42px;height:42px;border-radius:14px;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;box-shadow:0 4px 12px rgba(255,107,91,.2)}
.ch-name{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:var(--txt)}
.ch-sub{font-size:.64rem;color:var(--txt3);margin-top:.06rem}
.ch-spacer{flex:1}
.ch-btn{display:inline-flex;align-items:center;gap:.3rem;padding:.38rem .85rem;background:var(--surf);border:1.5px solid var(--bdr);border-radius:100px;font-size:.72rem;font-weight:800;cursor:none;transition:all .25s var(--easing);color:var(--txt2);font-family:'Nunito',sans-serif;text-decoration:none}
.ch-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.ch-btn.share{background:var(--coral);color:#fff;border-color:var(--coral)}
.ch-btn.share:hover{background:var(--coral-d)}
.ch-btn.danger{color:var(--red); border-color:var(--red-l);}
.ch-btn.danger:hover{background:var(--red-l); color:var(--red); border-color:var(--red-l);}

/* messages */
.msg-area{flex:1;overflow-y:auto;padding:16px 20px;display:flex;flex-direction:column;gap:8px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.msg-area::-webkit-scrollbar{width:4px}
.msg-area::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}
.date-sep{text-align:center;margin:.4rem 0}
.date-sep span{font-size:.62rem;color:var(--txt3);background:var(--surf);padding:.18rem .7rem;border-radius:100px;border:1px solid var(--bdr)}
.msg-row{display:flex;align-items:flex-end;gap:.5rem;max-width:72%;animation:fadeUp .2s var(--easing)}
.msg-row.mine{align-self:flex-end;flex-direction:row-reverse}
.msg-row.theirs{align-self:flex-start}
.msg-row.system{align-self:center;max-width:100%}
.msg-av{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.msg-av img{width:100%;height:100%;object-fit:cover}
.msg-col{display:flex;flex-direction:column;max-width:100%}
.msg-sender{font-size:.62rem;font-weight:800;color:var(--coral);margin-bottom:.15rem}
.msg-row.mine .msg-sender{display:none}
.msg-bubble{padding:.6rem .9rem;border-radius:18px;font-size:.82rem;line-height:1.55;word-break:break-word}
.msg-row.mine .msg-bubble{background:var(--coral);color:#fff;border-radius:18px 18px 4px 18px}
.msg-row.theirs .msg-bubble{background:var(--surf);border:1px solid var(--bdr);border-radius:18px 18px 18px 4px;color:var(--txt)}
.msg-row.system .msg-bubble{background:var(--surf);border:1px solid var(--bdr);border-radius:12px;color:var(--txt3);font-size:.72rem;font-style:italic;text-align:center;padding:.4rem .9rem}

/* Message Metadata & Unsend Button */
.msg-meta{display:flex;align-items:center;gap:8px;margin-top:3px;}
.msg-row.mine .msg-meta{justify-content:flex-end;}
.msg-row.theirs .msg-meta{justify-content:flex-start;}
.msg-time{font-size:.58rem;color:var(--txt3);}
.btn-unsend{background:none;border:none;color:var(--red);font-size:.65rem;cursor:none;font-weight:800;font-family:'Nunito',sans-serif;opacity:0;transition:opacity .2s;display:inline-flex;align-items:center;gap:3px;padding:0;}
.msg-row:hover .btn-unsend{opacity:0.6;}
.btn-unsend:hover{opacity:1 !important;text-decoration:underline;}

/* vault bubble */
.vb{background:var(--coral-l);border:1.5px solid rgba(255,107,91,.25);border-radius:14px;padding:.8rem 1rem;max-width:220px;display:flex;flex-direction:column;gap:.2rem;text-decoration:none;border-top:3px solid var(--coral)}
.vb-open:hover{border-color:var(--coral);transform:translateY(-2px);box-shadow:0 4px 14px rgba(255,107,91,.15)}
.vb-locked{background:var(--surf);border-color:var(--bdr);opacity:.8}
.vb-gone{background:var(--surf);border-color:var(--bdr);opacity:.55}
.vb-label{font-size:.58rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--coral)}
.vb-ico{font-size:1.4rem}
.vb-title{font-family:'Sora',sans-serif;font-size:.82rem;font-weight:800;color:var(--txt)}
.vb-meta{font-size:.66rem;color:var(--txt2)}
.vb-cd{display:flex;gap:4px;margin-top:5px}
.vb-cu{background:rgba(0,0,0,.06);border-radius:6px;padding:2px 5px;text-align:center;min-width:28px}
.vb-cu b{font-family:'Sora',sans-serif;font-size:.72rem;font-weight:800;color:var(--txt);display:block;line-height:1}
.vb-cu small{font-size:.48rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.05em}

/* input area */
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

/* ════ MEMBERS PANEL ════ */
.members-panel{width:220px;min-width:220px;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;flex-shrink:0;animation:fadeUp .5s .18s var(--easing) both;transition:width .35s var(--easing),min-width .35s var(--easing)}
.members-panel.mini{width:48px;min-width:48px}
.members-panel.mini .mp-body-wrap,.members-panel.mini .mp-sub,.members-panel.mini .mp-foot{display:none}
.members-panel.mini .mp-head{padding:14px 0;justify-content:center}
.members-panel.mini .mp-title{display:none}
.mp-head{padding:14px 16px;border-bottom:1px solid rgba(0,0,0,.04);flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:.5rem}
.mp-head-left{min-width:0}
.mp-title{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--txt);display:block}
.mp-sub{font-size:.64rem;color:var(--txt3)}
.mp-toggle{width:28px;height:28px;border-radius:9px;background:var(--surf);border:1.5px solid var(--bdr);display:flex;align-items:center;justify-content:center;font-size:.75rem;cursor:none;transition:all .25s var(--easing);color:var(--txt2);flex-shrink:0}
.mp-toggle:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.mp-list{flex:1;overflow-y:auto;padding:.6rem .8rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mp-member{display:flex;align-items:center;gap:.6rem;padding:.55rem .5rem;border-radius:12px;transition:background .2s;text-decoration:none;cursor:none}
.mp-member:hover{background:var(--surf)}
.mp-member.left{opacity: 0.5; filter: grayscale(100%);}
.mp-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.64rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.mp-av img{width:100%;height:100%;object-fit:cover}
.mp-name{font-size:.78rem;font-weight:700;color:var(--txt);flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mp-crown{font-size:.72rem;flex-shrink:0}
.mp-foot{padding:.75rem;border-top:1px solid var(--bdr);flex-shrink:0; position:relative;}
.mp-add-input{width:100%;padding:.5rem .75rem;background:var(--surf);border:1.5px solid transparent;border-radius:12px;color:var(--txt);font-family:'Nunito',sans-serif;font-size:.78rem;outline:none;margin-bottom:.45rem;transition:all .25s var(--easing)}
.mp-add-input:focus{border-color:var(--coral);background:var(--white)}
.mp-add-input::placeholder{color:var(--txt3)}

/* auto-suggest dropdown for members */
.mp-search-drop{position:absolute; bottom:calc(100% - 10px); left:10px; right:10px; background:var(--white); border-radius:12px; box-shadow:0 10px 30px rgba(0,0,0,.15); border:1px solid var(--bdr); z-index:200; overflow:hidden; display:none;}
.mp-search-drop.show{display:block; animation:popIn .2s var(--easing)}
.mp-sd-item{display:flex; align-items:center; gap:.5rem; padding:.6rem .8rem; transition:background .2s; cursor:pointer; border-bottom:1px solid var(--surf);}
.mp-sd-item:hover{background:var(--surf)}
.mp-sd-av{width:24px; height:24px; border-radius:50%; background:var(--coral); color:#fff; display:flex; align-items:center; justify-content:center; font-size:.5rem; font-weight:800; flex-shrink:0;}
.mp-sd-name{font-size:.75rem; font-weight:700; color:var(--txt);}

.mp-leave{width:100%;padding:.38rem;background:var(--red-l);border:1px solid rgba(226,75,74,.2);border-radius:100px;color:var(--red);font-family:'Nunito',sans-serif;font-size:.72rem;font-weight:800;cursor:none;transition:all .25s;margin-top:.4rem;text-decoration:none;display:block;text-align:center}
.mp-leave:hover{background:var(--red);color:#fff}

/* ════ CREATE GROUP MODAL ════ */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.28);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .25s;backdrop-filter:blur(6px)}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:26px;padding:1.8rem;max-width:420px;width:92%;transform:scale(.94);transition:transform .25s var(--easing);box-shadow:0 28px 60px rgba(0,0,0,.14)}
.modal-bg.open .modal{transform:scale(1)}
.modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem}
.modal-title{font-family:'Sora',sans-serif;font-size:.92rem;font-weight:800;color:var(--txt)}
.modal-close{width:30px;height:30px;border-radius:9px;background:var(--surf);border:none;cursor:none;font-size:.85rem;display:flex;align-items:center;justify-content:center;color:var(--txt2);transition:all .22s}
.modal-close:hover{background:var(--coral-l);color:var(--coral)}
.fg{margin-bottom:.9rem}
.fgl{font-size:.65rem;font-weight:800;color:var(--txt2);letter-spacing:.12em;text-transform:uppercase;display:block;margin-bottom:.35rem}
.fgi{width:100%;padding:.65rem 1rem;background:var(--surf);border:1.5px solid transparent;border-radius:13px;color:var(--txt);font-family:'Nunito',sans-serif;font-size:.86rem;font-weight:600;outline:none;transition:all .25s var(--easing)}
.fgi:focus{border-color:var(--coral);background:var(--white);box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.fgi::placeholder{color:var(--txt3)}
.friend-checkboxes{display:flex;flex-direction:column;gap:.4rem;max-height:180px;overflow-y:auto;padding:.4rem;background:var(--surf);border-radius:13px;margin-bottom:.9rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.friend-cb-row{display:flex;align-items:center;gap:.65rem;padding:.45rem .55rem;border-radius:10px;cursor:none;transition:background .2s}
.friend-cb-row:hover{background:var(--coral-l)}
.friend-cb-row input[type=checkbox]{accent-color:var(--coral);width:15px;height:15px;cursor:none}
.friend-cb-name{font-size:.8rem;font-weight:700;color:var(--txt)}
.btn-create{width:100%;padding:.65rem;background:var(--coral);border:none;border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.82rem;font-weight:800;cursor:none;transition:all .3s var(--easing);box-shadow:0 4px 14px rgba(255,107,91,.3)}
.btn-create:hover{background:var(--coral-d);transform:translateY(-1px)}

/* vault share modal */
.vp-list{display:flex;flex-direction:column;gap:.6rem;max-height:280px;overflow-y:auto;margin-bottom:1rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.vp-item{display:flex;align-items:center;gap:.8rem;padding:.7rem .9rem;border-radius:14px;border:1.5px solid var(--bdr);cursor:none;transition:all .25s var(--easing)}
.vp-item:hover,.vp-item.sel{border-color:var(--coral);background:var(--coral-l)}
.vp-ico{font-size:1.4rem;width:36px;text-align:center;flex-shrink:0}
.vp-info{flex:1;min-width:0}
.vp-title{font-size:.82rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vp-meta{font-size:.66rem;color:var(--txt3)}
.vp-status{font-size:.62rem;font-weight:800;padding:.14rem .48rem;border-radius:100px;flex-shrink:0}
.vps-open{background:var(--teal-l);color:var(--teal)}
.vps-locked{background:var(--surf);color:var(--txt3)}
.modal-btns{display:flex;gap:.5rem;justify-content:flex-end}
.mbt{padding:.5rem 1.2rem;border-radius:100px;font-size:.78rem;font-weight:800;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .22s}
.mbt-ok{background:var(--coral);color:#fff}
.mbt-ok:hover{background:var(--coral-d)}
.mbt-ok:disabled{opacity:.4;pointer-events:none}
.mbt-c{background:var(--surf);color:var(--txt2);border:1px solid var(--bdr)}

/* toast */
.toast{position:fixed;bottom:1.5rem;right:1.5rem;padding:.65rem 1.2rem;border-radius:14px;font-size:.8rem;font-weight:800;z-index:9999;background:var(--teal-l);border:1px solid rgba(29,158,117,.25);color:var(--teal);display:none;align-items:center;gap:.4rem;box-shadow:0 8px 24px rgba(0,0,0,.1)}
.toast.error{background:var(--red-l);border:1px solid rgba(226,75,74,.25);color:var(--red);}
.toast.show{display:flex;animation:fadeUp .3s var(--easing)}

@keyframes popIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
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
    <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count):?><span class="ls-ibadge"><?=$msg_count?></span><?php endif;?></a>
    <a href="notifications.php"           class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count):?><span class="ls-ibadge"><?=$notif_count?></span><?php endif;?></a>
    <a href="group_chat.php"              class="ls-icon on" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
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

<div class="group-col">
  <div class="gc-head">
    <span class="gc-head-title">🫂 Group Chats</span>
    <button class="gc-new-btn" onclick="openCreateModal()">＋ New</button>
  </div>
  <div class="group-list">
    <?php if($my_groups): foreach($my_groups as $g):?>
    <a href="group_chat.php?id=<?=$g['id']?>" class="gl-item <?=(int)$g['id']===$gid?'active':''?>">
      <div class="gl-ico">👥</div>
      <div class="gl-info <?= ($g['left_at'] !== null) ? 'can-delete' : '' ?>">
        <div class="gl-name"><?=htmlspecialchars($g['name'])?></div>
        <div class="gl-meta"><?=$g['member_count']?> members<?=!empty($g['last_msg'])?' · '.mb_substr($g['last_msg'],0,22).'…':''?></div>
      </div>
      
      <?php if($g['left_at'] !== null): ?>
        <button class="gl-del" onclick="deleteChatFromList(event, <?=$g['id']?>)" title="Delete Group Chat">🗑️</button>
      <?php endif; ?>
      
    </a>
    <?php endforeach; else:?>
    <div class="gl-empty">
      <span class="gl-empty-ico">💬</span>
      <div class="gl-empty-t">No active groups</div>
      <div class="gl-empty-sub">Create one to start chatting with friends!</div>
      <button class="gc-new-btn" onclick="openCreateModal()">＋ Create Group</button>
    </div>
    <?php endif;?>
  </div>
</div>

<div class="chat-area">
  <?php if(!$gid || !$group):?>
  <div class="chat-empty">
    <span class="chat-empty-ico">💬</span>
    <div class="chat-empty-t">Select a group to start chatting</div>
    <div class="chat-empty-sub">Pick a group from the list, or create<br>a new one with your friends.</div>
    <button class="btn-new" onclick="openCreateModal()">➕ Create New Group</button>
  </div>

  <?php else:?>
  <div class="chat-header">
    <div class="ch-ico">👥</div>
    <div>
      <div class="ch-name"><?=htmlspecialchars($group['name'])?></div>
      <div class="ch-sub"><?=$active_members_count?> members · Created by @<?=htmlspecialchars(explode('@',$group['creator_name'])[0])?></div>
    </div>
    <div class="ch-spacer"></div>
    
    <?php if ($has_left): ?>
        <form action="../core/group_logic.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this conversation entirely from your list?');">
            <input type="hidden" name="action" value="clear_chat">
            <input type="hidden" name="group_id" value="<?=$gid?>">
            <button type="submit" class="ch-btn danger" style="margin-right: 8px;">🗑️ Delete Chat</button>
        </form>
    <?php else: ?>
        <button class="ch-btn share" onclick="openShareModal()">📤 Share Vault</button>
    <?php endif; ?>
  </div>

  <div class="msg-area" id="msgArea">
    <?php $last_day=''; foreach($messages as $m):
      $day = date('Y-m-d', strtotime($m['created_at']));
      if ($day !== $last_day): $last_day=$day;?>
      <div class="date-sep"><span><?=datesep($m['created_at'])?></span></div>
      <?php endif;
      $is_mine = (int)$m['sender_id'] === $uid;
      $is_sys  = (int)$m['sender_id'] === 0;
      
      // Parse vault share message
      if (!$is_sys && preg_match('/^📤 VAULT_SHARE:(\d+):(.+)$/', $m['message'], $mt)):
    ?>
    <div class="msg-row <?=$is_mine?'mine':'theirs'?>">
      <?php if(!$is_mine):?>
      <div class="msg-av"><?php if(!empty($m['avatar_path'])):?><img src="../../<?=htmlspecialchars($m['avatar_path'])?>" alt=""><?php else:?><?=ini($m['sender_name'])?><?php endif;?></div>
      <?php endif;?>
      <div class="msg-col">
        <?php if(!$is_mine):?><span class="msg-sender">@<?=htmlspecialchars(explode('@',$m['sender_name'])[0])?></span><?php endif;?>
        <?= vault_bubble($pdo, (int)$mt[1], $mt[2]) ?>
        <div class="msg-meta">
            <?php if($is_mine && !$has_left): ?>
                <button type="button" class="btn-unsend" onclick="unsendMessage(<?=$m['id']?>)">🗑️ Unsend</button>
            <?php endif; ?>
            <span class="msg-time"><?=tlabel($m['created_at'])?></span>
        </div>
      </div>
    </div>
    <?php elseif($is_sys):?>
    <div class="msg-row system"><div class="msg-col"><div class="msg-bubble"><?=htmlspecialchars($m['message'])?></div></div></div>
    <?php else:?>
    <div class="msg-row <?=$is_mine?'mine':'theirs'?>">
      <?php if(!$is_mine):?>
      <div class="msg-av"><?php if(!empty($m['avatar_path'])):?><img src="../../<?=htmlspecialchars($m['avatar_path'])?>" alt=""><?php else:?><?=ini($m['sender_name'])?><?php endif;?></div>
      <?php endif;?>
      <div class="msg-col">
        <?php if(!$is_mine):?><span class="msg-sender">@<?=htmlspecialchars(explode('@',$m['sender_name'])[0])?></span><?php endif;?>
        <div class="msg-bubble"><?=nl2br(htmlspecialchars($m['message']))?></div>
        <div class="msg-meta">
            <?php if($is_mine && !$has_left): ?>
                <button type="button" class="btn-unsend" onclick="unsendMessage(<?=$m['id']?>)">🗑️ Unsend</button>
            <?php endif; ?>
            <span class="msg-time"><?=tlabel($m['created_at'])?></span>
        </div>
      </div>
    </div>
    <?php endif; endforeach;?>
    <?php if(!$messages):?>
    <div style="text-align:center;padding:3rem;color:var(--txt3);font-size:.8rem">No messages yet. Say hello! 👋</div>
    <?php endif;?>
  </div>

  <div class="input-area">
    <?php if ($has_left): ?>
        <div style="text-align:center; color:var(--txt3); padding:1rem; font-size:.85rem; font-weight:700; background:var(--surf); border-radius:16px;">
            You left this group on <?= date('M j, Y', strtotime($left_at_time)) ?>. You can no longer send messages.
        </div>
    <?php else: ?>
        <form action="../core/group_logic.php" method="POST" id="msgForm">
        <input type="hidden" name="action" value="send_message">
        <input type="hidden" name="group_id" value="<?=$gid?>">
        <div class="input-row">
            <div class="input-wrap">
            <textarea name="message" id="msgInput" class="msg-input" placeholder="Send a message…" rows="1"></textarea>
            
            <button type="button" id="emojiBtn" class="emoji-btn">😀</button>
            <div id="emojiPicker" class="emoji-picker"></div>
            
            </div>
            <button type="submit" class="send-btn">➤</button>
        </div>
        </form>
    <?php endif; ?>
  </div>
  <?php endif;?>
</div>

<?php if($gid && $group):?>
<div class="members-panel" id="membersPanel">
  <div class="mp-head">
    <div class="mp-head-left">
      <span class="mp-title">Members</span>
      <span class="mp-sub"><?=$active_members_count?> Active</span>
    </div>
    <button class="mp-toggle" id="mpToggleBtn" onclick="toggleMembers()" title="Minimize members panel">◀</button>
  </div>
  <div class="mp-body-wrap" style="display:flex;flex-direction:column;flex:1;overflow:hidden">
  <div class="mp-list">
    <?php foreach($members as $m): $member_left = $m['left_at'] !== null;?>
    <a href="user_profile.php?id=<?=$m['id']?>" class="mp-member <?= $member_left ? 'left' : '' ?>" <?= $member_left ? 'title="Left the group"' : '' ?>>
      <div class="mp-av"><?php if(!empty($m['avatar_path'])):?><img src="../../<?=htmlspecialchars($m['avatar_path'])?>" alt=""><?php else:?><?=ini($m['username'])?><?php endif;?></div>
      <span class="mp-name">@<?=htmlspecialchars(explode('@',$m['username'])[0])?> <?= $member_left ? '(left)' : '' ?></span>
      <?php if((int)$group['created_by']===(int)$m['id']):?><span class="mp-crown">👑</span><?php endif;?>
    </a>
    <?php endforeach;?>
  </div>
  
  <?php if(!$has_left): ?>
      <div class="mp-foot">
        <form action="../core/group_logic.php" method="POST" id="mpAddForm">
          <input type="hidden" name="action" value="add_member">
          <input type="hidden" name="group_id" value="<?=$gid?>">
          <input type="hidden" name="username" id="mpAddTarget">
          
          <input type="text" id="mpAddInput" class="mp-add-input" placeholder="Search friends to add…" autocomplete="off">
          
          <div class="mp-search-drop" id="mpSearchDrop"></div>
          
        </form>
        <a href="../core/group_logic.php?action=leave&id=<?=$gid?>" class="mp-leave" onclick="return confirm('Leave this group? You won\'t be able to send new messages.')">Leave Group</a>
      </div>
  <?php endif; ?>
  </div></div><?php endif;?>

</div><div class="modal-bg" id="createModal" onclick="if(event.target===this)closeCreateModal()">
  <div class="modal">
    <div class="modal-head">
      <span class="modal-title">💬 Create New Group</span>
      <button class="modal-close" onclick="closeCreateModal()">✕</button>
    </div>
    <form action="../core/group_logic.php" method="POST" id="createForm">
      <input type="hidden" name="action" value="create_group">
      <input type="hidden" name="member_ids" id="memberIds">
      <div class="fg">
        <label class="fgl">Group Name</label>
        <input type="text" name="name" class="fgi" placeholder="e.g. Vault Crew, Memory Squad…" required maxlength="80">
      </div>
      <div class="fg">
        <label class="fgl">Add Friends</label>
        <?php if($my_friends):?>
        <div class="friend-checkboxes" id="friendCbs">
          <?php foreach($my_friends as $f):?>
          <label class="friend-cb-row">
            <input type="checkbox" class="member-cb" value="<?=$f['id']?>">
            <span class="friend-cb-name">@<?=htmlspecialchars(explode('@',$f['username'])[0])?></span>
          </label>
          <?php endforeach;?>
        </div>
        <?php else:?>
        <div style="font-size:.76rem;color:var(--txt3);padding:.7rem;background:var(--surf);border-radius:13px">Add friends first to create a group chat.</div>
        <?php endif;?>
      </div>
      <button type="submit" class="btn-create" onclick="collectMembers()">🚀 Create Group</button>
    </form>
  </div>
</div>

<div class="modal-bg" id="shareModal" onclick="if(event.target===this)closeShareModal()">
  <div class="modal">
    <div class="modal-head">
      <span class="modal-title">📤 Share a Vault</span>
      <button class="modal-close" onclick="closeShareModal()">✕</button>
    </div>
    <div class="vp-list" id="vaultPickList"><div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">Loading vaults…</div></div>
    <div class="modal-btns">
      <button class="mbt mbt-c" onclick="closeShareModal()">Cancel</button>
      <button class="mbt mbt-ok" id="shareConfirmBtn" disabled onclick="shareVault()">📤 Share</button>
    </div>
  </div>
</div>

<?php if($toast):?>
<div class="toast show <?= isset($_GET['err']) ? 'error' : '' ?>" id="toast"><?=$toast?></div>
<?php endif;?>

<script>
/* cursor */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.gl-item,.mp-member,.vp-item,.friend-cb-row').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px'});
});

/* sidebar */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰'}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* auto scroll to bottom on load */
const msgArea = document.getElementById('msgArea');
if(msgArea) {
    msgArea.style.scrollBehavior = 'smooth';
    msgArea.scrollTop = msgArea.scrollHeight;
}

/* auto-resize textarea */
const msgInput = document.getElementById('msgInput');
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
}

function addEmoji(emoji) {
    if (msgInput) {
        msgInput.value += emoji;
        msgInput.focus();
    }
    emojiPicker.style.display = 'none';
}

/* auto-suggest friends for adding to group */
const mpAddInput = document.getElementById('mpAddInput');
const mpSearchDrop = document.getElementById('mpSearchDrop');
let mpSearchTimer;

if (mpAddInput && mpSearchDrop) {
    mpAddInput.addEventListener('input', function() {
        clearTimeout(mpSearchTimer);
        const q = this.value.trim();
        if (!q) { mpSearchDrop.classList.remove('show'); return; }
        
        mpSearchTimer = setTimeout(() => {
            fetch(`group_chat.php?search_friends_for_group=1&gid=<?=$gid?>&q=${encodeURIComponent(q)}`)
                .then(r => r.json()).then(data => {
                    if (!data.length) { 
                        mpSearchDrop.innerHTML = '<div style="padding:.8rem; text-align:center; color:var(--txt3); font-size:.7rem;">No friends found.</div>';
                    } else {
                        mpSearchDrop.innerHTML = data.map(u => {
                            const ini = u.username.substring(0,2).toUpperCase();
                            return `<div class="mp-sd-item" onclick="submitAddMember('${u.username}')">
                                <div class="mp-sd-av">${ini}</div>
                                <div class="mp-sd-name">@${u.username}</div>
                            </div>`;
                        }).join('');
                    }
                    mpSearchDrop.classList.add('show');
                });
        }, 300);
    });

    // Close dropdown if clicking outside
    document.addEventListener('click', e => {
        if (!e.target.closest('.mp-foot')) {
            mpSearchDrop.classList.remove('show');
            if (emojiPicker && !e.target.closest('.input-wrap')) emojiPicker.style.display = 'none';
        }
    });
}

function submitAddMember(username) {
    document.getElementById('mpAddTarget').value = username;
    document.getElementById('mpAddForm').submit();
}

/* unsend specific message */
function unsendMessage(msgId) {
    if(!confirm('Unsend this message? It will be permanently removed for everyone in the group.')) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '../core/group_logic.php';
    form.innerHTML = `<input type="hidden" name="action" value="unsend_message"><input type="hidden" name="group_id" value="<?=$gid?>"><input type="hidden" name="message_id" value="${msgId}">`;
    document.body.appendChild(form);
    form.submit();
}

/* delete chat from list */
function deleteChatFromList(e, groupId) {
    e.preventDefault(); 
    e.stopPropagation();
    if(!confirm('Delete this entire group conversation from your list?')) return;
    
    const form = document.createElement('form');
    form.method = 'POST'; 
    form.action = '../core/group_logic.php';
    form.innerHTML = `<input type="hidden" name="action" value="clear_chat"><input type="hidden" name="group_id" value="${groupId}">`;
    document.body.appendChild(form);
    form.submit();
}

/* create group modal */
function openCreateModal(){document.getElementById('createModal').classList.add('open')}
function closeCreateModal(){document.getElementById('createModal').classList.remove('open')}
function collectMembers(){
  const ids=[...document.querySelectorAll('.member-cb:checked')].map(c=>c.value).join(',');
  document.getElementById('memberIds').value=ids;
}

/* vault share modal */
let selectedVaultId=null;
function openShareModal(){
  document.getElementById('shareModal').classList.add('open');
  selectedVaultId=null;
  document.getElementById('shareConfirmBtn').disabled=true;
  document.getElementById('vaultPickList').innerHTML='<div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">Loading…</div>';
  fetch('group_chat.php?id=<?=$gid?>&get_vaults=1')
    .then(r=>r.json()).then(data=>{
      const mico={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
      if(!data.length){document.getElementById('vaultPickList').innerHTML='<div style="text-align:center;padding:1.5rem;color:var(--txt3);font-size:.8rem">No vaults to share.</div>';return;}
      document.getElementById('vaultPickList').innerHTML=data.map(v=>`
        <div class="vp-item" onclick="selectVault(${v.id},this)" style="border-left:3px solid ${v.capsule_color||'#FF6B5B'}">
          <span class="vp-ico">${mico[v.mood]||'💜'}</span>
          <div class="vp-info">
            <div class="vp-title">${v.title.replace(/</g,'&lt;')}</div>
            <div class="vp-meta">Unlocks ${new Date(v.unlock_date).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'})}</div>
          </div>
          <span class="vp-status ${v.is_open?'vps-open':'vps-locked'}">${v.is_open?'🔓 Open':'🔒 Sealed'}</span>
        </div>`).join('');
    });
}
function closeShareModal(){document.getElementById('shareModal').classList.remove('open')}
function selectVault(id,el){
  selectedVaultId=id;
  document.querySelectorAll('.vp-item').forEach(i=>i.classList.remove('sel'));
  el.classList.add('sel');
  document.getElementById('shareConfirmBtn').disabled=false;
}
function shareVault(){
  if(!selectedVaultId) return;
  const form=document.createElement('form');
  form.method='POST';form.action='../core/group_logic.php';
  [['action','share_vault'],['group_id','<?=$gid?>'],['vault_id',selectedVaultId]].forEach(([n,v])=>{
    const i=document.createElement('input');i.type='hidden';i.name=n;i.value=v;form.appendChild(i);
  });
  document.body.appendChild(form);form.submit();
}

/* members panel minimize/maximize */
const mpanel = document.getElementById('membersPanel');
const mpBtn  = document.getElementById('mpToggleBtn');
let mpMini   = localStorage.getItem('mp-mini') !== '0'; // default true (mini)
function applyMP() {
  if (!mpanel) return;
  mpanel.classList.toggle('mini', mpMini);
  if (mpBtn) mpBtn.textContent = mpMini ? '▶' : '◀';
  if (mpBtn) mpBtn.title = mpMini ? 'Expand members panel' : 'Minimize members panel';
}
function toggleMembers() { mpMini=!mpMini; localStorage.setItem('mp-mini',mpMini?'1':'0'); applyMP(); }
applyMP();
const toast=document.getElementById('toast');
if(toast) setTimeout(()=>toast.classList.remove('show'),3500);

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