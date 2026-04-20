<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
require '../includes/db.php';
$uid = $_SESSION['user_id'];
$tab = in_array($_GET['tab'] ?? 'photo', ['photo','security','cosmetics','capsules','plan','activity','trash','support']) ? ($_GET['tab'] ?? 'photo') : 'photo';

$su = $pdo->prepare("SELECT * FROM users WHERE id=?");
$su->execute([$uid]); $u = $su->fetch();
$tier     = $u['subscription_tier'] ?? 'standard';
$username = htmlspecialchars($u['username']);

// UPDATED: Syncing limits to 10 (Standard) and 50 (Pro)
$tier_limits = ['standard'=>10,'pro'=>50,'ultra'=>PHP_INT_MAX];
$vault_limit = $tier_limits[$tier] ?? 10;

$vc=$pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");$vc->execute([$uid]);$vault_count=(int)$vc->fetchColumn();
$fc=$pdo->prepare("SELECT COUNT(*) FROM friendships WHERE status='accepted' AND (user_id=? OR friend_id=?)");$fc->execute([$uid,$uid]);$friend_count=(int)$fc->fetchColumn();
$ac=$pdo->prepare("SELECT COUNT(*) FROM achievements WHERE user_id=?");$ac->execute([$uid]);$ach_count=(int)$ac->fetchColumn();
$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$uid]);$notif_count=(int)$nc->fetchColumn();
$mc=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc->execute([$uid]);$msg_count=(int)$mc->fetchColumn();
$ra=$pdo->prepare("SELECT * FROM achievements WHERE user_id=? ORDER BY unlocked_at DESC LIMIT 12");$ra->execute([$uid]);$achievements=$ra->fetchAll();
$st=$pdo->prepare("SELECT id,title,unlock_date FROM vaults WHERE user_id=? AND is_archived=1 ORDER BY id DESC");$st->execute([$uid]);$trash=$st->fetchAll();
$sl=$pdo->prepare("(SELECT 'Vault Sealed' act,'🛡️' ico,title detail,created_at dt FROM vaults WHERE user_id=?) UNION (SELECT 'Friend Added','👥','New connection',created_at FROM friendships WHERE user_id=?) ORDER BY dt DESC LIMIT 10");$sl->execute([$uid,$uid]);$activity=$sl->fetchAll();
$lk=$pdo->prepare("SELECT COALESCE(SUM(x.c),0) FROM (SELECT COUNT(*) c FROM vault_likes vl JOIN vaults v ON vl.vault_id=v.id WHERE v.user_id=?) x");$lk->execute([$uid]);$total_likes=(int)$lk->fetchColumn();

$limit_pct = $vault_limit===PHP_INT_MAX ? 5 : min(100,round(($vault_count/max($vault_limit,1))*100));

// ── Capsule Cosmetics data ─────────────────────────────────────────────────
// Designs the user has actually used (distinct)
$cd_st = $pdo->prepare("SELECT capsule_design, COUNT(*) as cnt FROM vaults WHERE user_id=? AND is_archived=0 GROUP BY capsule_design");
$cd_st->execute([$uid]); $used_designs_raw = $cd_st->fetchAll(PDO::FETCH_KEY_PAIR);

// Colors the user has used (distinct, most recent per color)
$cc_st = $pdo->prepare("SELECT DISTINCT capsule_color FROM vaults WHERE user_id=? AND is_archived=0 ORDER BY created_at DESC LIMIT 20");
$cc_st->execute([$uid]); $used_colors = $cc_st->fetchAll(PDO::FETCH_COLUMN);

// Tier-based capsule design access
$all_designs = [
    'default'  => ['label'=>'Classic',  'ico'=>'🛡️', 'tiers'=>['standard','pro','ultra']],
    'classic'  => ['label'=>'Vintage',  'ico'=>'📜', 'tiers'=>['pro','ultra']],
    'pastel'   => ['label'=>'Pastel',   'ico'=>'🌸', 'tiers'=>['pro','ultra']],
    'midnight' => ['label'=>'Midnight', 'ico'=>'🌙', 'tiers'=>['pro','ultra']],
    'aurora'   => ['label'=>'Aurora',   'ico'=>'🌌', 'tiers'=>['ultra']],
    'obsidian' => ['label'=>'Obsidian', 'ico'=>'🖤', 'tiers'=>['ultra']],
    'sakura'   => ['label'=>'Sakura',   'ico'=>'🌺', 'tiers'=>['ultra']],
];
$tier_unlock_label = ['standard'=>'Standard','pro'=>'Pro','ultra'=>'Ultra'];
$design_colors_map = [
    'default'  => '#FF6B5B','classic'  => '#8B6914','pastel'   => '#F9A8D4',
    'midnight' => '#1e293b','aurora'   => '#7c3aed','obsidian'  => '#111111','sakura'   => '#f43f5e',
];

// Border definitions
$BORDERS = [
  'border-none'    => ['label'=>'Default',       'grad'=>'linear-gradient(135deg,#FF6B5B,#FF9A8B)',                        'glow'=>'rgba(255,107,91,.4)'],
  'border-gold'    => ['label'=>'Gold Luxe',      'grad'=>'linear-gradient(135deg,#FFD700,#FFA500,#FFD700)',                'glow'=>'rgba(255,215,0,.5)'],
  'border-teal'    => ['label'=>'Teal Wave',      'grad'=>'linear-gradient(135deg,#00E5B0,#00B4D8)',                        'glow'=>'rgba(0,229,176,.45)'],
  'border-pink'    => ['label'=>'Neon Pink',      'grad'=>'linear-gradient(135deg,#FF1493,#FF69B4,#FF1493)',                'glow'=>'rgba(255,20,147,.45)'],
  'border-purple'  => ['label'=>'Cosmic Purple',  'grad'=>'linear-gradient(135deg,#8B00FF,#6A0DAD,#9B59B6)',                'glow'=>'rgba(139,0,255,.4)'],
  'border-rainbow' => ['label'=>'Rainbow',        'grad'=>'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)','glow'=>'rgba(255,107,91,.4)'],
  'border-fire'    => ['label'=>'Fire Storm',     'grad'=>'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',                'glow'=>'rgba(255,69,0,.5)'],
];
$TITLES = [
  ''                 => ['label'=>'No Title',         'badge'=>''],
  'Memory Keeper'    => ['label'=>'Memory Keeper',    'badge'=>'Memory Starter'],
  'Time Bender'      => ['label'=>'Time Bender',      'badge'=>'Time Bender'],
  'Vault Guardian'   => ['label'=>'Vault Guardian',   'badge'=>'Vault Builder'],
  'Nostalgic Soul'   => ['label'=>'Nostalgic Soul',   'badge'=>'Rising Star'],
  'Shadow Archivist' => ['label'=>'Shadow Archivist', 'badge'=>'Dedicated Keeper'],
  'Legend of Time'   => ['label'=>'Legend of Time',   'badge'=>'Timeline Master'],
  'The First Sealer' => ['label'=>'The First Sealer', 'badge'=>'First Seal'],
];
$BADGE_REQ = [
  'border-none'=>'','border-gold'=>'Dedicated Keeper','border-teal'=>'Time Bender',
  'border-pink'=>'Legacy Leader','border-purple'=>'Socialite',
  'border-rainbow'=>'Timeline Master','border-fire'=>'Century Keeper',
];
$user_badges = array_column($achievements, null, 'achievement_name');
function unlocked(array $ub, string $req): bool { return empty($req) || isset($ub[$req]); }

