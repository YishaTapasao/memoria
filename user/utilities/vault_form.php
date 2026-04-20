<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// ── User info ─────────────────────────────────────────────────────────────────
$su = $pdo->prepare("SELECT * FROM users WHERE id=?");
$su->execute([$uid]); $u = $su->fetch();
$tier        = $u['subscription_tier'] ?: 'standard';
$tier_limits = ['standard'=>10,'pro'=>50,'ultra'=>PHP_INT_MAX];
$vault_limit = $tier_limits[$tier] ?? 10;
$vc_stmt     = $pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");
$vc_stmt->execute([$uid]);
$vault_count = (int)$vc_stmt->fetchColumn();
$slots_left  = $vault_limit === PHP_INT_MAX ? '∞' : max(0, $vault_limit - $vault_count);

$tier_size_limits   = ['standard'=>50*1024*1024,'pro'=>250*1024*1024,'ultra'=>1024*1024*1024];
$max_vault_size     = $tier_size_limits[$tier] ?? $tier_size_limits['standard'];
$display_size_limit = $tier==='ultra' ? '1 GB' : ($max_vault_size/1048576).' MB';

// ── Capsule designs per tier ──────────────────────────────────────────────────
$all_designs = [
    'default'  => ['label'=>'Classic',   'ico'=>'🛡️', 'tiers'=>['standard','pro','ultra']],
    'classic'  => ['label'=>'Vintage',   'ico'=>'📜', 'tiers'=>['pro','ultra']],
    'pastel'   => ['label'=>'Pastel',    'ico'=>'🌸', 'tiers'=>['pro','ultra']],
    'midnight' => ['label'=>'Midnight',  'ico'=>'🌙', 'tiers'=>['pro','ultra']],
    'aurora'   => ['label'=>'Aurora',    'ico'=>'🌌', 'tiers'=>['ultra']],
    'obsidian' => ['label'=>'Obsidian',  'ico'=>'🖤', 'tiers'=>['ultra']],
    'sakura'   => ['label'=>'Sakura',    'ico'=>'🌺', 'tiers'=>['ultra']],
];
$capsule_colors = [
    '#FF6B5B','#F5A623','#1D9E75','#5B8AF5','#9B59B6',
    '#E91E8C','#00BCD4','#FF5722','#607D8B','#222222',
];

// ── Vault data defaults ───────────────────────────────────────────────────────
$v = [
    'id'=>0,'title'=>'','story'=>'','mood'=>'Happy','unlock_date'=>'',
    'visibility'=>'private','target_lat'=>'','target_lng'=>'',
    'cover_path'=>'','status'=>'','sealed_at'=>null,
    'capsule_color'=>'#FF6B5B','capsule_design'=>'default',
];
$existing_files   = [];
$collaborators    = [];
$recipients       = [];
$mode             = 'create'; // create | draft | grace | locked

$lat = htmlspecialchars($_GET['lat'] ?? '');
$lng = htmlspecialchars($_GET['lng'] ?? '');

// ── Load existing vault ───────────────────────────────────────────────────────
if (isset($_GET['id'])) {
    $v_id = (int)$_GET['id'];

    // Creator access
    $stmt = $pdo->prepare("SELECT * FROM vaults WHERE id=? AND user_id=?");
    $stmt->execute([$v_id, $uid]);
    $res = $stmt->fetch();

    // Collaborator access (draft only)
    if (!$res) {
        $cc = $pdo->prepare("SELECT v.* FROM vaults v JOIN vault_collaborators vc ON v.id=vc.vault_id WHERE v.id=? AND vc.user_id=?");
        $cc->execute([$v_id, $uid]);
        $res = $cc->fetch();
        if ($res) $mode = 'collaborator';
    }

    if ($res) {
        $v   = array_merge($v, $res);
        if (empty($lat) && !empty($v['target_lat'])) $lat = $v['target_lat'];
        if (empty($lng) && !empty($v['target_lng'])) $lng = $v['target_lng'];

        // Determine mode
        $is_creator  = ((int)$v['user_id'] === $uid);
        $vault_open  = strtotime($v['unlock_date']) <= time();
        $in_grace    = ($v['status']==='sealed' && !empty($v['sealed_at'])
                        && time() <= strtotime($v['sealed_at']) + (24*3600));

        if ($vault_open || $v['status']==='opened') {
            header("Location: view_vault.php?id={$v_id}"); exit;
        } elseif ($v['status']==='draft') {
            $mode = $is_creator ? 'draft' : 'collaborator';
        } elseif ($v['status']==='sealed') {
            $mode = ($is_creator && $in_grace) ? 'grace' : 'locked';
            if ($mode==='locked') { header("Location: my_vaults.php?tab=sealed"); exit; }
        }

        // Files
        $fstmt = $pdo->prepare("
            SELECT vf.*, u2.username AS uploader_name
            FROM vault_files vf
            LEFT JOIN users u2 ON vf.uploaded_by=u2.id
            WHERE vf.vault_id=?
        ");
        $fstmt->execute([$v_id]);
        $existing_files = $fstmt->fetchAll();

        // Collaborator: use vault owner's tier for size limit display
        if (!$is_creator) {
            $ot = $pdo->prepare("SELECT subscription_tier FROM users WHERE id=?");
            $ot->execute([$v['user_id']]);
            $owner_tier         = $ot->fetchColumn() ?: 'standard';
            $max_vault_size     = $tier_size_limits[$owner_tier] ?? $tier_size_limits['standard'];
            $display_size_limit = $owner_tier === 'ultra' ? '1 GB' : ($max_vault_size / 1048576) . ' MB';
            $tier               = $owner_tier;
        }

        // Collaborators (creator view only)
        if ($is_creator) {
            $cstmt = $pdo->prepare("
                SELECT vc.user_id, u2.username, u2.avatar_path
                FROM vault_collaborators vc JOIN users u2 ON vc.user_id=u2.id
                WHERE vc.vault_id=?
            ");
            $cstmt->execute([$v_id]);
            $collaborators = $cstmt->fetchAll();

            // Recipients
            $rstmt = $pdo->prepare("
                SELECT vr.user_id, u2.username, u2.avatar_path
                FROM vault_recipients vr JOIN users u2 ON vr.user_id=u2.id
                WHERE vr.vault_id=?
            ");
            $rstmt->execute([$v_id]);
            $recipients = $rstmt->fetchAll();
        }
    }
}

// ── AJAX: friend search ───────────────────────────────────────────────────────
if (isset($_GET['search_users'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if ($q==='') { echo json_encode([]); exit; }
    $stmt = $pdo->prepare("
        SELECT u2.username FROM users u2
        JOIN friendships f
          ON (f.user_id=? AND f.friend_id=u2.id)
          OR (f.friend_id=? AND f.user_id=u2.id)
        WHERE f.status='accepted' AND u2.id!=? AND u2.username LIKE ?
        LIMIT 8
    ");
    $stmt->execute([$uid,$uid,$uid,'%'.$q.'%']);
    echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));
    exit;
}

// ── Errors & messages ─────────────────────────────────────────────────────────
$err = $_GET['err'] ?? '';
$msg_key = $_GET['msg'] ?? '';
$err_map = [
    'missing_fields'      => 'Please fill in the title and unlock date.',
    'past_date'           => 'Unlock date must be set in the future.',
    'limit_reached'       => 'Capsule limit reached. Upgrade your plan to create more.',
    'size_limit'          => 'Total file size exceeds your tier limit.',
    'muted'               => 'Your account is restricted. You cannot create Public or Friends-only capsules.',
    'not_draft'           => 'This capsule is no longer in draft phase.',
    'private_no_collab'   => 'Private capsules cannot have collaborators.',
    'private_no_recipient'=> 'Private capsules cannot have recipients.',
    'not_friend'          => 'You can only invite friends.',
    'notfound'            => 'User not found.',
    'uac_denied'          => 'You can only delete your own uploaded files.',
];
$msg_map = [
    'draft_saved'      => ['💾 Draft settings saved!','teal'],
    'files_uploaded'   => ['📎 Files uploaded successfully!','teal'],
    'file_deleted'     => ['🗑️ File removed.','pink'],
    'collab_added'     => ['👥 Collaborator invited!','teal'],
    'collab_removed'   => ['✕ Collaborator removed.','pink'],
    'recipient_added'  => ['📬 Recipient added!','teal'],
    'recipient_removed'=> ['✕ Recipient removed.','pink'],
];

// ── Helpers ───────────────────────────────────────────────────────────────────
function ini(string $n): string { return strtoupper(substr($n,0,2)); }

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

$is_creator    = ($mode !== 'collaborator');
$is_draft_mode = in_array($mode, ['draft','collaborator']);
$is_edit_mode  = in_array($mode, ['draft','grace','collaborator']);
$vault_id      = (int)($v['id'] ?? 0);

$phase_label = match($mode) {
    'create'      => ['✨ New Draft',         'Creating a new vault draft'],
    'draft'       => ['✏️ Edit Draft',         'Draft — not sealed yet'],
    'grace'       => ['⏳ Grace Period Edit',  '24hr edit window — seals soon'],
    'collaborator'=> ['🤝 Collaborator View',  'You were invited to upload files'],
    default       => ['🛡️ Vault Form',         ''],
};

// Grace deadline display
$grace_deadline = '';
if ($mode==='grace' && !empty($v['sealed_at'])) {
    $dl = strtotime($v['sealed_at']) + (24*3600);
    $left = $dl - time();
    $grace_deadline = $left > 3600
        ? floor($left/3600).'h '.floor(($left%3600)/60).'m left'
        : floor($left/60).'m left';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($phase_label[0]) ?> — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=Nunito:wght@300;400;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
  --coral:#FF6B5B;--coral-l:#FFE8E4;--coral-d:#E8503F;
  --peach:#FFF0ED;--white:#FFFFFF;--card:#FFFFFF;--surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07);--txt:#222;--txt2:#777;--txt3:#BDBDBD;
  --teal:#1D9E75;--teal-l:#E0F5EE;--gold:#F5A623;--red:#E24B4A;
  --easing:cubic-bezier(.25,1,.5,1);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html{scroll-behavior:smooth}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);display:flex;height:100vh;overflow:hidden;cursor:none}

/* ── CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}

/* ── ROOT ── */
.root{display:flex;width:100%;padding:16px;gap:12px}

/* ── SIDEBAR ── */
.l-sidebar{width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;transition:width .35s var(--easing),min-width .35s var(--easing)}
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
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;transition:transform .25s var(--easing)}
.ls-selfav-wrap:hover .ls-selfav{transform:scale(1.08)}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ── MAIN CARD ── */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04)}
.mc-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap}
.mc-spacer{flex:1}
.mc-btn{width:36px;height:36px;border-radius:12px;background:var(--surf);border:none;display:flex;align-items:center;justify-content:center;font-size:.9rem;cursor:none;transition:all .3s var(--easing);color:var(--txt2);text-decoration:none}
.mc-btn:hover{background:var(--coral-l);color:var(--coral)}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

