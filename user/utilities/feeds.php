<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── AJAX HANDLERS ──────────────────────────────────────────
$ajax = $_GET['ajax'] ?? '';

if ($ajax === 'toggle_like') {
    header('Content-Type: application/json');
    $vid = (int)($_POST['vault_id'] ?? 0);
    if (!$vid) { echo json_encode(['error'=>'invalid']); exit; }
    // Allow likes on public, own, directly shared, or friends-visibility vaults
    $vs = $pdo->prepare("
        SELECT id FROM vaults WHERE id=? AND unlock_date<=NOW() AND is_archived=0
        AND (
            visibility='public'
            OR user_id=?
            OR EXISTS (SELECT 1 FROM vault_shares WHERE vault_id=vaults.id AND user_id=?)
            OR EXISTS (
                SELECT 1 FROM group_vault_shares gvs
                JOIN group_members gm ON gvs.group_id=gm.group_id
                WHERE gvs.vault_id=vaults.id AND gm.user_id=? AND gm.left_at IS NULL
            )
            OR (visibility='friends' AND EXISTS (
                SELECT 1 FROM friendships
                WHERE status='accepted'
                AND ((user_id=? AND friend_id=vaults.user_id) OR (friend_id=? AND user_id=vaults.user_id))
            ))
        )
    ");
    $vs->execute([$vid, $uid, $uid, $uid, $uid, $uid]);
    if (!$vs->fetch()) { echo json_encode(['error'=>'denied']); exit; }
    $chk = $pdo->prepare("SELECT id FROM vault_likes WHERE vault_id=? AND user_id=?");
    $chk->execute([$vid,$uid]);
    if ($chk->fetch()) {
        $pdo->prepare("DELETE FROM vault_likes WHERE vault_id=? AND user_id=?")->execute([$vid,$uid]);
        $liked = false;
    } else {
        $pdo->prepare("INSERT IGNORE INTO vault_likes (vault_id,user_id) VALUES (?,?)")->execute([$vid,$uid]);
        $liked = true;
    }
    $cs = $pdo->prepare("SELECT COUNT(*) FROM vault_likes WHERE vault_id=?"); $cs->execute([$vid]); $cnt=(int)$cs->fetchColumn();
    echo json_encode(['liked'=>$liked,'count'=>$cnt]); exit;
}

if ($ajax === 'toggle_save') {
    header('Content-Type: application/json');
    $vid = (int)($_POST['vault_id'] ?? 0);
    if (!$vid) { echo json_encode(['error'=>'invalid']); exit; }
    $chk = $pdo->prepare("SELECT id FROM post_saves WHERE vault_id=? AND user_id=?");
    $chk->execute([$vid,$uid]);
    if ($chk->fetch()) {
        $pdo->prepare("DELETE FROM post_saves WHERE vault_id=? AND user_id=?")->execute([$vid,$uid]);
        $saved = false;
    } else {
        $pdo->prepare("INSERT IGNORE INTO post_saves (vault_id,user_id) VALUES (?,?)")->execute([$vid,$uid]);
        $saved = true;
    }
    echo json_encode(['saved'=>$saved]); exit;
}

if ($ajax === 'get_comments') {
    header('Content-Type: application/json');
    $vid = (int)($_GET['vault_id'] ?? 0);
    if (!$vid) { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("SELECT vc.id, vc.comment, vc.created_at, u.username FROM vault_comments vc JOIN users u ON vc.user_id=u.id WHERE vc.vault_id=? ORDER BY vc.created_at ASC");
    $stmt->execute([$vid]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC)); exit;
}

if ($ajax === 'post_comment') {
    header('Content-Type: application/json');
    $vid     = (int)($_POST['vault_id'] ?? 0);
    $comment = mb_substr(trim($_POST['comment'] ?? ''), 0, 500);
    if (!$vid || empty($comment)) { echo json_encode(['error'=>'invalid']); exit; }
    // Allow comments on public, own, directly shared, group shared, or friends-visibility vaults
    $vs = $pdo->prepare("
        SELECT id FROM vaults WHERE id=? AND unlock_date<=NOW() AND is_archived=0
        AND (
            visibility='public'
            OR user_id=?
            OR EXISTS (SELECT 1 FROM vault_shares WHERE vault_id=vaults.id AND user_id=?)
            OR EXISTS (
                SELECT 1 FROM group_vault_shares gvs
                JOIN group_members gm ON gvs.group_id=gm.group_id
                WHERE gvs.vault_id=vaults.id AND gm.user_id=? AND gm.left_at IS NULL
            )
            OR (visibility='friends' AND EXISTS (
                SELECT 1 FROM friendships
                WHERE status='accepted'
                AND ((user_id=? AND friend_id=vaults.user_id) OR (friend_id=? AND user_id=vaults.user_id))
            ))
        )
    ");
    $vs->execute([$vid, $uid, $uid, $uid, $uid, $uid]);
    if (!$vs->fetch()) { echo json_encode(['error'=>'denied']); exit; }
    $pdo->prepare("INSERT INTO vault_comments (vault_id,user_id,comment) VALUES (?,?,?)")->execute([$vid,$uid,$comment]);
    $cnt_s = $pdo->prepare("SELECT COUNT(*) FROM vault_comments WHERE vault_id=?"); $cnt_s->execute([$vid]);
    echo json_encode(['success'=>true,'count'=>(int)$cnt_s->fetchColumn(),'username'=>$_SESSION['username'],'comment'=>$comment,'time'=>'just now']); exit;
}

if ($ajax === 'delete_comment') {
    header('Content-Type: application/json');
    $cid = (int)($_POST['comment_id'] ?? 0);
    if (!$cid) { echo json_encode(['error'=>'invalid']); exit; }
    $pdo->prepare("DELETE FROM vault_comments WHERE id=? AND user_id=?")->execute([$cid,$uid]);
    echo json_encode(['success'=>true]); exit;
}

if ($ajax === 'get_likers') {
    header('Content-Type: application/json');
    $vid = (int)($_GET['vault_id'] ?? 0);
    if (!$vid) { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("SELECT u.id, u.username, u.streak_count FROM vault_likes vl JOIN users u ON vl.user_id=u.id WHERE vl.vault_id=? ORDER BY vl.created_at DESC");
    $stmt->execute([$vid]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC)); exit;
}

// ADDED: Report Vault AJAX Handler
if ($ajax === 'report_vault') {
    header('Content-Type: application/json');
    $vid = (int)($_POST['vault_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'Inappropriate Content');
    if (!$vid) { echo json_encode(['error'=>'invalid']); exit; }
    
    try {
        $pdo->prepare("INSERT INTO reports (vault_id, reporter_id, reason) VALUES (?, ?, ?)")
            ->execute([$vid, $uid, $reason]);
        echo json_encode(['success'=>true]);
    } catch (PDOException $e) {
        // Will fail silently if UNIQUE key constraints exist preventing double reporting
        echo json_encode(['success'=>true, 'msg'=>'already_reported']);
    }
    exit;
}

// ── PAGE DATA ───────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT v.*, u.username AS owner, u.id AS owner_id, u.avatar_path AS owner_avatar,
           u.streak_count AS owner_streak, u.equipped_title AS owner_title,
           u.equipped_border AS owner_border,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count,
           (SELECT COUNT(*) FROM vault_likes WHERE vault_id=v.id) AS like_count,
           (SELECT COUNT(*) FROM vault_comments WHERE vault_id=v.id) AS comment_count,
           (SELECT COUNT(*) FROM vault_likes WHERE vault_id=v.id AND user_id=?) AS viewer_liked,
           (SELECT COUNT(*) FROM post_saves WHERE vault_id=v.id AND user_id=?) AS viewer_saved,
           (SELECT COUNT(*) FROM friendships WHERE status='accepted' AND (
             (user_id=? AND friend_id=u.id) OR (friend_id=? AND user_id=u.id)
           )) AS is_friend
    FROM vaults v JOIN users u ON v.user_id=u.id
    WHERE v.visibility='public' AND v.unlock_date<=NOW() AND v.is_archived=0
    ORDER BY v.unlock_date DESC
");
$stmt->execute([$uid,$uid,$uid,$uid]);
$feeds = $stmt->fetchAll();

// Vaults manually shared with me (for Friends tab)
$shared_stmt = $pdo->prepare("
    SELECT v.*, u.username AS owner, u.id AS owner_id, u.avatar_path AS owner_avatar,
           u.streak_count AS owner_streak, u.equipped_title AS owner_title,
           u.equipped_border AS owner_border,
           (SELECT COUNT(*) FROM vault_files    WHERE vault_id=v.id) AS file_count,
           (SELECT COUNT(*) FROM vault_likes    WHERE vault_id=v.id) AS like_count,
           (SELECT COUNT(*) FROM vault_comments WHERE vault_id=v.id) AS comment_count,
           (SELECT COUNT(*) FROM vault_likes    WHERE vault_id=v.id AND user_id=?) AS viewer_liked,
           (SELECT COUNT(*) FROM post_saves     WHERE vault_id=v.id AND user_id=?) AS viewer_saved,
           1 AS is_friend, 1 AS is_shared_with_me
    FROM vault_shares vs
    JOIN vaults v ON vs.vault_id = v.id AND v.user_id != ?
    JOIN users u  ON v.user_id = u.id
    WHERE vs.user_id = ? AND v.unlock_date <= NOW() AND v.is_archived = 0
    ORDER BY v.unlock_date DESC
");
$shared_stmt->execute([$uid, $uid, $uid, $uid]);
$shared_feeds = $shared_stmt->fetchAll();

// Group-shared vaults
$gshared_stmt = $pdo->prepare("
    SELECT v.*, u.username AS owner, u.id AS owner_id, u.avatar_path AS owner_avatar,
           u.streak_count AS owner_streak, u.equipped_title AS owner_title,
           u.equipped_border AS owner_border,
           (SELECT COUNT(*) FROM vault_files    WHERE vault_id=v.id) AS file_count,
           (SELECT COUNT(*) FROM vault_likes    WHERE vault_id=v.id) AS like_count,
           (SELECT COUNT(*) FROM vault_comments WHERE vault_id=v.id) AS comment_count,
           (SELECT COUNT(*) FROM vault_likes    WHERE vault_id=v.id AND user_id=?) AS viewer_liked,
           (SELECT COUNT(*) FROM post_saves     WHERE vault_id=v.id AND user_id=?) AS viewer_saved,
           1 AS is_friend, 1 AS is_shared_with_me
    FROM group_vault_shares gvs
    JOIN vaults v ON gvs.vault_id = v.id AND v.user_id != ?
    JOIN users u  ON v.user_id = u.id
    JOIN group_members gm ON gvs.group_id = gm.group_id
    WHERE gm.user_id = ? AND gm.left_at IS NULL AND v.unlock_date <= NOW() AND v.is_archived = 0
    ORDER BY v.unlock_date DESC
");
$gshared_stmt->execute([$uid, $uid, $uid, $uid]);
$gshared_feeds = $gshared_stmt->fetchAll();

// Merge and deduplicate
$shared_all = [];
foreach (array_merge($shared_feeds, $gshared_feeds) as $sf) {
    $shared_all[$sf['id']] = $sf;
}
$shared_all = array_values($shared_all);

$total_public = count($feeds);
$week_count   = count(array_filter($feeds, fn($f)=>strtotime($f['unlock_date'])>=strtotime('-7 days')));
$today_count  = count(array_filter($feeds, fn($f)=>date('Y-m-d',strtotime($f['unlock_date']))===date('Y-m-d')));
$unique_users = count(array_unique(array_column($feeds,'owner')));

$mood_counts = []; $author_counts = [];
foreach ($feeds as $f) {
    $mood_counts[$f['mood']]    = ($mood_counts[$f['mood']]    ?? 0) + 1;
    $author_counts[$f['owner']] = ($author_counts[$f['owner']] ?? 0) + 1;
}
arsort($mood_counts); arsort($author_counts);
$top_authors = array_slice($author_counts, 0, 5, true);

$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$uid]);$notif_count=(int)$nc->fetchColumn();
$mc2=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc2->execute([$uid]);$msg_count=(int)$mc2->fetchColumn();

// User info for sidebar avatar + border
$su=$pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");$su->execute([$uid]);$me=$su->fetch();

$mood_ico   = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mood_bg    = ['Happy'=>'#FFF4E0','Sad'=>'#EAF4FF','Excited'=>'#FFE8E4','Nostalgic'=>'#F0EBFF','Hopeful'=>'#E1F5EE','Angry'=>'#FFE8E4'];
$mood_color = ['Happy'=>'#F5A623','Sad'=>'#5B9BD5','Excited'=>'#FF6B5B','Nostalgic'=>'#9B59B6','Hopeful'=>'#1D9E75','Angry'=>'#E24B4A'];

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
    $d=time()-strtotime($dt);
    if($d<60) return 'just now';
    if($d<3600) return floor($d/60).'m ago';
    if($d<86400) return floor($d/3600).'h ago';
    if($d<604800) return floor($d/86400).'d ago';
    return date('M j',strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Global Feed — TimeVaulth</title>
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
.mc-search{position:relative;flex:1;max-width:280px}
.mc-search-ico{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);font-size:.82rem;pointer-events:none;color:var(--txt3)}
.mc-search input{width:100%;padding:.46rem 1rem .46rem 2.2rem;background:var(--surf);border:1.5px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.8rem;outline:none;color:var(--txt);transition:all .3s var(--easing)}
.mc-search input::placeholder{color:var(--txt3)}
.mc-search input:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.mc-filters{display:flex;align-items:center;gap:6px;padding:12px 24px 0;flex-shrink:0;overflow-x:auto;scrollbar-width:none}
.mc-filters::-webkit-scrollbar{display:none}
.ftab{padding:.32rem .88rem;border-radius:100px;font-size:.75rem;font-weight:700;cursor:none;border:1.5px solid var(--bdr);background:var(--white);color:var(--txt2);font-family:'Nunito',sans-serif;transition:all .25s var(--easing);white-space:nowrap;flex-shrink:0}
.ftab:hover{border-color:rgba(255,107,91,.3);color:var(--coral)}
.ftab.on{background:var(--coral);color:#fff;border-color:var(--coral);box-shadow:0 4px 12px rgba(255,107,91,.3)}
.mood-dot{width:8px;height:8px;border-radius:50%;display:inline-block;margin-right:4px;vertical-align:middle}
.mc-feed{flex:1;overflow-y:auto;padding:16px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column;gap:16px;align-items:stretch}
.mc-feed::-webkit-scrollbar{width:4px}
.mc-feed::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* FEED POST CARD */
.post{display:grid;grid-template-columns:200px 1fr;border-radius:22px;overflow:hidden;border:1.5px solid var(--bdr);background:var(--white);box-shadow:0 4px 18px rgba(0,0,0,.045);transition:all .3s var(--easing);animation:fadeUp .45s var(--easing) both;text-decoration:none;color:inherit;position:relative;flex-shrink:0;min-height:0;}
.post:hover{transform:translateY(-4px);box-shadow:0 16px 44px rgba(255,107,91,.13);border-color:rgba(255,107,91,.22)}
.post-img{position:relative;overflow:hidden;background:var(--surf)}
.post-img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .5s var(--easing)}
.post:hover .post-img img{transform:scale(1.06)}
.post-img-ph{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:3.5rem}
.post-mood-badge{position:absolute;top:10px;left:10px;display:inline-flex;align-items:center;gap:.28rem;padding:.22rem .62rem;border-radius:100px;font-size:.65rem;font-weight:800;backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.4)}
.post-body{padding:1.1rem 1.3rem;display:flex;flex-direction:column;min-width:0}
.post-author{display:flex;align-items:center;gap:.65rem;margin-bottom:.7rem}
.post-av-ring{width:38px;height:38px;border-radius:50%;padding:2.5px;flex-shrink:0;background:linear-gradient(135deg,var(--coral),#FF9A8B);}
.post-av-ring.bordered{padding:3px}
.post-av-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.65rem;color:#fff}
.post-av-in img{width:100%;height:100%;object-fit:cover}
.post-author-info{flex:1;min-width:0}
.post-author-name{font-size:.82rem;font-weight:800;color:var(--txt);display:flex;align-items:center;gap:.35rem;flex-wrap:wrap}
.post-author-title{font-size:.62rem;color:var(--coral);font-weight:700}
.post-author-meta{font-size:.64rem;color:var(--txt3);margin-top:.06rem}
.post-friend-badge{display:inline-flex;align-items:center;gap:.2rem;padding:.1rem .45rem;background:var(--teal-l);color:var(--teal);border-radius:100px;font-size:.58rem;font-weight:800;flex-shrink:0}
.post-title{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:var(--txt);margin-bottom:.35rem;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.post-story{font-size:.78rem;color:var(--txt2);line-height:1.6;flex:1;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.post-meta{display:flex;align-items:center;gap:.6rem;margin-top:.7rem;flex-wrap:wrap}
.post-tag{display:inline-flex;align-items:center;gap:.22rem;padding:.16rem .52rem;border-radius:100px;font-size:.62rem;font-weight:700;background:var(--surf);color:var(--txt2)}
.post-actions{display:flex;align-items:center;gap:.4rem;margin-top:.75rem;padding-top:.7rem;border-top:1px solid rgba(0,0,0,.04)}
.pact{display:inline-flex;align-items:center;gap:.28rem;padding:.32rem .75rem;border-radius:100px;font-size:.74rem;font-weight:700;cursor:none;border:1.5px solid var(--bdr);background:transparent;font-family:'Nunito',sans-serif;transition:all .25s var(--easing);color:var(--txt2)}
.pact:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.pact.liked{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.pact.saved{background:var(--gold-l);color:var(--gold);border-color:rgba(245,166,35,.3)}
.pact-view{margin-left:auto;background:var(--coral);color:#fff;border-color:var(--coral);box-shadow:0 3px 10px rgba(255,107,91,.25)}
.pact-view:hover{background:var(--coral-d);transform:translateY(-1px)}
.feed-empty{text-align:center;padding:4rem 2rem;color:var(--txt3)}
.feed-empty-ico{font-size:4rem;display:block;margin-bottom:.8rem}
.feed-empty-t{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt2);margin-bottom:.4rem}
.feed-toolbar{display:flex;align-items:center;gap:6px;padding:10px 24px 0;flex-shrink:0;border-top:1px solid rgba(0,0,0,.04);justify-content:flex-end}
.tool-btn{display:inline-flex;align-items:center;gap:.3rem;padding:.3rem .75rem;border-radius:100px;font-size:.72rem;font-weight:700;border:1.5px solid var(--bdr);background:var(--white);color:var(--txt2);cursor:pointer;font-family:'Nunito',sans-serif;transition:all .22s var(--easing);white-space:nowrap;}
.tool-btn:hover{border-color:rgba(255,107,91,.3);color:var(--coral)}
.tool-btn.on{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.35)}
.saved-empty{display:none;text-align:center;padding:3rem 2rem;color:var(--txt3)}
.saved-empty.show{display:block}

/* mc-user */
.mc-uav-wrap{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s}
.mc-uav-wrap:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.mc-uav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav-inner img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

/* RIGHT CORAL PANEL */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-head{padding:20px 18px 14px;flex-shrink:0}
.rp-head-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:.2rem}
.rp-head-sub{font-size:.7rem;color:rgba(255,255,255,.65);font-weight:600}
.rp-stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:0 16px 16px;flex-shrink:0}
.rp-stat-box{background:rgba(255,255,255,.18);border-radius:16px;padding:.85rem .8rem;border:1px solid rgba(255,255,255,.2);text-align:center;backdrop-filter:blur(4px)}
.rp-stat-val{font-family:'Sora',sans-serif;font-size:1.4rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-lbl{font-size:.55rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.08em;margin-top:.15rem;display:block}
.rp-divider{height:1px;background:rgba(255,255,255,.15);margin:0 16px 14px}
.rp-section-title{font-size:.65rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.65);padding:0 18px 8px;flex-shrink:0}
.rp-mood-list{padding:0 16px 14px;display:flex;flex-direction:column;gap:7px;flex-shrink:0}
.rp-mood-row{display:flex;align-items:center;gap:.6rem}
.rp-mood-label{font-size:.74rem;font-weight:700;color:#fff;width:75px;flex-shrink:0;display:flex;align-items:center;gap:.3rem}
.rp-mood-bar-wrap{flex:1;height:6px;background:rgba(255,255,255,.15);border-radius:100px;overflow:hidden}
.rp-mood-bar{height:100%;border-radius:100px;background:rgba(255,255,255,.8);transition:width .8s var(--easing)}
.rp-mood-count{font-size:.65rem;font-weight:800;color:rgba(255,255,255,.75);flex-shrink:0;width:20px;text-align:right}
.rp-authors{padding:0 16px 14px;display:flex;flex-direction:column;gap:8px;flex-shrink:0}
.rp-author-row{display:flex;align-items:center;gap:.65rem;padding:.55rem .75rem;background:rgba(255,255,255,.15);border-radius:14px;border:1px solid rgba(255,255,255,.18);text-decoration:none;transition:all .25s var(--easing);cursor:none}
.rp-author-row:hover{background:rgba(255,255,255,.25);transform:translateX(3px)}
.rp-author-av{width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.62rem;color:#fff;flex-shrink:0;overflow:hidden}
.rp-author-av img{width:100%;height:100%;object-fit:cover}
.rp-author-name{font-size:.76rem;font-weight:800;color:#fff;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rp-author-count{font-size:.65rem;font-weight:700;color:rgba(255,255,255,.65)}
.rp-cta{padding:0 16px 18px;margin-top:auto;flex-shrink:0}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12);margin-bottom:8px}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.18)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}

/* COMMENT DRAWER */
.drawer-bg{position:fixed;inset:0;background:rgba(0,0,0,.25);z-index:400;opacity:0;pointer-events:none;transition:opacity .3s;backdrop-filter:blur(4px)}
.drawer-bg.open{opacity:1;pointer-events:all}
.drawer{position:fixed;right:0;top:0;height:100vh;width:380px;background:var(--white);box-shadow:-20px 0 60px rgba(0,0,0,.12);z-index:401;display:flex;flex-direction:column;transform:translateX(100%);transition:transform .35s var(--easing)}
.drawer-bg.open .drawer{transform:translateX(0)}
.drawer-head{display:flex;align-items:center;gap:.75rem;padding:1.2rem 1.4rem;border-bottom:1px solid var(--bdr);flex-shrink:0}
.drawer-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt);flex:1}
.drawer-close{width:32px;height:32px;border-radius:10px;background:var(--surf);border:none;display:flex;align-items:center;justify-content:center;cursor:none;font-size:.85rem;transition:all .22s;color:var(--txt2)}
.drawer-close:hover{background:var(--coral-l);color:var(--coral)}
.drawer-list{flex:1;overflow-y:auto;padding:1rem 1.4rem;display:flex;flex-direction:column;gap:.75rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.drawer-list::-webkit-scrollbar{width:3px}
.drawer-list::-webkit-scrollbar-thumb{background:var(--coral-l)}
.c-item{display:flex;gap:.65rem}
.c-av{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.6rem;color:#fff;flex-shrink:0;overflow:hidden}
.c-av img{width:100%;height:100%;object-fit:cover}
.c-bubble{flex:1;background:var(--surf);border-radius:0 14px 14px 14px;padding:.55rem .75rem;min-width:0}
.c-name{font-size:.72rem;font-weight:800;color:var(--coral);margin-bottom:.15rem}
.c-text{font-size:.78rem;color:var(--txt);line-height:1.5}
.c-time{font-size:.6rem;color:var(--txt3);margin-top:.18rem}
.c-del{background:none;border:none;color:var(--txt3);font-size:.7rem;cursor:none;padding:0 .3rem;transition:color .2s}
.c-del:hover{color:var(--red)}
.drawer-input{padding:1rem 1.4rem;border-top:1px solid var(--bdr);flex-shrink:0;display:flex;gap:.6rem;align-items:flex-end}
.drawer-input textarea{flex:1;padding:.65rem .9rem;background:var(--surf);border:1.5px solid transparent;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.82rem;resize:none;outline:none;color:var(--txt);transition:all .25s var(--easing);min-height:42px;max-height:100px}
.drawer-input textarea:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.drawer-send{width:38px;height:38px;border-radius:12px;background:var(--coral);border:none;display:flex;align-items:center;justify-content:center;font-size:1rem;cursor:none;transition:all .25s var(--easing);color:#fff;flex-shrink:0}
.drawer-send:hover{background:var(--coral-d);transform:scale(1.08)}

/* LIKERS MODAL */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.28);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .25s;backdrop-filter:blur(6px)}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:24px;padding:1.5rem 1.6rem;max-width:340px;width:90%;max-height:70vh;display:flex;flex-direction:column;box-shadow:0 28px 60px rgba(0,0,0,.15);transform:scale(.94);transition:transform .25s var(--easing)}
.modal-bg.open .modal{transform:scale(1)}
.modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem}
.modal-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt)}
.modal-list{overflow-y:auto;display:flex;flex-direction:column;gap:.6rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.liker-row{display:flex;align-items:center;gap:.65rem;padding:.45rem .6rem;border-radius:12px;transition:background .2s;text-decoration:none}
.liker-row:hover{background:var(--surf)}
.liker-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;flex-shrink:0}
.liker-name{font-size:.8rem;font-weight:700;color:var(--txt);flex:1}
.liker-streak{font-size:.64rem;color:var(--txt3)}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:900px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}.post{grid-template-columns:1fr}}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
    <span class="ls-brand">TimeVaulth</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"            class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"               class="ls-icon" data-t="My Vaults">🛡️<span class="ls-lbl">My Vaults</span></a>
    <a href="vault_form.php"              class="ls-icon" data-t="Seal Vault">➕<span class="ls-lbl">Seal Vault</span></a>
    <a href="feeds.php"                   class="ls-icon on" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"                 class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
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

