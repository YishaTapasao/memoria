<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);
$vid      = (int)($_GET['id'] ?? 0);

if (!$vid) { header("Location: my_vaults.php"); exit; }

$vs = $pdo->prepare("SELECT v.*, u.username AS owner_name, u.id AS owner_id, u.equipped_title, u.equipped_border AS owner_border, u.streak_count AS owner_streak, u.avatar_path AS owner_avatar FROM vaults v JOIN users u ON v.user_id = u.id WHERE v.id = ?");
$vs->execute([$vid]); $vault = $vs->fetch();
if (!$vault) { header("Location: my_vaults.php?err=notfound"); exit; }

$is_owner  = (int)$vault['owner_id'] === $uid;
$is_public = $vault['visibility'] === 'public';

// 1. Check direct 1-on-1 shares
$sh = $pdo->prepare("SELECT id FROM vault_shares WHERE vault_id=? AND user_id=?");
$sh->execute([$vid,$uid]); $is_shared = (bool)$sh->fetch();

// 2. Check if shared to a group the user is an active member of
$gsh = $pdo->prepare("
    SELECT gvs.id
    FROM group_vault_shares gvs
    JOIN group_members gm ON gvs.group_id = gm.group_id
    WHERE gvs.vault_id = ? AND gm.user_id = ? AND gm.left_at IS NULL
");
$gsh->execute([$vid, $uid]);
$is_group_shared = (bool)$gsh->fetch();

// 3. Check friends-only visibility
$is_friend = false;
if ($vault['visibility'] === 'friends') {
    $fc = $pdo->prepare("SELECT id FROM friendships WHERE ((user_id=? AND friend_id=?) OR (friend_id=? AND user_id=?)) AND status='accepted'");
    $fc->execute([$uid,$vault['owner_id'],$uid,$vault['owner_id']]);
    $is_friend = (bool)$fc->fetch();
}

// Combined access check
if (!$is_owner && !$is_public && !$is_shared && !$is_group_shared && !$is_friend) {
    header("Location: my_vaults.php?err=denied"); exit;
}

$is_unlocked  = strtotime($vault['unlock_date']) <= time();
$show_content = $is_unlocked;

// Block private sealed vaults from non-owners via direct URL
if (!$is_owner && $vault['visibility'] === 'private' && !$is_unlocked) {
    header("Location: my_vaults.php?err=denied"); exit;
}

$mood_ico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mico = $mood_ico[$vault['mood']] ?? '💜';

$border_css = [
    'border-none'    => 'linear-gradient(135deg,#FF6B5B,#FF9A8B)',
    'border-gold'    => 'linear-gradient(135deg,#FFD700,#FFA500)',
    'border-teal'    => 'linear-gradient(135deg,#00E5B0,#00B4D8)',
    'border-pink'    => 'linear-gradient(135deg,#FF1493,#FF69B4)',
    'border-purple'  => 'linear-gradient(135deg,#8B00FF,#9B59B6)',
    'border-rainbow' => 'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)',
    'border-fire'    => 'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)',
];
$owner_brd = $border_css[$vault['owner_border'] ?? 'border-none'] ?? $border_css['border-none'];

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
$cap_theme = capsule_theme($vault['capsule_color']??'#FF6B5B', $vault['capsule_design']??'default');

function ini(string $n): string { return strtoupper(substr($n,0,2)); }

// ══════════════════════════════════════════════════════════════════════
// 1. LOCKED VIEW
// ══════════════════════════════════════════════════════════════════════
if (!$show_content):
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Vault Sealed — TimeVaulth</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800;900&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--coral:#FF6B5B;--coral-d:#E8503F;--ease:cubic-bezier(.25,1,.5,1)}
*{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%}
body{
  font-family:'Nunito',sans-serif;
  min-height:100vh;display:flex;align-items:center;justify-content:center;
  overflow:hidden;cursor:default;
  background:<?= $cap_theme['gradient'] ?>;
  position:relative;
}
.bg-orb{position:fixed;border-radius:50%;pointer-events:none;filter:blur(90px);animation:drift ease-in-out infinite}
.bg1{width:500px;height:500px;background:rgba(255,255,255,.13);top:-130px;left:-130px;animation-duration:14s}
.bg2{width:420px;height:420px;background:rgba(0,0,0,.1);bottom:-100px;right:-100px;animation-duration:18s;animation-delay:-6s}
.bg3{width:260px;height:260px;background:rgba(255,215,190,.18);top:35%;right:8%;animation-duration:11s;animation-delay:-3s}
@keyframes drift{0%,100%{transform:translate(0,0)}50%{transform:translate(22px,-18px)}}
.wrap{position:relative;z-index:1;width:min(400px,90vw);text-align:center;animation:fadeUp .6s var(--ease) both;display:flex;flex-direction:column;align-items:center;}
@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.lock-ico{width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.2);backdrop-filter:blur(10px);border:1.5px solid rgba(255,255,255,.4);display:flex;align-items:center;justify-content:center;font-size:2rem;margin-bottom:1.2rem;animation:pulse 2.5s ease-in-out infinite;}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 rgba(255,255,255,.25)}50%{box-shadow:0 0 0 12px rgba(255,255,255,.06)}}
h1{font-family:'Sora',sans-serif;font-size:1.55rem;font-weight:900;color:#fff;margin-bottom:.3rem;text-shadow:0 2px 12px rgba(0,0,0,.1)}
.vname{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:700;color:rgba(255,255,255,.8);margin-bottom:.9rem;font-style:italic}
.by{display:inline-flex;align-items:center;gap:.35rem;background:rgba(255,255,255,.18);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.28);border-radius:100px;padding:.3rem .85rem;font-size:.72rem;font-weight:700;color:rgba(255,255,255,.9);margin-bottom:1.4rem;}
.divider{width:36px;height:1.5px;background:rgba(255,255,255,.28);border-radius:2px;margin-bottom:1.2rem}
.desc{font-size:.8rem;color:rgba(255,255,255,.75);line-height:1.65;margin-bottom:1.4rem;max-width:300px}
.date-box{display:inline-flex;align-items:center;gap:.45rem;background:rgba(255,255,255,.18);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.28);border-radius:10px;padding:.6rem 1.2rem;font-size:.78rem;font-weight:800;color:#fff;margin-bottom:1.4rem;}
.countdown{display:flex;gap:8px;justify-content:center;margin-bottom:1.8rem;flex-wrap:wrap}
.cu{text-align:center;background:rgba(255,255,255,.18);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.25);border-radius:12px;padding:.6rem .75rem;min-width:58px;transition:transform .2s;}
.cu:hover{transform:translateY(-2px)}
.cv{font-family:'Sora',sans-serif;font-size:1.35rem;font-weight:900;display:block;line-height:1;color:#fff}
.cl{font-size:.55rem;color:rgba(255,255,255,.65);font-weight:800;letter-spacing:.1em;text-transform:uppercase;display:block;margin-top:.3rem}
.btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{padding:.65rem 1.5rem;border-radius:100px;font-size:.8rem;font-weight:800;border:none;font-family:'Nunito',sans-serif;transition:all .3s var(--ease);text-decoration:none;display:inline-flex;align-items:center;gap:.4rem;cursor:pointer}
.back{background:rgba(255,255,255,.18);backdrop-filter:blur(8px);border:1.5px solid rgba(255,255,255,.3);color:#fff}
.back:hover{background:rgba(255,255,255,.28);transform:translateY(-2px)}
.feed{background:#fff;color:var(--coral);box-shadow:0 6px 18px rgba(0,0,0,.15)}
.feed:hover{background:rgba(255,255,255,.92);transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,.2)}
</style>
</head>
<body>
<div class="bg-orb bg1"></div>
<div class="bg-orb bg2"></div>
<div class="bg-orb bg3"></div>
<div class="wrap">
  <div class="lock-ico">🔒</div>
  <h1>Vault is Sealed</h1>
  <div class="vname">"<?= htmlspecialchars($vault['title']) ?>"</div>
  <div class="by">⏳ by @<?= htmlspecialchars($vault['owner_name']) ?></div>
  <div class="divider"></div>
  <p class="desc">This memory is locked until its unlock date. Even the owner cannot peek — that's the magic. ✨</p>
  <div class="date-box">📅 Unlocks <?= date('M j, Y · g:i A', strtotime($vault['unlock_date'])) ?></div>
  <div class="countdown" id="cd"></div>
  <div class="btns">
    <a href="javascript:history.back()" class="btn back">← Back</a>
    <a href="feeds.php" class="btn feed">🌍 Explore Feed</a>
  </div>
</div>
<script>
const unlock=new Date("<?= htmlspecialchars($vault['unlock_date']) ?>");
function tick(){
  const d=unlock-new Date();
  if(d<=0){location.reload();return;}
  const ds=Math.floor(d/86400000),h=Math.floor((d%86400000)/3600000),m=Math.floor((d%3600000)/60000),s=Math.floor((d%60000)/1000);
  document.getElementById('cd').innerHTML=[['Days',ds],['Hrs',h],['Min',m],['Sec',s]]
    .map(([l,v])=>`<div class="cu"><span class="cv">${String(v).padStart(2,'0')}</span><span class="cl">${l}</span></div>`).join('');
}
tick();setInterval(tick,1000);
</script>
</body></html>
<?php
exit;
endif;

// ══════════════════════════════════════════════════════════════════════
// 2. UNLOCKED / OWNER VIEW
// ══════════════════════════════════════════════════════════════════════

$vf = $pdo->prepare("SELECT * FROM vault_files WHERE vault_id=? ORDER BY id ASC");
$vf->execute([$vid]); $files=$vf->fetchAll();
$images = array_values(array_filter($files, fn($f)=>preg_match('/\.(jpg|jpeg|png|gif|webp)$/i',$f['file_name'])));
$others = array_values(array_filter($files, fn($f)=>!preg_match('/\.(jpg|jpeg|png|gif|webp)$/i',$f['file_name'])));

$lk=$pdo->prepare("SELECT COUNT(*) FROM vault_likes WHERE vault_id=?");$lk->execute([$vid]);$like_count=(int)$lk->fetchColumn();
$ck=$pdo->prepare("SELECT COUNT(*) FROM vault_comments WHERE vault_id=?");$ck->execute([$vid]);$comment_count=(int)$ck->fetchColumn();
$vl=$pdo->prepare("SELECT COUNT(*) FROM vault_likes WHERE vault_id=? AND user_id=?");$vl->execute([$vid,$uid]);$viewer_liked=(bool)$vl->fetchColumn();
$vs2=$pdo->prepare("SELECT COUNT(*) FROM post_saves WHERE vault_id=? AND user_id=?");$vs2->execute([$vid,$uid]);$viewer_saved=(bool)$vs2->fetchColumn();

$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$uid]);$notif_count=(int)$nc->fetchColumn();
$mc=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc->execute([$uid]);$msg_count=(int)$mc->fetchColumn();