$cur_key  = $u['equipped_border'] ?? 'border-none';
$cur_brd  = $BORDERS[$cur_key] ?? $BORDERS['border-none'];
$cur_grad = $cur_brd['grad'];
$cur_glow = $cur_brd['glow'];

function ini(string $n): string { return strtoupper(substr($n,0,2)); }

$msg = $_GET['msg'] ?? '';
$flash_map = [
  'avatar_updated'=>['ok','✅ Profile photo updated!'],
  'avatar_removed'=>['ok','✅ Photo removed.'],
  'upload_failed' =>['err','❌ Upload failed — check folder permissions.'],
  'invalid_type'  =>['err','❌ Only JPG, PNG, WEBP allowed.'],
  'too_large'     =>['err','❌ Image must be under 3 MB.'],
  'updated'       =>['ok','✅ Settings saved!'],
  'email_taken'   =>['err','❌ Email already in use.'],
  'invalid_email' =>['err','❌ Invalid email format.'],
  'pw_too_short'  =>['err','❌ Password must be at least 6 characters.'],
  'restored'      =>['ok','♻️ Vault restored!'],
  'purged'        =>['warn','🗑️ Vault permanently deleted.'],
  'upgraded'      =>['ok','⚡ Plan upgraded!'],
  'equipped'      =>['ok','✨ Cosmetics saved!'],
  'same_plan'     =>['warn','ℹ️ Already on this plan.'],
  'concern_sent'  =>['ok','✅ Your message has been sent to our team!'], // ADDED SUPPORT TOAST
];
$flash = $flash_map[$msg] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Settings — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════
   TOKENS (Matching dashboard.php)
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
   ROOT LAYOUT  (3-col)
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
.ls-icon .ls-ibadge{margin-left:auto;background:var(--coral);color:#fff;font-size:.52rem;padding:2px 5px;border-radius:10px;font-weight:900;opacity:0;max-width:0;overflow:hidden;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-icon .ls-ibadge{opacity:1;max-width:30px}
.ls-icon.on .ls-ibadge{background:rgba(255,255,255,.3)}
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
.mc-bell{width:36px;height:36px;border-radius:12px;background:var(--surf);border:none;display:flex;align-items:center;justify-content:center;font-size:.88rem;cursor:none;transition:all .3s var(--easing);color:var(--txt2);position:relative}
.mc-bell:hover{background:var(--coral-l);color:var(--coral)}
.bell-dot{position:absolute;top:6px;right:6px;min-width:15px;height:15px;background:var(--coral);border-radius:100px;font-size:.48rem;font-weight:900;color:#fff;padding:0 3px;display:flex;align-items:center;justify-content:center;border:2px solid var(--white)}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

.mc-body{flex:1;overflow-y:auto;padding:24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column;}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* TABS (Pills) */
.tab-strip{display:inline-flex;background:var(--surf);border-radius:50px;padding:6px;margin-bottom:28px;gap:4px;flex-wrap:wrap;align-self:flex-start}
.tab-btn{
  padding:10px 20px;border-radius:40px;font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:700;
  color:var(--txt2);background:transparent;border:none;cursor:none;transition:all .3s var(--easing);
}
.tab-btn:hover{color:var(--coral)}
.tab-btn.active{background:var(--coral);color:var(--white);box-shadow:0 6px 18px rgba(255,107,91,.25)}

.tab-content{display:none;flex-direction:column;gap:20px;animation:fadeUp .4s var(--easing) both}
.tab-content.active{display:flex}

.section-title{font-family:'Sora',sans-serif;font-size:1.15rem;font-weight:800;margin-bottom:4px;color:var(--txt)}
.section-sub{font-size:.8rem;color:var(--txt3);margin-bottom:20px;display:block}

/* Forms */
.form-group{margin-bottom:18px}
.form-label{display:block;font-size:.7rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px}
.input-cute{
  width:100%;max-width:400px;padding:14px 18px;border-radius:18px;border:2px solid transparent;background:var(--surf);
  font-family:'Nunito',sans-serif;font-size:.9rem;font-weight:600;color:var(--txt);
  transition:all .3s var(--easing);outline:none;
}
.input-cute:focus{background:var(--white);border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.12)}
.input-cute:disabled{opacity:.6}

.btn-cute{
  padding:14px 28px;border-radius:30px;background:var(--coral);color:var(--white);
  font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;border:none;cursor:none;
  box-shadow:0 8px 20px rgba(255,107,91,.25);transition:all .3s var(--easing);display:inline-flex;align-items:center;gap:8px;width:fit-content;
}
.btn-cute:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(255,107,91,.35);background:var(--coral-d)}
.btn-cute.secondary{background:var(--surf);color:var(--txt);box-shadow:none}
.btn-cute.secondary:hover{background:var(--coral-l);color:var(--coral)}

/* Photo Upload UI */
.upload-area{
  display:flex;align-items:center;gap:20px;background:var(--surf);padding:20px;border-radius:24px;border:2px dashed var(--bdr);
  transition:all .3s var(--easing);margin-bottom:20px;max-width:500px;cursor:none;
}
.upload-area:hover{border-color:var(--coral);background:var(--coral-l)}
.up-ring{width:80px;height:80px;border-radius:50%;padding:4px;box-shadow:0 4px 14px rgba(0,0,0,.08);flex-shrink:0}
.up-inner{width:100%;height:100%;border-radius:50%;overflow:hidden;background:var(--white);display:flex;align-items:center;justify-content:center;font-family:'Sora';font-size:1.5rem;font-weight:800;color:var(--coral)}
.up-inner img{width:100%;height:100%;object-fit:cover}