<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">🌍 Global Feed</div>
    <div class="mc-search">
      <span class="mc-search-ico">🔍</span>
      <input type="text" id="feedSearch" placeholder="Search vaults, moods…" autocomplete="off">
    </div>
    <div class="mc-spacer"></div>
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
    <button class="ftab on" onclick="setFilter('all',this)">✨ All</button>
    <button class="ftab" onclick="setFilter('friends',this)">👥 Shared With Me</button>
    <?php foreach(array_keys($mood_counts) as $m): $mc_=$mood_counts[$m]; if(!$mc_) continue; $col=$mood_color[$m]??'#999';?>
    <button class="ftab" onclick="setFilter('mood-<?=strtolower($m)?>', this)">
      <span class="mood-dot" style="background:<?=$col?>"></span><?=$m?> (<?=$mc_?>)
    </button>
    <?php endforeach;?>
  </div>

  <div class="feed-toolbar">
    <button class="tool-btn" id="savedBtn" onclick="toggleSavedOnly(this)">📌 Saved</button>
  </div>

  <div class="mc-feed" id="feedList">
    <?php if($feeds): foreach($feeds as $i=>$f):
      $mico = $mood_ico[$f['mood']] ?? '💜';
      $mbg  = $mood_bg[$f['mood']] ?? '#FFE8E4';
      $mcol = $mood_color[$f['mood']] ?? '#FF6B5B';
      $brd  = $border_css[$f['owner_border'] ?? 'border-none'] ?? $border_css['border-none'];
      $ph_colors = ['#FFE8D6,#FFCBB8','#D6F0E0,#A8DFB8','#FFF3CC,#FFE080','#E8DFFF,#C8B8FF','#D6EEFF,#A8CFFF'];
      $ph_bg = $ph_colors[$i % count($ph_colors)];
    ?>
    <div class="post"
         data-mood="mood-<?=strtolower($f['mood'])?>"
         data-friend="<?=$f['is_friend']?'1':'0'?>"
         data-saved="<?=$f['viewer_saved']?'1':'0'?>"
         data-search="<?=htmlspecialchars(strtolower($f['title'].' '.$f['mood'].' '.$f['owner']))?>"
         style="animation-delay:<?=.04*min($i,12)?>s">

      <div class="post-img">
        <?php if(!empty($f['cover_path'])):?>
          <img src="../../<?=htmlspecialchars($f['cover_path'])?>" alt="<?=htmlspecialchars($f['title'])?>" onerror="this.parentElement.innerHTML='<div class=\'post-img-ph\' style=\'background:linear-gradient(135deg,<?=htmlspecialchars($ph_bg)?>)\'><?=$mico?></div>'">
        <?php else:?>
          <div class="post-img-ph" style="background:linear-gradient(135deg,<?=$ph_bg?>)"><?=$mico?></div>
        <?php endif;?>
        <div class="post-mood-badge" style="background:<?=$mbg?>;color:<?=$mcol?>"><?=$mico?> <?=htmlspecialchars($f['mood'])?></div>
      </div>

      <div class="post-body">
        <div class="post-author">
          <div class="post-av-ring bordered" style="background:<?=$brd?>">
            <div class="post-av-in">
              <?php if(!empty($f['owner_avatar'])):?><img src="../../<?=htmlspecialchars($f['owner_avatar'])?>" alt=""><?php else:?><?=ini($f['owner'])?><?php endif;?>
            </div>
          </div>
          <div class="post-author-info">
            <div class="post-author-name">
              <a href="user_profile.php?id=<?=$f['owner_id']?>" style="color:inherit;text-decoration:none;cursor:none">@<?=htmlspecialchars(explode('@',$f['owner'])[0])?></a>
              <?php if(!empty($f['owner_title'])):?><span class="post-author-title">✨ <?=htmlspecialchars($f['owner_title'])?></span><?php endif;?>
            </div>
            <div class="post-author-meta">
              <?php if($f['owner_streak']>0):?>🔥 <?=$f['owner_streak']?>d streak · <?php endif;?>
              Unlocked <?=ts($f['unlock_date'])?>
            </div>
          </div>
          <?php if($f['is_friend']):?>
          <span class="post-friend-badge">👥 Friend</span>
          <?php endif;?>
        </div>

        <div class="post-title"><?=htmlspecialchars($f['title'])?></div>
        <?php if(!empty($f['story'])):?>
        <div class="post-story"><?=htmlspecialchars($f['story'])?></div>
        <?php else:?>
        <div class="post-story" style="opacity:.45;font-style:italic">No story attached to this memory.</div>
        <?php endif;?>

        <div class="post-meta">
          <?php if($f['file_count']>0):?>
          <span class="post-tag">📎 <?=$f['file_count']?> file<?=$f['file_count']!=1?'s':''?></span>
          <?php endif;?>
          <span class="post-tag">📅 <?=date('M j, Y',strtotime($f['unlock_date']))?></span>
        </div>

        <div class="post-actions">
          <button class="pact <?=$f['viewer_liked']?'liked':''?>" id="like-<?=$f['id']?>"
                  onclick="toggleLike(<?=$f['id']?>,this)" data-count="<?=$f['like_count']?>">
            <?=$f['viewer_liked']?'❤️':'🤍'?> <span class="like-cnt"><?=$f['like_count']?></span>
          </button>
          <button class="pact" onclick="openComments(<?=$f['id']?>,this)" data-count="<?=$f['comment_count']?>">
            💬 <span class="cmt-cnt"><?=$f['comment_count']?></span>
          </button>
          <button class="pact <?=$f['viewer_saved']?'saved':''?>" id="save-<?=$f['id']?>"
                  onclick="toggleSave(<?=$f['id']?>,this)">
            <?=$f['viewer_saved']?'🔖':'📌'?>
          </button>
          
          <button class="pact" onclick="openReport(<?=$f['id']?>)" title="Report">🚩</button>
          
          <a href="view_vault.php?id=<?=$f['id']?>" class="pact pact-view">View →</a>
        </div>
      </div>
    </div>
    <?php endforeach; else:?>
    <div class="feed-empty">
      <span class="feed-empty-ico">🌍</span>
      <div class="feed-empty-t">No public vaults yet</div>
      <p style="font-size:.78rem">Be the first to share a memory with the world.</p>
    </div>
    <?php endif;?>

    <?php foreach($shared_all as $i=>$f):
      $mico = $mood_ico[$f['mood']] ?? '💜';
      $mbg  = $mood_bg[$f['mood']]  ?? '#FFE8E4';
      $mcol = $mood_color[$f['mood']] ?? '#FF6B5B';
      $brd  = $border_css[$f['owner_border'] ?? 'border-none'] ?? $border_css['border-none'];
      $ph_colors = ['#FFE8D6,#FFCBB8','#D6F0E0,#A8DFB8','#FFF3CC,#FFE080','#E8DFFF,#C8B8FF','#D6EEFF,#A8CFFF'];
      $ph_bg = $ph_colors[$i % count($ph_colors)];
    ?>
    <div class="post shared-post"
         data-mood="mood-<?=strtolower($f['mood'])?>"
         data-friend="1"
         data-sharedwithme="1"
         data-saved="<?=$f['viewer_saved']?'1':'0'?>"
         data-search="<?=htmlspecialchars(strtolower($f['title'].' '.$f['mood'].' '.$f['owner']))?>"
         style="animation-delay:<?=.04*min($i,12)?>s">
      <div class="post-img">
        <?php if(!empty($f['cover_path'])):?>
          <img src="../../<?=htmlspecialchars($f['cover_path'])?>" alt="<?=htmlspecialchars($f['title'])?>" onerror="this.parentElement.innerHTML='<div class=\'post-img-ph\' style=\'background:linear-gradient(135deg,<?=htmlspecialchars($ph_bg)?>)\'><?=$mico?></div>'">
        <?php else:?>
          <div class="post-img-ph" style="background:linear-gradient(135deg,<?=$ph_bg?>)"><?=$mico?></div>
        <?php endif;?>
        <div class="post-mood-badge" style="background:<?=$mbg?>;color:<?=$mcol?>"><?=$mico?> <?=htmlspecialchars($f['mood'])?></div>
      </div>
      <div class="post-body">
        <div class="post-author">
          <div class="post-av-ring bordered" style="background:<?=$brd?>">
            <div class="post-av-in"><?php if(!empty($f['owner_avatar'])):?><img src="../../<?=htmlspecialchars($f['owner_avatar'])?>" alt=""><?php else:?><?=ini($f['owner'])?><?php endif;?></div>
          </div>
          <div class="post-author-info">
            <a href="user_profile.php?id=<?=$f['owner_id']?>" class="post-author-name" style="text-decoration:none">@<?=htmlspecialchars($f['owner'])?></a>
            <div class="post-author-meta"><?=ts($f['unlock_date'])?> &middot; <span style="color:var(--teal);font-weight:800">📤 Shared with you</span></div>
          </div>
        </div>
        <div class="post-title"><?=htmlspecialchars($f['title'])?></div>
        <?php if(!empty($f['story'])):?>
          <div class="post-story"><?=nl2br(htmlspecialchars(mb_substr($f['story'],0,280)))?><?=mb_strlen($f['story'])>280?'...' : ''?></div>
        <?php endif;?>
             <div class="post-meta">
          <?php if($f['file_count']>0):?>
          <span class="post-tag">📎 <?=$f['file_count']?> file<?=$f['file_count']!=1?'s':''?></span>
          <?php endif;?>
          <span class="post-tag">📅 <?=date('M j, Y',strtotime($f['unlock_date']))?></span>
        </div>
        <div class="post-actions">
          <button class="pact <?=$f['viewer_liked']?'liked':''?>" id="like-<?=$f['id']?>"
                  onclick="toggleLike(<?=$f['id']?>,this)" data-count="<?=$f['like_count']?>">
            <?=$f['viewer_liked']?'❤️':'🤍'?> <span class="like-cnt"><?=$f['like_count']?></span>
          </button>
          <button class="pact" onclick="openComments(<?=$f['id']?>,this)" data-count="<?=$f['comment_count']?>">
            💬 <span class="cmt-cnt"><?=$f['comment_count']?></span>
          </button>
          <button class="pact <?=$f['viewer_saved']?'saved':''?>" id="save-<?=$f['id']?>"
                  onclick="toggleSave(<?=$f['id']?>,this)">
            <?=$f['viewer_saved']?'🔖':'📌'?>
          </button>
          
          <button class="pact" onclick="openReport(<?=$f['id']?>)" title="Report">🚩</button>
          
          <a href="view_vault.php?id=<?=$f['id']?>" class="pact pact-view">View →</a>
        </div>
      </div>
    </div>
    <?php endforeach;?>

    <div class="saved-empty">
      <div style="font-size:2.8rem;margin-bottom:.6rem">📌</div>
      <div style="font-family:'Sora',sans-serif;font-size:.95rem;font-weight:800;color:var(--txt2);margin-bottom:.35rem">No saved posts yet</div>
      <p style="font-size:.78rem">Hit the 📌 button on any post to save it here.</p>
    </div>
  </div>
