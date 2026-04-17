<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$viewer_id  = $_SESSION['user_id'];
$profile_id = (int)($_GET['id'] ?? 0);

if (!$profile_id || $profile_id === $viewer_id) {
    header("Location: ../profile.php"); exit;
}

$su = $pdo->prepare("SELECT id,username,bio,avatar_path,streak_count,total_points,subscription_tier,equipped_border,equipped_title,created_at FROM users WHERE id=?");
$su->execute([$profile_id]); $pu = $su->fetch();
if (!$pu) { header("Location: friends.php?msg=notfound"); exit; }

$profile_username = htmlspecialchars($pu['username']);
$my_username      = htmlspecialchars($_SESSION['username']);

// friendship status
$fs = $pdo->prepare("SELECT id,status FROM friendships WHERE (user_id=? AND friend_id=?) OR (user_id=? AND friend_id=?)");
$fs->execute([$viewer_id,$profile_id,$profile_id,$viewer_id]);
$friendship = $fs->fetch();
$f_status = $friendship['status'] ?? null;
$f_id     = $friendship['id']     ?? null;

// border CSS — defined early so it's available for both $my_brd and $av_border below
$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];

// stats
// Friends see all vaults; strangers only see public ones
$is_friend_viewer = ($f_status === 'accepted');

// public vaults
$pv = $pdo->prepare("SELECT v.*,(SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count,(SELECT COUNT(*) FROM vault_likes WHERE vault_id=v.id) AS like_count FROM vaults v WHERE v.user_id=? AND v.visibility='public' AND v.is_archived=0 AND v.unlock_date<=NOW() ORDER BY v.unlock_date DESC LIMIT 12");
$pv->execute([$profile_id]); $public_vaults = $pv->fetchAll();