// Fetch sidebar user info for border display
$su=$pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");$su->execute([$uid]);$me=$su->fetch();
$my_brd = $border_css[$me['equipped_border'] ?? 'border-none'] ?? $border_css['border-none'];

function time_ago(string $dt):string{$d=time()-strtotime($dt);if($d<60)return 'just now';if($d<3600)return floor($d/60).'m ago';if($d<86400)return floor($d/3600).'h ago';if($d<604800)return floor($d/86400).'d ago';return date('M j, Y',strtotime($dt));}

$imgs_js=json_encode(array_map(fn($i)=>'../../'.htmlspecialchars($i['file_path']),$images));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= htmlspecialchars($vault['title']) ?> — TimeVaulth</title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800;900&family=Nunito:wght@300;400;600;700;800;900&display=swap" rel="stylesheet">
<style>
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

#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}
body:has(a:hover) #cur-dot,body:has(button:hover) #cur-dot{width:14px;height:14px}

.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

/* SIDEBAR */
.l-sidebar{width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;transition:width .35s var(--easing),min-width .35s var(--easing);}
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
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;transition:transform .25s var(--easing)}
.ls-selfav-wrap:hover .ls-selfav{transform:scale(1.08)}
.ls-selfav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden}
.ls-selfav-inner img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* MAIN CARD */
.main-card{flex:1;min-width:0;background:var(--white);border-radius:28px;box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;}
.mc-top{display:flex;align-items:center;gap:12px;padding:12px 24px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04);}
.mc-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.back-btn{width:36px;height:36px;border-radius:12px;background:var(--surf);border:1px solid var(--bdr);display:flex;align-items:center;justify-content:center;font-size:.9rem;cursor:none;transition:all .3s var(--easing);text-decoration:none;color:var(--txt2);flex-shrink:0}
.back-btn:hover{background:var(--coral-l);color:var(--coral);border-color:var(--coral-l)}
.mc-spacer{flex:1}
.mc-body{flex:1;overflow-y:auto;padding:24px 32px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;}
.mc-body::-webkit-scrollbar{width:5px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* CONTENT */
.hero-cover{width:100%;height:320px;border-radius:24px;object-fit:cover;box-shadow:0 12px 30px rgba(0,0,0,.06);margin-bottom:24px}
.hero-ph{width:100%;height:240px;border-radius:24px;background:var(--coral-l);display:flex;align-items:center;justify-content:center;font-size:5rem;margin-bottom:24px;box-shadow:0 12px 30px rgba(0,0,0,.04)}
.hero-head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:24px}
.hero-title{font-family:'Sora',sans-serif;font-size:2.2rem;font-weight:900;color:var(--txt);line-height:1.2;margin-bottom:12px}
.hero-badges{display:flex;gap:8px;flex-wrap:wrap}
.badge{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:100px;font-size:.75rem;font-weight:800}
.b-mood{background:var(--coral-l);color:var(--coral)}
.b-stat{background:var(--surf);color:var(--txt2);border:1px solid var(--bdr)}
.story-box{background:var(--surf);border-radius:24px;padding:24px;margin-bottom:24px;border:1px solid var(--bdr)}
.story-text{font-size:1rem;line-height:1.8;color:var(--txt2);font-weight:500;white-space:pre-wrap;word-break:break-word}
.story-text::first-letter{font-family:'Sora',sans-serif;font-size:3rem;font-weight:900;color:<?= htmlspecialchars($cap_theme['color']) ?>;float:left;line-height:.8;margin:0 8px 0 0}
.sec-title{font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:800;color:var(--txt);margin-bottom:16px}
.gal{display:grid;gap:12px;margin-bottom:30px}
.gal.g1{grid-template-columns:1fr}
.gal.g2{grid-template-columns:1fr 1fr}
.gal.g3{grid-template-columns:2fr 1fr;grid-template-rows:auto auto}
.gal.g4p{grid-template-columns:1fr 1fr}
.gi{position:relative;overflow:hidden;border-radius:16px;cursor:none;background:var(--surf)}
.gi img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .4s var(--easing)}
.gi:hover img{transform:scale(1.05)}
.gi.g1i img{max-height:400px;min-height:200px}
.gi.g2i{height:220px}
.gi.g3m{grid-row:span 2;min-height:300px}
.gi.g3s{height:144px}
.gi.g4i{height:180px}
.gi-hover{position:absolute;inset:0;background:rgba(255,107,91,.2);display:flex;align-items:center;justify-content:center;transition:opacity .3s;opacity:0;font-size:2rem;color:#fff}
.gi:hover .gi-hover{opacity:1}
.gi-more{position:absolute;inset:0;background:rgba(255,107,91,.8);display:flex;align-items:center;justify-content:center;font-family:'Sora',sans-serif;font-size:2rem;font-weight:900;color:#fff}
.attach-list{display:flex;flex-direction:column;gap:10px;margin-bottom:30px}
.attach{display:flex;align-items:center;gap:12px;padding:12px 16px;border-radius:16px;background:var(--surf);border:1.5px solid var(--bdr);text-decoration:none;color:var(--txt);transition:all .3s var(--easing);cursor:none}
.attach:hover{background:var(--white);border-color:var(--coral-l);box-shadow:0 8px 24px rgba(255,107,91,.1);transform:translateX(5px)}
.att-ico{width:40px;height:40px;border-radius:12px;background:var(--coral-l);display:flex;align-items:center;justify-content:center;font-size:1.2rem;color:var(--coral);flex-shrink:0}
.att-info{flex:1;min-width:0}
.att-name{font-size:.9rem;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.att-type{font-size:.7rem;color:var(--txt3);text-transform:uppercase;font-weight:800;letter-spacing:.05em}
.comment-sec{border-top:2px solid var(--surf);padding-top:30px}
.co-list{display:flex;flex-direction:column;gap:16px;margin-bottom:20px}
.co-item{display:flex;gap:12px;animation:fadeUp .4s var(--easing) both}
.co-av{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:900;color:#fff;flex-shrink:0}
.co-bub{flex:1;background:var(--surf);border-radius:16px;border-top-left-radius:4px;padding:12px 16px}
.co-name{font-size:.8rem;font-weight:800;color:var(--coral);margin-bottom:4px}
.co-text{font-size:.9rem;color:var(--txt2);line-height:1.5;word-break:break-word}
.co-foot{display:flex;align-items:center;justify-content:space-between;margin-top:8px}
.co-time{font-size:.7rem;color:var(--txt3);font-weight:600}
.co-del{background:none;border:none;color:var(--txt3);font-size:.7rem;font-weight:700;cursor:none;font-family:'Nunito',sans-serif;transition:color .2s}
.co-del:hover{color:#E24B4A}
.co-empty{text-align:center;padding:30px;color:var(--txt3);font-weight:700;background:var(--surf);border-radius:16px}
.ci-wrap{display:flex;gap:12px;align-items:flex-end}
.ci{flex:1;padding:14px 18px;background:var(--surf);border:2px solid transparent;border-radius:16px;color:var(--txt);font-family:'Nunito',sans-serif;font-size:.9rem;outline:none;resize:none;line-height:1.5;transition:all .3s var(--easing);max-height:120px;overflow-y:auto;font-weight:600}
.ci:focus{background:#fff;border-color:var(--coral);box-shadow:0 0 0 4px rgba(255,107,91,.15)}
.ci::placeholder{color:var(--txt3)}
.ci-send{padding:14px 24px;background:var(--coral);border:none;border-radius:16px;color:#fff;font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;cursor:none;transition:all .3s var(--easing);white-space:nowrap;box-shadow:0 6px 16px rgba(255,107,91,.3)}
.ci-send:hover:not(:disabled){background:var(--coral-d);transform:translateY(-2px)}
.ci-send:disabled{opacity:.5;pointer-events:none;box-shadow:none}

/* RIGHT PANEL */
.r-panel{width:320px;min-width:320px;background:<?= $cap_theme['gradient'] ?>;border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(0,0,0,.25);flex-shrink:0;position:relative;}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);pointer-events:none;z-index:0;}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;padding:30px 24px;overflow-y:auto;scrollbar-width:none;}
.rp-inner::-webkit-scrollbar{display:none}
.rp-header{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:#fff;margin-bottom:20px;text-align:center}
.rp-acts{display:flex;gap:10px;margin-bottom:24px}
.rp-btn{flex:1;padding:12px;border-radius:16px;font-family:'Nunito',sans-serif;font-size:.85rem;font-weight:800;cursor:none;border:1.5px solid rgba(255,255,255,.3);transition:all .3s var(--easing);text-align:center;background:rgba(255,255,255,.2);color:#fff;}
.rp-btn:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}
.rp-btn.on-like{background:#fff;color:<?= htmlspecialchars($cap_theme['color']) ?>;box-shadow:0 8px 24px rgba(0,0,0,.15);border-color:#fff}
.rp-btn.on-save{background:var(--gold);color:#000;box-shadow:0 8px 24px rgba(0,0,0,.15);border-color:var(--gold)}
.rp-card{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:20px;padding:16px;backdrop-filter:blur(10px);margin-bottom:20px}
.rp-row{display:flex;align-items:flex-start;gap:12px;margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid rgba(255,255,255,.15)}
.rp-row:last-child{margin-bottom:0;padding-bottom:0;border-bottom:none}
.rp-ico{width:32px;height:32px;border-radius:10px;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:.9rem;flex-shrink:0}
.rp-lbl{font-size:.65rem;font-weight:800;color:rgba(255,255,255,.8);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px}
.rp-val{font-size:.85rem;font-weight:800;color:#fff}
.rp-owner{background:#fff;border-radius:20px;padding:20px;text-align:center;box-shadow:0 12px 30px rgba(0,0,0,.1)}
.oc-lbl{font-size:.7rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px}
.oc-av-wrap{width:64px;height:64px;border-radius:50%;margin:0 auto 10px;display:block;text-decoration:none;transition:transform .3s var(--easing);}
.oc-av-wrap:hover{transform:scale(1.1)}
.oc-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-size:1.2rem;font-weight:900;color:#fff;overflow:hidden}
.oc-av-inner img{width:100%;height:100%;object-fit:cover;border-radius:50%}
.oc-name{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt);text-decoration:none;display:block}
.oc-title{font-size:.75rem;color:var(--coral);font-weight:700;margin-top:2px}
.oc-btn{display:block;width:100%;padding:10px;background:var(--surf);border-radius:12px;font-size:.85rem;font-weight:800;color:var(--txt2);text-decoration:none;margin-top:16px;transition:all .3s}
.oc-btn:hover{background:var(--coral-l);color:var(--coral)}

/* LIGHTBOX */
.lb{position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:700;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .3s;backdrop-filter:blur(8px)}
.lb.open{opacity:1;pointer-events:all}
.lb-img{max-width:90vw;max-height:85vh;border-radius:20px;box-shadow:0 30px 60px rgba(0,0,0,.5);transform:scale(.9);transition:all .4s var(--easing)}
.lb.open .lb-img{transform:scale(1)}
.lb-x{position:absolute;top:20px;right:20px;width:44px;height:44px;border-radius:50%;background:rgba(255,255,255,.2);color:#fff;font-size:1.2rem;cursor:none;display:flex;align-items:center;justify-content:center;transition:all .3s;border:none}
.lb-x:hover{background:var(--coral);transform:rotate(90deg)}
.lb-ctr{position:absolute;bottom:20px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.5);color:#fff;font-size:.8rem;font-weight:800;padding:8px 16px;border-radius:100px;backdrop-filter:blur(4px)}
.lb-nav{position:absolute;top:50%;transform:translateY(-50%);width:50px;height:50px;border-radius:50%;background:rgba(255,255,255,.2);color:#fff;font-size:1.5rem;cursor:none;display:flex;align-items:center;justify-content:center;transition:all .3s;border:none}
.lb-nav:hover{background:var(--coral);transform:translateY(-50%) scale(1.1)}
.lb-p{left:20px}
.lb-n{right:20px}

/* TOAST */
.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%);padding:14px 24px;border-radius:100px;font-size:.9rem;font-weight:800;z-index:9999;display:flex;align-items:center;gap:8px;box-shadow:0 12px 32px rgba(0,0,0,.15);animation:fadeUp .4s var(--easing)}
.t-teal{background:var(--teal-l);border:1px solid rgba(29,158,117,.3);color:var(--teal)}
.t-pink{background:var(--coral-l);border:1px solid rgba(255,107,91,.3);color:var(--coral)}
.t-gold{background:#FFF9E6;border:1px solid #FFEDAD;color:#D49D00}

@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:1050px){.r-panel{display:none}}
@media(max-width:700px){.l-sidebar{display:none}.root{padding:8px;gap:8px}.mc-body{padding:20px}}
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
      <a href="my_vaults.php"               class="ls-icon" data-t="My Vaults">🛡️<span class="ls-lbl">My Vaults</span></a>
      <a href="feeds.php"                   class="ls-icon on" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
      <div class="ls-div"></div>
      <span class="ls-section">Social</span>
      <a href="friends.php"                 class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
      <a href="messages.php"                class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span></a>
      <a href="notifications.php"           class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span></a>
      <a href="group_chat.php"              class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
      <div class="ls-div"></div>
      <span class="ls-section">Account</span>
      <a href="../profile.php"              class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
      <a href="../../logout.php"            class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
    </nav>
    <div class="ls-bottom">
      <a href="../profile.php" class="ls-selfav-wrap">
        <div class="ls-selfav" style="background:<?= $my_brd ?>;padding:2.5px">
          <div class="ls-selfav-inner">
            <?php if(!empty($me['avatar_path'])): ?><img src="../../<?= htmlspecialchars($me['avatar_path']) ?>" alt=""><?php else: ?><?= ini($username) ?><?php endif; ?>
          </div>
        </div>
        <div class="ls-selfinfo">
          <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
          <span class="ls-selfrole">My Profile</span>
        </div>
      </a>
    </div>
  </aside>

  <div class="main-card">
    <div class="mc-top">
      <a href="javascript:history.back()" class="back-btn" title="Back">←</a>
      <div class="mc-title">🔓 <?= htmlspecialchars($vault['title']) ?></div>
      <div class="mc-spacer"></div>
      <a href="../dashboard.php" class="back-btn" style="border:none;background:transparent;font-size:1.2rem" title="Home">🏠</a>
    </div>

    <div class="mc-body">
      <div class="hero-head">
        <div>
          <div class="hero-title"><?= htmlspecialchars($vault['title']) ?></div>
          <div class="hero-badges">
            <span class="badge b-mood" style="background:<?= htmlspecialchars($cap_theme['color']) ?>22;color:<?= htmlspecialchars($cap_theme['color']) ?>"><?= $mico ?> <?= htmlspecialchars($vault['mood']) ?></span>
            <span class="badge b-stat">📅 Unlocked <?= date('M j, Y', strtotime($vault['unlock_date'])) ?></span>
            <span class="badge b-stat">👁️ <?= ucfirst($vault['visibility']) ?></span>
          </div>
        </div>
      </div>

      <?php if (!empty($vault['cover_path'])): ?>
        <img class="hero-cover" src="../../<?= htmlspecialchars($vault['cover_path']) ?>" alt="cover">
      <?php else: ?>
        <div class="hero-ph" style="background:<?= $cap_theme['gradient'] ?>;color:<?= $cap_theme['text'] ?>"><?= $mico ?></div>
      <?php endif; ?>

      <?php if (!empty($vault['story'])): ?>
      <div class="story-box">
        <div class="story-text"><?= nl2br(htmlspecialchars($vault['story'])) ?></div>
      </div>
      <?php endif; ?>

      <?php if ($images): $ic=count($images); ?>
      <div class="sec-title">🖼️ Gallery (<?= $ic ?>)</div>
      <?php $gc=$ic===1?'g1':($ic===2?'g2':($ic===3?'g3':'g4p')); ?>
      <div class="gal <?= $gc ?>">
        <?php foreach ($images as $gi=>$img):
          if($gi>=4) break;
          $cls=$ic===1?'g1i':($ic===2?'g2i':($ic===3?($gi===0?'g3m':'g3s'):'g4i'));
          $isLast=$gi===3&&$ic>4;
        ?>
        <div class="gi <?= $cls ?>" onclick="openLb(<?= $gi ?>)">
          <img src="../../<?= htmlspecialchars($img['file_path']) ?>" alt="" loading="lazy">
          <?php if($isLast): ?><div class="gi-more">+<?= $ic-4 ?></div><?php else: ?><div class="gi-hover">🔍</div><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if ($others): ?>
      <div class="sec-title">📎 Attachments (<?= count($others) ?>)</div>
      <div class="attach-list">
        <?php foreach ($others as $f): $ext=strtoupper(pathinfo($f['file_name'],PATHINFO_EXTENSION)); $ico=in_array($ext,['PDF'])?'📄':(in_array($ext,['MP4','MOV','WEBM'])?'🎬':(in_array($ext,['MP3','WAV','OGG'])?'🎵':'📄')); ?>
        <a href="../../<?= htmlspecialchars($f['file_path']) ?>" class="attach" target="_blank" rel="noopener">
          <div class="att-ico"><?= $ico ?></div>
          <div class="att-info"><span class="att-name"><?= htmlspecialchars($f['file_name']) ?></span><span class="att-type"><?= $ext ?> file</span></div>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="comment-sec" id="comments">
        <div class="sec-title">💬 Comments (<span id="cntMain"><?= $comment_count ?></span>)</div>
        <div class="co-list" id="coList"><div class="co-empty">Loading comments…</div></div>
        <div class="ci-wrap">
          <textarea class="ci" id="ci" placeholder="Write a comment…" rows="1" oninput="this.style.height='auto';this.style.height=Math.min(this.scrollHeight,120)+'px'"></textarea>
          <button class="ci-send" id="ciSend" onclick="postComment()" disabled>Post</button>
        </div>
      </div>
    </div>
  </div>

  <div class="r-panel">
    <div class="rp-inner">
      <div class="rp-header">Vault Details</div>

      <div class="rp-acts">
        <?php if (!$is_owner): ?>
          <button class="rp-btn <?= $viewer_liked?'on-like':'' ?>" id="likeBtn" onclick="toggleLike()">
            <span id="likeIco"><?= $viewer_liked?'❤️':'🤍' ?></span> <span id="likeCnt"><?= $like_count ?></span>
          </button>
          <button class="rp-btn <?= $viewer_saved?'on-save':'' ?>" id="saveBtn" onclick="toggleSave()">
            <span id="saveLabel"><?= $viewer_saved?'🔖 Saved':'🔖 Save' ?></span>
          </button>
        <?php else: ?>
          <button class="rp-btn on-like" style="cursor:default">❤️ <?= $like_count ?> Likes</button>
        <?php endif; ?>
      </div>

      <div class="rp-card">
        <div class="rp-row"><div class="rp-ico">🔓</div><div><div class="rp-lbl">Unlocked On</div><div class="rp-val"><?= date('M j, Y',strtotime($vault['unlock_date'])) ?></div></div></div>
        <div class="rp-row"><div class="rp-ico">📅</div><div><div class="rp-lbl">Sealed On</div><div class="rp-val"><?= date('M j, Y',strtotime($vault['created_at'])) ?></div></div></div>
        <div class="rp-row"><div class="rp-ico"><?= ['private'=>'🔒','public'=>'🌍','friends'=>'👥'][$vault['visibility']]??'🔒' ?></div><div><div class="rp-lbl">Visibility</div><div class="rp-val"><?= ucfirst($vault['visibility']) ?></div></div></div>
        <?php if (!empty($vault['target_lat']) && $vault['target_lat']!=0): ?>
        <div class="rp-row"><div class="rp-ico">📍</div><div><div class="rp-lbl">Location</div><div class="rp-val"><a href="map.php" style="color:rgba(255,255,255,.8)">View on Map →</a></div></div></div>
        <?php endif; ?>
      </div>

      <div class="rp-owner">
        <div class="oc-lbl"><?= $is_owner ? 'Your Vault' : 'Memory By' ?></div>
        <a href="<?= $is_owner?'../profile.php':'user_profile.php?id='.$vault['owner_id'] ?>" class="oc-av-wrap">
          <div class="oc-av-wrap" style="background:<?= $owner_brd ?>;padding:3px;margin:0 auto 10px">
            <div class="oc-av-inner">
              <?php if(!empty($vault['owner_avatar'])): ?>
                <img src="../../<?= htmlspecialchars($vault['owner_avatar']) ?>" alt="">
              <?php else: ?>
                <?= strtoupper(substr($vault['owner_name'],0,2)) ?>
              <?php endif; ?>
            </div>
          </div>
        </a>
        <a href="<?= $is_owner?'../profile.php':'user_profile.php?id='.$vault['owner_id'] ?>" class="oc-name">@<?= htmlspecialchars($vault['owner_name']) ?></a>
        <?php if (!empty($vault['equipped_title'])): ?><div class="oc-title">✨ <?= htmlspecialchars($vault['equipped_title']) ?></div><?php endif; ?>
        <?php if (!$is_owner): ?>
          <a href="messages.php?friend_id=<?= $vault['owner_id'] ?>" class="oc-btn">💬 Message</a>
        <?php else: ?>
          <a href="my_vaults.php" class="oc-btn">🛡️ Manage My Vaults</a>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<div class="lb" id="lb">
  <button class="lb-x" onclick="closeLb()">✕</button>
  <button class="lb-nav lb-p" id="lbP" onclick="lbNav(-1)">‹</button>
  <img class="lb-img" id="lbImg" src="" alt="">
  <button class="lb-nav lb-n" id="lbN" onclick="lbNav(1)">›</button>
  <div class="lb-ctr" id="lbCtr"></div>
</div>

<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px';});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.gi,.attach').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px';});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px';});
});

const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

async function toggleLike(){
  const fd=new FormData();fd.append('vault_id','<?= $vid ?>');
  const r=await fetch('feeds.php?ajax=toggle_like',{method:'POST',body:fd});
  const d=await r.json();if(d.error)return;
  const btn=document.getElementById('likeBtn');
  btn.classList.toggle('on-like',d.liked);
  document.getElementById('likeIco').textContent=d.liked?'❤️':'🤍';
  document.getElementById('likeCnt').textContent=d.count;
  showToast(d.liked?'❤️ Liked!':'💔 Unliked','pink');
}

async function toggleSave(){
  const fd=new FormData();fd.append('vault_id','<?= $vid ?>');
  const r=await fetch('feeds.php?ajax=toggle_save',{method:'POST',body:fd});
  const d=await r.json();if(d.error)return;
  const btn=document.getElementById('saveBtn');
  btn.classList.toggle('on-save',d.saved);
  document.getElementById('saveLabel').textContent=d.saved?'🔖 Saved':'🔖 Save';
  showToast(d.saved?'🔖 Saved to collection!':'🔖 Removed','gold');
}

document.addEventListener("DOMContentLoaded", async () => {
  const r=await fetch(`feeds.php?ajax=get_comments&vault_id=<?= $vid ?>`);
  renderComments(await r.json());
});

function renderComments(cs){
  const el=document.getElementById('coList');
  document.getElementById('cntMain').textContent=cs.length;
  if(!cs.length){el.innerHTML='<div class="co-empty">No comments yet. Be the first!</div>';return;}
  el.innerHTML=cs.map(c=>`
    <div class="co-item" id="ci-${c.id}">
      <div class="co-av">${c.username.substring(0,2).toUpperCase()}</div>
      <div class="co-bub">
        <div class="co-name">@${c.username}</div>
        <div class="co-text">${c.comment.replace(/</g,'&lt;').replace(/\n/g,'<br>')}</div>
        <div class="co-foot">
          <span class="co-time">${c.created_at}</span>
          ${c.username==='<?= $username ?>'?`<button class="co-del" onclick="delComment(${c.id})">Delete</button>`:''}
        </div>
      </div>
    </div>
  `).join('');
}

const ciEl=document.getElementById('ci');
ciEl.addEventListener('input',()=>{document.getElementById('ciSend').disabled=!ciEl.value.trim();});
ciEl.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(ciEl.value.trim())postComment();}});