</div>

<div class="r-panel">
  <div class="rp-inner">
    <div class="rp-head">
      <div class="rp-head-title">Feed Overview</div>
      <div class="rp-head-sub"><?=date('l, M j')?> · <?=$total_public?> memories unlocked</div>
    </div>
    <div class="rp-stats-grid">
      <div class="rp-stat-box"><span class="rp-stat-val"><?=$total_public?></span><span class="rp-stat-lbl">Total Posts</span></div>
      <div class="rp-stat-box"><span class="rp-stat-val"><?=$today_count?></span><span class="rp-stat-lbl">Today</span></div>
      <div class="rp-stat-box"><span class="rp-stat-val"><?=$week_count?></span><span class="rp-stat-lbl">This Week</span></div>
      <div class="rp-stat-box"><span class="rp-stat-val"><?=$unique_users?></span><span class="rp-stat-lbl">Authors</span></div>
    </div>
    <div class="rp-divider"></div>
    <?php if($mood_counts):?>
    <div class="rp-section-title">Mood Breakdown</div>
    <div class="rp-mood-list">
      <?php $max_mood=max($mood_counts); foreach($mood_counts as $m=>$cnt): $pct=round(($cnt/$max_mood)*100); $mico2=$mood_ico[$m]??'💜';?>
      <div class="rp-mood-row">
        <span class="rp-mood-label"><?=$mico2?> <?=$m?></span>
        <div class="rp-mood-bar-wrap"><div class="rp-mood-bar" style="width:<?=$pct?>%"></div></div>
        <span class="rp-mood-count"><?=$cnt?></span>
      </div>
      <?php endforeach;?>
    </div>
    <div class="rp-divider"></div>
    <?php endif;?>
    <?php if($top_authors):?>
    <div class="rp-section-title">Top Authors</div>
    <div class="rp-authors">
      <?php $rank=1; foreach($top_authors as $auth=>$cnt): $ranks=['🥇','🥈','🥉','4️⃣','5️⃣'];?>
      <a href="user_profile.php?id=<?=urlencode($auth)?>" class="rp-author-row">
        <div class="rp-author-av"><?=($ranks[$rank-1]??'•')?></div>
        <span class="rp-author-name">@<?=htmlspecialchars(explode('@',$auth)[0])?></span>
        <span class="rp-author-count"><?=$cnt?> vault<?=$cnt!=1?'s':''?></span>
      </a>
      <?php $rank++; endforeach;?>
    </div>
    <div class="rp-divider"></div>
    <?php endif;?>
    <div class="rp-cta">
      <a href="vault_form.php" class="rp-btn solid">➕ Seal Your Memory</a>
      <a href="my_vaults.php"  class="rp-btn ghost">🛡️ My Vaults</a>
    </div>
  </div>