// friends-only vaults — only fetched when viewer is an accepted friend
$friends_vaults = [];
if ($is_friend_viewer) {
    // STRICT: Only show 'friends' vaults that were MANUALLY shared with this viewer
    $fv = $pdo->prepare("
        SELECT v.*,
               (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS file_count,
               (SELECT COUNT(*) FROM vault_likes  WHERE vault_id=v.id) AS like_count
        FROM vaults v
        JOIN vault_shares vs ON vs.vault_id = v.id AND vs.user_id = ?
        WHERE v.user_id = ? AND v.visibility = 'friends'
          AND v.is_archived = 0 AND v.unlock_date <= NOW()
        ORDER BY v.unlock_date DESC LIMIT 12
    ");
    $fv->execute([$viewer_id, $profile_id]); $friends_vaults = $fv->fetchAll();
}
if ($is_friend_viewer) {
    $vc=$pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");
} else {
    $vc=$pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0 AND visibility='public'");
}
$vc->execute([$profile_id]); $vault_count=(int)$vc->fetchColumn();
$fc=$pdo->prepare("SELECT COUNT(*) FROM friendships WHERE status='accepted' AND (user_id=? OR friend_id=?)");$fc->execute([$profile_id,$profile_id]);$friend_count=(int)$fc->fetchColumn();
$ac=$pdo->prepare("SELECT COUNT(*) FROM achievements WHERE user_id=?");$ac->execute([$profile_id]);$badge_count=(int)$ac->fetchColumn();
$lc=$pdo->prepare("SELECT COALESCE(SUM(x.c),0) FROM (SELECT COUNT(*) c FROM vault_likes vl JOIN vaults v ON vl.vault_id=v.id WHERE v.user_id=?) x");$lc->execute([$profile_id]);$total_likes=(int)$lc->fetchColumn();

// recent badges
$rb=$pdo->prepare("SELECT achievement_icon,achievement_name FROM achievements WHERE user_id=? ORDER BY unlocked_at DESC LIMIT 8");
$rb->execute([$profile_id]);$badges=$rb->fetchAll();

// capsule style data — designs and colors this user has used publicly
$cap_d=$pdo->prepare("SELECT capsule_design, COUNT(*) as cnt FROM vaults WHERE user_id=? AND visibility='public' AND status='opened' AND is_archived=0 GROUP BY capsule_design");
$cap_d->execute([$profile_id]); $cap_designs=$cap_d->fetchAll(PDO::FETCH_KEY_PAIR);
$cap_c=$pdo->prepare("SELECT DISTINCT capsule_color FROM vaults WHERE user_id=? AND visibility='public' AND status='opened' AND is_archived=0 ORDER BY created_at DESC LIMIT 12");
$cap_c->execute([$profile_id]); $cap_colors=$cap_c->fetchAll(PDO::FETCH_COLUMN);
$has_capsule_style = (count($cap_designs) > 1 || (count($cap_designs)===1 && !isset($cap_designs['default']))) || count($cap_colors) > 0;
$design_label_map=['default'=>['Classic','🛡️'],'classic'=>['Vintage','📜'],'pastel'=>['Pastel','🌸'],'midnight'=>['Midnight','🌙'],'aurora'=>['Aurora','🌌'],'obsidian'=>['Obsidian','🖤'],'sakura'=>['Sakura','🌺']];

// viewer nav counts
$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$viewer_id]);$notif_count=(int)$nc->fetchColumn();
$mc=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc->execute([$viewer_id]);$msg_count=(int)$mc->fetchColumn();
$sme=$pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");$sme->execute([$viewer_id]);$me=$sme->fetch();
$my_brd = $border_css[$me['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

$av_border = $border_css[$pu['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];
$border_label = [
    'border-none'=>'Default','border-gold'=>'Gold Luxe','border-teal'=>'Teal Wave',
    'border-pink'=>'Neon Pink','border-purple'=>'Cosmic Purple',
    'border-rainbow'=>'Rainbow','border-fire'=>'Fire Storm',
][$pu['equipped_border'] ?? 'border-none'] ?? 'Default';

$mood_ico  = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mood_bg   = ['Happy'=>'#FFF4E0','Sad'=>'#EAF4FF','Excited'=>'#FFE8E4','Nostalgic'=>'#F0EBFF','Hopeful'=>'#E1F5EE','Angry'=>'#FFE8E4'];

function ini(string $n):string{return strtoupper(substr($n,0,2));}
function ts(string $dt):string{$d=time()-strtotime($dt);if($d<60)return 'just now';if($d<3600)return floor($d/60).'m ago';if($d<86400)return floor($d/3600).'h ago';if($d<604800)return floor($d/86400).'d ago';return date('M j, Y',strtotime($dt));}
function capsule_theme(string $color='#FF6B5B', string $design='default'):array{
    $hex=ltrim($color,'#');
    if(strlen($hex)!==6)$hex='FF6B5B';
    $r=hexdec(substr($hex,0,2));$g=hexdec(substr($hex,2,2));$b=hexdec(substr($hex,4,2));
    $lum=(0.299*$r+0.587*$g+0.114*$b)/255;
    $text=$lum>0.55?'#222222':'#ffffff';
    $dark='#'.sprintf('%02x%02x%02x',max(0,(int)($r*0.6)),max(0,(int)($g*0.6)),max(0,(int)($b*0.6)));
    $grads=[
        'default'  =>"linear-gradient(135deg,{$color} 0%,{$dark} 100%)",
        'classic'  =>"linear-gradient(145deg,#f5e6c8 0%,{$color}88 60%,{$dark}cc 100%)",
        'pastel'   =>"linear-gradient(135deg,{$color}66 0%,#fff4f4 60%,{$color}44 100%)",
        'midnight' =>"linear-gradient(145deg,#0f0f1a 0%,{$color}99 50%,#1a1a2e 100%)",
        'aurora'   =>"linear-gradient(135deg,{$color} 0%,#7c3aedaa 50%,{$dark} 100%)",
        'obsidian' =>"linear-gradient(145deg,#111111 0%,{$color}77 60%,#1a1a1a 100%)",
        'sakura'   =>"linear-gradient(135deg,{$color}88 0%,#fce4ec 50%,{$color}55 100%)",
    ];
    $grad=$grads[$design]??$grads['default'];
    if(in_array($design,['midnight','obsidian']))$text='#ffffff';
    if($design==='pastel'||$design==='classic')$text='#333333';
    return['gradient'=>$grad,'text'=>$text,'color'=>$color,'dark'=>$dark];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@<?=$profile_username?> — TimeVaulth</title>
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

/* ════ SAME ROOT 3-COL ════ */
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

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
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s var(--easing);overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;border:2.5px solid var(--coral-l)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ════ MAIN WHITE CARD ════ */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;animation:fadeUp .5s .08s var(--easing) both}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04)}
.mc-back{display:inline-flex;align-items:center;gap:.35rem;padding:.38rem .88rem;background:var(--surf);border:1.5px solid var(--bdr);border-radius:100px;font-size:.76rem;font-weight:700;color:var(--txt2);text-decoration:none;transition:all .25s var(--easing);cursor:none}
.mc-back:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.mc-top-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.mc-spacer{flex:1}
.mc-uav-wrap{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s}
.mc-uav-wrap:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-body{flex:1;overflow-y:auto;padding:0;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;display:flex;flex-direction:column}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* ════ PROFILE HERO BANNER ════ */
/* same coral panel treatment as dashboard right panel */
.profile-hero{
  background:var(--coral);
  margin:0;padding:0;
  flex-shrink:0;
  position:relative;overflow:hidden;
}
.profile-hero::before{
  content:'';position:absolute;inset:0;
  background:radial-gradient(circle at 85% 25%,rgba(255,255,255,.14),transparent 55%),
             radial-gradient(circle at 10% 75%,rgba(255,255,255,.08),transparent 50%);
  pointer-events:none;
}
.hero-inner{position:relative;z-index:1;display:flex;align-items:center;gap:1.8rem;padding:2rem 2.2rem 1.6rem;flex-wrap:wrap}

/* ── AVATAR with THICK VISIBLE BORDER RING ── */
.hero-av-wrap{position:relative;flex-shrink:0}
.hero-av-ring{
  width:100px;height:100px;border-radius:50%;
  padding:5px;                    /* ring thickness */
  cursor:none;
  transition:transform .3s var(--easing);
  /* glow shadow using JS-set border color */
  box-shadow:0 0 0 2px rgba(255,255,255,.35),0 10px 30px rgba(0,0,0,.18);
}
.hero-av-ring:hover{transform:scale(1.04)}
.hero-av-white{
  width:100%;height:100%;border-radius:50%;
  background:var(--white);
  padding:3px;                    /* white gap layer */
  display:flex;align-items:center;justify-content:center;
}
.hero-av-photo{
  width:100%;height:100%;border-radius:50%;overflow:hidden;
  background:rgba(255,255,255,.2);
  display:flex;align-items:center;justify-content:center;
  font-family:'Sora',sans-serif;font-size:1.9rem;font-weight:900;color:#fff;
}
.hero-av-photo img{width:100%;height:100%;object-fit:cover;display:block}

/* ── INFO ── */
.hero-info{flex:1;min-width:0}
.hero-username{font-family:'Sora',sans-serif;font-size:1.5rem;font-weight:900;color:#fff;line-height:1.2;margin-bottom:.12rem}
.hero-title-badge{display:inline-flex;align-items:center;gap:.28rem;padding:.2rem .62rem;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.3);border-radius:100px;font-size:.7rem;font-weight:800;color:#fff;margin-bottom:.6rem;margin-right:.3rem}
.hero-bio{font-size:.8rem;color:rgba(255,255,255,.8);line-height:1.6;margin-bottom:.8rem;max-width:480px}
/* stats strip */
.hero-stats{display:flex;gap:1.4rem;flex-wrap:wrap}
.hs{text-align:center}
.hs-v{font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:900;color:#fff;display:block;line-height:1}
.hs-l{font-size:.55rem;font-weight:700;color:rgba(255,255,255,.65);letter-spacing:.1em;text-transform:uppercase;margin-top:.12rem;display:block}

/* ── ACTION BUTTONS ── */
.hero-actions{display:flex;flex-direction:column;gap:8px;flex-shrink:0;align-self:flex-start;padding-top:.2rem}
.hero-btn{display:inline-flex;align-items:center;justify-content:center;gap:.35rem;padding:.6rem 1.2rem;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.78rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none;white-space:nowrap}
.hero-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 14px rgba(0,0,0,.12)}
.hero-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 26px rgba(0,0,0,.18)}
.hero-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.32)}
.hero-btn.ghost:hover{background:rgba(255,255,255,.32);transform:translateY(-2px)}
.hero-btn.danger{background:rgba(226,75,74,.25);color:#fff;border:1.5px solid rgba(255,255,255,.2)}
.hero-btn.danger:hover{background:rgba(226,75,74,.45)}

/* border ring label in hero */
.hero-border-pill{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .65rem;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:100px;font-size:.65rem;font-weight:700;color:rgba(255,255,255,.85);margin-right:.3rem}
.hero-border-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;box-shadow:0 1px 4px rgba(0,0,0,.2)}