/* Cosmetics Picker (Stories Style) */
.stories-grid{display:flex;gap:20px;flex-wrap:wrap;margin-bottom:30px}
.story-item{display:flex;flex-direction:column;align-items:center;gap:8px;cursor:none;width:80px;position:relative}
.story-ring{width:70px;height:70px;border-radius:50%;padding:3px;background:var(--bdr);transition:all .3s var(--easing);position:relative}
.story-item:hover .story-ring{transform:scale(1.08);box-shadow:0 8px 20px rgba(0,0,0,.08)}
.story-item.picked .story-ring{padding:4px;box-shadow:0 8px 24px rgba(255,107,91,.25)}
.story-inner{width:100%;height:100%;border-radius:50%;background:var(--white);padding:3px}
.story-pic{width:100%;height:100%;border-radius:50%;background:var(--coral-l);overflow:hidden;display:flex;align-items:center;justify-content:center;font-family:'Sora';font-weight:800;color:var(--coral);font-size:1.1rem}
.story-pic img{width:100%;height:100%;object-fit:cover}
.story-name{font-size:.7rem;font-weight:700;color:var(--txt);text-align:center;line-height:1.2}
.story-badge{position:absolute;bottom:-2px;right:-2px;background:var(--white);width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.65rem;box-shadow:0 4px 10px rgba(0,0,0,.1)}
.story-item.locked{opacity:.4;filter:grayscale(1)}
.story-item.locked:hover{filter:grayscale(0);opacity:.8}

/* Title Pills */
.title-pills{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:30px}
.title-pill{padding:8px 18px;border-radius:30px;border:2px solid var(--bdr);font-weight:700;font-size:.8rem;cursor:none;transition:all .3s var(--easing);background:var(--white);color:var(--txt2)}
.title-pill:hover{border-color:var(--coral);color:var(--coral);transform:translateY(-2px)}
.title-pill.picked{background:var(--coral-l);color:var(--coral);border-color:var(--coral)}
.title-pill.locked{opacity:.5;background:var(--surf)}

/* Plans */
.plans-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px}
.plan-card{background:var(--white);border:2px solid var(--bdr);border-radius:24px;padding:24px 20px;text-align:center;transition:all .3s var(--easing);position:relative;overflow:hidden;cursor:none}
.plan-card:hover{transform:translateY(-6px);border-color:var(--coral-l);box-shadow:0 12px 30px rgba(0,0,0,.06)}
.plan-card.current{border-color:var(--teal);background:var(--teal-l)}
.pc-icon{font-size:2.5rem;margin-bottom:12px;display:block}
.pc-name{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;margin-bottom:4px;color:var(--txt)}
.pc-desc{font-size:.75rem;color:var(--txt3);margin-bottom:20px}

/* List Items (Activity/Trash) */
.list-item{display:flex;align-items:center;gap:15px;padding:12px 18px;background:var(--surf);border-radius:18px;margin-bottom:10px;transition:transform .3s var(--easing)}
.list-item:hover{transform:translateX(5px);background:var(--white);box-shadow:0 8px 20px rgba(0,0,0,.04);border:1px solid var(--bdr)}
.li-icon{width:40px;height:40px;border-radius:12px;background:var(--white);display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.03)}
.li-content{flex:1}
.li-title{font-weight:800;font-size:.9rem;color:var(--txt);margin-bottom:2px}
.li-sub{font-size:.7rem;color:var(--txt2);font-weight:600}

/* Flash Toast */
.flash-toast{padding:12px 20px;border-radius:18px;font-weight:700;font-size:.85rem;display:inline-flex;align-items:center;gap:8px;margin-bottom:20px;animation:fadeUp .4s var(--easing)}
.flash-ok{background:var(--teal-l);color:var(--teal);border:1px solid #B0F2DF}
.flash-err{background:#FFEBEB;color:#E24B4A;border:1px solid #FFD1D1}
.flash-warn{background:#FFF9E6;color:#D49D00;border:1px solid #FFEDAD}

/* ════════════════════════════════
   COL 3 — RIGHT HERO PANEL
════════════════════════════════ */
.r-panel{
  width:290px;min-width:290px; background:var(--coral); border-radius:28px;
  display:flex;flex-direction:column; overflow:hidden; box-shadow:0 16px 48px rgba(255,107,91,.3); flex-shrink:0; position:relative;
}
.r-panel::before{
  content:''; position:absolute;inset:0;
  background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%), radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);
  pointer-events:none;z-index:0;
}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;align-items:center;padding:40px 20px;overflow-y:auto;scrollbar-width:none;}
.rp-inner::-webkit-scrollbar{display:none}

.hc-ring{
  width:130px;height:130px;border-radius:50%;padding:5px;
  background:var(--white);box-shadow:0 12px 30px rgba(0,0,0,.15);
  transition:transform .4s var(--easing);margin-bottom:18px;position:relative;
}
.hc-ring:hover{transform:scale(1.05)}
.hc-img-inner{width:100%;height:100%;border-radius:50%;overflow:hidden;background:var(--coral);display:flex;align-items:center;justify-content:center;font-family:'Sora',sans-serif;font-size:2.5rem;font-weight:800;color:#fff}
.hc-img-inner img{width:100%;height:100%;object-fit:cover}
.hc-cam-btn{
  position:absolute;bottom:0;right:0;width:36px;height:36px;border-radius:50%;
  background:var(--white);color:var(--coral);display:flex;align-items:center;justify-content:center;
  font-size:1rem;cursor:none;border:3px solid var(--coral);box-shadow:0 4px 12px rgba(0,0,0,.1);
  transition:all .3s var(--easing);
}
.hc-cam-btn:hover{transform:scale(1.15) rotate(10deg)}

.hc-name{font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:800;color:#fff;margin-bottom:4px;text-align:center}
.hc-title{font-size:.85rem;font-weight:700;color:rgba(255,255,255,.8);margin-bottom:20px;text-align:center}
.hc-tier{
  background:var(--white);color:var(--coral);padding:6px 18px;border-radius:100px;
  font-weight:800;font-size:.75rem;box-shadow:0 8px 20px rgba(0,0,0,.1);margin-bottom:30px;
}

/* Float Stats Grid */
.hc-stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;width:100%}
.hc-stat-box{
  background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);
  border-radius:20px;padding:16px 10px;text-align:center;backdrop-filter:blur(10px);
  transition:transform .3s var(--easing);text-decoration:none;color:#fff;cursor:none;
}
.hc-stat-box:hover{transform:translateY(-4px);background:rgba(255,255,255,.25)}
.hcs-val{font-family:'Sora',sans-serif;font-size:1.3rem;font-weight:900;display:block;line-height:1;margin-bottom:4px}
.hcs-lbl{font-size:.6rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;opacity:.8}