</div>

</div><div class="drawer-bg" id="drawerBg">
  <div class="drawer">
    <div class="drawer-head">
      <div class="drawer-title">💬 Comments <span id="drawerCnt" style="font-size:.75rem;font-weight:600;color:var(--txt3)"></span></div>
      <button class="drawer-close" onclick="closeDrawer()">✕</button>
    </div>
    <div class="drawer-list" id="drawerList">
      <div style="text-align:center;padding:2rem;color:var(--txt3);font-size:.8rem">Loading…</div>
    </div>
    <div class="drawer-input">
      <textarea id="commentTxt" placeholder="Write a comment…" rows="1"></textarea>
      <button class="drawer-send" id="commentSend">➤</button>
    </div>
  </div>
</div>

<div class="modal-bg" id="likersBg" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal">
    <div class="modal-head">
      <span class="modal-title">❤️ Liked by</span>
      <button onclick="document.getElementById('likersBg').classList.remove('open')" style="background:none;border:none;font-size:1rem;cursor:none;color:var(--txt2)">✕</button>
    </div>
    <div class="modal-list" id="likersList"></div>
  </div>
</div>

<div class="modal-bg" id="reportBg" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width: 360px;">
    <div class="modal-head">
      <span class="modal-title">🚩 Report Vault</span>
      <button onclick="document.getElementById('reportBg').classList.remove('open')" style="background:none;border:none;font-size:1rem;cursor:none;color:var(--txt2)">✕</button>
    </div>
    <div style="display:flex; flex-direction:column; gap:12px;">
      <p style="font-size: 0.85rem; color: var(--txt2); font-weight:600; line-height: 1.4;">Why are you reporting this memory? This will be sent to moderators for review.</p>
      <select id="reportReason" style="padding:12px; border-radius:14px; border:1.5px solid var(--bdr); background:var(--surf); font-family:'Nunito',sans-serif; outline:none; font-size:0.85rem; color:var(--txt); font-weight: 600;">
          <option value="Inappropriate Content">Inappropriate Content</option>
          <option value="Spam / Advertising">Spam / Advertising</option>
          <option value="Harassment / Bullying">Harassment / Bullying</option>
          <option value="Other">Other</option>
      </select>
      <button class="drawer-send" style="width:100%; border-radius:100px; margin-top:8px; height: 44px; font-weight:800; font-family:'Nunito',sans-serif; cursor:pointer;" onclick="submitReport()">Submit Report</button>
    </div>
  </div>