.mc-body{flex:1;overflow-y:auto;padding:24px 32px 40px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mc-body::-webkit-scrollbar{width:5px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* ── PHASE BANNER ── */
.phase-banner{
  display:flex;align-items:center;gap:12px;
  padding:14px 18px;border-radius:18px;margin-bottom:20px;
  animation:fadeUp .4s var(--easing) both;
}
.phase-banner.draft{background:rgba(29,158,117,.08);border:1.5px solid rgba(29,158,117,.2)}
.phase-banner.grace{background:rgba(245,166,35,.1);border:1.5px solid rgba(245,166,35,.3)}
.phase-banner.collaborator{background:rgba(91,138,245,.08);border:1.5px solid rgba(91,138,245,.2)}
.phase-ico{font-size:1.4rem;flex-shrink:0}
.phase-info{flex:1}
.phase-name{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--txt)}
.phase-sub{font-size:.72rem;color:var(--txt2);font-weight:600;margin-top:2px}
.phase-tag{font-size:.65rem;font-weight:800;padding:4px 10px;border-radius:100px;white-space:nowrap}
.phase-tag.draft{background:var(--teal-l);color:var(--teal)}
.phase-tag.grace{background:rgba(245,166,35,.15);color:#9A6900}
.phase-tag.collaborator{background:rgba(91,138,245,.12);color:#3B5FD9}

/* ── PROGRESS STRIP ── */
.progress-strip{display:flex;align-items:center;gap:1rem;padding:16px 20px;background:var(--surf);border-radius:20px;margin-bottom:24px;border:1.5px solid var(--bdr)}
.ps-label{font-size:.75rem;font-weight:800;color:var(--txt2);text-transform:uppercase;letter-spacing:.08em;white-space:nowrap}
.ps-track{flex:1;height:6px;background:rgba(0,0,0,.05);border-radius:100px;overflow:hidden}
.ps-fill{height:100%;background:var(--coral);border-radius:100px;width:0%;transition:width .45s var(--easing)}
.ps-pct{font-size:.8rem;font-weight:800;color:var(--coral);min-width:36px;text-align:right}
.ps-dots{display:flex;gap:6px}
.ps-dot{width:10px;height:10px;border-radius:50%;background:var(--bdr);transition:all .3s var(--easing)}
.ps-dot.on{background:var(--coral);box-shadow:0 0 0 3px var(--coral-l)}

/* ── ALERTS ── */
.alert{display:flex;align-items:center;gap:.55rem;padding:1rem 1.2rem;border-radius:16px;font-size:.85rem;font-weight:700;margin-bottom:1.5rem}
.alert-red{background:var(--coral-l);border:1px solid rgba(255,107,91,.2);color:var(--coral-d)}
.alert-teal{background:var(--teal-l);border:1px solid rgba(29,158,117,.2);color:var(--teal)}
.alert-gold{background:rgba(245,166,35,.15);border:1px solid rgba(245,166,35,.3);color:#B87900}

/* ── FORM CARDS ── */
.v-card{background:var(--white);border:1.5px solid var(--bdr);border-radius:24px;padding:24px;margin-bottom:20px;box-shadow:0 4px 16px rgba(0,0,0,.02);transition:all .3s var(--easing);animation:fadeUp .45s var(--easing) both}
.v-card:hover{border-color:rgba(255,107,91,.3);box-shadow:0 8px 30px rgba(255,107,91,.08)}
.v-card-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
.v-card-title{font-family:'Sora',sans-serif;font-size:1.05rem;font-weight:800;color:var(--txt);display:flex;align-items:center;gap:8px}
.v-card-step{font-size:.65rem;font-weight:800;padding:4px 10px;border-radius:100px;background:var(--surf);color:var(--txt2);border:1px solid var(--bdr)}

/* ── INPUTS ── */
.fg{margin-bottom:1.2rem}
.fg:last-child{margin-bottom:0}
.fg-row{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:8px}
.fg-label{font-size:.75rem;font-weight:800;color:var(--txt);text-transform:uppercase;letter-spacing:.06em}
.fg-hint{font-size:.7rem;font-weight:600;color:var(--txt3)}
.fg-req{color:var(--coral);margin-left:2px}
.finput,.ftextarea{width:100%;padding:14px 18px;border-radius:18px;border:2px solid transparent;background:var(--surf);font-family:'Nunito',sans-serif;font-size:.9rem;font-weight:600;color:var(--txt);outline:none;transition:all .3s var(--easing)}
.finput::placeholder,.ftextarea::placeholder{color:var(--txt3)}
.finput:focus,.ftextarea:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.12)}
.ftextarea{resize:vertical;min-height:120px;line-height:1.6}
.fg-footer{display:flex;align-items:center;justify-content:space-between;margin-top:6px}
.fg-words{font-size:.7rem;color:var(--txt3);font-weight:700}
.fg-count{font-size:.7rem;font-weight:700;color:var(--txt3);transition:color .25s}
.fg-count.warn{color:var(--gold)}
.fg-count.over{color:var(--coral)}

/* ── MOOD ── */
.mood-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:10px}
.mood-btn{padding:12px;border-radius:16px;background:var(--surf);border:2px solid transparent;color:var(--txt2);font-size:.85rem;font-weight:700;cursor:none;transition:all .3s var(--easing);text-align:center;font-family:'Nunito',sans-serif}
.mood-btn:hover{background:var(--white);border-color:var(--coral-l);color:var(--coral);transform:translateY(-2px);box-shadow:0 4px 12px rgba(255,107,91,.1)}
.mood-btn.picked{background:var(--coral-l);border-color:var(--coral);color:var(--coral)}
.mood-tip{margin-top:12px;padding:12px 16px;background:var(--surf);border:1px solid var(--bdr);border-radius:14px;font-size:.8rem;color:var(--txt2);display:flex;align-items:flex-start;gap:8px;font-weight:600}

/* ── DATE SHORTCUTS ── */
.shortcuts{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}
.sc-btn{padding:6px 14px;background:var(--surf);border:1.5px solid transparent;border-radius:10px;color:var(--txt2);font-size:.75rem;font-weight:700;cursor:none;transition:all .2s;font-family:'Nunito',sans-serif}
.sc-btn:hover{background:var(--coral-l);border-color:var(--coral);color:var(--coral);transform:translateY(-2px)}
.countdown{display:none;align-items:center;gap:8px;margin-top:10px;padding:10px 16px;background:var(--teal-l);border:1px solid rgba(29,158,117,.2);border-radius:14px;font-size:.8rem;font-weight:800;color:var(--teal)}
.countdown.on{display:flex}
.cd-dot{width:8px;height:8px;background:var(--teal);border-radius:50%;animation:pulse 2s infinite;flex-shrink:0}

/* ── LOCATION ── */
.loc-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;background:var(--surf);border:1.5px solid var(--bdr);border-radius:16px;font-size:.85rem}
.loc-coords{color:var(--teal);font-weight:800}
.loc-none{color:var(--txt3);font-weight:700}
.loc-link{font-size:.75rem;font-weight:800;color:var(--coral);text-decoration:none;padding:6px 12px;border-radius:10px;background:var(--coral-l);transition:all .2s;cursor:none}
.loc-link:hover{background:var(--coral);color:#fff;transform:translateY(-2px)}

/* ── VISIBILITY ── */
.vis-pills{display:flex;flex-direction:column;gap:10px}
.vis-pill{display:flex;align-items:center;gap:16px;padding:16px;border-radius:20px;background:var(--surf);border:2px solid transparent;cursor:none;transition:all .3s var(--easing)}
.vis-pill:hover{border-color:var(--coral-l);background:var(--white);box-shadow:0 4px 16px rgba(0,0,0,.03)}
.vis-pill.picked{background:var(--coral-l);border-color:var(--coral)}
.vis-pill input[type=radio]{display:none}
.vis-ico{font-size:1.5rem;flex-shrink:0}
.vis-text{flex:1}
.vis-name{font-size:.95rem;font-weight:800;color:var(--txt)}
.vis-desc{font-size:.75rem;color:var(--txt2);margin-top:2px;font-weight:600}
.vis-check{width:24px;height:24px;border-radius:50%;border:2px solid var(--bdr);display:flex;align-items:center;justify-content:center;font-size:.8rem;color:#fff;transition:all .3s var(--easing);flex-shrink:0;background:var(--white)}
.vis-pill.picked .vis-check{background:var(--coral);border-color:var(--coral)}

/* ── SLOT BAR ── */
.slot-bar{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;margin-bottom:16px;background:var(--surf);border:1.5px solid var(--bdr);border-radius:16px;font-size:.8rem;font-weight:700;color:var(--txt2)}
.slot-bar.warn{background:rgba(245,166,35,.1);border-color:rgba(245,166,35,.3);color:#A06A00}
.slot-bar.full{background:var(--coral-l);border-color:rgba(255,107,91,.3);color:var(--coral-d)}
.slot-pips{display:flex;gap:4px}
.slot-pip{width:10px;height:8px;border-radius:3px;background:var(--coral)}
.slot-pip.empty{background:var(--bdr)}

/* ── CAPSULE COSMETICS ── */
.capsule-colors{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px}
.cc-swatch{
  width:36px;height:36px;border-radius:50%;border:3px solid transparent;
  cursor:none;transition:all .25s var(--easing);position:relative;
}
.cc-swatch:hover{transform:scale(1.15);box-shadow:0 4px 12px rgba(0,0,0,.15)}
.cc-swatch.picked{border-color:var(--txt);box-shadow:0 0 0 3px rgba(0,0,0,.12)}
.cc-swatch::after{content:'✓';position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:.75rem;font-weight:900;opacity:0;transition:opacity .2s}
.cc-swatch.picked::after{opacity:1}

.design-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(90px,1fr));gap:10px}
.design-btn{
  padding:12px 8px;border-radius:16px;background:var(--surf);
  border:2px solid transparent;cursor:none;transition:all .3s var(--easing);
  text-align:center;font-family:'Nunito',sans-serif;font-size:.75rem;font-weight:700;color:var(--txt2);
  display:flex;flex-direction:column;align-items:center;gap:6px;
}
.design-btn:hover:not(.locked){background:var(--white);border-color:var(--coral-l);color:var(--coral);transform:translateY(-2px)}
.design-btn.picked{background:var(--coral-l);border-color:var(--coral);color:var(--coral)}
.design-btn.locked{opacity:.4;cursor:not-allowed;position:relative}
.design-btn.locked::after{content:'🔒';font-size:.7rem;position:absolute;top:6px;right:6px}
/* ── Per-design premium picked styles ── */
.design-btn[data-design="default"].picked{background:#FFE8E4;border-color:#FF6B5B;color:#E8503F;box-shadow:0 4px 16px rgba(255,107,91,.35)}
.design-btn[data-design="classic"].picked{background:#FEF3C7;border-color:#8B6914;color:#8B6914;box-shadow:0 4px 16px rgba(139,105,20,.3)}
.design-btn[data-design="pastel"].picked{background:linear-gradient(135deg,#fce4ec,#f8bbd0);border-color:#f06292;color:#ad1457;box-shadow:0 4px 18px rgba(240,98,146,.35)}
.design-btn[data-design="midnight"].picked{background:linear-gradient(135deg,#1a1a2e,#16213e);border-color:#7c3aed;color:#c4b5fd;box-shadow:0 4px 18px rgba(124,58,237,.5),inset 0 0 12px rgba(124,58,237,.15)}
.design-btn[data-design="aurora"].picked{background:linear-gradient(135deg,#ede9fe,#ddd6fe);border-color:#7c3aed;color:#5b21b6;box-shadow:0 4px 18px rgba(124,58,237,.4);animation:auroraPulse 2s ease-in-out infinite}
@keyframes auroraPulse{0%,100%{box-shadow:0 4px 18px rgba(124,58,237,.4)}50%{box-shadow:0 4px 24px rgba(124,58,237,.7),0 0 8px rgba(124,58,237,.3)}}
.design-btn[data-design="obsidian"].picked{background:linear-gradient(135deg,#111111,#1a1a1a);border-color:#444;color:#e5e7eb;box-shadow:0 4px 18px rgba(0,0,0,.6),inset 0 0 8px rgba(255,255,255,.05)}
.design-btn[data-design="sakura"].picked{background:linear-gradient(135deg,#fce4ec,#f8bbd0);border-color:#e91e8c;color:#880e4f;box-shadow:0 4px 18px rgba(233,30,140,.35)}
.design-ico{font-size:1.4rem}
.tier-hint{font-size:.62rem;font-weight:800;padding:2px 7px;border-radius:100px;margin-top:2px}
.tier-hint.pro{background:rgba(245,166,35,.15);color:#9A6900}
.tier-hint.ultra{background:rgba(155,89,182,.12);color:#7D3C98}

/* ── DROP ZONES ── */
.drop-zone{border:2px dashed var(--bdr);border-radius:24px;padding:30px 20px;text-align:center;cursor:pointer;position:relative;background:var(--surf);transition:all .3s var(--easing);display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:160px;overflow:hidden}
.drop-zone:hover,.drop-zone.over{border-color:var(--coral);background:var(--coral-l);transform:scale(1.01)}
.drop-zone.has-cover{padding:0;border-color:transparent}
.drop-zone.has-files{padding:20px;justify-content:flex-start}
.dz-content{position:relative;z-index:5;pointer-events:none}
.dz-ico{font-size:2rem;margin-bottom:8px;display:block}
.dz-title{font-size:.9rem;font-weight:800;color:var(--txt);margin-bottom:4px;transition:color .2s}
.dz-sub{font-size:.75rem;color:var(--txt3);font-weight:600}
.cover-preview-wrap{position:absolute;inset:0;display:none;width:100%;height:100%;z-index:5}
.cover-preview-wrap.on{display:block}
.cover-preview{width:100%;height:100%;object-fit:cover;display:block}
.cover-rm{position:absolute;top:12px;right:12px;width:32px;height:32px;border-radius:50%;background:rgba(0,0,0,.6);backdrop-filter:blur(4px);border:none;color:#fff;font-size:1rem;cursor:none;display:flex;align-items:center;justify-content:center;transition:all .2s;z-index:20}
.cover-rm:hover{background:var(--coral);transform:scale(1.1);box-shadow:0 4px 12px rgba(255,107,91,.4)}
.file-thumbs{display:grid;grid-template-columns:repeat(auto-fill,minmax(90px,1fr));gap:12px;margin-top:16px;width:100%;pointer-events:auto;text-align:left}
.ft-item{border-radius:14px;overflow:hidden;aspect-ratio:1;position:relative;border:1.5px solid var(--bdr);background:var(--surf);display:flex;flex-direction:column;align-items:center;justify-content:center;box-shadow:0 4px 10px rgba(0,0,0,.02);transition:all .3s}
.ft-item:hover{transform:translateY(-3px);box-shadow:0 8px 16px rgba(0,0,0,.06);border-color:rgba(255,107,91,.4)}
.ft-item img{width:100%;height:100%;object-fit:cover;position:absolute;inset:0;z-index:0}
.ft-item.file{background:linear-gradient(135deg,var(--surf),var(--white));padding:10px}
.ft-ico{font-size:2rem;z-index:1;margin-bottom:4px}
.ft-name{font-size:.65rem;color:var(--txt2);text-align:center;word-break:break-word;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;line-height:1.2;font-weight:800;z-index:1}
.ft-uploader{position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.55);color:#fff;font-size:.55rem;font-weight:800;text-align:center;padding:3px;z-index:5}
.ft-rm{position:absolute;top:6px;right:6px;width:24px;height:24px;border-radius:50%;background:rgba(0,0,0,.6);backdrop-filter:blur(4px);border:none;color:#fff;font-size:.8rem;cursor:none;display:flex;align-items:center;justify-content:center;transition:all .2s;z-index:20;opacity:0;transform:scale(.8)}
.ft-item:hover .ft-rm{opacity:1;transform:scale(1)}
.ft-rm:hover{background:var(--coral);box-shadow:0 4px 12px rgba(255,107,91,.4)}
.ft-rm.disabled{display:none}
.file-total{display:none;align-items:center;gap:6px;margin-top:12px;font-size:.85rem;color:var(--txt3);font-weight:800}
.file-total.on{display:flex}

/* ── PEOPLE LIST (Collaborators / Recipients) ── */
.people-search-wrap{position:relative;margin-bottom:14px}
.people-search-ico{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--txt3);font-size:.9rem;pointer-events:none}
.people-search-input{width:100%;padding:12px 16px 12px 38px;background:var(--surf);border:2px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:600;color:var(--txt);outline:none;transition:all .3s var(--easing)}
.people-search-input:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12)}
.people-search-input::placeholder{color:var(--txt3)}
.people-dropdown{position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border:1.5px solid var(--bdr);border-radius:16px;box-shadow:0 12px 30px rgba(0,0,0,.08);z-index:100;overflow:hidden;display:none}
.people-dropdown.open{display:block}
.pd-item{padding:12px 16px;font-size:.85rem;font-weight:700;color:var(--txt);cursor:none;transition:background .2s;display:flex;align-items:center;gap:10px}
.pd-item:hover{background:var(--coral-l);color:var(--coral)}
.pd-av{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.pd-av img{width:100%;height:100%;object-fit:cover}

.people-list{display:flex;flex-direction:column;gap:8px}
.person-row{display:flex;align-items:center;gap:12px;padding:12px 14px;background:var(--surf);border:1.5px solid var(--bdr);border-radius:16px;transition:all .25s var(--easing)}
.person-row:hover{border-color:var(--coral-l)}
.person-av{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:900;color:#fff;flex-shrink:0;overflow:hidden}
.person-av img{width:100%;height:100%;object-fit:cover}
.person-name{font-size:.85rem;font-weight:800;color:var(--txt);flex:1}
.person-role{font-size:.65rem;font-weight:800;padding:3px 9px;border-radius:100px}
.person-role.collab{background:rgba(91,138,245,.12);color:#3B5FD9}
.person-role.recipient{background:var(--teal-l);color:var(--teal)}
.person-rm{background:none;border:none;color:var(--txt3);font-size:.8rem;cursor:none;padding:6px;border-radius:8px;transition:all .2s;line-height:1}
.person-rm:hover{background:var(--coral-l);color:var(--coral)}

.uac-note{padding:12px 16px;background:rgba(91,138,245,.06);border:1px solid rgba(91,138,245,.15);border-radius:14px;font-size:.75rem;color:#3B5FD9;font-weight:600;display:flex;gap:8px;align-items:flex-start;margin-bottom:16px}

.empty-people{text-align:center;padding:20px;color:var(--txt3);font-size:.8rem;font-weight:700}

/* ── RIGHT PANEL ── */
.r-panel{width:300px;min-width:300px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;transition:background .45s ease,box-shadow .45s ease}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:24px;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-header{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between}
.live-dot{width:8px;height:8px;background:#fff;border-radius:50%;animation:pulse 2s infinite}

/* Preview card */
.preview-card{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:24px;padding:16px;backdrop-filter:blur(10px);width:100%;margin-bottom:20px;animation:fadeUp .5s .16s var(--easing) both;transition:box-shadow .4s ease}
.preview-cover-ph{width:100%;height:130px;background:rgba(255,255,255,.1);border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:3rem;margin-bottom:14px}
.preview-cover{width:100%;height:130px;object-fit:cover;border-radius:16px;margin-bottom:14px;display:none}
.preview-capsule-dot{width:12px;height:12px;border-radius:50%;display:inline-block;margin-right:6px;vertical-align:middle;flex-shrink:0}
.preview-mood{font-size:.7rem;font-weight:800;color:rgba(255,255,255,.9);text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px;display:flex;align-items:center}
.preview-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:8px;line-height:1.3}
.preview-title.ph{color:rgba(255,255,255,.6);font-style:italic}
.preview-story{font-size:.78rem;color:rgba(255,255,255,.85);display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;margin-bottom:14px;line-height:1.5;font-weight:600}
.preview-story.ph{color:rgba(255,255,255,.5);font-style:italic}
.preview-footer{display:flex;align-items:center;justify-content:space-between;border-top:1px solid rgba(255,255,255,.15);padding-top:12px}
.preview-date{font-size:.68rem;color:#fff;font-weight:800}
.preview-vis{font-size:.62rem;font-weight:800;padding:3px 9px;border-radius:100px;background:rgba(255,255,255,.2);color:#fff}

/* Panel stats */
.rp-stat-row{display:flex;gap:10px;margin-bottom:16px}
.rp-mini-stat{flex:1;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);border-radius:14px;padding:10px 12px;text-align:center}
.rp-mini-val{font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:900;color:#fff;display:block}
.rp-mini-lbl{font-size:.58rem;font-weight:800;color:rgba(255,255,255,.7);text-transform:uppercase;letter-spacing:.08em;display:block;margin-top:2px}

/* Submit area */
.submit-wrap{margin-top:auto;animation:fadeUp .5s .2s var(--easing) both;display:flex;flex-direction:column;gap:10px}
.btn-seal{width:100%;padding:16px;background:#fff;border:none;border-radius:100px;color:var(--coral);font-family:'Nunito',sans-serif;font-size:1rem;font-weight:900;cursor:none;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 8px 24px rgba(0,0,0,.15);transition:all .3s var(--easing)}
.btn-seal:hover{transform:translateY(-4px);box-shadow:0 14px 32px rgba(0,0,0,.25)}
.btn-seal.loading{opacity:.7;pointer-events:none}
.btn-save-draft{width:100%;padding:13px;background:rgba(255,255,255,.2);border:1.5px solid rgba(255,255,255,.3);border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:800;cursor:none;display:flex;align-items:center;justify-content:center;gap:8px;transition:all .3s var(--easing)}
.btn-save-draft:hover{background:rgba(255,255,255,.32);transform:translateY(-2px)}
.btn-cancel-link{display:block;text-align:center;font-size:.78rem;font-weight:800;color:rgba(255,255,255,.75);text-decoration:none;transition:color .2s;padding:8px;border-radius:100px;border:1.5px solid transparent}
.btn-cancel-link:hover{color:#fff;background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.2)}

/* Grace warning */
.grace-warning{background:rgba(255,255,255,.2);border:1.5px solid rgba(255,255,255,.3);border-radius:16px;padding:14px;margin-bottom:16px;font-size:.78rem;color:#fff;font-weight:700;display:flex;align-items:center;gap:8px}

/* Autosave toast */
#autosaveToast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--white);border:1.5px solid var(--coral-l);border-radius:100px;padding:8px 20px;font-size:.85rem;font-weight:800;color:var(--coral);box-shadow:0 12px 30px rgba(255,107,91,.15);display:flex;align-items:center;gap:8px;opacity:0;pointer-events:none;z-index:1000;transition:all .4s var(--easing)}
#autosaveToast.on{opacity:1;transform:translateX(-50%) translateY(0)}

/* Animations */
@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@keyframes pulse{0%,100%{transform:scale(1);opacity:1}50%{transform:scale(1.5);opacity:.5}}

@media(max-width:1000px){.r-panel{display:none}}
@media(max-width:700px){.l-sidebar{display:none}.root{padding:8px;gap:8px}.mc-body{padding:20px}}
</style>
</head>
<body>
<div id="cur-dot"></div>
<div id="cur-ring"></div>
<div id="autosaveToast">💾 Draft saved locally</div>

<div class="root">

<!-- ════ SIDEBAR ════ -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"   class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"      class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"     class="ls-icon on" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="feeds.php"          class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"        class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"       class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span></a>
    <a href="notifications.php"  class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span></a>
    <a href="group_chat.php"     class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"       class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"            class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="achievements.php"   class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="leaderboard.php"    class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="archive_view.php"   class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="../profile.php"     class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../../logout.php"   class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="../profile.php" class="ls-selfav-wrap">
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;overflow:hidden">
          <?php if(!empty($u['avatar_path'])):?><img src="../../<?=htmlspecialchars($u['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
        <span class="ls-selfrole"><?= $phase_label[0] ?></span>
      </div>
    </a>
  </div>
</aside>

<!-- ════ MAIN CARD ════ -->
<div class="main-card">
  <div class="mc-top">
    <div class="mc-title"><?= htmlspecialchars($phase_label[0]) ?></div>
    <div class="mc-spacer"></div>
    <a href="my_vaults.php" class="mc-btn" title="My Capsules">📂</a>
    <a href="../dashboard.php" class="mc-user">
      <div class="mc-uav" style="background:<?=$my_brd?>;padding:2.5px">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;overflow:hidden">
          <?php if(!empty($u['avatar_path'])):?><img src="../../<?=htmlspecialchars($u['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
        </div>
      </div>
      <span class="mc-uname">Dashboard</span>
    </a>
  </div>

  <div class="mc-body">

    <?php // ── PHASE BANNER (edit modes only) ──
    if ($mode !== 'create'): ?>
    <div class="phase-banner <?= $mode ?>">
      <span class="phase-ico"><?= $phase_label[0][0] ?></span>
      <div class="phase-info">
        <div class="phase-name"><?= htmlspecialchars($v['title'] ?: 'Untitled Draft') ?></div>
        <div class="phase-sub"><?= $phase_label[1] ?><?= $grace_deadline ? ' · ⏳ '.$grace_deadline : '' ?></div>
      </div>
      <span class="phase-tag <?= $mode ?>"><?= strtoupper($mode==='draft'?'Draft':($mode==='grace'?'Grace Period':'Collaborator')) ?></span>
    </div>
    <?php endif; ?>

    <?php // ── ALERTS ──
    if ($err && isset($err_map[$err])): ?>
    <div class="alert <?= in_array($err,['limit_reached','size_limit'])?'alert-gold':'alert-red' ?>">
      <?= in_array($err,['limit_reached','size_limit'])?'⚡':'⚠️' ?> <?= $err_map[$err] ?>
      <?php if(in_array($err,['limit_reached','size_limit'])):?><a href="../profile.php?tab=plan" style="color:inherit;margin-left:8px;font-weight:900;text-decoration:underline">Upgrade →</a><?php endif;?>
    </div>
    <?php elseif($msg_key && isset($msg_map[$msg_key])): ?>
    <div class="alert alert-teal">✅ <?= $msg_map[$msg_key][0] ?></div>
    <?php endif; ?>

    <?php // ── GRACE WARNING ──
    if ($mode==='grace'): ?>
    <div class="alert alert-gold">
      ⏳ Grace period active — <?= $grace_deadline ?>. After this window closes, the vault is permanently locked until its unlock date.
    </div>
    <?php endif; ?>

    <!-- Progress strip (create + draft modes) -->
    <?php if(in_array($mode,['create','draft'])): ?>
    <div class="progress-strip">
      <span class="ps-label">Vault Ready</span>
      <div class="ps-track"><div class="ps-fill" id="psFill"></div></div>
      <span class="ps-pct" id="psPct">0%</span>
      <div class="ps-dots">
        <div class="ps-dot" id="pd1" title="Title"></div>
        <div class="ps-dot" id="pd2" title="Story"></div>
        <div class="ps-dot" id="pd3" title="Unlock date"></div>
        <div class="ps-dot" id="pd4" title="Cover photo"></div>
        <div class="ps-dot" id="pd5" title="Location"></div>
      </div>
    </div>
    <?php endif; ?>

    <!-- ═══════════════════════════════════════════
         MAIN FORM — settings (creator / grace)
    ═══════════════════════════════════════════ -->
    <?php if($is_creator): ?>
    <form id="vaultForm" action="../core/vault_logic.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action"   value="<?= $mode==='create'?'create':($mode==='grace'?'update':'save_draft') ?>">
      <?php if($vault_id): ?><input type="hidden" name="vault_id" value="<?= $vault_id ?>"><?php endif; ?>
      <input type="hidden" name="lat"      id="hiddenLat" value="<?= htmlspecialchars($lat) ?>">
      <input type="hidden" name="lng"      id="hiddenLng" value="<?= htmlspecialchars($lng) ?>">
      <input type="hidden" name="mood"     id="moodVal"   value="<?= htmlspecialchars($v['mood']) ?>">
      <input type="hidden" name="capsule_color"  id="capsuleColorVal"  value="<?= htmlspecialchars($v['capsule_color']) ?>">
      <input type="hidden" name="capsule_design" id="capsuleDesignVal" value="<?= htmlspecialchars($v['capsule_design']) ?>">

      <!-- ── STEP 1: Basic Info ── -->
      <div class="v-card" style="animation-delay:.04s">
        <div class="v-card-header">
          <div class="v-card-title">📝 Basic Info</div>
          <span class="v-card-step">Step 1</span>
        </div>

        <div class="fg">
          <div class="fg-row">
            <label class="fg-label">Title <span class="fg-req">*</span></label>
            <span class="fg-count" id="titleCount">0 / 100</span>
          </div>
          <input class="finput" id="titleInput" type="text" name="title" maxlength="100" required placeholder="Name this memory..." value="<?=htmlspecialchars($v['title'])?>">
        </div>

        <div class="fg">
          <div class="fg-row">
            <label class="fg-label">Story / Message</label>
            <span class="fg-hint">optional but meaningful</span>
          </div>
          <textarea class="ftextarea" id="storyInput" name="story" maxlength="2000" placeholder="Write what this memory means to you..."><?=htmlspecialchars($v['story'])?></textarea>
          <div class="fg-footer">
            <span class="fg-words" id="storyWords">0 words</span>
            <span class="fg-count" id="storyCount">0 / 2000</span>
          </div>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Mood</label></div>
          <div class="mood-grid">
            <?php foreach(['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'] as $m=>$ico): ?>
            <button type="button" class="mood-btn <?=$v['mood']===$m?'picked':''?>" data-mood="<?=$m?>"><?=$ico?><br><?=$m?></button>
            <?php endforeach; ?>
          </div>
          <div class="mood-tip"><span>💡</span><span id="moodTip">Pick a mood that captures this memory.</span></div>
        </div>
      </div>

      <!-- ── STEP 2: Time Lock ── -->
      <div class="v-card" style="animation-delay:.08s">
        <div class="v-card-header">
          <div class="v-card-title">⏰ Time Lock</div>
          <span class="v-card-step">Step 2</span>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Unlock Date & Time <span class="fg-req">*</span></label></div>
          <div class="shortcuts">
            <button type="button" class="sc-btn" data-offset="1d">+1 Day</button>
            <button type="button" class="sc-btn" data-offset="1w">+1 Week</button>
            <button type="button" class="sc-btn" data-offset="1m">+1 Month</button>
            <button type="button" class="sc-btn" data-offset="6m">+6 Months</button>
            <button type="button" class="sc-btn" data-offset="1y">+1 Year</button>
            <button type="button" class="sc-btn" data-offset="5y">+5 Years</button>
          </div>
          <input class="finput" id="unlockDate" type="datetime-local" name="unlock_date" required
                 value="<?= $v['unlock_date'] ? date('Y-m-d\TH:i', strtotime($v['unlock_date'])) : '' ?>"
                 min="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>">
          <div class="countdown" id="countdown">
            <span class="cd-dot"></span>
            <span id="cdText">Opens in…</span>
          </div>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">📍 Location</label><span class="fg-hint">optional geo-pin</span></div>
          <div class="loc-row">
            <?php if($lat && $lng): ?>
              <span class="loc-coords">📍 <?=round($lat,4)?>, <?=round($lng,4)?></span>
              <a href="map.php?pick=1<?=$vault_id?'&vault_id='.$vault_id:''?>" class="loc-link" id="btnLocation">Change →</a>
            <?php else: ?>
              <span class="loc-none">No location pinned</span>
              <a href="map.php?pick=1<?=$vault_id?'&vault_id='.$vault_id:''?>" class="loc-link" id="btnLocation">Pin on Map →</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- ── STEP 3: Visibility ── -->
      <div class="v-card" style="animation-delay:.12s">
        <div class="v-card-header">
          <div class="v-card-title">👁️ Visibility</div>
          <span class="v-card-step">Step 3</span>
        </div>

        <?php if($mode==='create'):
          $pip_max  = min($vault_limit===PHP_INT_MAX?10:$vault_limit,10);
          $pip_used = $vault_limit===PHP_INT_MAX?0:min($vault_count,$pip_max);
          $bar_cls  = $vault_count>=($vault_limit===PHP_INT_MAX?PHP_INT_MAX:$vault_limit)?'full':($vault_count/max($vault_limit,1)>=.75?'warn':'');
        ?>
        <div class="slot-bar <?=$bar_cls?>">
          <span><?=$vault_count?> / <?=$vault_limit===PHP_INT_MAX?'∞':$vault_limit?> capsules used</span>
          <div class="slot-pips">
            <?php for($i=0;$i<$pip_max;$i++): ?>
            <div class="slot-pip <?=$i>=$pip_used?'empty':''?>"></div>
            <?php endfor; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="vis-pills">
          <?php
          $vis_opts = [
            'private' => ['🔒','Private','Only visible to you. No collaborators or recipients allowed.'],
            'friends' => ['👥','Friends','Visible to friends and recipients you choose.'],
            'public'  => ['🌍','Public', 'Appears on the global feed once opened.'],
          ];
          $cur_vis = in_array($v['visibility'],['private','public','friends'])?$v['visibility']:'private';
          foreach($vis_opts as $val=>[$ico,$name,$desc]):?>
          <div class="vis-pill <?=$cur_vis===$val?'picked':''?>" data-val="<?=$val?>">
            <input type="radio" name="visibility" value="<?=$val?>" <?=$cur_vis===$val?'checked':''?>>
            <span class="vis-ico"><?=$ico?></span>
            <div class="vis-text">
              <div class="vis-name"><?=$name?></div>
              <div class="vis-desc"><?=$desc?></div>
            </div>
            <div class="vis-check"><?=$cur_vis===$val?'✓':''?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- ── STEP 4: Capsule Cosmetics ── -->
      <div class="v-card" style="animation-delay:.16s">
        <div class="v-card-header">
          <div class="v-card-title">🎨 Capsule Style</div>
          <span class="v-card-step">Step 4</span>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Capsule Color</label><span class="fg-hint">accent color for your vault</span></div>
          <div class="capsule-colors" id="capsuleColorPicker">
            <?php foreach($capsule_colors as $clr): ?>
            <div class="cc-swatch <?=$v['capsule_color']===$clr?'picked':''?>"
                 style="background:<?=$clr?>"
                 data-color="<?=$clr?>"
                 onclick="pickColor(this)"></div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="fg">
          <div class="fg-row"><label class="fg-label">Capsule Design</label>
            <?php if($tier==='standard'):?>
            <span class="fg-hint">Upgrade for more designs</span>
            <?php endif;?>
          </div>
          <div class="design-grid">
            <?php foreach($all_designs as $key=>$d):
              $unlocked = in_array($tier,$d['tiers']);
              $needs    = !in_array('standard',$d['tiers']) ? (in_array('ultra',$d['tiers'])&&!in_array('pro',$d['tiers'])?'ultra':'pro') : '';
            ?>
            <button type="button"
                    class="design-btn <?=$v['capsule_design']===$key&&$unlocked?'picked':''?> <?=$unlocked?'':'locked'?>"
                    data-design="<?=$key?>"
                    <?=$unlocked?'onclick="pickDesign(this)"':'disabled'?>>
              <span class="design-ico"><?=$d['ico']?></span>
              <?=$d['label']?>
              <?php if($needs):?><span class="tier-hint <?=$needs?>"><?=ucfirst($needs)?></span><?php endif;?>
            </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- ── STEP 5: Cover Photo (create + draft + grace) ── -->
      <div class="v-card" style="animation-delay:.20s">
        <div class="v-card-header">
          <div class="v-card-title">🖼️ Cover Photo</div>
          <span class="v-card-step">Step 5</span>
        </div>
        <div class="drop-zone <?=!empty($v['cover_path'])?'has-cover':''?>" id="coverZone">
          <input type="file" name="cover_photo" id="coverInput" accept="image/*" style="display:none">
          <div class="dz-content" id="coverDzContent" style="<?=!empty($v['cover_path'])?'display:none;':''?>">
            <span class="dz-ico">🖼️</span>
            <div class="dz-title">Click or drop an image</div>
            <div class="dz-sub">JPG · PNG · WEBP</div>
          </div>
          <div class="cover-preview-wrap <?=!empty($v['cover_path'])?'on':''?>" id="coverWrap">
            <img class="cover-preview" id="coverPreview" src="<?=!empty($v['cover_path'])?'../../'.htmlspecialchars($v['cover_path']):''?>">
            <button type="button" class="cover-rm" id="coverRm">✕</button>
          </div>
        </div>
      </div>

    </form>
    <?php endif; // end creator form ?>

    <!-- ═══════════════════════════════════════════
         FILE UPLOAD (Draft: creator + collaborator)
    ═══════════════════════════════════════════ -->
    <?php if($is_draft_mode): ?>
    <div class="v-card" style="animation-delay:.24s">
      <div class="v-card-header">
        <div class="v-card-title">📎 Files & Media</div>
        <span class="v-card-step"><?=$is_creator?'Step 6':'Upload Files'?></span>
      </div>

      <?php if(!$is_creator): ?>
      <div class="uac-note">
        ℹ️ As a collaborator you can upload files and remove your own uploads. Only the creator can remove other collaborators' files.
      </div>
      <?php endif;?>

      <div style="background:var(--surf);border:1.5px solid var(--bdr);padding:12px 16px;border-radius:14px;margin-bottom:20px;font-size:.8rem;font-weight:700;color:var(--txt2);display:flex;align-items:center;gap:8px">
        ℹ️ <span><strong style="color:var(--coral)"><?=ucfirst($tier)?> Plan</strong> — up to <strong style="color:var(--coral)"><?=$display_size_limit?></strong> total media.</span>
      </div>

      <form id="uploadForm" action="../core/vault_logic.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action"   value="upload_files">
        <input type="hidden" name="vault_id" value="<?=$vault_id?>">

        <div class="drop-zone <?=count($existing_files)>0?'has-files':''?>" id="filesZone">
          <input type="file" name="vault_files[]" id="filesInput" multiple style="display:none">
          <div class="dz-content" id="filesDzContent">
            <span class="dz-ico" id="filesDzIco" style="<?=count($existing_files)>0?'display:none;':''?>">📂</span>
            <div class="dz-title" id="filesDzTitle" style="<?=count($existing_files)>0?'color:var(--coral);':''?>"><?=count($existing_files)>0?'+ Click or drop more files':'Click or drop files'?></div>
            <div class="dz-sub" id="filesDzSub" style="<?=count($existing_files)>0?'display:none;':''?>">Images · Videos · Docs · Audio</div>
          </div>
          <div class="file-thumbs" id="fileThumbs">
            <?php foreach($existing_files as $ef):
              $ext    = strtoupper(pathinfo($ef['file_name'],PATHINFO_EXTENSION));
              $is_img = in_array(strtolower($ext),['jpg','jpeg','png','gif','webp']);
              $ico    = ['PDF'=>'📄','MP4'=>'🎬','MOV'=>'🎬','MP3'=>'🎵','WAV'=>'🎵','TXT'=>'📝'][$ext] ?? '📎';
              $own_file = ((int)($ef['uploaded_by']??0)===$uid);
              $can_rm  = $is_creator || $own_file;
            ?>
            <div class="ft-item existing-file <?=$is_img?'':'file'?>" id="ef-<?=$ef['id']?>">
              <?php if($is_img):?><img src="../../<?=htmlspecialchars($ef['file_path'])?>" alt=""><?php else:?>
              <span class="ft-ico"><?=$ico?></span>
              <span class="ft-name"><?=htmlspecialchars($ef['file_name'])?></span>
              <?php endif;?>
              <?php if(!empty($ef['uploader_name'])):?>
              <div class="ft-uploader"><?=htmlspecialchars(ini($ef['uploader_name']))?></div>
              <?php endif;?>
              <?php if($can_rm):?>
              <a href="../core/vault_logic.php?action=delete_file&file_id=<?=$ef['id']?>&vault_id=<?=$vault_id?>"
                 class="ft-rm" title="Delete file"
                 onclick="return confirm('Remove this file?')">✕</a>
              <?php endif;?>
            </div>
            <?php endforeach;?>
          </div>
        </div>
        <div class="file-total <?=count($existing_files)>0?'on':''?>" id="fileTotal">
          📦 <span id="fileTotalTxt"><?=count($existing_files)?> file<?=count($existing_files)!==1?'s':''?></span>
        </div>

        <button type="submit" id="uploadBtn" style="margin-top:16px;width:100%;padding:13px;border-radius:100px;background:var(--coral);color:#fff;font-family:'Nunito',sans-serif;font-size:.9rem;font-weight:800;border:none;cursor:none;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 6px 18px rgba(255,107,91,.25);transition:all .3s var(--easing)">
          📎 Upload Files
        </button>
      </form>
    </div>
    <?php endif; // end file upload section ?>

    <!-- ═══════════════════════════════════════════
         COLLABORATORS (creator view, draft mode)
    ═══════════════════════════════════════════ -->
    <?php if($is_creator && $is_draft_mode && $v['visibility']!=='private'): ?>
    <div class="v-card" style="animation-delay:.28s">
      <div class="v-card-header">
        <div class="v-card-title">🤝 Collaborators</div>
        <span class="v-card-step"><?=$is_creator?'Step 7':''?></span>
      </div>

      <div class="uac-note">
        🔐 Collaborators can upload files and delete their own uploads only. The creator has full control over all files.
      </div>

      <!-- Invite -->
      <form action="../core/vault_logic.php" method="POST" style="margin-bottom:16px">
        <input type="hidden" name="action"   value="add_collaborator">
        <input type="hidden" name="vault_id" value="<?=$vault_id?>">
        <div class="people-search-wrap">
          <span class="people-search-ico">🔍</span>
          <input class="people-search-input" type="text" name="username"
                 id="collabSearch" placeholder="Search friends to invite…"
                 autocomplete="off">
          <div class="people-dropdown" id="collabDropdown"></div>
        </div>
        <button type="submit" id="collabSubmitBtn" style="display:none"></button>
      </form>

      <div class="people-list">
        <?php if($collaborators): foreach($collaborators as $c): ?>
        <div class="person-row">
          <div class="person-av">
            <?php if(!empty($c['avatar_path'])):?><img src="../../<?=htmlspecialchars($c['avatar_path'])?>" alt=""><?php else:?><?=ini($c['username'])?><?php endif;?>
          </div>
          <span class="person-name">@<?=htmlspecialchars($c['username'])?></span>
          <span class="person-role collab">Collaborator</span>
          <a href="../core/vault_logic.php?action=remove_collaborator&vault_id=<?=$vault_id?>&user_id=<?=$c['user_id']?>"
             class="person-rm" title="Remove" onclick="return confirm('Remove this collaborator?')">✕</a>
        </div>
        <?php endforeach; else: ?>
        <div class="empty-people">No collaborators yet. Invite a friend above.</div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ═══════════════════════════════════════════
         RECIPIENTS (creator view, any non-private vault)
    ═══════════════════════════════════════════ -->
    <?php if($is_creator && $v['visibility']!=='private'): ?>
    <div class="v-card" style="animation-delay:.32s">
      <div class="v-card-header">
        <div class="v-card-title">📬 Recipients</div>
        <span class="v-card-step"><?=$is_creator?($is_draft_mode?'Step 8':'Recipients'):'Recipients'?></span>
      </div>

      <div class="uac-note" style="background:rgba(29,158,117,.06);border-color:rgba(29,158,117,.18);color:var(--teal)">
        📬 Recipients are notified when the vault is sealed and again when it opens. They are strictly viewers post-opening.
      </div>

      <!-- Add recipient -->
      <form action="../core/vault_logic.php" method="POST" style="margin-bottom:16px">
        <input type="hidden" name="action"   value="add_recipient">
        <input type="hidden" name="vault_id" value="<?=$vault_id?>">
        <div class="people-search-wrap">
          <span class="people-search-ico">🔍</span>
          <input class="people-search-input" type="text" name="username"
                 id="recipientSearch" placeholder="Search friends to add…"
                 autocomplete="off">
          <div class="people-dropdown" id="recipientDropdown"></div>
        </div>
        <button type="submit" id="recipientSubmitBtn" style="display:none"></button>
      </form>

      <div class="people-list">
        <?php if($recipients): foreach($recipients as $r): ?>
        <div class="person-row">
          <div class="person-av">
            <?php if(!empty($r['avatar_path'])):?><img src="../../<?=htmlspecialchars($r['avatar_path'])?>" alt=""><?php else:?><?=ini($r['username'])?><?php endif;?>
          </div>
          <span class="person-name">@<?=htmlspecialchars($r['username'])?></span>
          <span class="person-role recipient">Recipient</span>
          <a href="../core/vault_logic.php?action=remove_recipient&vault_id=<?=$vault_id?>&user_id=<?=$r['user_id']?>"
             class="person-rm" title="Remove" onclick="return confirm('Remove this recipient?')">✕</a>
        </div>
        <?php endforeach; else: ?>
        <div class="empty-people">No recipients yet. Add friends above.</div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /mc-body -->
</div><!-- /main-card -->

<!-- ════ RIGHT PANEL ════ -->
<?php
$vf_color  = htmlspecialchars($v['capsule_color']  ?: '#FF6B5B');
$vf_design = $v['capsule_design'] ?: 'default';
$vf_grads  = [
    'default'  => "linear-gradient(135deg,{$vf_color} 0%,#cc4433 100%)",
    'classic'  => "linear-gradient(145deg,#f5e6c8 0%,{$vf_color}88 60%)",
    'pastel'   => "linear-gradient(135deg,{$vf_color}66 0%,#fff4f4 60%)",
    'midnight' => "linear-gradient(145deg,#0f0f1a 0%,{$vf_color}99 50%,#1a1a2e 100%)",
    'aurora'   => "linear-gradient(135deg,{$vf_color} 0%,#7c3aed88 50%)",
    'obsidian' => "linear-gradient(145deg,#111111 0%,{$vf_color}77 60%,#1a1a1a 100%)",
    'sakura'   => "linear-gradient(135deg,{$vf_color}88 0%,#fce4ec 50%)",
];
$vf_grad = $vf_grads[$vf_design] ?? $vf_grads['default'];
?>
<div class="r-panel" style="background:<?= $vf_grad ?>;transition:background .45s ease,box-shadow .45s ease">
  <div class="rp-inner">
    <div class="rp-header">
      <span>👁 Live Preview</span>
      <span class="live-dot"></span>
    </div>

    <div class="preview-card">
      <?php if(!empty($v['cover_path'])): ?>
        <img id="previewCover" class="preview-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" style="display:block">
        <div id="previewCoverPh" class="preview-cover-ph" style="display:none">🛡️</div>
      <?php else: ?>
        <img id="previewCover" class="preview-cover">
        <div id="previewCoverPh" class="preview-cover-ph">🛡️</div>
      <?php endif; ?>
      <div class="preview-mood" id="previewMood">
        <span class="preview-capsule-dot" id="previewColorDot" style="background:<?=htmlspecialchars($v['capsule_color'])?>"></span>
        😊 Happy
      </div>
      <div class="preview-title ph" id="previewTitle"><?=$v['title']?htmlspecialchars($v['title']):'Your vault title...'?></div>
      <div class="preview-story ph" id="previewStory"><?=$v['story']?htmlspecialchars($v['story']):'Your story will appear here...'?></div>
      <div class="preview-footer">
        <span class="preview-date" id="previewDate">🔒 Set an unlock date</span>
        <span class="preview-vis" id="previewVis">🔒 Private</span>
      </div>
    </div>

    <!-- Stats -->
    <div class="rp-stat-row">
      <div class="rp-mini-stat">
        <span class="rp-mini-val"><?=count($collaborators)?></span>
        <span class="rp-mini-lbl">Collabs</span>
      </div>
      <div class="rp-mini-stat">
        <span class="rp-mini-val"><?=count($recipients)?></span>
        <span class="rp-mini-lbl">Recipients</span>
      </div>
      <div class="rp-mini-stat">
        <span class="rp-mini-val"><?=count($existing_files)?></span>
        <span class="rp-mini-lbl">Files</span>
      </div>
    </div>

    <div class="submit-wrap">
      <?php if($mode==='grace'): ?>
        <div class="grace-warning">⏳ Grace period: <?=$grace_deadline?>. Save changes now.</div>
        <button type="submit" form="vaultForm" class="btn-seal" id="submitBtn">💾 Save Changes</button>

      <?php elseif($mode==='draft' && $is_creator): ?>
        <!-- Save draft settings -->
        <button type="submit" form="vaultForm" class="btn-save-draft" id="saveDraftBtn">💾 Save Draft Settings</button>
        <!-- Seal -->
        <form action="../core/vault_logic.php" method="POST" style="margin:0">
          <input type="hidden" name="action"   value="seal">
          <input type="hidden" name="vault_id" value="<?=$vault_id?>">
          <button type="submit" class="btn-seal" onclick="return confirm('Seal this vault? The 24-hour grace period will start now.')">
            🔒 Seal Vault
          </button>
        </form>

      <?php elseif($mode==='create'): ?>
        <button type="submit" form="vaultForm" class="btn-seal" id="submitBtn">
          ✨ Create Draft
        </button>

      <?php elseif($mode==='collaborator'): ?>
        <div style="background:rgba(255,255,255,.2);border:1.5px solid rgba(255,255,255,.25);border-radius:16px;padding:14px;font-size:.78rem;color:#fff;font-weight:700;text-align:center">
          🤝 You are a collaborator.<br>Upload files using the form above.
        </div>
      <?php endif; ?>

      <a href="my_vaults.php" class="btn-cancel-link">← Back to My Capsules</a>
    </div>

  </div>
</div><!-- /r-panel -->

</div><!-- /root -->

<script>
/* ── CURSOR ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function loop(){rx+=(mx-rx)*.13;ry+=(my-ry)*.13;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(loop)})();
function bindCursor(){
  document.querySelectorAll('a,button,.clickable,.vis-pill,.mood-btn,.drop-zone,.sc-btn,.cc-swatch,.design-btn,.person-row,.pd-item').forEach(el=>{
    if(el.dataset.cb)return; el.dataset.cb='1';
    el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
    el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
  });
}
bindCursor();

/* ── SIDEBAR ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* ── AUTOSAVE ── */
const toast=document.getElementById('autosaveToast');
let saveTmr=null;
const draftKey='vaultDraft_'+(<?= $vault_id ?: "'new'" ?>);
function saveDraft(){
  const data={
    title:document.getElementById('titleInput')?.value,
    story:document.getElementById('storyInput')?.value,
    mood:document.getElementById('moodVal')?.value,
    unlockDate:document.getElementById('unlockDate')?.value,
    visibility:document.querySelector('input[name="visibility"]:checked')?.value||'private',
  };
  localStorage.setItem(draftKey,JSON.stringify(data));
  toast.classList.add('on'); setTimeout(()=>toast.classList.remove('on'),2000);
}
function scheduleAutosave(){clearTimeout(saveTmr);saveTmr=setTimeout(saveDraft,1500);}
document.getElementById('btnLocation')?.addEventListener('click',saveDraft);
document.getElementById('vaultForm')?.addEventListener('submit',()=>{
  localStorage.removeItem(draftKey);
  const btn=document.getElementById('submitBtn');
  if(btn){btn.classList.add('loading');btn.innerHTML='<span>⏳</span><span>Processing…</span>';}
});

/* ── PROGRESS ── */
function refreshProgress(){
  const checks=[
    !!document.getElementById('titleInput')?.value.trim(),
    !!document.getElementById('storyInput')?.value.trim(),
    !!document.getElementById('unlockDate')?.value,
    !!document.getElementById('coverWrap')?.classList.contains('on'),
    !!(document.getElementById('hiddenLat')?.value&&document.getElementById('hiddenLng')?.value),
  ];
  const pct=Math.round((checks.filter(Boolean).length/checks.length)*100);
  const pf=document.getElementById('psFill'),pp=document.getElementById('psPct');
  if(pf)pf.style.width=pct+'%'; if(pp)pp.textContent=pct+'%';
  checks.forEach((on,i)=>{const d=document.getElementById('pd'+(i+1));if(d)d.classList.toggle('on',on);});
}

/* ── TITLE ── */
const titleInput=document.getElementById('titleInput');
if(titleInput){
  titleInput.addEventListener('input',()=>{
    const n=titleInput.value.length;
    const el=document.getElementById('titleCount');
    if(el)el.textContent=n+' / 100';
    if(el)el.className='fg-count'+(n>90?' warn':n>97?' over':'');
    const pt=document.getElementById('previewTitle');
    if(pt){if(titleInput.value.trim()){pt.textContent=titleInput.value;pt.classList.remove('ph');}else{pt.textContent='Your vault title...';pt.classList.add('ph');}}
    refreshProgress();scheduleAutosave();
  });
}

/* ── STORY ── */
const storyInput=document.getElementById('storyInput');
if(storyInput){
  storyInput.addEventListener('input',()=>{
    const n=storyInput.value.length,w=storyInput.value.trim()?storyInput.value.trim().split(/\s+/).length:0;
    const el=document.getElementById('storyCount');
    if(el){el.textContent=n+' / 2000';el.className='fg-count'+(n>1800?' warn':n>1950?' over':'');}
    const sw=document.getElementById('storyWords'); if(sw)sw.textContent=w+' word'+(w!==1?'s':'');
    const ps=document.getElementById('previewStory');
    if(ps){if(storyInput.value.trim()){ps.textContent=storyInput.value;ps.classList.remove('ph');}else{ps.textContent='Your story will appear here...';ps.classList.add('ph');}}
    scheduleAutosave();
  });
}

/* ── MOOD ── */
const MOOD_TIPS={Happy:'😊 Capture what made today special.',Sad:'😢 Even hard moments deserve remembering.',Excited:'🎉 Channel that energy!',Nostalgic:'🥹 Future you will thank you.',Hopeful:'✨ Write your hopes for the future.',Angry:'😤 Sometimes we need to vent.'};
const MOOD_EMO={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
function applyMood(m){
  const tip=document.getElementById('moodTip'); if(tip)tip.textContent=MOOD_TIPS[m]||'Pick a mood.';
  const pm=document.getElementById('previewMood');
  if(pm){const dot=pm.querySelector('.preview-capsule-dot');pm.innerHTML='';if(dot)pm.appendChild(dot);pm.append((MOOD_EMO[m]||'💜')+' '+m);}
}
document.querySelectorAll('.mood-btn').forEach(btn=>{
  btn.addEventListener('click',()=>{
    document.querySelectorAll('.mood-btn').forEach(b=>b.classList.remove('picked'));
    btn.classList.add('picked');
    const mv=document.getElementById('moodVal'); if(mv)mv.value=btn.dataset.mood;
    applyMood(btn.dataset.mood);scheduleAutosave();
  });
});
applyMood('<?=htmlspecialchars($v['mood'])?>');

/* ── DATE SHORTCUTS ── */
document.querySelectorAll('.sc-btn').forEach(btn=>{
  btn.addEventListener('click',()=>{
    const now=new Date(),o=btn.dataset.offset;
    if(o==='1d')now.setDate(now.getDate()+1);
    else if(o==='1w')now.setDate(now.getDate()+7);
    else if(o==='1m')now.setMonth(now.getMonth()+1);
    else if(o==='6m')now.setMonth(now.getMonth()+6);
    else if(o==='1y')now.setFullYear(now.getFullYear()+1);
    else if(o==='5y')now.setFullYear(now.getFullYear()+5);
    const p=n=>String(n).padStart(2,'0');
    const ud=document.getElementById('unlockDate');
    if(ud){ud.value=`${now.getFullYear()}-${p(now.getMonth()+1)}-${p(now.getDate())}T${p(now.getHours())}:${p(now.getMinutes())}`;updateCountdown();refreshProgress();scheduleAutosave();}
  });
});

/* ── COUNTDOWN ── */
function updateCountdown(){
  const val=document.getElementById('unlockDate')?.value;
  const cd=document.getElementById('countdown'),pd=document.getElementById('previewDate');
  if(!val){cd?.classList.remove('on');if(pd)pd.textContent='🔒 Set an unlock date';return;}
  const diff=new Date(val)-new Date();
  if(diff<=0){cd?.classList.remove('on');return;}
  const d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000);
  const ct=document.getElementById('cdText');
  if(ct)ct.textContent=d>0?`Opens in ${d}d ${h}h ${m}m`:h>0?`Opens in ${h}h ${m}m`:`Opens in ${m}m`;
  cd?.classList.add('on');
  if(pd){const dt=new Date(val);pd.textContent='🔒 Opens '+dt.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});}
  refreshProgress();
}
document.getElementById('unlockDate')?.addEventListener('input',()=>{updateCountdown();scheduleAutosave();});

/* ── VISIBILITY ── */
document.querySelectorAll('.vis-pill').forEach(pill=>{
  pill.addEventListener('click',()=>{
    document.querySelectorAll('.vis-pill').forEach(p=>{p.classList.remove('picked');p.querySelector('.vis-check').textContent='';p.querySelector('input[type=radio]').checked=false;});
    pill.classList.add('picked');pill.querySelector('.vis-check').textContent='✓';pill.querySelector('input[type=radio]').checked=true;
    const val=pill.dataset.val;
    const MAP={private:'🔒 Private',friends:'👥 Friends',public:'🌍 Public'};
    const pv=document.getElementById('previewVis'); if(pv)pv.textContent=MAP[val]||'🔒 Private';
    scheduleAutosave();
  });
});

/* ── CAPSULE GRADIENT (JS mirror of PHP capsule_theme) ── */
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

/* ── STATE TRACKING ── */
let currentCapsuleColor='<?= htmlspecialchars($v['capsule_color']) ?>';
let currentCapsuleDesign='<?= htmlspecialchars($v['capsule_design']) ?>';

/* ── LIVE PREVIEW UPDATE ── */
function updateCapsulePreview(color,design){
  currentCapsuleColor=color;
  currentCapsuleDesign=design;
  const grad=capsuleGradient(color,design);
  const rPanel=document.querySelector('.r-panel');
  if(rPanel) rPanel.style.background=grad;
  // Update preview-card glow
  const card=document.querySelector('.preview-card');
  if(card) card.style.boxShadow='0 8px 28px rgba(0,0,0,.12)';
  // Update color dot
  const dot=document.getElementById('previewColorDot');
  if(dot) dot.style.background=color;
}

/* ── CAPSULE COLOR ── */
function pickColor(el){
  document.querySelectorAll('.cc-swatch').forEach(s=>s.classList.remove('picked'));
  el.classList.add('picked');
  const cv=document.getElementById('capsuleColorVal'); if(cv)cv.value=el.dataset.color;
  updateCapsulePreview(el.dataset.color,currentCapsuleDesign);
}

/* ── CAPSULE DESIGN ── */
function pickDesign(el){
  document.querySelectorAll('.design-btn:not(.locked)').forEach(b=>b.classList.remove('picked'));
  el.classList.add('picked');
  const dv=document.getElementById('capsuleDesignVal'); if(dv)dv.value=el.dataset.design;
  updateCapsulePreview(currentCapsuleColor,el.dataset.design);
}

/* ── INIT PREVIEW ON LOAD ── */
(function(){updateCapsulePreview(currentCapsuleColor,currentCapsuleDesign);})();

/* ── COVER DROP ZONE ── */
const coverZone=document.getElementById('coverZone'),coverInput=document.getElementById('coverInput');
if(coverZone&&coverInput){
  coverZone.addEventListener('click',e=>{if(e.target.closest('.cover-rm'))return;coverInput.click();});
  coverZone.addEventListener('dragover',e=>{e.preventDefault();coverZone.classList.add('over');});
  coverZone.addEventListener('dragleave',()=>coverZone.classList.remove('over'));
  coverZone.addEventListener('drop',e=>{e.preventDefault();coverZone.classList.remove('over');if(e.dataTransfer.files.length){const dt=new DataTransfer();dt.items.add(e.dataTransfer.files[0]);coverInput.files=dt.files;coverInput.dispatchEvent(new Event('change'));}});
  coverInput.addEventListener('change',function(){
    if(!this.files[0])return;
    const r=new FileReader();
    r.onload=e=>{
      document.getElementById('coverPreview').src=e.target.result;
      document.getElementById('coverWrap').classList.add('on');
      document.getElementById('coverDzContent').style.display='none';
      coverZone.classList.add('has-cover');
      document.getElementById('previewCover').src=e.target.result;
      document.getElementById('previewCover').style.display='block';
      document.getElementById('previewCoverPh').style.display='none';
      refreshProgress();
    };
    r.readAsDataURL(this.files[0]);
  });
  document.getElementById('coverRm')?.addEventListener('click',e=>{
    e.stopPropagation();e.preventDefault();
    coverInput.value='';
    document.getElementById('coverWrap').classList.remove('on');
    document.getElementById('coverDzContent').style.display='block';
    coverZone.classList.remove('has-cover');
    document.getElementById('previewCover').style.display='none';
    document.getElementById('previewCoverPh').style.display='flex';
    refreshProgress();
  });
}

/* ── FILES DROP ZONE ── */
const filesZone=document.getElementById('filesZone'),filesInput=document.getElementById('filesInput');
const EXT_ICONS={PDF:'📄',MP4:'🎬',MOV:'🎬',MP3:'🎵',WAV:'🎵',TXT:'📝',DOC:'📝',DOCX:'📝'};
let dtFiles=new DataTransfer();
const thumbsContainer=document.getElementById('fileThumbs');

function fmtSize(b){return b<1048576?(b/1024).toFixed(1)+'KB':(b/1048576).toFixed(1)+'MB';}
function toggleFilesDzState(){
  const vis=document.querySelectorAll('.ft-item:not([style*="display: none"])').length;
  const zone=document.getElementById('filesZone');
  const ico=document.getElementById('filesDzIco'),sub=document.getElementById('filesDzSub'),title=document.getElementById('filesDzTitle');
  if(vis>0){zone?.classList.add('has-files');if(ico)ico.style.display='none';if(sub)sub.style.display='none';if(title){title.textContent='+ Click or drop more files';title.style.color='var(--coral)';}}
  else{zone?.classList.remove('has-files');if(ico)ico.style.display='block';if(sub)sub.style.display='block';if(title){title.textContent='Click or drop files';title.style.color='var(--txt)';}}
}
function updateFileTotal(){
  let count=0,newSize=0;
  document.querySelectorAll('.ft-item.existing-file').forEach(el=>{if(el.style.display!=='none')count++;});
  Array.from(dtFiles.files).forEach(f=>{count++;newSize+=f.size;});
  const total=document.getElementById('fileTotal'),txt=document.getElementById('fileTotalTxt');
  if(count>0){if(txt)txt.innerHTML=count+' file'+(count!==1?'s':'')+' '+(newSize>0?`(+ ${fmtSize(newSize)})`:'' );total?.classList.add('on');}
  else{total?.classList.remove('on');}
}
function renderNewFiles(){
  document.querySelectorAll('.ft-item.new-file').forEach(e=>e.remove());
  Array.from(dtFiles.files).forEach((f,idx)=>{
    const isImg=f.type.startsWith('image/');
    const div=document.createElement('div');
    div.className='ft-item new-file'+(isImg?'':' file');
    if(isImg){const r=new FileReader();r.onload=e=>{const img=document.createElement('img');img.src=e.target.result;div.insertBefore(img,div.firstChild);};r.readAsDataURL(f);}
    else{const ext=f.name.split('.').pop().toUpperCase();div.innerHTML=`<span class="ft-ico">${EXT_ICONS[ext]||'📎'}</span><span class="ft-name">${f.name}</span>`;}
    const rm=document.createElement('button');rm.className='ft-rm';rm.type='button';rm.innerHTML='✕';
    rm.onclick=e=>{e.stopPropagation();dtFiles.items.remove(idx);filesInput.files=dtFiles.files;renderNewFiles();};
    div.appendChild(rm);thumbsContainer?.appendChild(div);
  });
  bindCursor();updateFileTotal();toggleFilesDzState();
}
if(filesZone&&filesInput){
  filesZone.addEventListener('click',e=>{if(e.target.closest('.ft-rm')||e.target.closest('.ft-item.existing-file'))return;filesInput.click();});
  filesZone.addEventListener('dragover',e=>{e.preventDefault();filesZone.classList.add('over');});
  filesZone.addEventListener('dragleave',()=>filesZone.classList.remove('over'));
  filesZone.addEventListener('drop',e=>{e.preventDefault();filesZone.classList.remove('over');filesInput.files=e.dataTransfer.files;filesInput.dispatchEvent(new Event('change'));});
  filesInput.addEventListener('change',function(){
    if(!this.files.length)return;
    Array.from(this.files).forEach(f=>{
      let exists=false;
      for(let i=0;i<dtFiles.items.length;i++){const ex=dtFiles.items[i].getAsFile();if(ex&&ex.name===f.name&&ex.size===f.size){exists=true;break;}}
      if(!exists)dtFiles.items.add(f);
    });
    this.files=dtFiles.files;renderNewFiles();
  });
}
toggleFilesDzState();updateFileTotal();

/* ── PEOPLE SEARCH (Collaborators + Recipients) ── */
function setupPeopleSearch(inputId, dropdownId, submitBtnId){
  const inp=document.getElementById(inputId);
  const dd=document.getElementById(dropdownId);
  const sub=document.getElementById(submitBtnId);
  if(!inp||!dd)return;
  inp.addEventListener('input',()=>{
    const q=inp.value.trim();
    if(!q){dd.classList.remove('open');dd.innerHTML='';return;}
    fetch(`vault_form.php?id=<?=$vault_id?>&search_users=1&q=${encodeURIComponent(q)}`)
      .then(r=>r.json()).then(users=>{
        if(!users.length){dd.innerHTML='<div class="pd-item" style="color:var(--txt3)">No friends found</div>';dd.classList.add('open');return;}
        dd.innerHTML=users.map(u=>`<div class="pd-item" data-user="${u}"><div class="pd-av">${u.substring(0,2).toUpperCase()}</div>@${u}</div>`).join('');
        dd.classList.add('open');
        dd.querySelectorAll('.pd-item').forEach(item=>{
          item.addEventListener('click',()=>{
            inp.value=item.dataset.user;
            dd.classList.remove('open');
            if(sub)sub.click();
          });
        });
        bindCursor();
      });
  });
  document.addEventListener('click',e=>{if(!inp.contains(e.target)&&!dd.contains(e.target))dd.classList.remove('open');});
}
setupPeopleSearch('collabSearch','collabDropdown','collabSubmitBtn');
setupPeopleSearch('recipientSearch','recipientDropdown','recipientSubmitBtn');

/* ── LOAD LOCAL DRAFT ── */
function loadDraft(){
  const draftStr=localStorage.getItem(draftKey);
  if(!draftStr)return;
  try{
    const data=JSON.parse(draftStr);
    const ti=document.getElementById('titleInput');
    if(data.title&&ti){ti.value=data.title;ti.dispatchEvent(new Event('input'));}
    const si=document.getElementById('storyInput');
    if(data.story&&si){si.value=data.story;si.dispatchEvent(new Event('input'));}
    const ud=document.getElementById('unlockDate');
    if(data.unlockDate&&ud){ud.value=data.unlockDate;updateCountdown();}
    if(data.mood){
      const mv=document.getElementById('moodVal');if(mv)mv.value=data.mood;
      document.querySelectorAll('.mood-btn').forEach(b=>b.classList.toggle('picked',b.dataset.mood===data.mood));
      applyMood(data.mood);
    }
    if(data.visibility){
      document.querySelectorAll('.vis-pill').forEach(p=>{
        const match=p.dataset.val===data.visibility;
        p.classList.toggle('picked',match);
        p.querySelector('.vis-check').textContent=match?'✓':'';
        p.querySelector('input[type=radio]').checked=match;
      });
      const MAP={private:'🔒 Private',friends:'👥 Friends',public:'🌍 Public'};
      const pv=document.getElementById('previewVis');if(pv)pv.textContent=MAP[data.visibility]||'🔒 Private';
    }
  }catch(e){console.error('Draft load failed',e);}
}
<?php if($mode==='create'):?>
loadDraft();
<?php endif;?>

/* init */
updateCountdown();
refreshProgress();
</script>
</body>
</html>