<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── AJAX: friend search for share modal ──────────────────────────────────────
if (isset($_GET['search_friends'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("
        SELECT u.id, u.username
        FROM users u
        JOIN friendships f
          ON (f.user_id = ? AND f.friend_id = u.id)
          OR (f.friend_id = ? AND f.user_id  = u.id)
        WHERE f.status = 'accepted' AND u.id != ? AND u.username LIKE ?
        LIMIT 8
    ");
    $stmt->execute([$uid, $uid, $uid, '%'.$q.'%']);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// ── User tier ────────────────────────────────────────────────────────────────
$u_stmt = $pdo->prepare("SELECT subscription_tier, avatar_path, equipped_border FROM users WHERE id = ?");
$u_stmt->execute([$uid]);
$u           = $u_stmt->fetch();
$tier        = $u['subscription_tier'] ?: 'standard';
$tier_limits = ['standard'=>10,'pro'=>50,'ultra'=>PHP_INT_MAX];
$vault_limit = $tier_limits[$tier] ?? 10;

$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$my_brd = $border_css[$u['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

// ── Active vaults with shared-with (Users & Groups) via GROUP_CONCAT ─────────
$pdo->exec("SET SESSION group_concat_max_len = 10000");
$stmt = $pdo->prepare("
    SELECT v.*,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id = v.id) AS file_count,
           (SELECT GROUP_CONCAT(u2.username ORDER BY u2.username SEPARATOR '|||')
            FROM vault_shares vs2 JOIN users u2 ON vs2.user_id = u2.id
            WHERE vs2.vault_id = v.id) AS shared_users,
           (SELECT GROUP_CONCAT(CONCAT(gc.id, ':::', gc.name) ORDER BY gc.name SEPARATOR '|||')
            FROM group_vault_shares gvs JOIN group_chats gc ON gvs.group_id = gc.id
            WHERE gvs.vault_id = v.id) AS shared_groups
    FROM vaults v
    WHERE v.user_id = ? AND v.is_archived = 0
    ORDER BY v.created_at DESC
");
$stmt->execute([$uid]);
$active = $stmt->fetchAll();

$total      = count($active);
$now        = time();
$unlocked_v = array_filter($active, fn($v) => strtotime($v['unlock_date']) <= $now);
$locked_v   = $total - count($unlocked_v);
$limit_pct  = $vault_limit === PHP_INT_MAX ? 5 : min(100, round(($total / max(1,$vault_limit)) * 100));
$limit_left = $vault_limit === PHP_INT_MAX ? '∞' : max(0, $vault_limit - $total);

// ── Vaults shared WITH me by other users ─────────────────────────────────────
$pdo->exec("SET SESSION group_concat_max_len = 10000");
$swm_stmt = $pdo->prepare("
    SELECT v.*,
           u.username AS owner_name, u.avatar_path AS owner_avatar,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id = v.id) AS file_count
    FROM vault_shares vs
    JOIN vaults v ON vs.vault_id = v.id
    JOIN users u ON v.user_id = u.id
    WHERE vs.user_id = ? AND v.user_id != ? AND v.is_archived = 0
    ORDER BY v.created_at DESC
");
$swm_stmt->execute([$uid, $uid]);
$shared_with_me = $swm_stmt->fetchAll();

// Also include group-shared vaults
$gwm_stmt = $pdo->prepare("
    SELECT v.*,
           u.username AS owner_name, u.avatar_path AS owner_avatar,
           gc.name AS group_name,
           (SELECT COUNT(*) FROM vault_files WHERE vault_id = v.id) AS file_count
    FROM group_vault_shares gvs
    JOIN vaults v ON gvs.vault_id = v.id
    JOIN users u ON v.user_id = u.id
    JOIN group_chats gc ON gvs.group_id = gc.id
    JOIN group_members gm ON gvs.group_id = gm.group_id
    WHERE gm.user_id = ? AND gm.left_at IS NULL AND v.user_id != ? AND v.is_archived = 0
    ORDER BY v.created_at DESC
");
$gwm_stmt->execute([$uid, $uid]);
$group_shared_with_me = $gwm_stmt->fetchAll();

// Sidebar counts
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();

// Toast & error
$msg_key = $_GET['msg'] ?? '';
$err_key = $_GET['err'] ?? '';
$toast_map = [
    'sealed'    => ['💜 Vault sealed successfully!','teal'],
    'updated'   => ['✏️ Vault updated!','teal'],
    'shared'    => ['👥 Vault shared!','teal'],
    'unshared'  => ['🔗 Share removed.','pink'],
    'cancelled' => ['🗑️ Vault cancelled.','pink'],
    'archived'  => ['📦 Vault archived.','teal'],
];
$err_map = [
    'vault_open'   => ['⏰ Vault is already open — editing is locked.','red'],
    'edit_expired' => ['⏰ The 24hr edit window has expired.','red'],
    'denied'       => ['🚫 Access denied.','red'],
    'not_friend'   => ['👥 You can only share with friends.','red'],
    'notfound'     => ['❌ User or Group not found.','red'],
    'invalid'      => ['⚠️ Invalid request.','red'],
];
$toast = null;
if ($msg_key && isset($toast_map[$msg_key])) $toast = $toast_map[$msg_key];
elseif ($err_key && isset($err_map[$err_key])) $toast = $err_map[$err_key];

$mood_ico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Vaults — TimeVaulth</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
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

/* Limit Bar */
.limit-wrap{margin-bottom:24px;padding:0 4px;animation:fadeUp .4s .05s var(--easing) both}
.limit-header{display:flex;justify-content:space-between;font-size:.8rem;font-weight:800;color:var(--txt);margin-bottom:8px}
.limit-track{height:8px;background:var(--surf);border-radius:100px;overflow:hidden}
.limit-fill{height:100%;background:var(--coral);border-radius:100px;transition:width .8s var(--easing)}
.limit-fill.full{background:var(--red)}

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

.filter-strip{display:inline-flex;background:var(--surf);border-radius:50px;padding:6px;gap:4px}
.ftab{
  padding:8px 18px;border-radius:40px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:700;
  color:var(--txt2);background:transparent;border:none;cursor:none;transition:all .3s var(--easing);
}
.ftab:hover{color:var(--txt)}
.ftab.on{background:var(--coral);color:var(--white);box-shadow:0 4px 14px rgba(255,107,91,.25)}

.sort-sel{
  padding:10px 18px;background:var(--surf);border:2px solid transparent;border-radius:100px;
  font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:700;color:var(--txt2);outline:none;cursor:none;transition:all .3s var(--easing);
}
.sort-sel:focus{border-color:var(--coral);background:#fff;color:var(--txt)}

.bulk-toggle{
  padding:10px 20px;background:var(--surf);border:2px solid transparent;border-radius:100px;
  font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt2);cursor:none;transition:all .3s var(--easing);
}
.bulk-toggle.on{background:var(--coral-l);color:var(--coral);border-color:var(--coral)}

/* Layout Format Toggle */
.layout-toggle {
  display:inline-flex;background:var(--surf);border-radius:50px;padding:4px;gap:2px;
}
.lt-btn {
  padding:8px 14px;border-radius:40px;font-size:.8rem;
  background:transparent;border:none;cursor:none;color:var(--txt3);transition:all .3s var(--easing);
}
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

.vault-checkbox-wrap{position:absolute;top:14px;left:14px;display:none;background:rgba(255,255,255,.9);padding:6px;border-radius:50%;box-shadow:0 4px 12px rgba(0,0,0,.08);z-index:10;}
.bulkMode .vault-checkbox-wrap{display:flex}
.vault-checkbox{width:20px;height:20px;accent-color:var(--coral);cursor:none}

.vcard-body{padding:20px;display:flex;flex-direction:column;gap:8px;flex:1}
.vcard-vis{font-size:.7rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.08em}
.vcard-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vcard-date{font-size:.8rem;color:var(--txt2);font-weight:600}
.vcard-files{font-size:.75rem;color:var(--txt3);font-weight:700}
.ew-row{font-size:.75rem;font-weight:700;color:var(--gold);margin-top:4px}
.ew-row.expired{color:var(--txt3)}

/* ── Vault List View Overrides ── */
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

/* Shared Badges */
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

.empty-state{text-align:center;padding:60px 20px;grid-column:1/-1}
.empty-state h3{font-family:'Sora',sans-serif;font-size:1.4rem;font-weight:800;color:var(--txt);margin:12px 0 6px}
.btn-cute{padding:14px 28px;border-radius:30px;background:var(--coral);color:var(--white);font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;border:none;cursor:none;box-shadow:0 8px 20px rgba(255,107,91,.25);transition:all .3s var(--easing);display:inline-flex;align-items:center;gap:8px;text-decoration:none}
.btn-cute:hover{transform:translateY(-4px);box-shadow:0 14px 30px rgba(255,107,91,.4);background:var(--coral-d)}

/* Bulk Bar */
.bulk-bar{
  position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(100px);
  background:var(--white);border:1px solid var(--coral-l);border-radius:100px;padding:10px 20px;
  display:flex;align-items:center;gap:16px;z-index:200;box-shadow:0 12px 40px rgba(255,107,91,.15);
  transition:transform .4s var(--easing);
}
.bulk-bar.visible{transform:translateX(-50%) translateY(0)}
.bulk-count{font-size:.9rem;font-weight:800;color:var(--txt)}
.bulk-btn{padding:8px 16px;border-radius:100px;font-size:.8rem;font-weight:800;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .2s}
.bb-archive{background:var(--coral-l);color:var(--coral)}
.bb-archive:hover{background:var(--coral);color:#fff}
.bb-clear{background:var(--surf);color:var(--txt2)}
.bb-clear:hover{background:#E2E6EA;color:var(--txt)}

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
.rp-btn-sec{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn-sec:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}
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

/* Share Modal specific */
.share-wrap{text-align:left;margin-bottom:20px}
.share-search{width:100%;padding:14px 18px;background:var(--surf);border:2px solid transparent;border-radius:16px;font-family:'Nunito',sans-serif;font-size:.9rem;font-weight:600;color:var(--txt);outline:none;transition:all .3s}
.share-search:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12)}
.share-drop{background:var(--white);border:1.5px solid var(--bdr);border-radius:16px;margin-top:8px;max-height:200px;overflow-y:auto;display:none;box-shadow:0 8px 24px rgba(0,0,0,.08)}
.share-drop.open{display:block}
.share-item{display:flex;align-items:center;gap:12px;padding:12px 16px;cursor:none;transition:background .2s}
.share-item:hover{background:var(--surf)}
.share-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:900;color:#fff}
.share-name{font-weight:800;color:var(--txt);font-size:.9rem}
.sel-friend{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;background:var(--coral-l);color:var(--coral);border-radius:100px;font-weight:800;font-size:.85rem;margin-top:12px}
.sel-friend button{background:none;border:none;color:var(--coral);font-size:1.1rem;cursor:none;padding:0;line-height:1}

/* TOAST */
.toast{
  position:fixed;bottom:24px;right:24px;padding:16px 24px;border-radius:20px;font-size:.9rem;font-weight:800;
  z-index:9999;animation:fadeUp .4s var(--easing);display:flex;align-items:center;gap:10px;box-shadow:0 12px 32px rgba(0,0,0,.15);
}
.toast-teal{background:var(--teal-l);color:var(--teal);border:1px solid rgba(29,158,117,.3)}
.toast-pink{background:var(--coral-l);color:var(--coral);border:1px solid rgba(255,107,91,.3)}
.toast-red{background:#FFEBEB;color:#E24B4A;border:1px solid #FFD1D1}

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
    <span class="ls-brand">TimeVaulth</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"            class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"               class="ls-icon on" data-t="My Vaults">🛡️<span class="ls-lbl">My Vaults</span></a>
    <a href="vault_form.php"              class="ls-icon" data-t="Seal Vault">➕<span class="ls-lbl">Seal Vault</span></a>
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
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px;border-radius:50%;display:flex;align-items:center;justify-content:center;">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden">
          <?php if(!empty($u['avatar_path'])): ?><img src="../../<?= htmlspecialchars($u['avatar_path']) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><?= ini($username) ?><?php endif; ?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">My Vaults</span>
      </div>
    </a>
  </div>
</aside>

<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">🛡️ My Vaults</div>
    <div class="mc-spacer"></div>
    <a href="vault_form.php" class="btn-cute <?= $limit_left === 0 ? 'disabled' : '' ?>" style="padding:10px 20px;font-size:.8rem">➕ Seal Vault</a>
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
      <div class="stat-box"><span class="sstat-val"><?= $total ?></span><span class="sstat-lbl">Total</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--gold)"><?= $locked_v ?></span><span class="sstat-lbl">🔒 Sealed</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--teal)"><?= count($unlocked_v) ?></span><span class="sstat-lbl">🔓 Unlocked</span></div>
      <div class="stat-box"><span class="sstat-val" style="color:var(--coral)"><?= $limit_left ?></span><span class="sstat-lbl">Slots Left</span></div>
    </div>

    <div class="limit-wrap">
      <div class="limit-header"><span>Vault Usage</span><span><?= $total ?> / <?= $vault_limit === PHP_INT_MAX ? '∞' : $vault_limit ?></span></div>
      <div class="limit-track"><div class="limit-fill <?= $limit_pct >= 100 ? 'full' : '' ?>" style="width:<?= $limit_pct ?>%"></div></div>
    </div>

    <div class="toolbar">
      <div class="tb-left">
        <div class="search-wrap">
          <span class="search-ico">🔍</span>
          <input class="search-input" id="vaultSearch" type="text" placeholder="Search vaults…">
        </div>
        <div class="filter-strip">
          <button class="ftab on" data-f="all">All</button>
          <button class="ftab" data-f="locked">🔒 Sealed</button>
          <button class="ftab" data-f="open">🔓 Open</button>
          <button class="ftab" data-f="shared">👥 Shared</button>
        </div>
        <select class="sort-sel" id="sortSel">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
          <option value="unlock">Unlock Date</option>
          <option value="title">A–Z</option>
        </select>
        
        <div class="layout-toggle">
          <button class="lt-btn on" id="btnGrid" title="Grid View">🔲</button>
          <button class="lt-btn" id="btnList" title="List View">📄</button>
        </div>

      </div>
      <button class="bulk-toggle" id="bulkToggle">☑ Bulk Edit</button>
    </div>

    <h2 style="font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt);margin-bottom:16px;display:flex;align-items:center;gap:8px;">🌾 My Harvest <span style="font-size:.7rem;font-weight:700;background:var(--surf);border:1px solid var(--bdr);color:var(--txt2);padding:3px 10px;border-radius:100px;"><?= count($active) ?> vault<?= count($active)!==1?'s':''?></span></h2>
    <div class="vault-grid" id="vaultGrid">
      <?php if ($active): foreach ($active as $i => $v):
        $is_open    = strtotime($v['unlock_date']) <= $now;
        $is_editable= !$is_open && (time() < strtotime($v['created_at']) + 86400);
        $deadline   = strtotime($v['created_at']) + 86400;
        
        // Parse Shared Users
        $shared_users  = $v['shared_users'] ? explode('|||', $v['shared_users']) : [];
        
        // Parse Shared Groups (ID and Name)
        $shared_groups_raw = $v['shared_groups'] ? explode('|||', $v['shared_groups']) : [];
        $shared_groups = [];
        foreach($shared_groups_raw as $sg_raw) {
            $parts = explode(':::', $sg_raw);
            if(count($parts) === 2) {
                $shared_groups[] = ['id' => $parts[0], 'name' => $parts[1]];
            }
        }
        
        $total_shares  = count($shared_users) + count($shared_groups);
        $is_shared     = $total_shares > 0;
        
        $mico       = $mood_ico[$v['mood']] ?? '💜';
        $vis_ico    = ['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$v['visibility']] ?? '🔒';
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
           data-state="<?= $is_open ? 'open' : 'locked' ?>"
           data-shared="<?= $is_shared ? '1' : '0' ?>"
           onclick="showVaultDetails(this, event)">

        <div class="vault-checkbox-wrap">
          <input type="checkbox" class="vault-checkbox" data-id="<?= $v['id'] ?>">
        </div>

        <div class="vs-badge <?= $is_open?'vs-open':'' ?>"><?= $is_open ? '🔓 Open' : '🔒 Sealed' ?></div>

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

          <?php if ($is_open): ?>
            <div class="ew-row expired">🔓 Vault is open</div>
          <?php elseif ($is_editable): ?>
            <div class="ew-row">⏱ Edit window: <span class="ew-countdown" data-deadline="<?= $deadline ?>">–</span></div>
          <?php else: ?>
            <div class="ew-row expired">⏰ Edit window expired</div>
          <?php endif; ?>

          <?php if ($is_shared): ?>
          <div class="shared-badge">
            <span>👥 Shared with <?= $total_shares ?></span>
            <button class="shared-badge-toggle stop-prop" onclick="toggleSharedNames(<?= $v['id'] ?>)" id="sbt-<?= $v['id'] ?>">▼</button>
          </div>
          <div class="shared-names" id="snames-<?= $v['id'] ?>">
            
            <?php foreach ($shared_users as $su): ?>
            <span class="shared-name-tag stop-prop">
              @<?= htmlspecialchars($su) ?>
              <button class="untag stop-prop" title="Remove share" onclick="unshareUser(<?= $v['id'] ?>, '<?= htmlspecialchars($su, ENT_QUOTES) ?>')">✕</button>
            </span>
            <?php endforeach; ?>
            
            <?php foreach ($shared_groups as $sg): ?>
            <span class="shared-group-tag stop-prop">
              👥 <?= htmlspecialchars($sg['name']) ?>
              <button class="untag stop-prop" title="Remove group share" onclick="unshareGroup(<?= $v['id'] ?>, <?= $sg['id'] ?>, '<?= htmlspecialchars($sg['name'], ENT_QUOTES) ?>')">✕</button>
            </span>
            <?php endforeach; ?>
            
          </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; else: ?>
        <div class="empty-state">
          <span style="font-size:4rem;display:block;margin-bottom:10px">🛡️</span>
          <h3>No vaults yet</h3>
          <p style="font-size:.9rem;color:var(--txt2);margin-bottom:20px;font-weight:600">Seal your first memory and lock it in time.</p>
          <a href="vault_form.php" class="btn-cute">➕ Seal First Vault</a>
        </div>
      <?php endif; ?>
      <div class="empty-state" id="noResults" style="display:none">
        <span style="font-size:4rem;display:block;margin-bottom:10px">🔍</span>
        <h3>No results found</h3>
        <p style="font-size:.9rem;color:var(--txt2);font-weight:600">Try adjusting your search or filters.</p>
      </div>
    </div>

    <!-- SHARED WITH ME SECTION -->
    <?php
      $swm_total = count($shared_with_me) + count($group_shared_with_me);
    ?>
    <div style="margin-top:40px;padding-top:32px;border-top:2px solid var(--bdr);">
      <h2 style="font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt);margin-bottom:16px;display:flex;align-items:center;gap:8px;">
        &#x1F4EC; Shared With Me
        <span style="font-size:.7rem;font-weight:700;background:var(--surf);border:1px solid var(--bdr);color:var(--txt2);padding:3px 10px;border-radius:100px;"><?= $swm_total ?> vault<?= $swm_total!==1?'s':''?></span>
      </h2>

      <?php if ($swm_total === 0): ?>
        <div class="empty-state" style="padding:40px 20px">
          <span style="font-size:3rem;display:block;margin-bottom:8px">&#x1F4ED;</span>
          <h3 style="font-size:1.1rem">Nothing shared with you yet</h3>
          <p style="font-size:.85rem;color:var(--txt2);font-weight:600">When a friend shares a vault with you, it will appear here.</p>
        </div>
      <?php else: ?>
        <div class="vault-grid">

          <?php foreach ($shared_with_me as $v):
            $is_open = strtotime($v['unlock_date']) <= $now;
            $mico    = $mood_ico[$v['mood']] ?? '&#x1F49C;';
            $vis_ico = ['private'=>'&#x1F512;','public'=>'&#x1F30D;','friends'=>'&#x1F465;'][$v['visibility']] ?? '&#x1F512;';
          ?>
          <div class="vcard"
               data-id="<?= $v['id'] ?>"
               data-rawtitle="<?= htmlspecialchars($v['title']) ?>"
               data-mood="<?= htmlspecialchars($v['mood']) ?>"
               data-story="<?= htmlspecialchars($v['story'] ?? '') ?>"
               data-files="<?= $v['file_count'] ?>"
               data-cover="<?= htmlspecialchars($v['cover_path'] ?? '') ?>"
               data-vis="<?= htmlspecialchars($v['visibility']) ?>"
               data-state="<?= $is_open ? 'open' : 'locked' ?>"
               data-unlock="<?= strtotime($v['unlock_date']) ?>"
               data-created="<?= strtotime($v['created_at']) ?>"
               data-swm="1"
               onclick="showSharedVaultDetails(this,event)" style="cursor:pointer">

            <div class="vs-badge <?= $is_open?'vs-open':'' ?>"><?= $is_open ? '&#x1F513; Open' : '&#x1F512; Sealed' ?></div>

            <?php if (!empty($v['cover_path'])): ?>
              <img class="vcard-cover" src="../../<?= htmlspecialchars($v['cover_path']) ?>" onerror="this.style.display='none'">
            <?php else: ?>
              <div class="vcard-cover-ph"><?= $mico ?></div>
            <?php endif; ?>

            <div class="vcard-body">
              <div class="vcard-vis"><?= $vis_ico ?> <?= strtoupper($v['visibility']) ?></div>
              <div class="vcard-title"><?= htmlspecialchars($v['title']) ?></div>
              <div class="vcard-date">&#x1F513; <?= date('M j, Y &middot; g:ia', strtotime($v['unlock_date'])) ?></div>
              <div class="vcard-files">&#x1F4CE; <?= $v['file_count'] ?> files attached</div>
              <div class="shared-badge" style="margin-top:6px">
                <span>&#x1F464; From <a href="user_profile.php?id=<?= $v['user_id'] ?>" style="color:var(--teal);font-weight:800;text-decoration:none" onclick="event.stopPropagation()">@<?= htmlspecialchars($v['owner_name']) ?></a></span>
              </div>
            </div>
          </div>
          <?php endforeach; ?>

          <?php foreach ($group_shared_with_me as $v):
            $is_open = strtotime($v['unlock_date']) <= $now;
            $mico    = $mood_ico[$v['mood']] ?? '&#x1F49C;';
            $vis_ico = ['private'=>'&#x1F512;','public'=>'&#x1F30D;','friends'=>'&#x1F465;'][$v['visibility']] ?? '&#x1F512;';
          ?>
          <div class="vcard"
               data-id="<?= $v['id'] ?>"
               data-rawtitle="<?= htmlspecialchars($v['title']) ?>"
               data-mood="<?= htmlspecialchars($v['mood']) ?>"
               data-story="<?= htmlspecialchars($v['story'] ?? '') ?>"
               data-files="<?= $v['file_count'] ?>"
               data-cover="<?= htmlspecialchars($v['cover_path'] ?? '') ?>"
               data-vis="<?= htmlspecialchars($v['visibility']) ?>"
               data-state="<?= $is_open ? 'open' : 'locked' ?>"
               data-unlock="<?= strtotime($v['unlock_date']) ?>"
               data-created="<?= strtotime($v['created_at']) ?>"
               data-swm="1"
               onclick="showSharedVaultDetails(this,event)" style="cursor:pointer">

            <div class="vs-badge <?= $is_open?'vs-open':'' ?>"><?= $is_open ? '&#x1F513; Open' : '&#x1F512; Sealed' ?></div>

            <?php if (!empty($v['cover_path'])): ?>
              <img class="vcard-cover" src="../../<?= htmlspecialchars($v['cover_path']) ?>" onerror="this.style.display='none'">
            <?php else: ?>
              <div class="vcard-cover-ph"><?= $mico ?></div>
            <?php endif; ?>

            <div class="vcard-body">
              <div class="vcard-vis"><?= $vis_ico ?> <?= strtoupper($v['visibility']) ?></div>
              <div class="vcard-title"><?= htmlspecialchars($v['title']) ?></div>
              <div class="vcard-date">&#x1F513; <?= date('M j, Y &middot; g:ia', strtotime($v['unlock_date'])) ?></div>
              <div class="vcard-files">&#x1F4CE; <?= $v['file_count'] ?> files attached</div>
              <div class="shared-badge" style="margin-top:6px">
                <span>&#x1F464; From <a href="user_profile.php?id=<?= $v['user_id'] ?>" style="color:var(--teal);font-weight:800;text-decoration:none" onclick="event.stopPropagation()">@<?= htmlspecialchars($v['owner_name']) ?></a> via &#x1F465; <?= htmlspecialchars($v['group_name']) ?></span>
              </div>
            </div>
          </div>
          <?php endforeach; ?>

        </div>
      <?php endif; ?>
    </div>

  </div></div><div id="rpOverlay"></div>
<div class="r-panel" id="rPanel">
  <button class="rp-close-mobile" onclick="closeRPanel()">✕</button>
  <div class="rp-inner" id="rpInner">
    <div class="rp-empty">
      <div class="rp-empty-ico">👈</div>
      <div class="rp-empty-txt">Select a Vault</div>
      <p style="font-size:.85rem;font-weight:600">Click any vault card to view its details, edit, or share.</p>
    </div>
  </div>
</div>

</div><div class="bulk-bar" id="bulkBar">
  <span class="bulk-count" id="bulkCount">0 selected</span>
  <button class="bulk-btn bb-archive" id="bulkArchiveBtn">📦 Archive Selected</button>
  <button class="bulk-btn bb-clear"   id="bulkClearBtn">✕ Clear</button>
</div>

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

<div class="modal-overlay" id="cancelModal">
  <div class="modal-box">
    <span class="modal-icon">🗑️</span>
    <h3 class="modal-title">Delete Vault?</h3>
    <p class="modal-desc" style="color:var(--red)">This will Permanently Delete the vault and all its files. This cannot be undone.</p>
    <div class="modal-btns">
      <button class="btn-cute" style="background:var(--red);color:red" id="confirmCancelBtn">Permanently Delete</button>
      <button class="btn-cute secondary" onclick="closeM('cancelModal')">Keep It</button>
    </div>
  </div>
</div>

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

<?php if ($toast): ?>
<div class="toast toast-<?= $toast[1] ?>" id="toastEl">✅ <?= $toast[0] ?></div>
<?php endif; ?>

<script>
/* ── CURSOR ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.clickable,.ls-icon,.mc-user,.ftab,.bulk-toggle,.lt-btn').forEach(el=>{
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
const vaultGrid = document.getElementById('vaultGrid');

if (localStorage.getItem('vault-layout') === 'list') { setListLayout(); }

btnGrid.addEventListener('click', setGridLayout);
btnList.addEventListener('click', setListLayout);

function setGridLayout() {
  vaultGrid.classList.remove('list-view');
  btnGrid.classList.add('on'); btnList.classList.remove('on');
  localStorage.setItem('vault-layout', 'grid');
}
function setListLayout() {
  vaultGrid.classList.add('list-view');
  btnList.classList.add('on'); btnGrid.classList.remove('on');
  localStorage.setItem('vault-layout', 'list');
}

/* ── VAULT SEARCH & FILTER ── */
const vSearch=document.getElementById('vaultSearch'), vCards=document.querySelectorAll('.vcard'), noRes=document.getElementById('noResults');
let activeFilter='all';

document.querySelectorAll('.ftab').forEach(tab=>{
  tab.addEventListener('click',()=>{
    document.querySelectorAll('.ftab').forEach(t=>t.classList.remove('on'));
    tab.classList.add('on'); activeFilter=tab.dataset.f; applyFilters();
  });
});
vSearch.addEventListener('input', applyFilters);

function applyFilters(){
  const q=vSearch.value.toLowerCase(); let vis=0;
  vCards.forEach(c=>{
    const d=c.dataset;
    let match=true;
    if(q && !d.title.includes(q)) match=false;
    if(activeFilter==='locked' && d.state!=='locked') match=false;
    if(activeFilter==='open' && d.state!=='open') match=false;
    if(activeFilter==='shared' && d.shared!=='1') match=false;
    
    c.style.display=match?'flex':'none';
    if(match) vis++;
  });
  noRes.style.display=vis===0?'block':'none';
}

/* ── SORT ── */
document.getElementById('sortSel').addEventListener('change',function(){
  const grid=document.getElementById('vaultGrid');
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

/* ── SHARED NAMES TOGGLE ── */
function toggleSharedNames(id){
  const box=document.getElementById('snames-'+id);
  const open=box.classList.toggle('open');
  document.getElementById('sbt-'+id).textContent=open?'▲':'▼';
}
function unshareUser(vaultId, username){
  if(!confirm('Remove share with @'+username+'?')) return;
  window.location.href=`../core/vault_logic.php?action=unshare&vault_id=${vaultId}&username=${encodeURIComponent(username)}`;
}
function unshareGroup(vaultId, groupId, groupName){
  if(!confirm('Remove share with group "'+groupName+'"?')) return;
  window.location.href=`../core/vault_logic.php?action=unshare&vault_id=${vaultId}&group_id=${groupId}`;
}

/* ── EDIT WINDOW COUNTDOWNS ── */
function updateEditCountdowns(){
  const nowSec=Math.floor(Date.now()/1000);
  document.querySelectorAll('.ew-countdown').forEach(el=>{
    const left=parseInt(el.dataset.deadline)-nowSec;
    if(left<=0){el.closest('.ew-row').innerHTML='⏰ Edit window expired'; el.closest('.ew-row').classList.add('expired'); return;}
    const h=Math.floor(left/3600),m=Math.floor((left%3600)/60),s=left%60;
    el.textContent=h>0?`${h}h ${m}m`:m>0?`${m}m ${s}s`:`${s}s`;
  });
}
updateEditCountdowns(); setInterval(updateEditCountdowns,1000);

/* ── DYNAMIC RIGHT PANEL (Vault Details) ── */
const MOOD_ICOS={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
const VIS_ICOS={private:'🔒',public:'🌍',friends:'👥'};




function showVaultDetails(card, event) {
  // Prevent panel if clicking specific interactive elements inside card
  if(event && event.target.closest('.stop-prop') || event.target.closest('.vault-checkbox-wrap')) return;

  // Highlight active card
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  if(!bulkMode) card.classList.add('selected');

  const d = card.dataset;
  const isOpen = d.state === 'open';
  const isEditable = !isOpen && (Math.floor(Date.now()/1000) < parseInt(d.created) + 86400);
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
      <div class="rp-sbox"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val" style="color:${isOpen?'var(--teal)':'#fff'}">${isOpen?'🔓 Unlocked':'🔒 Sealed'}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'🔒'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">📎 ${d.files} attached</div></div>
    </div>

    <div class="rp-story">${d.story ? d.story.replace(/\n/g, '<br>') : '<em style="opacity:.6">No story attached to this memory.</em>'}</div>

    <div class="rp-actions">
      ${isOpen ? `<a href="view_vault.php?id=${d.id}" class="rp-btn rp-btn-main">🔓 Open Vault</a>` : ''}
      <a href="vault_form.php?id=${d.id}" class="rp-btn rp-btn-sec ${(!isEditable||isOpen)?'disabled':''}">✏️ Edit Vault</a>
      ${d.vis !== 'private' ? `<button class="rp-btn rp-btn-sec" onclick="openShareModal(${d.id}, '${d.rawtitle.replace(/'/g, "\\'")}')" >📤 Share with Friends</button>` : '<div class="rp-btn rp-btn-sec disabled" style="opacity:.4;pointer-events:none">🔒 Private — Sharing Disabled</div>'}
      
      <button class="rp-btn rp-btn-warn" onclick="confirmArchive(${d.id})">📦 Archive</button>
      
      ${(!isOpen && isEditable) ? `<button class="rp-btn rp-btn-warn" style="color:var(--red);border-color:rgba(255,107,91,.4)" onclick="confirmCancel(${d.id})">🗑️ Delete</button>` : ''}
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
      <p style="font-size:.85rem;font-weight:600">Click any vault card to view its details, edit, or share.</p>
    </div>
  `;
}
document.getElementById('rpOverlay').addEventListener('click', closeRPanel);

/* ── SHARE MODAL ── */
let shareVaultId=null, selectedFriendUsername=null;
function openShareModal(vaultId, vaultTitle){
  shareVaultId=vaultId; selectedFriendUsername=null;
  document.getElementById('shareVaultTitle').textContent=vaultTitle;
  document.getElementById('friendSearchInput').value='';
  document.getElementById('friendSearchDrop').innerHTML='';
  document.getElementById('friendSearchDrop').classList.remove('open');
  document.getElementById('selectedFriendWrap').innerHTML='';
  if(window.innerWidth<=1050) closeRPanel();
  openM('shareModal');
  setTimeout(()=>document.getElementById('friendSearchInput').focus(),100);
}

let fsTimer=null;
document.getElementById('friendSearchInput').addEventListener('input',function(){
  const q=this.value.trim(); clearTimeout(fsTimer);
  const drop=document.getElementById('friendSearchDrop');
  if(!q){drop.classList.remove('open');return;}
  drop.innerHTML='<div style="padding:15px;text-align:center;font-size:.8rem;color:var(--txt3)">🔍 Searching...</div>';
  drop.classList.add('open');
  
  fsTimer=setTimeout(()=>{
    fetch(`my_vaults.php?search_friends=1&q=${encodeURIComponent(q)}`)
      .then(r=>r.json())
      .then(users=>{
        if(!users.length){drop.innerHTML='<div style="padding:15px;text-align:center;font-size:.8rem;color:var(--txt3)">No friends found.</div>';return;}
        drop.innerHTML=users.map(u=>`
          <div class="share-item" onclick="selectFriend('${u.username}')">
            <div class="share-av">${u.username.substring(0,2).toUpperCase()}</div>
            <div class="share-name">@${u.username}</div>
          </div>
        `).join('');
      }).catch(()=>{drop.innerHTML='<div style="padding:15px;text-align:center;font-size:.8rem;color:var(--red)">Error searching.</div>';});
  },300);
});

function selectFriend(username){
  selectedFriendUsername=username;
  document.getElementById('friendSearchInput').value='';
  document.getElementById('friendSearchDrop').classList.remove('open');
  document.getElementById('selectedFriendWrap').innerHTML=`
    <div class="sel-friend">
      @${username} <button onclick="clearFriendSelection()">✕</button>
    </div>
  `;
}
function clearFriendSelection(){selectedFriendUsername=null;document.getElementById('selectedFriendWrap').innerHTML='';}
document.addEventListener('click',e=>{
  if(!e.target.closest('.share-wrap')) document.getElementById('friendSearchDrop').classList.remove('open');
});

document.getElementById('confirmShareBtn').addEventListener('click',()=>{
  if(!selectedFriendUsername){alert('Select a friend first.');return;}
  if(!shareVaultId) return;
  const form=document.createElement('form');
  form.method='POST';form.action='../core/vault_logic.php';
  form.innerHTML=`<input name="action" value="share"><input name="vault_id" value="${shareVaultId}"><input name="friend_username" value="${selectedFriendUsername}">`;
  document.body.appendChild(form);form.submit();
});

/* ── ARCHIVE / CANCEL ── */
let arcId=null,cancId=null;
function confirmArchive(id){arcId=id; if(window.innerWidth<=1050) closeRPanel(); openM('archiveModal')}
function confirmCancel(id){cancId=id; if(window.innerWidth<=1050) closeRPanel(); openM('cancelModal')}
document.getElementById('confirmArchiveBtn').addEventListener('click',()=>{if(arcId) window.location.href=`../core/vault_logic.php?action=archive&status=1&id=${arcId}`;});
document.getElementById('confirmCancelBtn').addEventListener('click',()=>{if(cancId) window.location.href=`../core/vault_logic.php?action=cancel&id=${cancId}`;});

/* ── BULK SELECT ── */
let bulkMode=false;
const bulkBar=document.getElementById('bulkBar');
document.getElementById('bulkToggle').addEventListener('click',function(){
  bulkMode=!bulkMode; this.classList.toggle('on',bulkMode);
  document.getElementById('vaultGrid').classList.toggle('bulkMode',bulkMode);
  if(!bulkMode) clearBulk();
  updateBulkCount();
});
function updateBulkCount(){
  const n=document.querySelectorAll('.vault-checkbox:checked').length;
  document.getElementById('bulkCount').textContent=n+' selected';
  bulkBar.classList.toggle('visible',n>0&&bulkMode);
}
document.addEventListener('change',e=>{
  if(e.target.classList.contains('vault-checkbox')){
    e.target.closest('.vcard').classList.toggle('selected',e.target.checked);
    updateBulkCount();
  }
});
function clearBulk(){
  document.querySelectorAll('.vault-checkbox').forEach(cb=>{cb.checked=false;cb.closest('.vcard').classList.remove('selected')});
  updateBulkCount();
}
document.getElementById('bulkClearBtn').addEventListener('click',clearBulk);
document.getElementById('bulkArchiveBtn').addEventListener('click',()=>{
  const ids=[...document.querySelectorAll('.vault-checkbox:checked')].map(c=>c.dataset.id);
  if(!ids.length) return;
  document.getElementById('bulkModalDesc').textContent=`Archive ${ids.length} vault${ids.length!==1?'s':''}?`;
  openM('bulkModal');
  document.getElementById('confirmBulkBtn').onclick=()=>{
   Promise.all(ids.map(id=>fetch(`../core/vault_logic.php?action=archive&status=1&id=${id}`))).then(()=>location.reload());
  };
});

/* ── TOAST ── */
const toastEl=document.getElementById('toastEl');
if(toastEl) setTimeout(()=>{toastEl.style.opacity='0';toastEl.style.transform='translateY(10px)';setTimeout(()=>toastEl.remove(),400)},3500);

/* ---- SHARED VAULT DETAILS (read-only panel) ---- */
function showSharedVaultDetails(card, event) {
  if (event && event.target.closest('.stop-prop')) return;
  document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
  card.classList.add('selected');
  const d = card.dataset;
  const isOpen = d.state === 'open';
  const unlockDate = new Date(parseInt(d.unlock)*1000).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const inner = document.getElementById('rpInner');
  inner.innerHTML = `
    ${d.cover
      ? `<img src="../../${d.cover}" class="rp-cover" onerror="this.style.display='none'">`
      : `<div class="rp-cover-ph">${MOOD_ICOS[d.mood]||'\ud83d\udc9c'}</div>`
    }
    <div><span class="rp-mood-pill">${MOOD_ICOS[d.mood]||'\ud83d\udc9c'} ${d.mood}</span></div>
    <div class="rp-title">${d.rawtitle}</div>
    <div class="rp-stats-grid">
      <div class="rp-sbox"><div class="rp-sbox-lbl">Status</div><div class="rp-sbox-val" style="color:${isOpen?'var(--teal)':'#fff'}">${isOpen?'\ud83d\udd13 Unlocked':'\ud83d\udd12 Sealed'}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Visibility</div><div class="rp-sbox-val">${VIS_ICOS[d.vis]||'\ud83d\udd12'} ${d.vis.charAt(0).toUpperCase()+d.vis.slice(1)}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Unlocks</div><div class="rp-sbox-val">${unlockDate}</div></div>
      <div class="rp-sbox"><div class="rp-sbox-lbl">Files</div><div class="rp-sbox-val">\ud83d\udcce ${d.files} attached</div></div>
    </div>
    <div class="rp-story">${d.story ? d.story.replace(/\n/g, '<br>') : '<em style="opacity:.6">No story attached.</em>'}</div>
    <div class="rp-actions">
      ${isOpen ? `<a href="view_vault.php?id=${d.id}" class="rp-btn rp-btn-main">\ud83d\udd13 Open Vault</a>` : '<div class="rp-btn rp-btn-sec disabled" style="opacity:.4;pointer-events:none">\ud83d\udd12 Not unlocked yet</div>'}
    </div>
  `;
  if(window.innerWidth <= 1050) {
    document.getElementById('rPanel').classList.add('mobile-open');
    document.getElementById('rpOverlay').classList.add('open');
  }
}

/* Init active states */
document.querySelectorAll('.vcard').forEach(c=>c.classList.remove('selected'));
</script>
</body>
</html>