</div>

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px';});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
function bindCursorHover(){
  document.querySelectorAll('a,button,.post,.ftab,.tool-btn,.pact,select').forEach(el=>{
    if(el._cursorBound) return; el._cursorBound=true;
    el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px';});
    el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px';});
  });
}
bindCursorHover();
document.addEventListener('DOMContentLoaded', bindCursorHover);

const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

let _savedOnly=false, _currentFilter='all';
function setFilter(filter,btn){
  document.querySelectorAll('.ftab').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
  _currentFilter=filter;
  applyFilters();
}
function applyFilters(){
  document.querySelectorAll('#feedList .post').forEach(p=>{
    let show=true;
    if(_currentFilter==='friends') {
      // Friends tab: ONLY manually shared vaults
      show = p.classList.contains('shared-post');
    } else if(_currentFilter!=='all') {
      // Mood tabs: match mood, exclude shared-post cards
      show = p.dataset.mood===_currentFilter && !p.classList.contains('shared-post');
    } else {
      // All tab: hide shared-post cards (those live in Friends tab only)
      if (p.classList.contains('shared-post')) show = false;
    }
    if(_savedOnly&&p.dataset.saved!=='1') show=false;
    p.style.display=show?'':'none';
  });
  const anyVisible=[...(document.querySelectorAll('#feedList .post'))].some(p=>p.style.display!=='none');
  document.querySelectorAll('.saved-empty').forEach(e=>e.classList.toggle('show',_savedOnly&&!anyVisible));
}
function toggleSavedOnly(btn){
  _savedOnly=!_savedOnly;
  btn.classList.toggle('on',_savedOnly);
  btn.innerHTML=_savedOnly?'📌 Saved ✓':'📌 Saved';
  applyFilters();
}