/* Modals */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.25);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;z-index:1000}
.modal-overlay.open{opacity:1;pointer-events:all}
.modal-box{background:var(--white);padding:35px;border-radius:30px;text-align:center;max-width:360px;width:90%;transform:scale(.9);transition:transform .4s var(--easing);box-shadow:0 24px 50px rgba(0,0,0,.15)}
.modal-overlay.open .modal-box{transform:scale(1)}
.modal-icon{font-size:3rem;margin-bottom:12px;display:block}
.modal-title{font-family:'Sora';font-size:1.2rem;font-weight:800;margin-bottom:8px;color:var(--txt)}
.modal-desc{font-size:.85rem;color:var(--txt2);margin-bottom:25px;line-height:1.5}
.modal-btns{display:flex;gap:12px;justify-content:center}

/* ── Capsule Cosmetics Tab ── */
.capsule-design-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:14px;margin-bottom:28px}
.cd-card{border:2px solid var(--bdr);border-radius:22px;padding:18px 14px;text-align:center;background:var(--white);transition:all .3s var(--easing);position:relative;cursor:default}
.cd-card.cd-unlocked{cursor:none}
.cd-card.cd-unlocked:hover{transform:translateY(-4px);border-color:var(--coral-l);box-shadow:0 10px 24px rgba(255,107,91,.1)}
.cd-card.cd-locked{opacity:.55;filter:grayscale(.6);background:var(--surf)}
.cd-card.cd-used{border-color:var(--teal);background:var(--teal-l)}
.cd-swatch{width:48px;height:48px;border-radius:50%;margin:0 auto 10px;box-shadow:0 4px 14px rgba(0,0,0,.12);border:3px solid rgba(255,255,255,.8)}
.cd-icon{font-size:1.6rem;margin-bottom:8px;display:block}
.cd-label{font-family:'Sora',sans-serif;font-size:.8rem;font-weight:800;color:var(--txt);margin-bottom:4px}
.cd-sub{font-size:.68rem;font-weight:700;color:var(--txt3)}
.cd-badge{position:absolute;top:10px;right:10px;font-size:.6rem;font-weight:800;padding:3px 8px;border-radius:100px}
.cd-badge-used{background:var(--teal-l);color:var(--teal);border:1px solid rgba(29,158,117,.2)}
.cd-badge-locked{background:var(--surf);color:var(--txt3);border:1px solid var(--bdr)}
.cd-badge-free{background:var(--coral-l);color:var(--coral);border:1px solid rgba(255,107,91,.2)}
.cd-used-count{display:inline-flex;align-items:center;gap:4px;margin-top:6px;font-size:.7rem;font-weight:700;color:var(--teal)}
.color-palette{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:8px}
.cp-swatch{width:36px;height:36px;border-radius:50%;box-shadow:0 3px 10px rgba(0,0,0,.12);border:3px solid rgba(255,255,255,.9);transition:transform .2s var(--easing)}
.cp-swatch:hover{transform:scale(1.2)}
.tier-pill{display:inline-flex;align-items:center;gap:5px;padding:5px 13px;border-radius:100px;font-size:.72rem;font-weight:800}
.tier-standard{background:var(--coral-l);color:var(--coral)}
.tier-pro{background:#FFF9E6;color:#D49D00;border:1px solid rgba(212,157,0,.2)}
.tier-ultra{background:#F3E8FF;color:#7c3aed;border:1px solid rgba(124,58,237,.2)}
.capsule-info-box{background:var(--surf);border:1.5px solid var(--bdr);border-radius:20px;padding:18px 20px;margin-bottom:24px;display:flex;align-items:flex-start;gap:14px}
.cib-icon{font-size:2rem;flex-shrink:0}
.cib-txt h4{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt);margin-bottom:4px}
.cib-txt p{font-size:.78rem;color:var(--txt2);font-weight:600;line-height:1.5}

@keyframes fadeUp{from{opacity:0;transform:translateY(22px)}to{opacity:1;transform:translateY(0)}}
.l-sidebar{animation:fadeUp .5s var(--easing) both}
.main-card{animation:fadeUp .5s .08s var(--easing) both}
.r-panel{animation:fadeUp .5s .16s var(--easing) both}

@media(max-width:1000px){.r-panel{display:none}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle" title="Expand nav">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="dashboard.php"               class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="utilities/my_vaults.php"     class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="utilities/vault_form.php"    class="ls-icon" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="utilities/feeds.php"         class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="utilities/friends.php"       class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="utilities/messages.php"      class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count): ?><span class="ls-ibadge"><?= $msg_count ?></span><?php endif; ?></a>
    <a href="utilities/notifications.php" class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count): ?><span class="ls-ibadge"><?= $notif_count ?></span><?php endif; ?></a>
    <a href="utilities/group_chat.php"    class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="utilities/calendar.php"      class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="utilities/map.php"           class="ls-icon" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
    <a href="utilities/achievements.php"  class="ls-icon" data-t="Achievements">🏆<span class="ls-lbl">Achievements</span></a>
    <a href="utilities/leaderboard.php"   class="ls-icon" data-t="Leaderboard">📊<span class="ls-lbl">Leaderboard</span></a>
    <a href="utilities/archive_view.php"  class="ls-icon" data-t="Archive">📦<span class="ls-lbl">Archive</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Account</span>
    <a href="profile.php"                 class="ls-icon on" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../logout.php"               class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>
  <div class="ls-bottom">
    <a href="profile.php" class="ls-selfav-wrap">
      <div class="ls-selfav">
        <?php if(!empty($u['avatar_path'])): ?><img src="../<?= htmlspecialchars($u['avatar_path']) ?>" alt=""><?php else: ?><?= ini($username) ?><?php endif; ?>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">Settings</span>
      </div>
    </a>
  </div>
</aside>

<div class="main-card">
  <div class="mc-top">
    <div class="mc-title">Profile Settings</div>
    <div class="mc-spacer"></div>
    <a href="utilities/notifications.php" class="mc-bell">
      🔔<?php if($notif_count): ?><span class="bell-dot"><?= $notif_count>9?'9+':$notif_count ?></span><?php endif; ?>
    </a>
    <div class="mc-user">
      <div class="mc-uav" style="background:<?= $cur_grad ?>; padding: 2.5px; border: none;">
        <div style="width:100%; height:100%; border-radius:50%; background:linear-gradient(135deg,var(--coral),#FF9A8B); display:flex; align-items:center; justify-content:center; overflow:hidden;">
          <?php if(!empty($u['avatar_path'])): ?><img src="../<?= htmlspecialchars($u['avatar_path']) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><?= ini($username) ?><?php endif; ?>
        </div>
      </div>
      <span class="mc-uname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
    </div>
  </div>

  <div class="mc-body">
    
    <?php if($flash): [$ft,$fm]=$flash; ?>
      <div class="flash-toast flash-<?= $ft ?>"><?= $fm ?></div>
    <?php endif; ?>

    <div class="tab-strip">
      <button class="tab-btn <?= $tab==='photo'?'active':'' ?>" onclick="goTab('photo')">Photo</button>
      <button class="tab-btn <?= $tab==='security'?'active':'' ?>" onclick="goTab('security')">Security</button>
      <button class="tab-btn <?= $tab==='cosmetics'?'active':'' ?>" onclick="goTab('cosmetics')">Cosmetics</button>
      <button class="tab-btn <?= $tab==='capsules'?'active':'' ?>" onclick="goTab('capsules')">🎨 Capsules</button>
      <button class="tab-btn <?= $tab==='plan'?'active':'' ?>" onclick="goTab('plan')">Plan</button>
      <button class="tab-btn <?= $tab==='activity'?'active':'' ?>" onclick="goTab('activity')">Activity</button>
      <button class="tab-btn <?= $tab==='trash'?'active':'' ?>" onclick="goTab('trash')">Trash</button>
      <button class="tab-btn <?= $tab==='support'?'active':'' ?>" onclick="goTab('support')">Support</button>
    </div>

    <div id="tab-photo" class="tab-content <?= $tab==='photo'?'active':'' ?>">
      <h2 class="section-title">Profile Avatar</h2>
      <span class="section-sub">Update your photo to personalize your presence.</span>
      
      <form action="core/profile_logic.php" method="POST" enctype="multipart/form-data" id="avForm">
        <input type="hidden" name="action" value="avatar">
        
        <div class="upload-area clickable" id="upZone" onclick="document.getElementById('avFile').click()">
          <div class="up-ring" style="background: <?= $cur_grad ?>;">
            <div class="up-inner">
              <?php if(!empty($u['avatar_path'])): ?>
                <img src="../<?= htmlspecialchars($u['avatar_path']) ?>" alt="" id="upPrevImg">
              <?php else: ?>
                <span id="upPrevIni"><?= ini($username) ?></span>
                <img src="" id="upPrevImg" style="display:none">
              <?php endif; ?>
            </div>
          </div>
          <div>
            <h3 style="font-family:'Sora'; font-size:1rem; font-weight:800; color:var(--txt)">Upload New Photo</h3>
            <p style="font-size:.75rem; color:var(--txt2); margin-top:4px" id="upZoneTxt">Click to browse or drop here.<br>JPG, PNG, WEBP (Max 3MB).</p>
          </div>
          <input type="file" name="avatar" id="avFile" accept="image/*" style="display:none;">
        </div>
        
        <div style="display:flex; gap:12px;">
          <button type="button" class="btn-cute" id="upBtn" style="display:none;" onclick="document.getElementById('avForm').submit()">💾 Save Photo</button>
          <?php if(!empty($u['avatar_path'])): ?>
            <button type="submit" formaction="core/profile_logic.php" name="action" value="remove_avatar" class="btn-cute secondary" onclick="return confirm('Remove photo?')">🗑️ Remove</button>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div id="tab-security" class="tab-content <?= $tab==='security'?'active':'' ?>">
      <h2 class="section-title">Account Security</h2>
      <span class="section-sub">Manage your email and password.</span>
      <form action="core/profile_logic.php" method="POST">
        <div class="form-group">
          <label class="form-label">Username</label>
          <input class="input-cute" value="<?= $username ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="input-cute" value="<?= htmlspecialchars($u['email']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">New Password</label>
          <input type="password" name="password" class="input-cute" placeholder="Leave blank to keep current...">
        </div>
        <button type="submit" class="btn-cute">💾 Update Security</button>
      </form>
    </div>

    <div id="tab-cosmetics" class="tab-content <?= $tab==='cosmetics'?'active':'' ?>">
      <form action="core/upgrade_logic.php" method="POST">
        <input type="hidden" name="action" value="equip">
        <input type="hidden" name="border" id="selBrd" value="<?= htmlspecialchars($cur_key) ?>">
        <input type="hidden" name="title"  id="selTtl" value="<?= htmlspecialchars($u['equipped_title']??'') ?>">

        <h2 class="section-title">Profile Borders</h2>
        <span class="section-sub">Stand out on the dashboard. Unlock more by earning badges.</span>
        <div class="stories-grid">
          <?php foreach($BORDERS as $bk=>$bd):
            $req = $BADGE_REQ[$bk] ?? '';
            $ulk = unlocked($user_badges, $req);
            $sel = $cur_key === $bk;
          ?>
          <div class="story-item clickable <?= $sel?'picked':'' ?> <?= !$ulk?'locked':'' ?>" 
               id="brd-<?= $bk ?>"
               onclick="<?= !$ulk ? "showLocked('".addslashes($req)."')" : "pickBorder('".addslashes($bk)."','".addslashes($bd['grad'])."')" ?>">
            <div class="story-ring" style="background: <?= $ulk ? $bd['grad'] : 'var(--bdr)' ?>;">
              <div class="story-inner">
                <div class="story-pic">
                  <?php if(!empty($u['avatar_path'])): ?>
                    <img src="../<?= htmlspecialchars($u['avatar_path']) ?>" alt="">
                  <?php else: ?>
                    <?= ini($username) ?>
                  <?php endif; ?>
                </div>
              </div>
              <div class="story-badge"> <?= $sel ? '✅' : (!$ulk ? '🔒' : '✨') ?> </div>
            </div>
            <span class="story-name"><?= $bd['label'] ?></span>
          </div>
          <?php endforeach; ?>
        </div>

        <h2 class="section-title">Display Titles</h2>
        <div class="title-pills">
          <?php foreach($TITLES as $tk=>$td):
            $ulk = unlocked($user_badges, $td['badge']);
            $sel = ($u['equipped_title']??'') === $tk;
          ?>
          <div class="title-pill clickable <?= $sel?'picked':'' ?> <?= !$ulk?'locked':'' ?>"
               onclick="<?= !$ulk ? "showLocked('".addslashes($td['badge'])."')" : "pickTitle(this, '".addslashes($tk)."')" ?>">
            <?= !$ulk?'🔒 ':'' ?><?= $tk===''?'No Title':htmlspecialchars($td['label']) ?>
          </div>
          <?php endforeach; ?>
        </div>

        <button type="submit" class="btn-cute">✨ Save Appearance</button>
      </form>
    </div>

    <!-- ══ CAPSULE COSMETICS TAB ══ -->
    <div id="tab-capsules" class="tab-content <?= $tab==='capsules'?'active':'' ?>">

      <h2 class="section-title">Capsule Cosmetics</h2>
      <span class="section-sub">Vault designs and colors are set per-vault when creating or editing. Your tier unlocks more styles.</span>

      <!-- Current tier info box -->
      <div class="capsule-info-box">
        <div class="cib-icon"><?= $tier==='ultra'?'💎':($tier==='pro'?'⭐':'🛡️') ?></div>
        <div class="cib-txt">
          <h4>You're on <?= ucfirst($tier) ?> — <?= $tier==='ultra'?'all designs unlocked':($tier==='pro'?'4 designs available':'1 design available (Classic)') ?></h4>
          <p>Capsule designs are chosen per-vault in the vault editor. Colors are always free to customize for all tiers.
          <?php if($tier!=='ultra'):?>
            <a href="profile.php?tab=plan" style="color:var(--coral);font-weight:800;text-decoration:none">Upgrade your plan →</a> to unlock more designs.
          <?php endif;?>
          </p>
        </div>
      </div>

      <!-- Capsule Designs Grid -->
      <h3 style="font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt);margin-bottom:14px">Capsule Designs</h3>
      <div class="capsule-design-grid">
        <?php foreach($all_designs as $dk => $dd):
          $accessible = in_array($tier, $dd['tiers']);
          $used_count = $used_designs_raw[$dk] ?? 0;
          $was_used   = $used_count > 0;
          $min_tier   = $dd['tiers'][0]; // lowest tier that unlocks it
        ?>
        <div class="cd-card <?= $accessible?'cd-unlocked':'cd-locked' ?> <?= ($accessible&&$was_used)?'cd-used':'' ?>">
          <?php if($accessible && $was_used): ?>
            <span class="cd-badge cd-badge-used">✅ Used</span>
          <?php elseif(!$accessible): ?>
            <span class="cd-badge cd-badge-locked">🔒 <?= ucfirst($min_tier) ?></span>
          <?php else: ?>
            <span class="cd-badge cd-badge-free">✨ Available</span>
          <?php endif; ?>

          <div class="cd-swatch" style="background:<?= $design_colors_map[$dk] ?? '#FF6B5B' ?>"></div>
          <span class="cd-icon"><?= $dd['ico'] ?></span>
          <div class="cd-label"><?= $dd['label'] ?></div>
          <div class="cd-sub">
            <?php if(!$accessible): ?>
              Requires
              <span class="tier-pill tier-<?= $min_tier ?>"><?= $tier_unlock_label[$min_tier]??$min_tier ?></span>
            <?php elseif($was_used): ?>
              <span class="cd-used-count">📦 Used in <?= $used_count ?> vault<?= $used_count!==1?'s':'' ?></span>
            <?php else: ?>
              Ready to use
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Used Colors Palette -->
      <h3 style="font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt);margin-bottom:10px">Your Capsule Color History</h3>
      <?php if(!empty($used_colors)): ?>
        <p style="font-size:.78rem;color:var(--txt2);font-weight:600;margin-bottom:14px">Colors you've used across your capsules. Pick new ones anytime in the capsule editor.</p>
        <div class="color-palette">
          <?php foreach($used_colors as $col): ?>
            <div class="cp-swatch" style="background:<?= htmlspecialchars($col) ?>" title="<?= htmlspecialchars($col) ?>"></div>
          <?php endforeach; ?>
        </div>
        <p style="font-size:.72rem;color:var(--txt3);font-weight:600;margin-top:8px">Hover a swatch to see the hex code.</p>
      <?php else: ?>
        <div style="background:var(--surf);border-radius:18px;padding:24px;text-align:center;color:var(--txt3);font-weight:700;font-size:.85rem">
          No custom colors yet — seal a vault to start your palette! 🎨
        </div>
      <?php endif; ?>

      <!-- Quick link to vault form -->
      <div style="margin-top:28px;padding:18px 20px;background:var(--coral-l);border-radius:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div>
          <div style="font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--coral)">Ready to style a new vault?</div>
          <div style="font-size:.75rem;color:var(--coral-d);font-weight:600;margin-top:2px">Pick a design and color when creating your next draft.</div>
        </div>
        <a href="utilities/vault_form.php" class="btn-cute" style="padding:10px 20px;font-size:.8rem">➕ New Draft</a>
      </div>

    </div>
    <!-- ══ END CAPSULES TAB ══ -->

    <div id="tab-plan" class="tab-content <?= $tab==='plan'?'active':'' ?>">
      <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom: 20px;">
        <div>
          <h2 class="section-title" style="margin:0;">Subscription</h2>
          <span class="section-sub" style="margin:0;margin-top:4px;">Manage your limits and premium features.</span>
        </div>
        <span style="font-weight:800; color:var(--coral); background:var(--coral-l); padding:8px 16px; border-radius:100px; font-size:.75rem">
          Usage: <?= $vault_count ?> / <?= $vault_limit===PHP_INT_MAX?'∞':$vault_limit ?> Capsules
        </span>
      </div>
      
      <div class="plans-grid">
        <?php foreach(['standard'=>['🛡️','Standard','10 Capsules, 50MB Limit'],'pro'=>['⭐','Pro Plan','50 Capsules, 250MB Limit'],'ultra'=>['💎','Ultra VIP','Unlimited Everything']] as $pt=>[$pi,$pn,$pl]): $ic=$tier===$pt; ?>
        <div class="plan-card clickable <?= $ic?'current':'' ?>" onclick="<?= !$ic ? "openUp('".$pt."')" : "" ?>">
          <span class="pc-icon"><?= $pi ?></span>
          <h3 class="pc-name"><?= $pn ?></h3>
          <p class="pc-desc"><?= $pl ?></p>
          <?php if($ic): ?>
            <div style="font-weight:800;color:var(--teal);font-size:.8rem">✓ Current Plan</div>
          <?php else: ?>
            <div style="font-weight:800;color:var(--coral);font-size:.8rem">Upgrade →</div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div id="tab-activity" class="tab-content <?= $tab==='activity'?'active':'' ?>">
      <h2 class="section-title">Recent Activity</h2>
      <span class="section-sub">A log of your recent interactions.</span>
      <div>
        <?php if($activity): foreach($activity as $a): ?>
          <div class="list-item">
            <div class="li-icon"><?= $a['ico'] ?></div>
            <div class="li-content">
              <div class="li-title"><?= $a['act'] ?></div>
              <div class="li-sub"><?= htmlspecialchars(mb_substr($a['detail'],0,50)) ?> • <?= date('M j, g:i a',strtotime($a['dt'])) ?></div>
            </div>
          </div>
        <?php endforeach; else: ?>
          <div style="text-align:center; padding:30px; color:var(--txt3); font-weight:700; background:var(--surf); border-radius:20px;">No recent activity.</div>
        <?php endif; ?>
      </div>
    </div>

    <div id="tab-trash" class="tab-content <?= $tab==='trash'?'active':'' ?>">
      <h2 class="section-title">Trash Bin</h2>
      <span class="section-sub">Restore or permanently delete archived capsules.</span>
      <div>
        <?php if($trash): foreach($trash as $tv): ?>
        <div class="list-item">
          <div class="li-icon">🗑️</div>
          <div class="li-content">
            <div class="li-title"><?= htmlspecialchars($tv['title']) ?></div>
            <div class="li-sub">Unlocks <?= date('M j, Y',strtotime($tv['unlock_date'])) ?></div>
          </div>
          <div style="display:flex;gap:8px">
            <a href="core/settings_logic.php?action=restore&id=<?= $tv['id'] ?>" class="btn-cute secondary clickable" style="padding:8px 14px;font-size:.7rem">♻️ Restore</a>
            <a href="core/settings_logic.php?action=purge&id=<?= $tv['id'] ?>" class="btn-cute clickable" style="padding:8px 14px;font-size:.7rem;background:var(--coral-l);color:var(--coral);box-shadow:none" onclick="return confirm('Permanently delete?')">Purge</a>
          </div>
        </div>
        <?php endforeach; else: ?>
          <div style="text-align:center; padding:30px; color:var(--txt3); font-weight:700; background:var(--surf); border-radius:20px;">Trash is empty.</div>
        <?php endif; ?>
      </div>
    </div>

    <div id="tab-support" class="tab-content <?= $tab==='support'?'active':'' ?>">
      <h2 class="section-title">Help & Support</h2>
      <span class="section-sub">Send us a concern, feedback, or report an issue. Our team will review it.</span>
      
      <form action="core/profile_logic.php" method="POST">
        <input type="hidden" name="action" value="send_concern">
        
        <div class="form-group">
          <label class="form-label">Subject</label>
          <select name="subject" class="input-cute" required style="cursor: pointer; max-width: 100%;">
            <option value="General Inquiry">General Inquiry</option>
            <option value="Bug / Error Report">Bug / Error Report</option>
            <option value="Billing / Subscription">Billing / Subscription</option>
            <option value="Feature Request">Feature Request</option>
            <option value="Other">Other</option>
          </select>
        </div>
        
        <div class="form-group">
          <label class="form-label">Message</label>
          <textarea name="message" class="input-cute" style="min-height: 140px; resize: vertical; max-width: 100%;" required placeholder="Describe your concern in detail..."></textarea>
        </div>
        
        <button type="submit" class="btn-cute">🚀 Send Message</button>
      </form>
    </div>

  </div></div><div class="r-panel">
  <div class="rp-inner">
    
    <div class="hc-ring" id="heroRing" style="background: <?= $cur_grad ?>;">
      <div class="hc-img-inner">
        <?php if(!empty($u['avatar_path'])): ?>
          <img src="../<?= htmlspecialchars($u['avatar_path']) ?>" alt="Avatar" id="heroImg">
        <?php else: ?>
          <span id="heroIni"><?= ini($username) ?></span>
          <img src="" id="heroImg" style="display:none">
        <?php endif; ?>
      </div>
      <div class="hc-cam-btn clickable" onclick="document.getElementById('qkFile').click()">📷</div>
    </div>
    
    <div class="hc-name"><?= htmlspecialchars(explode('@',$username)[0]) ?></div>
    <div class="hc-title" id="heroTitleTxt"><?= !empty($u['equipped_title']) ? '✨ '.htmlspecialchars($u['equipped_title']) : 'Rising Star' ?></div>
    
    <div class="hc-tier">
      <?= $tier==='ultra'?'💎':($tier==='pro'?'⭐':'🛡️') ?> <?= ucfirst($tier) ?> Plan
    </div>

    <div class="hc-stats-grid">
      <a href="utilities/my_vaults.php" class="hc-stat-box">
        <span class="hcs-val"><?= $vault_count ?></span>
        <span class="hcs-lbl">Capsules</span>
      </a>
      <a href="utilities/friends.php" class="hc-stat-box">
        <span class="hcs-val"><?= $friend_count ?></span>
        <span class="hcs-lbl">Friends</span>
      </a>
      <a href="utilities/leaderboard.php" class="hc-stat-box">
        <span class="hcs-val"><?= number_format($u['total_points']??0) ?></span>
        <span class="hcs-lbl">Points</span>
      </a>
      <div class="hc-stat-box">
        <span class="hcs-val"><?= $total_likes ?></span>
        <span class="hcs-lbl">Likes</span>
      </div>
      <div class="hc-stat-box" style="grid-column:1/-1">
        <span class="hcs-val"><?= $u['streak_count']??0 ?>d 🔥</span>
        <span class="hcs-lbl">Current Streak</span>
      </div>
    </div>

    <form action="core/profile_logic.php" method="POST" enctype="multipart/form-data" id="qkForm" style="display:none">
      <input type="hidden" name="action" value="avatar">
      <input type="file" id="qkFile" name="avatar" accept="image/*">
    </form>
  </div>
</div>

</div><div class="modal-overlay" id="upModal">
  <div class="modal-box">
    <span class="modal-icon" id="upIco">⚡</span>
    <h3 class="modal-title" id="upT">Upgrade Plan?</h3>
    <p class="modal-desc" id="upD">You'll unlock more features.</p>
    <div class="modal-btns">
      <button class="btn-cute clickable" id="upOk">Confirm</button>
      <button class="btn-cute secondary clickable" onclick="closeM('upModal')">Cancel</button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="lkModal">
  <div class="modal-box">
    <span class="modal-icon">🔒</span>
    <h3 class="modal-title">Item Locked</h3>
    <p class="modal-desc" id="lkMsg">Earn the required badge to unlock.</p>
    <div class="modal-btns">
      <a href="utilities/achievements.php" style="text-decoration:none;" class="btn-cute clickable">View Badges</a>
      <button class="btn-cute secondary clickable" onclick="closeM('lkModal')">Close</button>
    </div>
  </div>
</div>

<form id="upForm" action="core/upgrade_logic.php" method="POST" style="display:none">
  <input type="hidden" name="action" value="upgrade">
  <input type="hidden" name="tier" id="upTier">
</form>

<script>
/* ── cursor ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.clickable,.ls-icon,.mc-bell,.mc-user,select').forEach(el=>{
  if (el._cursorBound) return; el._cursorBound = true;
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});

/* ── sidebar expand/collapse ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* 💡 Tab Switching Logic */
function goTab(t) {
  document.querySelectorAll('.tab-content').forEach(e => e.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + t).classList.add('active');
  document.querySelector(`.tab-btn[onclick="goTab('${t}')"]`).classList.add('active');
  history.replaceState(null,'','profile.php?tab='+t);
}

/* 📷 Avatar Upload Previews */
function applyAvatar(src) {
  ['heroImg','upPrevImg'].forEach(id => {
    const e = document.getElementById(id); if(e){ e.src = src; e.style.display = 'block'; }
  });
  ['heroIni','upPrevIni'].forEach(id => {
    const e = document.getElementById(id); if(e) e.style.display = 'none';
  });
  // Update inner images in cosmetics grid
  document.querySelectorAll('.story-pic').forEach(el => {
    el.innerHTML = `<img src="${src}" style="width:100%;height:100%;object-fit:cover">`;
  });
}

const avFile = document.getElementById('avFile');
if(avFile) {
  avFile.addEventListener('change', function() {
    if(!this.files[0]) return;
    const r = new FileReader();
    r.onload = e => {
      applyAvatar(e.target.result);
      document.getElementById('upZoneTxt').innerHTML = '<span style="color:var(--coral);font-weight:800;">✅ Selected: ' + this.files[0].name + '</span>';
      document.getElementById('upBtn').style.display = 'inline-flex';
    };
    r.readAsDataURL(this.files[0]);
  });
}

const qkFile = document.getElementById('qkFile');
if(qkFile) {
  qkFile.addEventListener('change', function() {
    if(this.files[0]) document.getElementById('qkForm').submit();
  });
}

/* 🎨 Cosmetics Live Update */
function pickBorder(key, grad) {
  document.getElementById('selBrd').value = key;
  document.querySelectorAll('.story-item').forEach(c => {
    c.classList.remove('picked');
    c.querySelector('.story-badge').textContent = '✨'; // Reset badge
  });
  const activeCard = document.getElementById('brd-' + key);
  activeCard.classList.add('picked');
  activeCard.querySelector('.story-badge').textContent = '✅';

  // Update Left Hero Ring and Upload Ring
  document.getElementById('heroRing').style.background = grad;
  document.querySelector('.up-ring').style.background = grad;
}

function pickTitle(element, key) {
  document.getElementById('selTtl').value = key;
  document.querySelectorAll('.title-pill').forEach(p => p.classList.remove('picked'));
  element.classList.add('picked');
  const displayStr = key === '' ? 'Rising Star' : '✨ ' + key;
  document.getElementById('heroTitleTxt').textContent = displayStr;
}

/* ⚡ Modal Logic WITH PAYMENT SEQUENCE */
function openM(id) { document.getElementById(id).classList.add('open'); }
function closeM(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', e => { 
    // Prevent closing the modal if a payment is currently processing
    if (m.id === 'upModal' && document.querySelector('#upModal .modal-btns').style.display === 'none') return;
    if (e.target === m) m.classList.remove('open'); 
  });
});