/* ════ CONTENT BODY ════ */
.content-body{padding:1.5rem 2rem 2rem;flex:1}

/* section header */
.sec-hd{display:flex;align-items:center;gap:.6rem;margin-bottom:14px;margin-top:22px}
.sec-hd:first-child{margin-top:0}
.sec-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt)}
.sec-badge{background:var(--coral-l);color:var(--coral);font-size:.6rem;font-weight:900;padding:.14rem .52rem;border-radius:100px}
.sec-spacer{flex:1}
.sec-link{font-size:.73rem;font-weight:700;color:var(--coral);text-decoration:none}
.sec-link:hover{opacity:.7}

/* badges strip */
.badges-row{display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:6px}
.badge-pill{display:inline-flex;align-items:center;gap:.35rem;padding:.3rem .82rem;background:var(--coral-l);border:1px solid rgba(255,107,91,.18);border-radius:100px;font-size:.74rem;font-weight:700;color:var(--coral);transition:all .22s;cursor:none}
.badge-pill:hover{background:var(--coral);color:#fff}

/* vault grid — same as dashboard */
.vault-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
.vc{background:var(--white);border-radius:22px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.06);border:1.5px solid var(--bdr);transition:all .3s var(--easing);text-decoration:none;display:block;position:relative;animation:fadeUp .45s var(--easing) both}
.vc:hover{transform:translateY(-5px);box-shadow:0 16px 40px rgba(255,107,91,.14);border-color:rgba(255,107,91,.22)}
.vc-cover{width:100%;height:120px;object-fit:cover;display:block}
.vc-ph{width:100%;height:110px;display:flex;align-items:center;justify-content:center;font-size:2.2rem}
.ph1{background:linear-gradient(135deg,#FFE8D6,#FFCBB8)}
.ph2{background:linear-gradient(135deg,#D6F0E0,#A8DFB8)}
.ph3{background:linear-gradient(135deg,#FFF3CC,#FFE080)}
.ph4{background:linear-gradient(135deg,#E8DFFF,#C8B8FF)}
.vc-body{padding:.85rem 1rem}
.vc-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:.3rem}
.vc-mood{font-size:.6rem;font-weight:800;padding:.16rem .52rem;border-radius:100px;background:var(--coral-l);color:var(--coral)}
.vc-title{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:700;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.2rem}
.vc-date{font-size:.65rem;color:var(--txt3);font-weight:600}
.vc-stats{display:flex;gap:.65rem;margin-top:.45rem;padding-top:.45rem;border-top:1px solid rgba(0,0,0,.04)}
.vc-stat{display:flex;align-items:center;gap:.22rem;font-size:.65rem;font-weight:700;color:var(--txt3)}

/* empty */
.empty{text-align:center;padding:3rem;color:var(--txt3)}
.empty-ico{font-size:3rem;display:block;margin-bottom:.5rem}
.empty-t{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem}

/* member since bar at bottom */
.member-bar{padding:.9rem 2rem;border-top:1px solid var(--bdr);flex-shrink:0;display:flex;align-items:center;gap:.5rem;font-size:.72rem;color:var(--txt3);font-weight:600}

/* ════ RIGHT CORAL PANEL ════ */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}

/* big avatar in right panel */
.rp-av-section{padding:22px 18px 14px;display:flex;flex-direction:column;align-items:center;flex-shrink:0}
/* THICK RING in right panel — 3-layer */
.rp-ring{
  width:92px;height:92px;border-radius:50%;
  padding:5px;                    /* gradient ring */
  box-shadow:0 0 0 2px rgba(255,255,255,.3),0 8px 28px rgba(0,0,0,.18);
  margin-bottom:11px;
  transition:transform .3s var(--easing);cursor:none;
}
.rp-ring:hover{transform:scale(1.04)}
.rp-ring-white{width:100%;height:100%;border-radius:50%;background:rgba(255,255,255,.95);padding:3px;display:flex;align-items:center;justify-content:center}
.rp-ring-in{width:100%;height:100%;border-radius:50%;overflow:hidden;background:rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-family:'Sora',sans-serif;font-size:1.75rem;font-weight:900;color:#fff}
.rp-ring-in img{width:100%;height:100%;object-fit:cover}
.rp-username{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:900;color:#fff;text-align:center;margin-bottom:.12rem}
.rp-title{font-size:.7rem;color:rgba(255,255,255,.75);font-weight:700;text-align:center;margin-bottom:.5rem}
.rp-tier-pill{display:inline-flex;align-items:center;gap:.28rem;padding:.2rem .65rem;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.3);border-radius:100px;font-size:.65rem;font-weight:800;color:#fff;margin-bottom:.5rem}
/* border name pill in panel */
.rp-border-pill{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .65rem;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.22);border-radius:100px;font-size:.62rem;font-weight:700;color:rgba(255,255,255,.85)}
.rp-border-dot{width:9px;height:9px;border-radius:50%;flex-shrink:0}

/* stats grid */
.rp-stats{display:grid;grid-template-columns:1fr 1fr;gap:7px;padding:0 16px 14px;flex-shrink:0}
.rp-stat{background:rgba(255,255,255,.18);border-radius:14px;padding:.75rem .5rem;text-align:center;border:1px solid rgba(255,255,255,.2)}
.rp-stat-v{font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-l{font-size:.52rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.07em;margin-top:.12rem;display:block}
.rp-div{height:1px;background:rgba(255,255,255,.15);margin:0 16px 12px}

/* bio in panel */
.rp-bio{padding:0 16px 12px;font-size:.76rem;color:rgba(255,255,255,.8);line-height:1.6;flex-shrink:0}

/* badges in panel */
.rp-badges{padding:0 14px 12px;display:flex;flex-wrap:wrap;gap:.35rem;flex-shrink:0}
.rp-badge{display:inline-flex;align-items:center;gap:.28rem;padding:.2rem .58rem;background:rgba(255,255,255,.18);border-radius:100px;font-size:.66rem;font-weight:700;color:#fff;border:1px solid rgba(255,255,255,.2)}

.rp-sec{font-size:.58rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.6);padding:0 18px 8px;flex-shrink:0}

/* action buttons in panel */
.rp-actions{padding:0 14px 16px;margin-top:auto;display:flex;flex-direction:column;gap:6px;flex-shrink:0}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.18)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}
.rp-btn.danger{background:rgba(226,75,74,.25);color:#fff;border:1.5px solid rgba(255,255,255,.2)}
.rp-btn.danger:hover{background:rgba(226,75,74,.45)}

/* ── Capsule Style Section ── */
.capsule-style-row{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:6px}
.cs-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:100px;background:var(--white);border:1.5px solid var(--bdr);font-size:.72rem;font-weight:700;color:var(--txt2);transition:all .2s var(--easing)}
.cs-pill:hover{border-color:var(--coral-l);color:var(--coral);transform:translateY(-1px)}
.cs-dot{width:11px;height:11px;border-radius:50%;flex-shrink:0;box-shadow:0 1px 4px rgba(0,0,0,.12);border:2px solid rgba(255,255,255,.7)}
.cs-colors{display:flex;flex-wrap:wrap;gap:7px;margin-top:6px}
.cs-color-dot{width:22px;height:22px;border-radius:50%;box-shadow:0 2px 6px rgba(0,0,0,.12);border:2.5px solid var(--white);transition:transform .2s var(--easing);cursor:default}
.cs-color-dot:hover{transform:scale(1.22)}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:900px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div><div id="cur-ring"></div>

<div class="root">

<!-- ════ SIDEBAR ════ -->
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
    <a href="feeds.php"                   class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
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
      <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px;border-radius:50%;display:flex;align-items:center;justify-content:center;">
        <div style="width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden">
          <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($my_username)?><?php endif;?>
        </div>
      </div>
      <div class="ls-selfinfo"><span class="ls-selfname"><?=htmlspecialchars(explode('@',$my_username)[0])?></span><span class="ls-selfrole">Memory Keeper</span></div>
    </a>
  </div>
</aside>

<!-- ════ MAIN WHITE CARD ════ -->
<div class="main-card">

  <!-- topbar -->
  <div class="mc-top">
    <a href="javascript:history.back()" class="mc-back">← Back</a>
    <span class="mc-top-title">👤 Profile</span>
    <div class="mc-spacer"></div>
    <a href="../profile.php" class="mc-uav-wrap">
      <div class="mc-uav"><?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt=""><?php else:?><?=ini($my_username)?><?php endif;?></div>
      <span class="mc-uname"><?=htmlspecialchars(explode('@',$my_username)[0])?></span>
    </a>
  </div>

  <div class="mc-body">

    <!-- ════ HERO BANNER ════ -->
    <div class="profile-hero">
      <div class="hero-inner">

        <!-- AVATAR — thick 3-layer ring -->
        <div class="hero-av-wrap">
          <div class="hero-av-ring" style="background:<?=$av_border?>">
            <div class="hero-av-white">
              <div class="hero-av-photo">
                <?php if(!empty($pu['avatar_path'])):?>
                  <img src="../../<?=htmlspecialchars($pu['avatar_path'])?>" alt="@<?=$profile_username?>">
                <?php else:?>
                  <?=ini($profile_username)?>
                <?php endif;?>
              </div>
            </div>
          </div>
        </div>

        <!-- INFO -->
        <div class="hero-info">
          <div class="hero-username">@<?=htmlspecialchars(explode('@',$profile_username)[0])?></div>
          <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-bottom:.55rem">
            <?php if(!empty($pu['equipped_title'])):?>
            <span class="hero-title-badge">✨ <?=htmlspecialchars($pu['equipped_title'])?></span>
            <?php endif;?>
            <?php $tier=$pu['subscription_tier']??'standard';if($tier!=='standard'):?>
            <span class="hero-title-badge"><?=$tier==='ultra'?'💎 Ultra':'⭐ Pro'?></span>
            <?php endif;?>
            <?php if($pu['streak_count']>0):?>
            <span class="hero-title-badge">🔥 <?=$pu['streak_count']?>-day streak</span>
            <?php endif;?>
            <!-- show their border name -->
            <?php if(!empty($pu['equipped_border']) && $pu['equipped_border']!=='border-none'):?>
            <span class="hero-border-pill">
              <span class="hero-border-dot" style="background:<?=$av_border?>"></span>
              <?=$border_label?>
            </span>
            <?php endif;?>
          </div>
          <?php if(!empty($pu['bio'])):?>
          <div class="hero-bio"><?=htmlspecialchars($pu['bio'])?></div>
          <?php endif;?>
          <div class="hero-stats">
            <div class="hs"><span class="hs-v"><?=$vault_count?></span><span class="hs-l">Vaults</span></div>
            <div class="hs"><span class="hs-v"><?=$friend_count?></span><span class="hs-l">Friends</span></div>
            <div class="hs"><span class="hs-v"><?=$badge_count?></span><span class="hs-l">Badges</span></div>
            <div class="hs"><span class="hs-v"><?=$total_likes?></span><span class="hs-l">Likes</span></div>
            <div class="hs"><span class="hs-v"><?=number_format($pu['total_points']??0)?></span><span class="hs-l">Points</span></div>
          </div>
        </div>

        <!-- ACTION BUTTONS -->
        <div class="hero-actions">
          <?php if($f_status==='accepted'):?>
            <a href="messages.php?friend_id=<?=$profile_id?>" class="hero-btn solid">💬 Message</a>
            <a href="friends.php?action=ping&id=<?=$profile_id?>" class="hero-btn ghost">⚡ Time-Ping</a>
            <a href="../core/friends_logic.php?action=remove&id=<?=$f_id?>" class="hero-btn danger" onclick="return confirm('Remove this friend?')">✕ Remove</a>
          <?php elseif($f_status==='pending'):?>
            <?php
            // check if viewer sent the request or received it
            $is_sender = ($pdo->prepare("SELECT id FROM friendships WHERE user_id=? AND friend_id=? AND status='pending'")->execute([$viewer_id,$profile_id]) && true);
            $chk=$pdo->prepare("SELECT id FROM friendships WHERE user_id=? AND friend_id=? AND status='pending'");
            $chk->execute([$viewer_id,$profile_id]); $viewer_sent = (bool)$chk->fetch();
            ?>
            <?php if($viewer_sent):?>
            <span class="hero-btn ghost" style="cursor:default;opacity:.75">⏳ Request Sent</span>
            <a href="../core/friends_logic.php?action=remove&id=<?=$f_id?>" class="hero-btn danger">✕ Cancel</a>
            <?php else:?>
            <a href="../core/friends_logic.php?action=accept&id=<?=$f_id?>" class="hero-btn solid">✓ Accept Request</a>
            <a href="../core/friends_logic.php?action=remove&id=<?=$f_id?>" class="hero-btn danger">✕ Decline</a>
            <?php endif;?>
          <?php else:?>
            <form action="../core/friends_logic.php" method="POST">
              <input type="hidden" name="action" value="send">
              <input type="hidden" name="friend_username" value="<?=htmlspecialchars($pu['username'])?>">
              <button type="submit" class="hero-btn solid" style="width:100%">➕ Add Friend</button>
            </form>
          <?php endif;?>
        </div>

      </div>
    </div><!-- /profile-hero -->

    <!-- ════ CONTENT BODY ════ -->
    <div class="content-body">

      <!-- badges -->
      <?php if($badges):?>
      <div class="sec-hd">
        <span class="sec-title">🏆 Badges</span>
        <span class="sec-badge"><?=$badge_count?></span>
      </div>
      <div class="badges-row">
        <?php foreach($badges as $b):?>
        <div class="badge-pill"><?=htmlspecialchars($b['achievement_icon'])?> <?=htmlspecialchars($b['achievement_name'])?></div>
        <?php endforeach;?>
        <?php if($badge_count>8):?><span style="font-size:.72rem;color:var(--txt3);align-self:center">+<?=$badge_count-8?> more</span><?php endif;?>
      </div>
      <?php endif;?>

      <!-- capsule style section — only if user has used styled vaults publicly -->
      <?php if($has_capsule_style): ?>
      <div class="sec-hd" style="margin-top:<?=$badges?'22px':'0'?>">
        <span class="sec-title">🎨 Capsule Style</span>
        <span class="sec-badge"><?=array_sum($cap_designs)?> vault<?=array_sum($cap_designs)!==1?'s':''?></span>
      </div>
      <div class="capsule-style-row">
        <?php foreach($cap_designs as $dk => $cnt):
          [$dlabel,$dico] = $design_label_map[$dk] ?? ['Custom','🎨'];
        ?>
          <div class="cs-pill"><?=$dico?> <?=$dlabel?> <span style="color:var(--txt3);font-weight:600">&times;<?=$cnt?></span></div>
        <?php endforeach; ?>
      </div>
      <?php if(!empty($cap_colors)): ?>
      <div class="cs-colors">
        <?php foreach($cap_colors as $col): ?>
          <div class="cs-color-dot" style="background:<?=htmlspecialchars($col)?>" title="<?=htmlspecialchars($col)?>"></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>

      <!-- public vaults -->
      <div class="sec-hd" style="<?=$badges?'':'margin-top:0'?>">
        <span class="sec-title">🌍 Public Vaults</span>
        <span class="sec-badge"><?=count($public_vaults)?></span>
      </div>

      <?php if($public_vaults): ?>
      <div class="vault-grid">
      <?php foreach($public_vaults as $i=>$v):
          $mico=$mood_ico[$v['mood']]??'💜';
          $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
      ?>
      <a href="view_vault.php?id=<?=$v['id']?>" class="vc" style="animation-delay:<?=.04*min($i,10)?>s;border-top:3px solid <?=htmlspecialchars($v['capsule_color']??'#FF6B5B')?>">
        <?php if(!empty($v['cover_path'])):?>
          <img class="vc-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'">
        <?php else:?>
          <div class="vc-ph" style="background:<?=$ctheme['gradient']?>;color:<?=$ctheme['text']?>"><?=$mico?></div>
        <?php endif;?>
        <div class="vc-body">
          <div class="vc-row">
            <span class="vc-mood"><?=$mico?> <?=htmlspecialchars($v['mood'])?></span>
          </div>
          <div class="vc-title"><?=htmlspecialchars($v['title'])?></div>
          <div class="vc-date">📅 <?=date('M j, Y',strtotime($v['unlock_date']))?></div>
          <div class="vc-stats">
            <span class="vc-stat">❤️ <?=(int)$v['like_count']?></span>
            <span class="vc-stat">📎 <?=(int)$v['file_count']?> files</span>
          </div>
        </div>
      </a>
      <?php endforeach;?>
      </div>

      <?php elseif($f_status==='accepted'):?>
      <div class="empty"><span class="empty-ico">🔒</span><div class="empty-t">No public vaults yet</div><p style="font-size:.76rem">They haven't shared any public memories.</p></div>
      <?php else:?>
      <div class="empty"><span class="empty-ico">🌍</span><div class="empty-t">No public vaults</div><p style="font-size:.76rem">Add them as a friend to see more.</p></div>
      <?php endif;?>

      <!-- friends-only vaults — only visible to accepted friends -->
      <?php if($is_friend_viewer): $phs=['ph1','ph2','ph3','ph4']; ?>
      <div class="sec-hd" style="margin-top:22px">
        <span class="sec-title">👥 Friends Vaults</span>
        <span class="sec-badge"><?=count($friends_vaults)?></span>
      </div>
      <?php if($friends_vaults): ?>
      <div class="vault-grid">
        <?php foreach($friends_vaults as $i=>$v):
            $mico=$mood_ico[$v['mood']]??'💜';
            $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
        ?>
        <a href="view_vault.php?id=<?=$v['id']?>" class="vc" style="animation-delay:<?=.04*min($i,10)?>s;border-top:3px solid <?=htmlspecialchars($v['capsule_color']??'#FF6B5B')?>">
          <?php if(!empty($v['cover_path'])):?>
            <img class="vc-cover" src="../../<?=htmlspecialchars($v['cover_path'])?>" onerror="this.style.display='none'">
          <?php else:?>
            <div class="vc-ph" style="background:<?=$ctheme['gradient']?>;color:<?=$ctheme['text']?>"><?=$mico?></div>
          <?php endif;?>
          <div class="vc-body">
            <div class="vc-row">
              <span class="vc-mood"><?=$mico?> <?=htmlspecialchars($v['mood'])?></span>
              <span style="font-size:.58rem;color:var(--teal);font-weight:800;background:var(--teal-l);padding:.1rem .4rem;border-radius:100px">👥 Friends</span>
            </div>
            <div class="vc-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="vc-date">📅 <?=date('M j, Y',strtotime($v['unlock_date']))?></div>
            <div class="vc-stats">
              <span class="vc-stat">❤️ <?=(int)$v['like_count']?></span>
              <span class="vc-stat">📎 <?=(int)$v['file_count']?> files</span>
            </div>
          </div>
        </a>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div class="empty"><span class="empty-ico">👥</span><div class="empty-t">No shared vaults</div><p style="font-size:.76rem">They haven't manually shared any vaults with you yet.</p></div>
      <?php endif;?>
      <?php endif;?>

    </div><!-- /content-body -->

    <div class="member-bar">
      📅 Member since <?=date('F Y',strtotime($pu['created_at']))?>
      <?php if($pu['streak_count']>0):?> &nbsp;·&nbsp; 🔥 <?=$pu['streak_count']?>-day streak<?php endif;?>
    </div>

  </div><!-- /mc-body -->
</div><!-- /main-card -->

<!-- ════ RIGHT CORAL PANEL ════ -->
<div class="r-panel">
  <div class="rp-inner">

    <!-- big avatar with thick ring -->
    <div class="rp-av-section">
      <div class="rp-ring" style="background:<?=$av_border?>">
        <div class="rp-ring-white">
          <div class="rp-ring-in">
            <?php if(!empty($pu['avatar_path'])):?>
              <img src="../../<?=htmlspecialchars($pu['avatar_path'])?>" alt="">
            <?php else:?>
              <?=ini($profile_username)?>
            <?php endif;?>
          </div>
        </div>
      </div>
      <div class="rp-username">@<?=htmlspecialchars(explode('@',$profile_username)[0])?></div>
      <?php if(!empty($pu['equipped_title'])):?>
      <div class="rp-title">✨ <?=htmlspecialchars($pu['equipped_title'])?></div>
      <?php endif;?>
      <div class="rp-tier-pill"><?=$tier==='ultra'?'💎':($tier==='pro'?'⭐':'🛡️')?> <?=ucfirst($tier)?></div>
      <?php if(!empty($pu['equipped_border']) && $pu['equipped_border']!=='border-none'):?>
      <div class="rp-border-pill">
        <span class="rp-border-dot" style="background:<?=$av_border?>"></span>
        <?=$border_label?> Border
      </div>
      <?php endif;?>
      <?php if(!empty($cap_colors)): ?>
      <div class="rp-border-pill" style="margin-top:4px;flex-wrap:wrap;gap:4px;justify-content:center;max-width:200px">
        <?php foreach(array_slice($cap_colors,0,5) as $col): ?>
          <div style="width:10px;height:10px;border-radius:50%;background:<?=htmlspecialchars($col)?>;box-shadow:0 1px 3px rgba(0,0,0,.2);border:1.5px solid rgba(255,255,255,.6);flex-shrink:0"></div>
        <?php endforeach; ?>
        <span style="font-size:.6rem;color:rgba(255,255,255,.75);font-weight:700">Capsule Colors</span>
      </div>
      <?php endif; ?>
    </div>

    <!-- stats 2x2 -->
    <div class="rp-stats">
      <div class="rp-stat"><span class="rp-stat-v"><?=$vault_count?></span><span class="rp-stat-l">Vaults</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$friend_count?></span><span class="rp-stat-l">Friends</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$total_likes?></span><span class="rp-stat-l">Likes</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$badge_count?></span><span class="rp-stat-l">Badges</span></div>
    </div>

    <?php if(!empty($pu['bio'])):?>
    <div class="rp-div"></div>
    <div class="rp-bio">"<?=htmlspecialchars($pu['bio'])?>"</div>
    <?php endif;?>

    <?php if($badges):?>
    <div class="rp-div"></div>
    <div class="rp-sec">Recent Badges</div>
    <div class="rp-badges">
      <?php foreach(array_slice($badges,0,6) as $b):?>
      <div class="rp-badge"><?=htmlspecialchars($b['achievement_icon'])?> <?=htmlspecialchars($b['achievement_name'])?></div>
      <?php endforeach;?>
    </div>
    <?php endif;?>

    <div class="rp-div"></div>

    <!-- action buttons -->
    <div class="rp-actions">
      <?php if($f_status==='accepted'):?>
        <a href="messages.php?friend_id=<?=$profile_id?>" class="rp-btn solid">💬 Send Message</a>
        <a href="friends.php?action=ping&id=<?=$profile_id?>" class="rp-btn ghost">⚡ Time-Ping</a>
      <?php elseif($f_status==='pending'):?>
        <span class="rp-btn ghost" style="cursor:default;opacity:.7">⏳ Request Pending</span>
      <?php else:?>
        <form action="../core/friends_logic.php" method="POST">
          <input type="hidden" name="action" value="send">
          <input type="hidden" name="friend_username" value="<?=htmlspecialchars($pu['username'])?>">
          <button type="submit" class="rp-btn solid" style="width:100%">➕ Add Friend</button>
        </form>
      <?php endif;?>
      <a href="friends.php" class="rp-btn ghost">👥 Back to Friends</a>
    </div>

  </div>
</div>

</div><!-- /root -->

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.vc,.badge-pill,.hero-btn,.rp-btn').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.textContent=lsbExp?'✕':'☰'}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});
</script>
</body>
</html>