document.getElementById('feedSearch').addEventListener('input',function(){
  const q=this.value.toLowerCase().trim();
  document.querySelectorAll('#feedList .post').forEach(p=>{
    let show=!q||p.dataset.search.includes(q);
    if(_savedOnly&&p.dataset.saved!=='1') show=false;
    p.style.display=show?'':'none';
  });
});

function toggleLike(vid,btn){
  fetch('feeds.php?ajax=toggle_like',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`vault_id=${vid}`})
    .then(r=>r.json()).then(d=>{
      if(d.error) return;
      btn.querySelector('.like-cnt').textContent=d.count;
      if(d.liked){btn.classList.add('liked');btn.innerHTML=btn.innerHTML.replace('🤍','❤️');}
      else{btn.classList.remove('liked');btn.innerHTML=btn.innerHTML.replace('❤️','🤍');}
    });
}

function toggleSave(vid,btn){
  fetch('feeds.php?ajax=toggle_save',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`vault_id=${vid}`})
    .then(r=>r.json()).then(d=>{
      if(d.error) return;
      const post=btn.closest('.post');
      if(d.saved){btn.classList.add('saved');btn.textContent='🔖';if(post)post.dataset.saved='1';}
      else{btn.classList.remove('saved');btn.textContent='📌';if(post)post.dataset.saved='0';if(_savedOnly&&post){post.style.display='none';applyFilters();}}
    });
}