function showLocked(req) {
  document.getElementById('lkMsg').textContent = req ? `Earn the "${req}" badge to unlock this.` : 'This cosmetic is locked.';
  openM('lkModal');
}

// UPDATED: Syncing limits to 10 (Standard) and 50 (Pro)
const upgMeta = {
  pro: { ico: '⭐', t: 'Upgrade to Pro?', d: 'Get 50 capsules, up to 250MB size limits, and exclusive borders.' },
  ultra: { ico: '💎', t: 'Upgrade to Ultra?', d: 'Unlimited capsules, 1GB size limits, all Ultra cosmetics.' },
  standard: { ico: '🛡️', t: 'Downgrade to Standard?', d: "You'll be limited to 10 capsules and 50MB limits. Data is preserved." }
};

let pendT = null;

function openUp(t) {
  pendT = t; const m = upgMeta[t];
  // Reset modal state in case they opened it before
  const icon = document.getElementById('upIco');
  icon.textContent = m.ico;
  icon.style.animation = 'none'; // reset any spinning animations
  
  document.getElementById('upT').textContent = m.t;
  document.getElementById('upD').textContent = m.d;
  document.querySelector('#upModal .modal-btns').style.display = 'flex'; // show buttons again
  openM('upModal');
}

// 💳 Fake Payment / Processing Sequence
document.getElementById('upOk').addEventListener('click', () => {
  if(!pendT) return;

  // 1. Hide buttons so they can't cancel during processing
  const btns = document.querySelector('#upModal .modal-btns');
  btns.style.display = 'none';

  const icon = document.getElementById('upIco');
  const title = document.getElementById('upT');
  const desc = document.getElementById('upD');

  // Start loading animation
  icon.innerHTML = '⏳';
  icon.style.animation = 'pulse 1s infinite';

  if (pendT === 'standard') {
    // Downgrade sequence (Shorter, no payment)
    title.textContent = 'Downgrading Plan...';
    desc.textContent = 'Adjusting your vault limits safely...';
    setTimeout(() => {
        document.getElementById('upTier').value = pendT;
        document.getElementById('upForm').submit();
    }, 2000);

  } else {
    // Paid Upgrade Sequence (Multi-step)
    title.textContent = 'Secure Checkout';
    desc.textContent = 'Connecting to payment gateway...';

    setTimeout(() => {
      title.textContent = 'Processing Payment...';
      desc.textContent = 'Authorizing transaction...';

      setTimeout(() => {
        icon.style.animation = 'none';
        icon.innerHTML = '✅';
        title.textContent = 'Payment Successful!';
        desc.textContent = 'Upgrading your account now...';

        setTimeout(() => {
          document.getElementById('upTier').value = pendT;
          document.getElementById('upForm').submit();
        }, 1200);

      }, 2000); // 2 second delay for processing

    }, 1500); // 1.5 second delay for connecting
  }
});
</script>
</body>
</html>