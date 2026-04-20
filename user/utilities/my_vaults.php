<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── AJAX: friend search ───────────────────────────────────────────────────────
if (isset($_GET['search_friends'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("
        SELECT u.id, u.username FROM users u
        JOIN friendships f ON (f.user_id=? AND f.friend_id=u.id) OR (f.friend_id=? AND f.user_id=u.id)
        WHERE f.status='accepted' AND u.id!=? AND u.username LIKE ? LIMIT 8
    ");
    $stmt->execute([$uid,$uid,$uid,'%'.$q.'%']);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// ── User info & tier ──────────────────────────────────────────────────────────
$u_stmt = $pdo->prepare("SELECT subscription_tier, avatar_path, equipped_border FROM users WHERE id=?");
$u_stmt->execute([$uid]); $u = $u_stmt->fetch();
$tier        = $u['subscription_tier'] ?: 'standard';
$tier_limits = ['standard'=>10,'pro'=>50,'ultra'=>PHP_INT_MAX];
$vault_limit = $tier_limits[$tier] ?? 10;
$border_css  = [
    'border-none'   =>'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'   =>'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'   =>'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'   =>'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple' =>'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow'=>'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'   =>'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$my_brd = $border_css[$u['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

// ── AUTO-OPEN: sealed vaults past unlock_date → opened + notify ───────────────
$ao = $pdo->prepare("SELECT id,title FROM vaults WHERE user_id=? AND status='sealed' AND unlock_date<=NOW() AND is_archived=0");
$ao->execute([$uid]);
foreach ($ao->fetchAll() as $v0) {
    $pdo->prepare("UPDATE vaults SET status='opened' WHERE id=?")->execute([$v0['id']]);
    $t = htmlspecialchars($v0['title']);
    foreach ($pdo->prepare("SELECT user_id FROM vault_recipients WHERE vault_id=?")->execute([$v0['id']]) ? [] : [] as $_) {}
    $rr = $pdo->prepare("SELECT user_id FROM vault_recipients WHERE vault_id=?"); $rr->execute([$v0['id']]);
    foreach ($rr->fetchAll(PDO::FETCH_COLUMN) as $rid)
        $pdo->prepare("INSERT INTO notifications(user_id,actor_id,message)VALUES(?,?,?)")->execute([$rid,$uid,"🔓 A vault sealed for you is now open: \"{$t}\""]);
    $cc2 = $pdo->prepare("SELECT user_id FROM vault_collaborators WHERE vault_id=?"); $cc2->execute([$v0['id']]);
    foreach ($cc2->fetchAll(PDO::FETCH_COLUMN) as $cid)
        $pdo->prepare("INSERT INTO notifications(user_id,actor_id,message)VALUES(?,?,?)")->execute([$cid,$uid,"🔓 A vault you collaborated on is now open: \"{$t}\""]);
}

// ── Vault queries: split by status ───────────────────────────────────────────
$pdo->exec("SET SESSION group_concat_max_len=10000");
$sub = "
    (SELECT COUNT(*) FROM vault_files      WHERE vault_id=v.id) AS file_count,
    (SELECT COUNT(*) FROM vault_collaborators WHERE vault_id=v.id) AS collab_count,
    (SELECT GROUP_CONCAT(u3.username ORDER BY u3.username SEPARATOR '|||')
     FROM vault_collaborators vc3 JOIN users u3 ON vc3.user_id=u3.id WHERE vc3.vault_id=v.id) AS collab_names,
    (SELECT COUNT(*) FROM vault_recipients WHERE vault_id=v.id) AS recipient_count,
    (SELECT GROUP_CONCAT(u4.username ORDER BY u4.username SEPARATOR '|||')
     FROM vault_recipients vr4 JOIN users u4 ON vr4.user_id=u4.id WHERE vr4.vault_id=v.id) AS recipient_names,
    (SELECT GROUP_CONCAT(u2.username ORDER BY u2.username SEPARATOR '|||')
     FROM vault_shares vs2 JOIN users u2 ON vs2.user_id=u2.id WHERE vs2.vault_id=v.id) AS shared_users,
    (SELECT GROUP_CONCAT(CONCAT(gc.id,':::',gc.name) ORDER BY gc.name SEPARATOR '|||')
     FROM group_vault_shares gvs JOIN group_chats gc ON gvs.group_id=gc.id WHERE gvs.vault_id=v.id) AS shared_groups
";
$d_st = $pdo->prepare("SELECT v.*,$sub FROM vaults v WHERE v.user_id=? AND v.status='draft'  AND v.is_archived=0 ORDER BY v.created_at DESC"); $d_st->execute([$uid]); $drafts=$d_st->fetchAll();
$s_st = $pdo->prepare("SELECT v.*,$sub FROM vaults v WHERE v.user_id=? AND v.status='sealed' AND v.is_archived=0 ORDER BY v.unlock_date ASC");  $s_st->execute([$uid]); $sealed=$s_st->fetchAll();
$o_st = $pdo->prepare("SELECT v.*,$sub FROM vaults v WHERE v.user_id=? AND v.status='opened' AND v.is_archived=0 ORDER BY v.unlock_date DESC"); $o_st->execute([$uid]); $opened=$o_st->fetchAll();

// Vaults I'm a collaborator on
$cv_st = $pdo->prepare("
    SELECT v.*, u_own.username AS owner_name, u_own.avatar_path AS owner_avatar,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count
    FROM vault_collaborators vc JOIN vaults v ON vc.vault_id=v.id JOIN users u_own ON v.user_id=u_own.id
    WHERE vc.user_id=? AND v.user_id!=? AND v.status='draft' AND v.is_archived=0 ORDER BY v.created_at DESC
");
$cv_st->execute([$uid,$uid]); $collab_vaults=$cv_st->fetchAll();

// Shared with me — direct
$swm_st = $pdo->prepare("
    SELECT v.*, u.username AS owner_name, u.avatar_path AS owner_avatar,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count
    FROM vault_shares vs JOIN vaults v ON vs.vault_id=v.id JOIN users u ON v.user_id=u.id
    WHERE vs.user_id=? AND v.user_id!=? AND v.is_archived=0 ORDER BY v.created_at DESC
");
$swm_st->execute([$uid,$uid]); $shared_with_me=$swm_st->fetchAll();

// Shared with me — via group
$gwm_st = $pdo->prepare("
    SELECT v.*, u.username AS owner_name, u.avatar_path AS owner_avatar,
           gc.name AS group_name,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count
    FROM group_vault_shares gvs JOIN vaults v ON gvs.vault_id=v.id
    JOIN users u ON v.user_id=u.id JOIN group_chats gc ON gvs.group_id=gc.id
    JOIN group_members gm ON gvs.group_id=gm.group_id
    WHERE gm.user_id=? AND gm.left_at IS NULL AND v.user_id!=? AND v.is_archived=0 ORDER BY v.created_at DESC
");
$gwm_st->execute([$uid,$uid]); $group_shared_with_me=$gwm_st->fetchAll();

// ── Stats ─────────────────────────────────────────────────────────────────────
$total        = count($drafts)+count($sealed)+count($opened);
$draft_count  = count($drafts);
$sealed_count = count($sealed);
$opened_count = count($opened);
$limit_left   = $vault_limit===PHP_INT_MAX ? '∞' : max(0,$vault_limit-$total);
$limit_pct    = $vault_limit===PHP_INT_MAX ? 5   : min(100,round(($total/max(1,$vault_limit))*100));
$swm_total    = count($shared_with_me)+count($group_shared_with_me);

$nc_s=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0"); $nc_s->execute([$uid]); $notif_count=(int)$nc_s->fetchColumn();
$mc_s=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");  $mc_s->execute([$uid]); $msg_count=(int)$mc_s->fetchColumn();

$valid_tabs = ['all','draft','sealed','opened','shared'];
$active_tab = in_array($_GET['tab']??'',$valid_tabs) ? $_GET['tab'] : 'all';

$msg_key=$_GET['msg']??''; $err_key=$_GET['err']??'';
$toast_map=[
    'sealed'          =>['💜 Vault sealed! 24hr grace period started.','teal'],
    'updated'         =>['✏️ Vault updated!','teal'],
    'shared'          =>['👥 Vault shared!','teal'],
    'unshared'        =>['🔗 Share removed.','pink'],
    'cancelled'       =>['🗑️ Vault deleted.','pink'],
    'archived'        =>['📦 Vault archived.','teal'],
    'drafted'         =>['📝 Draft created! Add files & invite collaborators.','teal'],
    'draft_saved'     =>['💾 Draft saved!','teal'],
    'collab_added'    =>['🤝 Collaborator added!','teal'],
    'collab_removed'  =>['🤝 Collaborator removed.','pink'],
    'recipient_added' =>['📬 Recipient added!','teal'],
    'recipient_removed'=>['📬 Recipient removed.','pink'],
];
$err_map=[
    'vault_open'          =>['⏰ Vault is already open — editing is locked.','red'],
    'edit_expired'        =>['⏰ The 24hr grace period has expired.','red'],
    'denied'              =>['🚫 Access denied.','red'],
    'not_friend'          =>['👥 You can only share with friends.','red'],
    'notfound'            =>['❌ User or Group not found.','red'],
    'invalid'             =>['⚠️ Invalid request.','red'],
    'already_sealed'      =>['🔒 This capsule is already sealed.','red'],
    'not_draft'           =>['📝 Only draft capsules can be sealed.','red'],
    'private_no_collab'   =>['🔒 Private capsules cannot have collaborators.','red'],
    'private_no_recipient'=>['🔒 Private capsules cannot have recipients.','red'],
];
$toast=null;
if ($msg_key && isset($toast_map[$msg_key])) $toast=$toast_map[$msg_key];
elseif ($err_key && isset($err_map[$err_key])) $toast=$err_map[$err_key];

$mood_ico=['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$design_labels=[
    'default'=>['label'=>'Classic','ico'=>'🛡️'],'classic'=>['label'=>'Vintage','ico'=>'📜'],
    'pastel'=>['label'=>'Pastel','ico'=>'🌸'],'midnight'=>['label'=>'Midnight','ico'=>'🌙'],
    'aurora'=>['label'=>'Aurora','ico'=>'🌌'],'obsidian'=>['label'=>'Obsidian','ico'=>'🖤'],
    'sakura'=>['label'=>'Sakura','ico'=>'🌺'],
];
function ini(string $n):string{return strtoupper(substr($n,0,2));}
function capsule_theme(string $color='#FF6B5B',string $design='default'):array{
    $hex=ltrim($color,'#');if(strlen($hex)!==6)$hex='FF6B5B';
    $r=hexdec(substr($hex,0,2));$g=hexdec(substr($hex,2,2));$b=hexdec(substr($hex,4,2));
    $lum=(0.299*$r+0.587*$g+0.114*$b)/255;
    $text=$lum>0.55?'#222222':'#ffffff';
    $dark='#'.sprintf('%02x%02x%02x',max(0,(int)($r*0.6)),max(0,(int)($g*0.6)),max(0,(int)($b*0.6)));
    $grads=['default'=>"linear-gradient(135deg,{$color} 0%,{$dark} 100%)",'classic'=>"linear-gradient(145deg,#f5e6c8 0%,{$color}88 60%,{$dark}cc 100%)",'pastel'=>"linear-gradient(135deg,{$color}66 0%,#fff4f4 60%,{$color}44 100%)",'midnight'=>"linear-gradient(145deg,#0f0f1a 0%,{$color}99 50%,#1a1a2e 100%)",'aurora'=>"linear-gradient(135deg,{$color} 0%,#7c3aedaa 50%,{$dark} 100%)",'obsidian'=>"linear-gradient(145deg,#111111 0%,{$color}77 60%,#1a1a1a 100%)",'sakura'=>"linear-gradient(135deg,{$color}88 0%,#fce4ec 50%,{$color}55 100%)"];
    $grad=$grads[$design]??$grads['default'];
    if(in_array($design,['midnight','obsidian']))$text='#ffffff';
    if(in_array($design,['pastel','classic']))$text='#333333';
    return['gradient'=>$grad,'text'=>$text,'color'=>$color,'dark'=>$dark];
}
function parse_sg(string $raw):array{
    $out=[];
    foreach(explode('|||',$raw) as $sg){$p=explode(':::',$sg);if(count($p)===2)$out[]=['id'=>$p[0],'name'=>$p[1]];}
    return $out;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>My Capsules — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
:root{--coral:#FF6B5B;--coral-l:#FFE8E4;--coral-d:#E8503F;--peach:#FFF0ED;--white:#FFFFFF;--surf:#F8F8F8;--bdr:rgba(0,0,0,.07);--txt:#222;--txt2:#777;--txt3:#BDBDBD;--teal:#1D9E75;--teal-l:#E0F5EE;--gold:#F5A623;--red:#E24B4A;--easing:cubic-bezier(.25,1,.5,1)}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none}
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}
body:has(a:hover) #cur-dot,body:has(button:hover) #cur-dot{width:14px;height:14px}
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}
/* SIDEBAR */
.l-sidebar{width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;padding:0 0 12px;overflow:hidden;flex-shrink:0;transition:width .35s var(--easing),min-width .35s var(--easing)}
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
.ls-icon{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;text-decoration:none;color:var(--txt3);transition:all .3s var(--easing);position:relative;cursor:none;flex-shrink:0;overflow:hidden;white-space:nowrap}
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
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;transition:transform .25s var(--easing)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfav-wrap:hover .ls-selfav{transform:scale(1.08)}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}
/* MAIN CARD */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04)}
.mc-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap}
.mc-spacer{flex:1}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-body{flex:1;overflow-y:auto;padding:24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column}
.mc-body::-webkit-scrollbar{width:5px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}
/* Stats */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:14px;margin-bottom:24px;animation:fadeUp .4s var(--easing) both}
.stat-box{background:var(--surf);border:1.5px solid var(--bdr);border-radius:24px;padding:16px;text-align:center;transition:all .3s var(--easing);display:flex;flex-direction:column;align-items:center;justify-content:center}
.stat-box:hover{transform:translateY(-5px);border-color:var(--coral-l);box-shadow:0 8px 24px rgba(255,107,91,.1)}
.sstat-val{font-family:'Sora',sans-serif;font-size:1.8rem;font-weight:800;color:var(--txt);line-height:1;margin-bottom:4px}
.sstat-lbl{font-size:.68rem;font-weight:800;color:var(--txt2);text-transform:uppercase;letter-spacing:.07em}
/* Limit bar */
.limit-wrap{margin-bottom:24px;padding:0 4px;animation:fadeUp .4s .05s var(--easing) both}
.limit-header{display:flex;justify-content:space-between;font-size:.8rem;font-weight:800;color:var(--txt);margin-bottom:8px}
.limit-track{height:8px;background:var(--surf);border-radius:100px;overflow:hidden}
.limit-fill{height:100%;background:var(--coral);border-radius:100px;transition:width .8s var(--easing)}
.limit-fill.full{background:var(--red)}
/* Toolbar */
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px;flex-wrap:wrap;animation:fadeUp .4s .1s var(--easing) both}
.tb-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.search-wrap{position:relative}
.search-ico{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--txt3);font-size:.9rem}
.search-input{padding:11px 16px 11px 38px;background:var(--surf);border:2px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:600;color:var(--txt);outline:none;width:210px;transition:all .3s var(--easing)}
.search-input:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12);width:250px}
.search-input::placeholder{color:var(--txt3)}
.filter-strip{display:inline-flex;background:var(--surf);border-radius:50px;padding:5px;gap:3px}
.ftab{padding:7px 15px;border-radius:40px;font-family:'Nunito',sans-serif;font-size:.78rem;font-weight:700;color:var(--txt2);background:transparent;border:none;cursor:none;transition:all .3s var(--easing)}
.ftab:hover{color:var(--txt)}
.ftab.on{background:var(--coral);color:#fff;box-shadow:0 4px 14px rgba(255,107,91,.25)}
.sort-sel{padding:10px 16px;background:var(--surf);border:2px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.83rem;font-weight:700;color:var(--txt2);outline:none;cursor:none;transition:all .3s var(--easing)}
.sort-sel:focus{border-color:var(--coral);background:#fff;color:var(--txt)}
.layout-toggle{display:inline-flex;background:var(--surf);border-radius:50px;padding:4px;gap:2px}
.lt-btn{padding:7px 13px;border-radius:40px;font-size:.8rem;background:transparent;border:none;cursor:none;color:var(--txt3);transition:all .3s var(--easing)}
.lt-btn.on{background:var(--white);color:var(--coral);box-shadow:0 2px 8px rgba(0,0,0,.08)}
.lt-btn:hover:not(.on){color:var(--txt)}
.bulk-toggle{padding:10px 18px;background:var(--surf);border:2px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.83rem;font-weight:800;color:var(--txt2);cursor:none;transition:all .3s var(--easing)}
.bulk-toggle.on{background:var(--coral-l);color:var(--coral);border-color:var(--coral)}
/* Sections */
.section-hd{display:flex;align-items:center;gap:10px;margin-bottom:16px}
.section-hd-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.section-count{font-size:.7rem;font-weight:700;background:var(--surf);border:1px solid var(--bdr);color:var(--txt2);padding:3px 10px;border-radius:100px}
.section-divider{border:none;border-top:2px solid var(--bdr);margin:28px 0 24px}
.vault-section{animation:fadeUp .4s var(--easing) both}
/* Vault Grid */
.vault-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;padding-bottom:16px}
.vault-grid.list-view{grid-template-columns:1fr;gap:16px}
/* Vault Card */
.vcard{background:var(--white);border:2px solid var(--bdr);border-radius:28px;overflow:hidden;transition:all .3s var(--easing);position:relative;display:flex;flex-direction:column;cursor:none;animation:fadeUp .45s var(--easing) both}
.vcard:hover{transform:translateY(-6px);border-color:var(--coral-l);box-shadow:0 16px 40px rgba(0,0,0,.06)}
.vcard.selected{border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.15)}
.vcard-cover{width:100%;height:150px;object-fit:cover;border-radius:26px 26px 0 0}
.vcard-cover-ph{width:100%;height:150px;display:flex;align-items:center;justify-content:center;font-size:3rem;background:var(--surf);border-radius:26px 26px 0 0}
.vs-badge{position:absolute;top:14px;right:14px;padding:6px 13px;border-radius:100px;font-size:.7rem;font-weight:800;background:rgba(255,255,255,.92);backdrop-filter:blur(4px);box-shadow:0 4px 12px rgba(0,0,0,.08);color:var(--txt)}
.vs-open  {color:var(--teal)}
.vs-draft {background:rgba(255,249,235,.95);color:var(--gold);border:1px solid rgba(245,166,35,.2)}
.vs-grace {background:rgba(224,245,238,.95);color:var(--teal);border:1px solid rgba(29,158,117,.2);animation:gracePulse 2s ease-in-out infinite}
@keyframes gracePulse{0%,100%{opacity:1}50%{opacity:.45}}
.vault-checkbox-wrap{position:absolute;top:14px;left:14px;display:none;background:rgba(255,255,255,.92);padding:6px;border-radius:50%;box-shadow:0 4px 12px rgba(0,0,0,.08);z-index:10}
.bulkMode .vault-checkbox-wrap{display:flex}
.vault-checkbox{width:20px;height:20px;accent-color:var(--coral);cursor:none}
.vcard-body{padding:18px;display:flex;flex-direction:column;gap:6px;flex:1}
.vcard-vis-row{display:flex;align-items:center;justify-content:space-between}
.vcard-vis{font-size:.7rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.08em}
.capsule-dot{width:13px;height:13px;border-radius:50%;flex-shrink:0;box-shadow:0 1px 4px rgba(0,0,0,.15);border:2px solid rgba(255,255,255,.8)}
.vcard-title{font-family:'Sora',sans-serif;font-size:1.05rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vcard-date{font-size:.8rem;color:var(--txt2);font-weight:600}
.vcard-files{font-size:.75rem;color:var(--txt3);font-weight:700}
.ew-row{font-size:.75rem;font-weight:700;color:var(--gold);margin-top:2px}
.ew-row.expired{color:var(--txt3)}
.ew-row.grace-info{color:var(--teal)}
.ew-row.open-info{color:var(--teal)}
.shared-badge{display:flex;align-items:center;gap:6px;font-size:.75rem;color:var(--teal);font-weight:800;margin-top:6px}
.shared-badge-toggle{background:var(--teal-l);border:none;color:var(--teal);font-size:.7rem;cursor:none;padding:4px 10px;border-radius:100px;font-family:'Nunito',sans-serif;font-weight:800;transition:all .2s}
.shared-badge-toggle:hover{background:var(--teal);color:#fff}
.shared-names{display:none;flex-wrap:wrap;gap:6px;margin-top:8px}
.shared-names.open{display:flex}
.shared-name-tag{background:var(--surf);border:1px solid var(--bdr);color:var(--txt);font-size:.7rem;font-weight:700;padding:4px 10px;border-radius:100px;display:flex;align-items:center;gap:6px}
.shared-name-tag .untag{background:none;border:none;color:var(--txt3);font-size:.8rem;cursor:none;padding:0;transition:color .2s}
.shared-name-tag .untag:hover{color:var(--red)}
.shared-group-tag{background:var(--teal-l);border:1px solid rgba(29,158,117,.3);color:var(--teal);font-size:.7rem;font-weight:700;padding:4px 10px;border-radius:100px;display:flex;align-items:center;gap:4px}
.shared-group-tag .untag{background:none;border:none;color:var(--teal);font-size:.8rem;cursor:none;padding:0;transition:color .2s;margin-left:4px}
.shared-group-tag .untag:hover{color:var(--coral-d)}
/* List view */
.vault-grid.list-view .vcard{flex-direction:row;align-items:stretch;min-height:130px}
.vault-grid.list-view .vcard-cover,.vault-grid.list-view .vcard-cover-ph{width:200px;height:auto;border-radius:26px 0 0 26px}
.vault-grid.list-view .vcard-body{padding:18px 22px;justify-content:center}
@media(max-width:700px){
  .vault-grid.list-view .vcard{flex-direction:column}
  .vault-grid.list-view .vcard-cover,.vault-grid.list-view .vcard-cover-ph{width:100%;height:150px;border-radius:26px 26px 0 0}
}
/* Empty state */
.empty-state{text-align:center;padding:36px 20px;grid-column:1/-1;background:var(--surf);border-radius:22px}
.empty-state h3{font-family:'Sora',sans-serif;font-size:1.05rem;font-weight:800;color:var(--txt);margin-bottom:6px}
/* Bulk bar */
.bulk-bar{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(100px);background:var(--white);border:1px solid var(--coral-l);border-radius:100px;padding:10px 20px;display:flex;align-items:center;gap:16px;z-index:200;box-shadow:0 12px 40px rgba(255,107,91,.15);transition:transform .4s var(--easing)}
.bulk-bar.visible{transform:translateX(-50%) translateY(0)}
.bulk-count{font-size:.9rem;font-weight:800;color:var(--txt)}
.bulk-btn{padding:8px 16px;border-radius:100px;font-size:.8rem;font-weight:800;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .2s}
.bb-archive{background:var(--coral-l);color:var(--coral)}
.bb-archive:hover{background:var(--coral);color:#fff}
.bb-clear{background:var(--surf);color:var(--txt2)}
.bb-clear:hover{background:#E2E6EA;color:var(--txt)}
/* RIGHT PANEL (coral bg — preserve existing style) */
.r-panel{width:360px;min-width:360px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;transition:transform .4s var(--easing),background .45s ease}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:28px 22px;overflow-y:auto;scrollbar-width:none;gap:11px}
.rp-inner::-webkit-scrollbar{display:none}
.rp-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;text-align:center;color:rgba(255,255,255,.8)}
.rp-empty-ico{font-size:4rem;margin-bottom:16px;opacity:.8}
.rp-empty-txt{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;margin-bottom:8px;color:#fff}
.rp-cover{width:100%;height:195px;object-fit:cover;border-radius:20px;box-shadow:0 8px 24px rgba(0,0,0,.15);border:2px solid rgba(255,255,255,.2)}
.rp-cover-ph{width:100%;height:155px;border-radius:20px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:4rem;border:2px solid rgba(255,255,255,.2)}
.rp-mood-pill{display:inline-flex;padding:5px 13px;border-radius:100px;background:rgba(255,255,255,.2);color:#fff;font-size:.74rem;font-weight:800;backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.3)}
.rp-title{font-family:'Sora',sans-serif;font-size:1.3rem;font-weight:800;color:#fff;line-height:1.2}
.rp-stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:9px}
.rp-sbox{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);border-radius:15px;padding:11px;backdrop-filter:blur(8px)}
.rp-sbox-lbl{font-size:.6rem;font-weight:800;color:rgba(255,255,255,.7);text-transform:uppercase;letter-spacing:.06em;margin-bottom:3px}
.rp-sbox-val{font-size:.8rem;font-weight:800;color:#fff}
.rp-capsule-row{display:flex;align-items:center;gap:11px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);border-radius:15px;padding:11px 13px;backdrop-filter:blur(8px)}
.rp-capsule-swatch{width:22px;height:22px;border-radius:50%;border:2px solid rgba(255,255,255,.6);box-shadow:0 2px 8px rgba(0,0,0,.2);flex-shrink:0}
.rp-capsule-txt{font-size:.8rem;font-weight:800;color:#fff;line-height:1.3}
.rp-capsule-txt small{display:block;font-size:.66rem;color:rgba(255,255,255,.6);font-weight:600}
.rp-tag-section{}
.rp-tag-lbl{font-size:.63rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.65);margin-bottom:6px}
.rp-tags{display:flex;flex-wrap:wrap;gap:5px}
.rp-tag{display:inline-flex;align-items:center;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.25);border-radius:100px;padding:4px 10px;font-size:.7rem;font-weight:700;color:#fff}
.rp-tag-empty{font-size:.74rem;color:rgba(255,255,255,.45);font-style:italic;font-weight:600}
.rp-grace-bar{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:15px;padding:11px 13px;backdrop-filter:blur(8px)}
.rp-grace-lbl{font-size:.63rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.7);margin-bottom:5px}
.rp-grace-countdown{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:#fff}
.rp-locked-box{background:rgba(0,0,0,.15);border:1px solid rgba(255,255,255,.15);border-radius:15px;padding:11px 13px;text-align:center}
.rp-locked-lbl{font-size:.78rem;font-weight:700;color:rgba(255,255,255,.75)}
.rp-story{background:rgba(0,0,0,.15);border-radius:15px;padding:14px;font-size:.83rem;color:rgba(255,255,255,.9);line-height:1.6;font-weight:600}
.rp-role-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.3);border-radius:100px;padding:5px 13px;font-size:.74rem;font-weight:800;color:#fff}
.rp-actions{display:flex;flex-direction:column;gap:9px;margin-top:auto}
.rp-btn{width:100%;padding:13px;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.88rem;font-weight:800;display:flex;align-items:center;justify-content:center;gap:8px;cursor:none;transition:all .3s var(--easing);text-decoration:none;border:none}
.rp-btn-main{background:#fff;color:var(--coral);box-shadow:0 8px 24px rgba(0,0,0,.15)}
.rp-btn-main:hover{transform:translateY(-3px);box-shadow:0 12px 30px rgba(0,0,0,.25)}
.rp-btn-sec{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn-sec:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}
.rp-btn-gold{background:rgba(245,166,35,.25);color:#FFD97D;border:1.5px solid rgba(245,166,35,.5)}
.rp-btn-gold:hover{background:rgba(245,166,35,.45);transform:translateY(-2px)}
.rp-btn-warn{background:rgba(255,255,255,.1);color:#fff;border:1.5px solid rgba(255,255,255,.2)}
.rp-btn-warn:hover{background:rgba(255,255,255,.2);color:#FFD700;border-color:#FFD700}
.rp-btn-danger{background:rgba(255,60,60,.18);color:#ffb3b3;border:1.5px solid rgba(255,60,60,.3)}
.rp-btn-danger:hover{background:rgba(255,60,60,.38);color:#fff}
.rp-btn.disabled{opacity:.4;pointer-events:none}
.rp-close-mobile{display:none;position:absolute;top:20px;right:20px;width:40px;height:40px;border-radius:50%;background:rgba(255,255,255,.2);color:#fff;font-size:1.2rem;align-items:center;justify-content:center;border:none;z-index:10;cursor:none}
/* Modals */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.3);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;z-index:1000}
.modal-overlay.open{opacity:1;pointer-events:all}
.modal-box{background:var(--white);padding:40px;border-radius:35px;text-align:center;max-width:420px;width:90%;transform:scale(.9);transition:transform .4s var(--easing);box-shadow:0 30px 60px rgba(0,0,0,.15)}
.modal-overlay.open .modal-box{transform:scale(1)}
.modal-icon{font-size:3.5rem;margin-bottom:15px;display:block}
.modal-title{font-family:'Sora';font-size:1.4rem;font-weight:800;margin-bottom:10px;color:var(--txt)}
.modal-desc{font-size:.9rem;color:var(--txt2);margin-bottom:22px;line-height:1.6;font-weight:600}
.modal-btns{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
.btn-cute{padding:14px 28px;border-radius:30px;background:var(--coral);color:var(--white);font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;border:none;cursor:none;box-shadow:0 8px 20px rgba(255,107,91,.25);transition:all .3s var(--easing);display:inline-flex;align-items:center;gap:8px;text-decoration:none}
.btn-cute:hover{transform:translateY(-4px);box-shadow:0 14px 30px rgba(255,107,91,.4);background:var(--coral-d)}
.btn-cute.secondary{background:var(--surf);color:var(--txt2);box-shadow:none;border:1.5px solid var(--bdr)}
.btn-cute.secondary:hover{border-color:var(--coral);color:var(--coral);background:#fff;transform:translateY(-2px)}
.btn-cute.disabled{opacity:.4;pointer-events:none}
.share-wrap{text-align:left;margin-bottom:20px}
.share-search{width:100%;padding:13px 17px;background:var(--surf);border:2px solid transparent;border-radius:16px;font-family:'Nunito',sans-serif;font-size:.88rem;font-weight:600;color:var(--txt);outline:none;transition:all .3s}
.share-search:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12)}
.share-drop{background:var(--white);border:1.5px solid var(--bdr);border-radius:16px;margin-top:8px;max-height:200px;overflow-y:auto;display:none;box-shadow:0 8px 24px rgba(0,0,0,.08)}
.share-drop.open{display:block}
.share-item{display:flex;align-items:center;gap:12px;padding:12px 16px;cursor:none;transition:background .2s}
.share-item:hover{background:var(--surf)}
.share-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:900;color:#fff}
.share-name{font-weight:800;color:var(--txt);font-size:.88rem}
.sel-friend{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;background:var(--coral-l);color:var(--coral);border-radius:100px;font-weight:800;font-size:.85rem;margin-top:12px}
.sel-friend button{background:none;border:none;color:var(--coral);font-size:1.1rem;cursor:none;padding:0;line-height:1}
.toast{position:fixed;bottom:24px;right:24px;padding:16px 24px;border-radius:20px;font-size:.9rem;font-weight:800;z-index:9999;animation:fadeUp .4s var(--easing);display:flex;align-items:center;gap:10px;box-shadow:0 12px 32px rgba(0,0,0,.15)}
.toast-teal{background:var(--teal-l);color:var(--teal);border:1px solid rgba(29,158,117,.3)}
.toast-pink{background:var(--coral-l);color:var(--coral);border:1px solid rgba(255,107,91,.3)}
.toast-red{background:#FFEBEB;color:var(--red);border:1px solid #FFD1D1}
@keyframes fadeUp{from{opacity:0;transform:translateY(25px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:1050px){
  .r-panel{position:fixed;right:0;top:0;height:100vh;z-index:500;border-radius:0;transform:translateX(100%);box-shadow:-10px 0 40px rgba(0,0,0,.2)}
  .r-panel.mobile-open{transform:translateX(0)}
  .rp-close-mobile{display:flex}
  #rpOverlay{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:499;opacity:0;pointer-events:none;transition:opacity .4s;backdrop-filter:blur(4px)}
  #rpOverlay.open{opacity:1;pointer-events:all}
}
@media(max-width:700px){
  .l-sidebar{display:none}.root{padding:8px;gap:8px}.mc-body{padding:14px}
  .stats-grid{grid-template-columns:1fr 1fr}.r-panel{width:100%;min-width:100%}
  .filter-strip{flex-wrap:wrap;border-radius:18px}
}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>
<div class="root">

<!-- LEFT SIDEBAR -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle" title="Expand nav">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"  class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"     class="ls-icon on" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"    class="ls-icon" data-t="New Draft">➕<span class="ls-lbl">New Draft</span></a>
    <a href="feeds.php"         class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"       class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"      class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count>0):?><span style="position:absolute;top:6px;right:6px;width:8px;height:8px;background:var(--coral);border-radius:50%"></span><?php endif;?></a>
    <a href="notifications.php" class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count>0):?><span style="position:absolute;top:6px;right:6px;width:8px;height:8px;background:var(--coral);border-radius:50%"></span><?php endif;?></a>
    <a href="group_chat.php"    class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"      class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"           class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"  class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"   class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"  class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="../profile.php"    class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../../logout.php"  class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="../profile.php" class="ls-selfav-wrap">
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px;border-radius:50%;display:flex;align-items:center;justify-content:center;">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden">
          <?php if(!empty($u['avatar_path'])):?><img src="../../<?=htmlspecialchars($u['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
        <span class="ls-selfrole">My Capsules</span>
      </div>
    </a>
  </div>
</aside>

<!-- MAIN CARD -->
<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">🛡️ My Capsules</div>
    <div class="mc-spacer"></div>
    <a href="vault_form.php" class="btn-cute <?=$limit_left===0?'disabled':''?>" style="padding:10px 20px;font-size:.8rem">➕ New Draft</a>
    <a href="../dashboard.php" class="mc-user">
      <div class="mc-uav" style="background:<?=$my_brd?>;padding:2.5px;border:none;">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;overflow:hidden;">
          <?php if(!empty($u['avatar_path'])):?><img src="../../<?=htmlspecialchars($u['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <span class="mc-uname">Dashboard</span>
    </a>
  </div>

  <div class="mc-body">
    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-box"><span class="sstat-val"><?=$total?></span><span class="sstat-lbl">Total</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--gold)"><?=$draft_count?></span><span class="sstat-lbl">📝 Drafts</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--coral)"><?=$sealed_count?></span><span class="sstat-lbl">🔒 Sealed</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--teal)"><?=$opened_count?></span><span class="sstat-lbl">🔓 Opened</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--txt2)"><?=$limit_left?></span><span class="sstat-lbl">Slots Left</span></div>
    </div>
    <!-- Limit bar -->
    <div class="limit-wrap">
      <div class="limit-header"><span>Vault Usage</span><span><?=$total?> / <?=$vault_limit===PHP_INT_MAX?'∞':$vault_limit?></span></div>
      <div class="limit-track"><div class="limit-fill <?=$limit_pct>=100?'full':''?>" style="width:<?=$limit_pct?>%"></div></div>
    </div>
    <!-- Toolbar -->
    <div class="toolbar">
      <div class="tb-left">
        <div class="search-wrap">
          <span class="search-ico">🔍</span>
          <input class="search-input" id="vaultSearch" type="text" placeholder="Search capsules…">
        </div>
        <div class="filter-strip">
          <button class="ftab on" data-f="all">All</button>
          <button class="ftab"    data-f="draft">📝 Draft</button>
          <button class="ftab"    data-f="sealed">🔒 Sealed</button>
          <button class="ftab"    data-f="opened">🔓 Opened</button>
          <button class="ftab"    data-f="shared">📬 Shared</button>
        </div>
        <select class="sort-sel" id="sortSel">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
          <option value="unlock">Unlock Date</option>
          <option value="title">A–Z</option>
        </select>
        <div class="layout-toggle">
          <button class="lt-btn on" id="btnGrid" title="Grid View">🔲</button>
          <button class="lt-btn"    id="btnList" title="List View">📄</button>
        </div>
      </div>
      <button class="bulk-toggle" id="bulkToggle">☑ Bulk Edit</button>
    </div>

    <!-- ══ DRAFTS ══ -->
    <div class="vault-section" id="section-drafts">
      <div class="section-hd">
        <h2 class="section-hd-title">📝 My Drafts</h2>
        <span class="section-count"><?=$draft_count?> vault<?=$draft_count!==1?'s':''?></span>
      </div>
      <div class="vault-grid" id="gridDrafts">
      <?php if($drafts): foreach($drafts as $v):
        $mico=$mood_ico[$v['mood']]??'💜';
        $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
        $cc=(int)$v['collab_count'];
        $dinfo=$design_labels[$v['capsule_design']]??$design_labels['default'];
        $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
      ?>
        <div class="vcard clickable"
             id="vcard-<?=$v['id']?>"
             data-id="<?=$v['id']?>"
             data-title="<?=htmlspecialchars(strtolower($v['title']))?>"
             data-rawtitle="<?=htmlspecialchars($v['title'])?>"
             data-unlock="<?=strtotime($v['unlock_date'])?>"
             data-created="<?=strtotime($v['created_at'])?>"
             data-mood="<?=htmlspecialchars($v['mood'])?>"
             data-story="<?=htmlspecialchars($v['story']??'')?>"
             data-files="<?=(int)$v['file_count']?>"
             data-cover="<?=htmlspecialchars($v['cover_path']??'')?>"
             data-vis="<?=htmlspecialchars($v['visibility'])?>"
             data-status="draft" data-state="locked" data-shared="0"
             data-capsule-color="<?=htmlspecialchars($v['capsule_color'])?>"
             data-capsule-design="<?=htmlspecialchars($v['capsule_design'])?>"
             data-collab-count="<?=$cc?>"
             data-collab-names="<?=htmlspecialchars($v['collab_names']??'')?>"
             data-recipient-count="<?=(int)$v['recipient_count']?>"
             data-recipient-names="<?=htmlspecialchars($v['recipient_names']??'')?>"
             data-in-grace="0" data-grace-deadline="0"
             onclick="showVaultDetails(this,event)"
             style="border-top:3px solid <?=htmlspecialchars($v['capsule_color']??'#FF6B5B')?>">
          <div class="vault-checkbox-wrap"><input type="checkbox" class="vault-checkbox" data-id="<?=$v['id']?>"></div>
          <div class="vs-badge vs-draft">✏️ Draft</div>
          <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph" style="background:<?=$ctheme['gradient']?>;color:<?=$ctheme['text']?>"><?=$mico?></div><?php endif;?>
          <div class="vcard-body">
            <div class="vcard-vis-row">
              <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
              <div class="capsule-dot" style="background:<?=htmlspecialchars($v['capsule_color'])?>" title="<?=$dinfo['ico'].' '.$dinfo['label']?>"></div>
            </div>
            <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="vcard-date">🔓 <?=date('M j, Y · g:ia',strtotime($v['unlock_date']))?></div>
            <div class="vcard-files">📎 <?=(int)$v['file_count']?> file<?=$v['file_count']!=1?'s':''?> · 🤝 <?=$cc?> collab<?=$cc!=1?'s':''?></div>
            <div class="ew-row">📝 Draft — click to edit &amp; seal</div>
          </div>
        </div>
      <?php endforeach; else:?>
        <div class="empty-state">
          <span style="font-size:3rem;display:block;margin-bottom:10px">✏️</span>
          <h3>No drafts yet</h3>
          <p style="font-size:.88rem;color:var(--txt2);margin-bottom:18px;font-weight:600">Start a draft to add files and collaborators before sealing.</p>
          <a href="vault_form.php" class="btn-cute" style="font-size:.85rem">➕ New Draft</a>
        </div>
      <?php endif;?>
      </div>
    </div>

    <hr class="section-divider">

    <!-- ══ SEALED ══ -->
    <div class="vault-section" id="section-sealed">
      <div class="section-hd">
        <h2 class="section-hd-title">🔒 Sealed Capsules</h2>
        <span class="section-count"><?=$sealed_count?> vault<?=$sealed_count!==1?'s':''?></span>
      </div>
      <div class="vault-grid" id="gridSealed">
      <?php if($sealed): foreach($sealed as $v):
        $mico=$mood_ico[$v['mood']]??'💜';
        $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
        $rc=(int)$v['recipient_count']; $cc=(int)$v['collab_count'];
        $dinfo=$design_labels[$v['capsule_design']]??$design_labels['default'];
        $sealed_ts=!empty($v['sealed_at'])?strtotime($v['sealed_at']):strtotime($v['created_at']);
        $grace_deadline=$sealed_ts+(24*3600);
        $in_grace=(time()<=$grace_deadline);
        $su_arr=$v['shared_users']?explode('|||',$v['shared_users']):[];
        $sg_arr=$v['shared_groups']?parse_sg($v['shared_groups']):[];
        $total_shares=count($su_arr)+count($sg_arr);
        $is_shared=$total_shares>0;
        $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
      ?>
        <div class="vcard clickable"
             id="vcard-<?=$v['id']?>"
             data-id="<?=$v['id']?>"
             data-title="<?=htmlspecialchars(strtolower($v['title']))?>"
             data-rawtitle="<?=htmlspecialchars($v['title'])?>"
             data-unlock="<?=strtotime($v['unlock_date'])?>"
             data-created="<?=strtotime($v['created_at'])?>"
             data-mood="<?=htmlspecialchars($v['mood'])?>"
             data-story="<?=htmlspecialchars($v['story']??'')?>"
             data-files="<?=(int)$v['file_count']?>"
             data-cover="<?=htmlspecialchars($v['cover_path']??'')?>"
             data-vis="<?=htmlspecialchars($v['visibility'])?>"
             data-status="sealed" data-state="locked" data-shared="<?=$is_shared?'1':'0'?>"
             data-capsule-color="<?=htmlspecialchars($v['capsule_color'])?>"
             data-capsule-design="<?=htmlspecialchars($v['capsule_design'])?>"
             data-collab-count="<?=$cc?>"
             data-collab-names="<?=htmlspecialchars($v['collab_names']??'')?>"
             data-recipient-count="<?=$rc?>"
             data-recipient-names="<?=htmlspecialchars($v['recipient_names']??'')?>"
             data-in-grace="<?=$in_grace?'1':'0'?>" data-grace-deadline="<?=$grace_deadline?>"
             onclick="showVaultDetails(this,event)"
             style="border-top:3px solid <?=htmlspecialchars($v['capsule_color']??'#FF6B5B')?>">
          <div class="vault-checkbox-wrap"><input type="checkbox" class="vault-checkbox" data-id="<?=$v['id']?>"></div>
          <div class="vs-badge <?=$in_grace?'vs-grace':''?>"><?=$in_grace?'⚡ Grace':'🔒 Sealed'?></div>
          <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph" style="background:<?=$ctheme['gradient']?>;color:<?=$ctheme['text']?>"><?=$mico?></div><?php endif;?>
          <div class="vcard-body">
            <div class="vcard-vis-row">
              <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
              <div class="capsule-dot" style="background:<?=htmlspecialchars($v['capsule_color'])?>" title="<?=$dinfo['ico'].' '.$dinfo['label']?>"></div>
            </div>
            <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="vcard-date">🔓 <?=date('M j, Y · g:ia',strtotime($v['unlock_date']))?></div>
            <div class="vcard-files">📎 <?=(int)$v['file_count']?> file<?=$v['file_count']!=1?'s':''?> · 📬 <?=$rc?> recipient<?=$rc!=1?'s':''?></div>
            <?php if($in_grace):?>
              <div class="ew-row grace-info">⚡ Grace: <span class="ew-countdown" data-deadline="<?=$grace_deadline?>">–</span></div>
            <?php else:?>
              <div class="ew-row expired">🔒 Locked until <?=date('M j, Y',strtotime($v['unlock_date']))?></div>
            <?php endif;?>
            <?php if($is_shared):?>
            <div class="shared-badge">
              <span>👥 Shared with <?=$total_shares?></span>
              <button class="shared-badge-toggle stop-prop" onclick="toggleSharedNames(<?=$v['id']?>)" id="sbt-<?=$v['id']?>">▼</button>
            </div>
            <div class="shared-names" id="snames-<?=$v['id']?>">
              <?php foreach($su_arr as $su):?><span class="shared-name-tag stop-prop">@<?=htmlspecialchars($su)?><button class="untag stop-prop" onclick="unshareUser(<?=$v['id']?>,'<?=htmlspecialchars($su,ENT_QUOTES)?>')">✕</button></span><?php endforeach;?>
              <?php foreach($sg_arr as $sg):?><span class="shared-group-tag stop-prop">👥 <?=htmlspecialchars($sg['name'])?><button class="untag stop-prop" onclick="unshareGroup(<?=$v['id']?>,<?=$sg['id']?>,'<?=htmlspecialchars($sg['name'],ENT_QUOTES)?>')">✕</button></span><?php endforeach;?>
            </div>
            <?php endif;?>
          </div>
        </div>
      <?php endforeach; else:?>
        <div class="empty-state">
          <span style="font-size:3rem;display:block;margin-bottom:10px">🔒</span>
          <h3>No sealed capsules</h3>
          <p style="font-size:.88rem;color:var(--txt2);font-weight:600">Seal a draft to lock it in time.</p>
        </div>
      <?php endif;?>
      </div>
    </div>

    <hr class="section-divider">

    <!-- ══ OPENED ══ -->
    <div class="vault-section" id="section-opened">
      <div class="section-hd">
        <h2 class="section-hd-title">🔓 Opened Capsules</h2>
        <span class="section-count"><?=$opened_count?> vault<?=$opened_count!==1?'s':''?></span>
      </div>
      <div class="vault-grid" id="gridOpened">
      <?php if($opened): foreach($opened as $v):
        $mico=$mood_ico[$v['mood']]??'💜';
        $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
        $rc=(int)$v['recipient_count']; $cc=(int)$v['collab_count'];
        $dinfo=$design_labels[$v['capsule_design']]??$design_labels['default'];
        $su_arr=$v['shared_users']?explode('|||',$v['shared_users']):[];
        $sg_arr=$v['shared_groups']?parse_sg($v['shared_groups']):[];
        $total_shares=count($su_arr)+count($sg_arr);
        $is_shared=$total_shares>0;
        $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
      ?>
        <div class="vcard clickable"
             id="vcard-<?=$v['id']?>"
             data-id="<?=$v['id']?>"
             data-title="<?=htmlspecialchars(strtolower($v['title']))?>"
             data-rawtitle="<?=htmlspecialchars($v['title'])?>"
             data-unlock="<?=strtotime($v['unlock_date'])?>"
             data-created="<?=strtotime($v['created_at'])?>"
             data-mood="<?=htmlspecialchars($v['mood'])?>"
             data-story="<?=htmlspecialchars($v['story']??'')?>"
             data-files="<?=(int)$v['file_count']?>"
             data-cover="<?=htmlspecialchars($v['cover_path']??'')?>"
             data-vis="<?=htmlspecialchars($v['visibility'])?>"
             data-status="opened" data-state="open" data-shared="<?=$is_shared?'1':'0'?>"
             data-capsule-color="<?=htmlspecialchars($v['capsule_color'])?>"
             data-capsule-design="<?=htmlspecialchars($v['capsule_design'])?>"
             data-collab-count="<?=$cc?>"
             data-collab-names="<?=htmlspecialchars($v['collab_names']??'')?>"
             data-recipient-count="<?=$rc?>"
             data-recipient-names="<?=htmlspecialchars($v['recipient_names']??'')?>"
             data-in-grace="0" data-grace-deadline="0"
             onclick="showVaultDetails(this,event)"
             style="border-top:3px solid <?=htmlspecialchars($v['capsule_color']??'#FF6B5B')?>">
          <div class="vault-checkbox-wrap"><input type="checkbox" class="vault-checkbox" data-id="<?=$v['id']?>"></div>
          <div class="vs-badge vs-open">🔓 Open</div>
          <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph" style="background:<?=$ctheme['gradient']?>;color:<?=$ctheme['text']?>"><?=$mico?></div><?php endif;?>
          <div class="vcard-body">
            <div class="vcard-vis-row">
              <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
              <div class="capsule-dot" style="background:<?=htmlspecialchars($v['capsule_color'])?>" title="<?=$dinfo['ico'].' '.$dinfo['label']?>"></div>
            </div>
            <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="vcard-date">🔓 Opened: <?=date('M j, Y',strtotime($v['unlock_date']))?></div>
            <div class="vcard-files">📎 <?=(int)$v['file_count']?> file<?=$v['file_count']!=1?'s':''?> · 📬 <?=$rc?> recipient<?=$rc!=1?'s':''?></div>
            <div class="ew-row open-info">🔓 Vault is open</div>
            <?php if($is_shared):?>
            <div class="shared-badge">
              <span>👥 Shared with <?=$total_shares?></span>
              <button class="shared-badge-toggle stop-prop" onclick="toggleSharedNames(<?=$v['id']?>)" id="sbt-<?=$v['id']?>">▼</button>
            </div>
            <div class="shared-names" id="snames-<?=$v['id']?>">
              <?php foreach($su_arr as $su):?><span class="shared-name-tag stop-prop">@<?=htmlspecialchars($su)?><button class="untag stop-prop" onclick="unshareUser(<?=$v['id']?>,'<?=htmlspecialchars($su,ENT_QUOTES)?>')">✕</button></span><?php endforeach;?>
              <?php foreach($sg_arr as $sg):?><span class="shared-group-tag stop-prop">👥 <?=htmlspecialchars($sg['name'])?><button class="untag stop-prop" onclick="unshareGroup(<?=$v['id']?>,<?=$sg['id']?>,'<?=htmlspecialchars($sg['name'],ENT_QUOTES)?>')">✕</button></span><?php endforeach;?>
            </div>
            <?php endif;?>
          </div>
        </div>
      <?php endforeach; else:?>
        <div class="empty-state">
          <span style="font-size:3rem;display:block;margin-bottom:10px">🔓</span>
          <h3>No opened capsules yet</h3>
          <p style="font-size:.88rem;color:var(--txt2);font-weight:600">Capsules appear here once their unlock date passes.</p>
        </div>
      <?php endif;?>
      </div>
    </div>

    <!-- ══ COLLABORATING ON (only if exists) ══ -->
    <?php if(!empty($collab_vaults)):?>
    <hr class="section-divider">
    <div class="vault-section" id="section-collab">
      <div class="section-hd">
        <h2 class="section-hd-title">🤝 Collaborating On</h2>
        <span class="section-count"><?=count($collab_vaults)?> vault<?=count($collab_vaults)!==1?'s':''?></span>
      </div>
      <div class="vault-grid">
      <?php foreach($collab_vaults as $v):
        $mico=$mood_ico[$v['mood']]??'💜';
        $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
      ?>
        <div class="vcard"
             data-id="<?=$v['id']?>" data-rawtitle="<?=htmlspecialchars($v['title'])?>"
             data-title="<?=htmlspecialchars(strtolower($v['title']))?>" data-mood="<?=htmlspecialchars($v['mood'])?>"
             data-story="<?=htmlspecialchars($v['story']??'')?>" data-files="<?=(int)$v['file_count']?>"
             data-cover="<?=htmlspecialchars($v['cover_path']??'')?>" data-vis="<?=htmlspecialchars($v['visibility'])?>"
             data-status="collab" data-state="locked"
             data-unlock="<?=strtotime($v['unlock_date'])?>" data-created="<?=strtotime($v['created_at'])?>"
             onclick="showCollabVaultDetails(this,event)" style="cursor:pointer">
          <div class="vs-badge vs-draft">🤝 Collab</div>
          <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph"><?=$mico?></div><?php endif;?>
          <div class="vcard-body">
            <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
            <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="vcard-date">🔓 <?=date('M j, Y · g:ia',strtotime($v['unlock_date']))?></div>
            <div class="vcard-files">📎 <?=(int)$v['file_count']?> file<?=$v['file_count']!=1?'s':''?></div>
            <div class="shared-badge"><span>👤 By <a href="user_profile.php?id=<?=$v['user_id']?>" style="color:var(--teal);font-weight:800;text-decoration:none" onclick="event.stopPropagation()">@<?=htmlspecialchars($v['owner_name'])?></a></span></div>
          </div>
        </div>
      <?php endforeach;?>
      </div>
    </div>
    <?php endif;?>

    <!-- ══ SHARED WITH ME ══ -->
    <hr class="section-divider">
    <div id="section-shared" style="padding-top:4px">
      <div class="section-hd">
        <h2 class="section-hd-title">📬 Shared With Me</h2>
        <span class="section-count"><?=$swm_total?> vault<?=$swm_total!==1?'s':''?></span>
      </div>
      <?php if($swm_total===0):?>
        <div class="empty-state">
          <span style="font-size:3rem;display:block;margin-bottom:8px">📭</span>
          <h3>Nothing shared with you yet</h3>
          <p style="font-size:.85rem;color:var(--txt2);font-weight:600">When a friend shares a vault with you, it will appear here.</p>
        </div>
      <?php else:?>
        <div class="vault-grid">
        <?php foreach($shared_with_me as $v):
          $is_open=strtotime($v['unlock_date'])<=time();
          $mico=$mood_ico[$v['mood']]??'💜';
          $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
        ?>
          <div class="vcard"
               data-id="<?=$v['id']?>" data-rawtitle="<?=htmlspecialchars($v['title'])?>"
               data-mood="<?=htmlspecialchars($v['mood'])?>" data-story="<?=htmlspecialchars($v['story']??'')?>"
               data-files="<?=(int)$v['file_count']?>" data-cover="<?=htmlspecialchars($v['cover_path']??'')?>"
               data-vis="<?=htmlspecialchars($v['visibility'])?>" data-state="<?=$is_open?'open':'locked'?>"
               data-unlock="<?=strtotime($v['unlock_date'])?>" data-created="<?=strtotime($v['created_at'])?>"
               data-swm="1" onclick="showSharedVaultDetails(this,event)" style="cursor:pointer">
            <div class="vs-badge <?=$is_open?'vs-open':''?>"><?=$is_open?'🔓 Open':'🔒 Sealed'?></div>
            <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph"><?=$mico?></div><?php endif;?>
            <div class="vcard-body">
              <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
              <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
              <div class="vcard-date">🔓 <?=date('M j, Y · g:ia',strtotime($v['unlock_date']))?></div>
              <div class="vcard-files">📎 <?=(int)$v['file_count']?> files</div>
              <div class="shared-badge"><span>👤 From <a href="user_profile.php?id=<?=$v['user_id']?>" style="color:var(--teal);font-weight:800;text-decoration:none" onclick="event.stopPropagation()">@<?=htmlspecialchars($v['owner_name'])?></a></span></div>
            </div>
          </div>
        <?php endforeach;?>
        <?php foreach($group_shared_with_me as $v):
          $is_open=strtotime($v['unlock_date'])<=time();
          $mico=$mood_ico[$v['mood']]??'💜';
          $vis_ico=['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']]??'🔒';
        ?>
          <div class="vcard"
               data-id="<?=$v['id']?>" data-rawtitle="<?=htmlspecialchars($v['title'])?>"
               data-mood="<?=htmlspecialchars($v['mood'])?>" data-story="<?=htmlspecialchars($v['story']??'')?>"
               data-files="<?=(int)$v['file_count']?>" data-cover="<?=htmlspecialchars($v['cover_path']??'')?>"
               data-vis="<?=htmlspecialchars($v['visibility'])?>" data-state="<?=$is_open?'open':'locked'?>"
               data-unlock="<?=strtotime($v['unlock_date'])?>" data-created="<?=strtotime($v['created_at'])?>"
               data-swm="1" onclick="showSharedVaultDetails(this,event)" style="cursor:pointer">
            <div class="vs-badge <?=$is_open?'vs-open':''?>"><?=$is_open?'🔓 Open':'🔒 Sealed'?></div>
            <?php if(!empty($v['cover_path'])):?><img class="vcard-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'"><?php else:?><div class="vcard-cover-ph"><?=$mico?></div><?php endif;?>
            <div class="vcard-body">
              <div class="vcard-vis"><?=$vis_ico?> <?=strtoupper($v['visibility'])?></div>
              <div class="vcard-title"><?=htmlspecialchars($v['title'])?></div>
              <div class="vcard-date">🔓 <?=date('M j, Y · g:ia',strtotime($v['unlock_date']))?></div>
              <div class="vcard-files">📎 <?=(int)$v['file_count']?> files</div>
              <div class="shared-badge"><span>👤 From <a href="user_profile.php?id=<?=$v['user_id']?>" style="color:var(--teal);font-weight:800;text-decoration:none" onclick="event.stopPropagation()">@<?=htmlspecialchars($v['owner_name'])?></a> via 👥 <?=htmlspecialchars($v['group_name'])?></span></div>
            </div>
          </div>
        <?php endforeach;?>
        </div>
      <?php endif;?>
    </div>

  </div><!-- .mc-body -->
</div><!-- .main-card -->

<!-- RIGHT PANEL -->
<div id="rpOverlay"></div>
<div class="r-panel" id="rPanel">
  <button class="rp-close-mobile" onclick="closeRPanel()">✕</button>
  <div class="rp-inner" id="rpInner">
    <div class="rp-empty">
      <div class="rp-empty-ico">👈</div>
      <div class="rp-empty-txt">Select a Vault</div>
      <p style="font-size:.84rem;font-weight:600;opacity:.7">Click any vault card to view details, edit, or share.</p>
    </div>
  </div>
</div>
</div><!-- .root -->

<!-- BULK BAR -->
<div class="bulk-bar" id="bulkBar">
  <span class="bulk-count" id="bulkCount">0 selected</span>
  <button class="bulk-btn bb-archive" id="bulkArchiveBtn">📦 Archive Selected</button>
  <button class="bulk-btn bb-clear"   id="bulkClearBtn">✕ Clear</button>
</div>

<!-- SEAL MODAL -->
<div class="modal-overlay" id="sealModal">
  <div class="modal-box">
    <span class="modal-icon">🔒</span>
    <h3 class="modal-title">Seal This Vault?</h3>
    <p class="modal-desc" style="color:var(--coral);font-weight:800;font-size:1rem;margin-bottom:8px" id="sealVaultTitle"></p>
    <p class="modal-desc">This starts the <strong>24-hour grace period</strong>. After that it's permanently locked until the unlock date. Recipients &amp; collaborators will be notified right away.</p>
    <div class="modal-btns">
      <form method="POST" action="../core/vault_logic.php" style="display:contents">
        <input type="hidden" name="action" value="seal">
        <input type="hidden" name="vault_id" id="sealVaultIdInput" value="">
        <button type="submit" class="btn-cute" style="background:var(--teal);box-shadow:0 8px 20px rgba(29,158,117,.3)">🔒 Yes, Seal It</button>
      </form>
      <button class="btn-cute secondary" onclick="closeM('sealModal')">Keep Editing</button>
    </div>
  </div>
</div>
<!-- SHARE MODAL -->
<div class="modal-overlay" id="shareModal">
  <div class="modal-box">
    <span class="modal-icon">📤</span>
    <h3 class="modal-title">Share Vault</h3>
    <div class="share-wrap">
      <div style="font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--coral);margin-bottom:12px;text-align:center" id="shareVaultTitle"></div>
      <input type="text" class="share-search" id="friendSearchInput" placeholder="Search friends..." autocomplete="off">
      <div class="share-drop" id="friendSearchDrop"></div>
      <div id="selectedFriendWrap" style="text-align:center"></div>
    </div>
    <div class="modal-btns">
      <button class="btn-cute" id="confirmShareBtn">Share Vault →</button>
      <button class="btn-cute secondary" onclick="closeM('shareModal')">Cancel</button>
    </div>
  </div>
</div>
<!-- ARCHIVE MODAL -->
<div class="modal-overlay" id="archiveModal">
  <div class="modal-box">
    <span class="modal-icon">📦</span>
    <h3 class="modal-title">Archive Vault?</h3>
    <p class="modal-desc">It will move to your Archive. You can restore it anytime.</p>
    <div class="modal-btns">
      <button class="btn-cute" style="background:var(--gold);color:#000" id="confirmArchiveBtn">Yes, Archive</button>
      <button class="btn-cute secondary" onclick="closeM('archiveModal')">Cancel</button>
    </div>
  </div>
</div>
<!-- DELETE MODAL -->
<div class="modal-overlay" id="cancelModal">
  <div class="modal-box">
    <span class="modal-icon">🗑️</span>
    <h3 class="modal-title">Delete Vault?</h3>
    <p class="modal-desc" style="color:var(--red)">This will permanently delete the vault and all its files. This cannot be undone.</p>
    <div class="modal-btns">
      <button class="btn-cute" style="background:var(--red);color:#fff" id="confirmCancelBtn">Permanently Delete</button>
      <button class="btn-cute secondary" onclick="closeM('cancelModal')">Keep It</button>
    </div>
  </div>
</div>
<!-- BULK MODAL -->
<div class="modal-overlay" id="bulkModal">
  <div class="modal-box">
    <span class="modal-icon">📦</span>
    <h3 class="modal-title">Bulk Archive</h3>
    <p class="modal-desc" id="bulkModalDesc"></p>
    <div class="modal-btns">
      <button class="btn-cute" style="background:var(--gold);color:#000" id="confirmBulkBtn">Archive All</button>
      <button class="btn-cute secondary" onclick="closeM('bulkModal')">Cancel</button>
    </div>
  </div>
</div>

<?php if($toast):?>
<div class="toast toast-<?=$toast[1]?>" id="toastEl"><?=$toast[0]?></div>
<?php endif;?>

<script>
/* CURSOR */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.clickable,.ls-icon,.mc-user,.ftab,.bulk-toggle,.lt-btn').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});
/* SIDEBAR */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});
/* MODALS */
function openM(id){document.getElementById(id).classList.add('open')}
function closeM(id){document.getElementById(id).classList.remove('open')}
document.querySelectorAll('.modal-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)m.classList.remove('open')}));
/* LAYOUT */
const btnGrid=document.getElementById('btnGrid'),btnList=document.getElementById('btnList');
const allGrids=document.querySelectorAll('.vault-grid');
if(localStorage.getItem('vault-layout')==='list') setListLayout();
btnGrid.addEventListener('click',setGridLayout);btnList.addEventListener('click',setListLayout);
function setGridLayout(){allGrids.forEach(g=>g.classList.remove('list-view'));btnGrid.classList.add('on');btnList.classList.remove('on');localStorage.setItem('vault-layout','grid')}
function setListLayout(){allGrids.forEach(g=>g.classList.add('list-view'));btnList.classList.add('on');btnGrid.classList.remove('on');localStorage.setItem('vault-layout','list')}
/* FILTER TABS */
const SECTION_IDS=['section-drafts','section-sealed','section-opened','section-collab'];
const TAB_SECTION={draft:'section-drafts',sealed:'section-sealed',opened:'section-opened'};
function filterSections(f){
  if(f==='all'){SECTION_IDS.forEach(id=>{const el=document.getElementById(id);if(el)el.style.display=''});}
  else if(f==='shared'){SECTION_IDS.forEach(id=>{const el=document.getElementById(id);if(el)el.style.display='none'});document.getElementById('section-shared')?.scrollIntoView({behavior:'smooth',block:'start'});}
  else{const target=TAB_SECTION[f]||null;SECTION_IDS.forEach(id=>{const el=document.getElementById(id);if(!el)return;el.style.display=(id===target)?'':'none';});}
}
document.querySelectorAll('.ftab').forEach(tab=>{
  tab.addEventListener('click',()=>{document.querySelectorAll('.ftab').forEach(t=>t.classList.remove('on'));tab.classList.add('on');filterSections(tab.dataset.f);});
});
(function(){
  const ut='<?=$active_tab?>';
  if(ut!=='all'){const b=document.querySelector(`.ftab[data-f="${ut}"]`);if(b){document.querySelectorAll('.ftab').forEach(t=>t.classList.remove('on'));b.classList.add('on');filterSections(ut);}}
})();
/* SEARCH */
document.getElementById('vaultSearch').addEventListener('input',function(){
  const q=this.value.toLowerCase().trim();
  document.querySelectorAll('.vault-grid').forEach(grid=>{grid.querySelectorAll('.vcard[data-title]').forEach(c=>{c.style.display=(!q||c.dataset.title.includes(q))?'':'none';});});
});
/* SORT */
document.getElementById('sortSel').addEventListener('change',function(){
  document.querySelectorAll('.vault-grid').forEach(grid=>{
    const cards=[...grid.querySelectorAll('.vcard')];
    cards.sort((a,b)=>{
      if(this.value==='newest')return b.dataset.created-a.dataset.created;
      if(this.value==='oldest')return a.dataset.created-b.dataset.created;
      if(this.value==='unlock')return a.dataset.unlock-b.dataset.unlock;
      if(this.value==='title')return(a.dataset.title||'').localeCompare(b.dataset.title||'');
      return 0;
    });
    cards.forEach(c=>grid.appendChild(c));
  });
});
/* SHARED NAMES */
function toggleSharedNames(id){const box=document.getElementById('snames-'+id);const open=box.classList.toggle('open');document.getElementById('sbt-'+id).textContent=open?'▲':'▼';}
function unshareUser(vaultId,username){if(!confirm('Remove share with @'+username+'?'))return;window.location.href=`../core/vault_logic.php?action=unshare&vault_id=${vaultId}&username=${encodeURIComponent(username)}`;}
function unshareGroup(vaultId,groupId,groupName){if(!confirm('Remove share with group "'+groupName+'"?'))return;window.location.href=`../core/vault_logic.php?action=unshare&vault_id=${vaultId}&group_id=${groupId}`;}
/* GRACE COUNTDOWNS ON CARDS */
function updateCountdowns(){
  const now=Math.floor(Date.now()/1000);
  document.querySelectorAll('.ew-countdown').forEach(el=>{
    const left=parseInt(el.dataset.deadline)-now;
    if(left<=0){const row=el.closest('.ew-row');if(row){row.innerHTML='⏰ Grace period expired';row.className='ew-row expired';}return;}
    const h=Math.floor(left/3600),m=Math.floor((left%3600)/60),s=left%60;
    el.textContent=h>0?`${h}h ${m}m ${s}s`:m>0?`${m}m ${s}s`:`${s}s`;
  });
}
updateCountdowns();setInterval(updateCountdowns,1000);
/* CONSTS */
const MOOD_ICOS={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
const VIS_ICOS={private:'🔒',public:'🌍',friends:'👥'};
const DESIGN_LABELS={default:{ico:'🛡️',label:'Classic'},classic:{ico:'📜',label:'Vintage'},pastel:{ico:'🌸',label:'Pastel'},midnight:{ico:'🌙',label:'Midnight'},aurora:{ico:'🌌',label:'Aurora'},obsidian:{ico:'🖤',label:'Obsidian'},sakura:{ico:'🌺',label:'Sakura'}};
/* GRACE COUNTDOWN IN RIGHT PANEL */
let rpGraceTimer=null;
function startRpGraceCountdown(deadline){
  clearInterval(rpGraceTimer);
  rpGraceTimer=setInterval(()=>{
    const el=document.getElementById('rpGraceCountdown');
    if(!el){clearInterval(rpGraceTimer);return;}
    const rem=Math.max(0,deadline-Math.floor(Date.now()/1000));
    if(rem===0){el.textContent='Grace period expired';clearInterval(rpGraceTimer);return;}
    const h=String(Math.floor(rem/3600)).padStart(2,'0'),m=String(Math.floor((rem%3600)/60)).padStart(2,'0'),s=String(rem%60).padStart(2,'0');
    el.textContent=`${h}:${m}:${s}`;
  },1000);
}
/* ════ CAPSULE GRADIENT (mirrors PHP capsule_theme) ════ */
function capsuleGradient(color,design){
  color=color||'#FF6B5B';design=design||'default';
  const hex=color.replace('#','');
  const r=parseInt(hex.substring(0,2),16),g=parseInt(hex.substring(2,4),16),b=parseInt(hex.substring(4,6),16);
  const dr='#'+[r,g,b].map(c=>Math.max(0,Math.floor(c*0.6)).toString(16).padStart(2,'0')).join('');
  const grads={
    default:`linear-gradient(135deg,${color} 0%,${dr} 100%)`,
    classic:`linear-gradient(145deg,#f5e6c8 0%,${color}88 60%,${dr}cc 100%)`,
    pastel:`linear-gradient(135deg,${color}66 0%,#fff4f4 60%,${color}44 100%)`,
    midnight:`linear-gradient(145deg,#0f0f1a 0%,${color}99 50%,#1a1a2e 100%)`,
    aurora:`linear-gradient(135deg,${color} 0%,#7c3aedaa 50%,${dr} 100%)`,
    obsidian:`linear-gradient(145deg,#111111 0%,${color}77 60%,#1a1a1a 100%)`,
    sakura:`linear-gradient(135deg,${color}88 0%,#fce4ec 50%,${color}55 100%)`,
  };
  return grads[design]||grads.default;
}

/* ════ SHOW VAULT DETAILS — Creator's own vaults ════ */
let bulkMode=false;
function showVaultDetails(card,event){
  if(event&&(event.target.closest('.stop-prop')||event.target.closest('.vault-checkbox-wrap')))return;
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  if(!bulkMode)card.classList.add('selected');
  const d=card.dataset;
  const status=d.status;
  const inGrace=d.inGrace==='1';
  const graceDeadline=parseInt(d.graceDeadline||0);
  const collabNames=d.collabNames?d.collabNames.split('|||').filter(Boolean):[];
  const recipientNames=d.recipientNames?d.recipientNames.split('|||').filter(Boolean):[];
  const unlockDate=new Date(parseInt(d.unlock)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const capsuleColor=d.capsuleColor||'#FF6B5B';
  const dinfo=DESIGN_LABELS[d.capsuleDesign||'default']||{ico:'🛡️',label:'Classic'};
  const safeTitle=(d.rawtitle||'').replace(/'/g,"\\'");
  const coverHtml=d.cover?`<img src="../../${d.cover}" class="rp-cover" onerror="this.style.display='none'">`:`<div class="rp-cover-ph">${MOOD_ICOS[d.mood]||'💜'}</div>`;
  const capsuleHtml=`<div class="rp-capsule-row"><div class="rp-capsule-swatch" style="background:${capsuleColor}"></div><div class="rp-capsule-txt">${dinfo.ico} ${dinfo.label}<small>${capsuleColor}</small></div></div>`;
  const collabHtml=`<div class="rp-tag-section"><div class="rp-tag-lbl">🤝 Collaborators (${collabNames.length})</div><div class="rp-tags">${collabNames.length?collabNames.map(n=>`<span class="rp-tag">@${n}</span>`).join(''):`<span class="rp-tag-empty">No collaborators yet</span>`}</div></div>`;
  const recipientHtml=`<div class="rp-tag-section"><div class="rp-tag-lbl">📬 Recipients (${recipientNames.length})</div><div class="rp-tags">${recipientNames.length?recipientNames.map(n=>`<span class="rp-tag">@${n}</span>`).join(''):`<span class="rp-tag-empty">No recipients yet</span>`}</div></div>`;
  let statusBlock='',actionsHtml='';
  if(status==='draft'){
    statusBlock=`<div class="rp-sbox" style="background:rgba(245,166,35,.2);border-color:rgba(245,166,35,.4)"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val">✏️ Draft</div></div>`;
    actionsHtml=`<div class="rp-actions">
      <a href="vault_form.php?id=${d.id}" class="rp-btn rp-btn-main">✏️ Edit Draft</a>
      <button class="rp-btn rp-btn-gold" onclick="openSealModal(${d.id},'${safeTitle}')">🔒 Seal Vault</button>
      ${d.vis!=='private'?`<button class="rp-btn rp-btn-sec stop-prop" onclick="openShareModal(${d.id},'${safeTitle}')">📤 Share</button>`:''}
      <button class="rp-btn rp-btn-danger stop-prop" onclick="confirmCancel(${d.id})">🗑️ Delete Draft</button>
    </div>`;
  } else if(status==='sealed'&&inGrace){
    const rem=Math.max(0,graceDeadline-Math.floor(Date.now()/1000));
    const gh=String(Math.floor(rem/3600)).padStart(2,'0'),gm=String(Math.floor((rem%3600)/60)).padStart(2,'0'),gs=String(rem%60).padStart(2,'0');
    statusBlock=`
      <div class="rp-sbox" style="background:rgba(29,158,117,.2);border-color:rgba(29,158,117,.4)"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val">⚡ Grace Period</div></div>
      <div class="rp-grace-bar"><div class="rp-grace-lbl">⚡ Grace period remaining</div><div class="rp-grace-countdown" id="rpGraceCountdown" data-deadline="${graceDeadline}">${gh}:${gm}:${gs}</div></div>`;
    actionsHtml=`<div class="rp-actions">
      <a href="vault_form.php?id=${d.id}" class="rp-btn rp-btn-main">✏️ Edit (Grace Period)</a>
      ${d.vis!=='private'?`<button class="rp-btn rp-btn-sec stop-prop" onclick="openShareModal(${d.id},'${safeTitle}')">📤 Share</button>`:''}
      <button class="rp-btn rp-btn-danger stop-prop" onclick="confirmCancel(${d.id})">🗑️ Cancel &amp; Delete</button>
    </div>`;
  } else if(status==='sealed'){
    statusBlock=`
      <div class="rp-sbox"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val">🔒 Sealed</div></div>
      <div class="rp-locked-box"><div class="rp-locked-lbl">🔒 Permanently locked — unlocks on ${unlockDate}</div></div>`;
    actionsHtml=`<div class="rp-actions"><div class="rp-btn rp-btn-sec disabled">🔒 Locked Until Unlock Date</div></div>`;
  } else if(status==='opened'){
    statusBlock=`<div class="rp-sbox" style="background:rgba(29,158,117,.2);border-color:rgba(29,158,117,.4)"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val">🔓 Opened</div></div>`;
    actionsHtml=`<div class="rp-actions">
      <a href="view_vault.php?id=${d.id}" class="rp-btn rp-btn-main">🔓 Open Vault</a>
      ${d.vis!=='private'?`<button class="rp-btn rp-btn-sec stop-prop" onclick="openShareModal(${d.id},'${safeTitle}')">📤 Share</button>`:''}
      <button class="rp-btn rp-btn-warn stop-prop" onclick="confirmArchive(${d.id})">📦 Archive</button>
    </div>`;
  }
  document.getElementById('rpInner').innerHTML=`
    ${coverHtml}
    <div><span class="rp-mood-pill">${MOOD_ICOS[d.mood]||'💜'} ${d.mood}</span></div>
    <div class="rp-title">${d.rawtitle}</div>
    <div class="rp-stats-grid">
      ${statusBlock}
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'🔒'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">📎 ${d.files}</div></div>
    </div>
    ${capsuleHtml}
    ${collabHtml}
    ${recipientHtml}
    <div class="rp-story">${d.story?d.story.replace(/\n/g,'<br>'):'<em style="opacity:.6">No story attached.</em>'}</div>
    ${actionsHtml}
  `;
  if(status==='sealed'&&inGrace) startRpGraceCountdown(graceDeadline);
  document.getElementById('rPanel').style.background=capsuleGradient(d.capsuleColor,d.capsuleDesign);
  if(window.innerWidth<=1050){document.getElementById('rPanel').classList.add('mobile-open');document.getElementById('rpOverlay').classList.add('open');}
}
/* ════ COLLAB VAULT DETAILS ════ */
function showCollabVaultDetails(card,event){
  if(event&&event.target.closest('.stop-prop'))return;
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));card.classList.add('selected');
  const d=card.dataset;
  const unlockDate=new Date(parseInt(d.unlock)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const coverHtml=d.cover?`<img src="../../${d.cover}" class="rp-cover" onerror="this.style.display='none'">`:`<div class="rp-cover-ph">${MOOD_ICOS[d.mood]||'💜'}</div>`;
  document.getElementById('rpInner').innerHTML=`
    ${coverHtml}
    <div><span class="rp-mood-pill">${MOOD_ICOS[d.mood]||'💜'} ${d.mood}</span></div>
    <div class="rp-title">${d.rawtitle}</div>
    <div><span class="rp-role-badge">🤝 You are a Collaborator</span></div>
    <div class="rp-stats-grid">
      <div class="rp-sbox" style="background:rgba(245,166,35,.2);border-color:rgba(245,166,35,.4)"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val">✏️ Draft</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'🔒'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">📎 ${d.files}</div></div>
    </div>
    <div class="rp-story">${d.story?d.story.replace(/\n/g,'<br>'):'<em style="opacity:.6">No story attached.</em>'}</div>
    <div class="rp-actions"><a href="vault_form.php?id=${d.id}" class="rp-btn rp-btn-main">✏️ Add Files (Collaborator)</a></div>
  `;
  document.getElementById('rPanel').style.background=capsuleGradient(d.capsuleColor||'#FF6B5B',d.capsuleDesign||'default');
  if(window.innerWidth<=1050){document.getElementById('rPanel').classList.add('mobile-open');document.getElementById('rpOverlay').classList.add('open');}
}
/* ════ SHARED VAULT DETAILS — read-only ════ */
function showSharedVaultDetails(card,event){
  if(event&&event.target.closest('.stop-prop'))return;
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));card.classList.add('selected');
  const d=card.dataset;const isOpen=d.state==='open';
  const unlockDate=new Date(parseInt(d.unlock)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const coverHtml=d.cover?`<img src="../../${d.cover}" class="rp-cover" onerror="this.style.display='none'">`:`<div class="rp-cover-ph">${MOOD_ICOS[d.mood]||'💜'}</div>`;
  document.getElementById('rpInner').innerHTML=`
    ${coverHtml}
    <div><span class="rp-mood-pill">${MOOD_ICOS[d.mood]||'💜'} ${d.mood}</span></div>
    <div class="rp-title">${d.rawtitle}</div>
    <div class="rp-stats-grid">
      <div class="rp-sbox"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val" style="${isOpen?'color:#A8F0D0':''}">${isOpen?'🔓 Unlocked':'🔒 Sealed'}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'🔒'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">📎 ${d.files} attached</div></div>
    </div>
    <div class="rp-story">${d.story?d.story.replace(/\n/g,'<br>'):'<em style="opacity:.6">No story attached.</em>'}</div>
    <div class="rp-actions">${isOpen?`<a href="view_vault.php?id=${d.id}" class="rp-btn rp-btn-main">🔓 Open Vault</a>`:'<div class="rp-btn rp-btn-sec disabled" style="opacity:.4;pointer-events:none">🔒 Not unlocked yet</div>'}</div>
  `;
  if(window.innerWidth<=1050){document.getElementById('rPanel').classList.add('mobile-open');document.getElementById('rpOverlay').classList.add('open');}
}
function closeRPanel(){
  document.getElementById('rPanel').classList.remove('mobile-open');
  document.getElementById('rpOverlay').classList.remove('open');
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  document.getElementById('rPanel').style.background='var(--coral)';
  document.getElementById('rpInner').innerHTML=`<div class="rp-empty"><div class="rp-empty-ico">👈</div><div class="rp-empty-txt">Select a Vault</div><p style="font-size:.84rem;font-weight:600;opacity:.7">Click any vault card to view details, edit, or share.</p></div>`;
  clearInterval(rpGraceTimer);
}
document.getElementById('rpOverlay').addEventListener('click',closeRPanel);
/* SEAL MODAL */
function openSealModal(id,title){document.getElementById('sealVaultTitle').textContent=title;document.getElementById('sealVaultIdInput').value=id;if(window.innerWidth<=1050)closeRPanel();openM('sealModal');}
/* SHARE MODAL */
let shareVaultId=null,selectedFriendUsername=null;
function openShareModal(vaultId,vaultTitle){
  shareVaultId=vaultId;selectedFriendUsername=null;
  document.getElementById('shareVaultTitle').textContent=vaultTitle;
  document.getElementById('friendSearchInput').value='';
  document.getElementById('friendSearchDrop').innerHTML='';
  document.getElementById('friendSearchDrop').classList.remove('open');
  document.getElementById('selectedFriendWrap').innerHTML='';
  if(window.innerWidth<=1050)closeRPanel();
  openM('shareModal');
  setTimeout(()=>document.getElementById('friendSearchInput').focus(),100);
}
let fsTimer=null;
document.getElementById('friendSearchInput').addEventListener('input',function(){
  const q=this.value.trim();clearTimeout(fsTimer);
  const drop=document.getElementById('friendSearchDrop');
  if(!q){drop.classList.remove('open');return;}
  drop.innerHTML='<div style="padding:14px;text-align:center;font-size:.8rem;color:var(--txt3)">🔍 Searching...</div>';
  drop.classList.add('open');
  fsTimer=setTimeout(()=>{
    fetch(`my_vaults.php?search_friends=1&q=${encodeURIComponent(q)}`).then(r=>r.json()).then(users=>{
      if(!users.length){drop.innerHTML='<div style="padding:14px;text-align:center;font-size:.8rem;color:var(--txt3)">No friends found.</div>';return;}
      drop.innerHTML=users.map(u=>`<div class="share-item" onclick="selectFriend('${u.username}')"><div class="share-av">${u.username.substring(0,2).toUpperCase()}</div><div class="share-name">@${u.username}</div></div>`).join('');
    }).catch(()=>{drop.innerHTML='<div style="padding:14px;text-align:center;font-size:.8rem;color:var(--red)">Error.</div>';});
  },300);
});
function selectFriend(username){selectedFriendUsername=username;document.getElementById('friendSearchInput').value='';document.getElementById('friendSearchDrop').classList.remove('open');document.getElementById('selectedFriendWrap').innerHTML=`<div class="sel-friend">@${username}<button onclick="clearFriendSelection()">✕</button></div>`;}
function clearFriendSelection(){selectedFriendUsername=null;document.getElementById('selectedFriendWrap').innerHTML='';}
document.addEventListener('click',e=>{if(!e.target.closest('.share-wrap'))document.getElementById('friendSearchDrop').classList.remove('open');});
document.getElementById('confirmShareBtn').addEventListener('click',()=>{
  if(!selectedFriendUsername){alert('Select a friend first.');return;}
  if(!shareVaultId)return;
  const form=document.createElement('form');form.method='POST';form.action='../core/vault_logic.php';
  form.innerHTML=`<input name="action" value="share"><input name="vault_id" value="${shareVaultId}"><input name="friend_username" value="${selectedFriendUsername}">`;
  document.body.appendChild(form);form.submit();
});
/* ARCHIVE / CANCEL */
let arcId=null,cancId=null;
function confirmArchive(id){arcId=id;if(window.innerWidth<=1050)closeRPanel();openM('archiveModal')}
function confirmCancel(id){cancId=id;if(window.innerWidth<=1050)closeRPanel();openM('cancelModal')}
document.getElementById('confirmArchiveBtn').addEventListener('click',()=>{if(arcId)window.location.href=`../core/vault_logic.php?action=archive&status=1&id=${arcId}`;});
document.getElementById('confirmCancelBtn').addEventListener('click',()=>{if(cancId)window.location.href=`../core/vault_logic.php?action=cancel&id=${cancId}`;});
/* BULK SELECT */
const bulkBar=document.getElementById('bulkBar');
document.getElementById('bulkToggle').addEventListener('click',function(){
  bulkMode=!bulkMode;this.classList.toggle('on',bulkMode);
  document.querySelectorAll('.vault-grid').forEach(g=>g.classList.toggle('bulkMode',bulkMode));
  if(!bulkMode)clearBulk();updateBulkCount();
});
function updateBulkCount(){const n=document.querySelectorAll('.vault-checkbox:checked').length;document.getElementById('bulkCount').textContent=n+' selected';bulkBar.classList.toggle('visible',n>0&&bulkMode);}
document.addEventListener('change',e=>{if(e.target.classList.contains('vault-checkbox')){e.target.closest('.vcard').classList.toggle('selected',e.target.checked);updateBulkCount();}});
function clearBulk(){document.querySelectorAll('.vault-checkbox').forEach(cb=>{cb.checked=false;cb.closest('.vcard').classList.remove('selected')});updateBulkCount();}
document.getElementById('bulkClearBtn').addEventListener('click',clearBulk);
document.getElementById('bulkArchiveBtn').addEventListener('click',()=>{
  const ids=[...document.querySelectorAll('.vault-checkbox:checked')].map(c=>c.dataset.id);
  if(!ids.length)return;
  document.getElementById('bulkModalDesc').textContent=`Archive ${ids.length} vault${ids.length!==1?'s':''}?`;
  openM('bulkModal');
  document.getElementById('confirmBulkBtn').onclick=()=>{Promise.all(ids.map(id=>fetch(`../core/vault_logic.php?action=archive&status=1&id=${id}`))).then(()=>location.reload());};
});
/* TOAST */
const toastEl=document.getElementById('toastEl');
if(toastEl)setTimeout(()=>{toastEl.style.opacity='0';toastEl.style.transform='translateY(10px)';setTimeout(()=>toastEl.remove(),400)},3500);
</script>
</body>
</html>