async function postComment(){
  const text=ciEl.value.trim();if(!text)return;
  document.getElementById('ciSend').disabled=true;
  const fd=new FormData();fd.append('vault_id','<?= $vid ?>');fd.append('comment',text);
  const r=await fetch('feeds.php?ajax=post_comment',{method:'POST',body:fd});
  const d=await r.json();
  if(d.success){
    ciEl.value='';ciEl.style.height='auto';
    const r2=await fetch(`feeds.php?ajax=get_comments&vault_id=<?= $vid ?>`);
    renderComments(await r2.json());
    showToast('💬 Comment posted!','teal');
  }
  document.getElementById('ciSend').disabled=false;
}

async function delComment(id){
  if(!confirm('Delete this comment?'))return;
  const fd=new FormData();fd.append('comment_id',id);
  await fetch('feeds.php?ajax=delete_comment',{method:'POST',body:fd});
  document.getElementById('ci-'+id)?.remove();
  const r2=await fetch(`feeds.php?ajax=get_comments&vault_id=<?= $vid ?>`);
  renderComments(await r2.json());
}

const imgs=<?= $imgs_js ?>;
let lbIdx=0;
function openLb(i){if(!imgs.length)return;lbIdx=i;updLb();document.getElementById('lb').classList.add('open');}
function closeLb(){document.getElementById('lb').classList.remove('open');}
function updLb(){document.getElementById('lbImg').src=imgs[lbIdx];document.getElementById('lbCtr').textContent=`${lbIdx+1} / ${imgs.length}`;document.getElementById('lbP').style.display=lbIdx>0?'':'none';document.getElementById('lbN').style.display=lbIdx<imgs.length-1?'':'none';}
function lbNav(d){lbIdx=Math.max(0,Math.min(imgs.length-1,lbIdx+d));updLb();}
document.getElementById('lb').addEventListener('click',e=>{if(e.target===e.currentTarget)closeLb();});
document.addEventListener('keydown',e=>{
  if(e.key==='Escape') closeLb();
  if(e.key==='ArrowLeft') lbNav(-1);
  if(e.key==='ArrowRight') lbNav(1);
});

function showToast(msg,type='teal'){
  const old=document.querySelector('.toast');if(old){old.remove();}
  const t=document.createElement('div');t.className='toast t-'+type;t.textContent=msg;
  document.body.appendChild(t);
  setTimeout(()=>{t.style.opacity='0';t.style.transform='translateX(-50%) translateY(10px)';setTimeout(()=>t.remove(),400);},2800);
}
</script>
</body>
</html>