let activeVid=null;
function openComments(vid,btn){
  activeVid=vid;
  document.getElementById('drawerCnt').textContent=`(${btn.dataset.count})`;
  document.getElementById('drawerBg').classList.add('open');
  loadComments(vid);
}
function closeDrawer(){document.getElementById('drawerBg').classList.remove('open');activeVid=null;}
document.getElementById('drawerBg').addEventListener('click',e=>{if(e.target===document.getElementById('drawerBg'))closeDrawer();});

function loadComments(vid){
  const list=document.getElementById('drawerList');
  list.innerHTML='<div style="text-align:center;padding:2rem;color:var(--txt3);font-size:.8rem">Loading…</div>';
  fetch(`feeds.php?ajax=get_comments&vault_id=${vid}`)
    .then(r=>r.json()).then(data=>{
      if(!data.length){list.innerHTML='<div style="text-align:center;padding:2rem;color:var(--txt3);font-size:.8rem">No comments yet. Be first!</div>';return;}
      list.innerHTML=data.map(c=>`
        <div class="c-item" id="ci-${c.id}">
          <div class="c-av">${c.username.substring(0,2).toUpperCase()}</div>
          <div class="c-bubble">
            <div class="c-name">@${c.username}</div>
            <div class="c-text">${c.comment.replace(/</g,'&lt;')}</div>
            <div style="display:flex;align-items:center;gap:.3rem">
              <span class="c-time">${c.created_at}</span>
              <button class="c-del" onclick="deleteComment(${c.id})">✕</button>
            </div>
          </div>
        </div>`).join('');
    });
}

document.getElementById('commentSend').addEventListener('click',()=>{
  if(!activeVid) return;
  const txt=document.getElementById('commentTxt').value.trim();
  if(!txt) return;
  fetch('feeds.php?ajax=post_comment',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`vault_id=${activeVid}&comment=${encodeURIComponent(txt)}`})
    .then(r=>r.json()).then(d=>{
      if(!d.success) return;
      document.getElementById('commentTxt').value='';
      document.getElementById('drawerCnt').textContent=`(${d.count})`;
      const cBtn=document.querySelector(`#feedList .post [onclick="openComments(${activeVid},this)"]`);
      if(cBtn) cBtn.querySelector('.cmt-cnt').textContent=d.count;
      loadComments(activeVid);
    });
});
document.getElementById('commentTxt').addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();document.getElementById('commentSend').click();}});

function deleteComment(cid){
  fetch('feeds.php?ajax=delete_comment',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`comment_id=${cid}`})
    .then(r=>r.json()).then(d=>{if(d.success){const el=document.getElementById('ci-'+cid);if(el)el.remove();}});
}

// REPORT LOGIC
let reportVid = null;
function openReport(vid) {
    reportVid = vid;
    document.getElementById('reportBg').classList.add('open');
}

function submitReport() {
    if (!reportVid) return;
    const reason = document.getElementById('reportReason').value;
    
    // Simple visual feedback before fetch completes
    const btn = document.querySelector('#reportBg .drawer-send');
    const originalText = btn.textContent;
    btn.textContent = 'Submitting...';
    btn.style.pointerEvents = 'none';

    fetch('feeds.php?ajax=report_vault', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `vault_id=${reportVid}&reason=${encodeURIComponent(reason)}`
    })
    .then(r => r.json())
    .then(d => {
        document.getElementById('reportBg').classList.remove('open');
        
        // Reset button
        btn.textContent = originalText;
        btn.style.pointerEvents = 'auto';
        
        // Use a simple native alert so as not to complicate the UI structure further
        if (d.msg === 'already_reported') {
            alert('You have already reported this vault.');
        } else {
            alert('Report submitted successfully. Our moderators will review it shortly.');
        }
        reportVid = null;
    })
    .catch(() => {
        alert('An error occurred while submitting the report.');
        btn.textContent = originalText;
        btn.style.pointerEvents = 'auto';
    });
}
</script>
</body>
</html>