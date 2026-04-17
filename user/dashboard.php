<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
require '../includes/db.php';
require_once 'core/streak_logic.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

$u = $pdo->prepare("SELECT * FROM users WHERE id=?");
$u->execute([$uid]); $user = $u->fetch();

$vs = $pdo->prepare("SELECT v.*, (SELECT COUNT(*) FROM vault_files WHERE vault_id=v.id) AS fc FROM vaults v WHERE v.user_id=? AND v.is_archived=0 AND v.status IN ('sealed','opened') ORDER BY v.created_at DESC LIMIT 6");
$vs->execute([$uid]); $my_vaults = $vs->fetchAll();

$nv = $pdo->prepare("SELECT * FROM vaults WHERE user_id=? AND is_archived=0 AND status='sealed' AND unlock_date > NOW() ORDER BY unlock_date ASC LIMIT 1");
$nv->execute([$uid]); $next_vault = $nv->fetch();

// Fetch friends including equipped_border for avatar ring display
$fs = $pdo->prepare("SELECT u.id,u.username,u.avatar_path,u.streak_count,u.equipped_border FROM friendships f JOIN users u ON (CASE WHEN f.user_id=? THEN f.friend_id ELSE f.user_id END)=u.id WHERE (f.user_id=? OR f.friend_id=?) AND f.status='accepted' ORDER BY u.streak_count DESC LIMIT 10");
$fs->execute([$uid,$uid,$uid]); $friends = $fs->fetchAll();

$bc=$pdo->prepare("SELECT COUNT(*) FROM achievements WHERE user_id=?");$bc->execute([$uid]);$badge_count=(int)$bc->fetchColumn();
$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$uid]);$notif_count=(int)$nc->fetchColumn();
$mc=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc->execute([$uid]);$msg_count=(int)$mc->fetchColumn();
$lc=$pdo->prepare("SELECT COALESCE(SUM(likes),0) FROM (SELECT (SELECT COUNT(*) FROM vault_likes WHERE vault_id=v.id) AS likes FROM vaults v WHERE v.user_id=?) t");$lc->execute([$uid]);$total_likes=(int)$lc->fetchColumn();
$cc=$pdo->prepare("SELECT COUNT(*) FROM vault_comments vc JOIN vaults v ON vc.vault_id=v.id WHERE v.user_id=?");$cc->execute([$uid]);$total_comments=(int)$cc->fetchColumn();

$ns=$pdo->prepare("SELECT n.*,u.username AS aname FROM notifications n LEFT JOIN users u ON n.actor_id=u.id WHERE n.user_id=? ORDER BY n.created_at DESC LIMIT 6");
$ns->execute([$uid]);$recent_notifs=$ns->fetchAll();

$friend_count=count($friends);
$vc_stmt=$pdo->prepare("SELECT COUNT(*) FROM vaults WHERE user_id=? AND is_archived=0");$vc_stmt->execute([$uid]);$vault_count=(int)$vc_stmt->fetchColumn();
$mood_ico=['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mood_bg=['Happy'=>'#FFF4E0','Sad'=>'#EAF4FF','Excited'=>'#FFE8E4','Nostalgic'=>'#F0EBFF','Hopeful'=>'#E1F5EE','Angry'=>'#FFE8E4'];
$border_css=['border-none'=>'linear-gradient(135deg,#FF6B5B,#FF9A8B)','border-gold'=>'linear-gradient(135deg,#FFD700,#FFA500)','border-teal'=>'linear-gradient(135deg,#00E5B0,#00B4D8)','border-pink'=>'linear-gradient(135deg,#FF1493,#FF69B4)','border-purple'=>'linear-gradient(135deg,#8B00FF,#9B59B6)','border-rainbow'=>'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)','border-fire'=>'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)'];

function ai(string $n):string{return strtoupper(substr($n,0,2));}
function tg():string{$h=(int)date('G');return $h<12?'Good morning':($h<17?'Good afternoon':'Good evening');}
function ta(string $dt):string{$d=time()-strtotime($dt);if($d<60)return 'just now';if($d<3600)return floor($d/60).'m ago';if($d<86400)return floor($d/3600).'h ago';return floor($d/86400).'d ago';}
function ni(string $m):string{if(str_contains($m,'friend'))return '👥';if(str_contains($m,'vault'))return '📤';if(str_contains($m,'Ping'))return '⚡';if(str_contains($m,'upgraded'))return '⭐';return '🔔';}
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard — TimeVaulth</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<style>
:root{
  --coral:#FF6B5B;
  --coral-l:#FFE8E4;
  --coral-d:#E8503F;
  --peach:#FFF0ED;
  --white:#FFFFFF;
  --card:#FFFFFF;
  --surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07);
  --txt:#222;
  --txt2:#777;
  --txt3:#BDBDBD;
  --teal:#1D9E75;
  --teal-l:#E0F5EE;
  --gold:#F5A623;
  --easing:cubic-bezier(.25,1,.5,1);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none}

/* ── CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .1s var(--easing),top .1s var(--easing),width .2s,height .2s,opacity .2s;opacity:.45}
body:has(a:hover) #cur-dot,body:has(button:hover) #cur-dot{width:14px;height:14px}

/* ROOT LAYOUT */
.root{display:flex;height:100vh;overflow:hidden;padding:16px;gap:12px}

/* COL 1 — LEFT SIDEBAR */
.l-sidebar{
  width:72px;min-width:72px;
  display:flex;flex-direction:column;align-items:center;
  gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;
  transition:width .35s var(--easing),min-width .35s var(--easing);
}
.l-sidebar.wide{width:200px;min-width:200px}
.ls-top{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--bdr);flex-shrink:0;min-height:58px}
.ls-brand{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing);flex:1}
.l-sidebar.wide .ls-brand{opacity:1;max-width:120px}
.ls-hamburger{width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:transparent;border:none;color:var(--txt2);font-size:1rem;cursor:none;transition:all .25s var(--easing)}
.ls-hamburger:hover{background:var(--coral-l);color:var(--coral)}
.ls-mail{width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:transparent;border:none;color:var(--txt2);font-size:1rem;cursor:none;transition:all .25s var(--easing);text-decoration:none;position:relative;margin-left:auto}
.ls-mail:hover{background:var(--coral-l);color:var(--coral)}
.ls-mail .mbadge{position:absolute;top:5px;right:5px;width:8px;height:8px;background:var(--coral);border-radius:50%;border:2px solid var(--peach)}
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
.ls-bottom{padding:.75rem .5rem;border-top:1px solid var(--bdr);flex-shrink:0}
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

/* COL 2 — MAIN WHITE CARD */
.main-card{
  flex:1;min-width:0;background:var(--white);border-radius:28px;
  box-shadow:0 12px 48px rgba(255,107,91,.08);display:flex;flex-direction:column;overflow:hidden;
}
.mc-top{display:flex;align-items:center;gap:12px;padding:18px 24px 14px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04);}
.mc-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt);white-space:nowrap}
.mc-search{flex:1;max-width:340px;position:relative}
.mc-search-ico{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);font-size:.82rem;pointer-events:none;color:var(--txt3)}
.mc-search input{width:100%;padding:.48rem 1rem .48rem 2.2rem;background:var(--surf);border:1.5px solid transparent;border-radius:100px;font-family:'Nunito',sans-serif;font-size:.81rem;outline:none;color:var(--txt);transition:all .3s var(--easing);}
.mc-search input::placeholder{color:var(--txt3)}
.mc-search input:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 4px rgba(255,107,91,.1)}
.mc-spacer{flex:1}
.mc-plus{width:36px;height:36px;border-radius:50%;background:var(--txt);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1rem;text-decoration:none;transition:all .3s var(--easing);cursor:none;flex-shrink:0;box-shadow:0 4px 12px rgba(0,0,0,.2);}
.mc-plus:hover{background:var(--coral);transform:rotate(90deg) scale(1.1);box-shadow:0 6px 20px rgba(255,107,91,.4)}
.bell-wrap{position:relative;flex-shrink:0}
.mc-bell{width:36px;height:36px;border-radius:12px;background:var(--surf);border:none;display:flex;align-items:center;justify-content:center;font-size:.88rem;cursor:none;transition:all .3s var(--easing);color:var(--txt2);position:relative}
.mc-bell:hover,.mc-bell.open{background:var(--coral-l);color:var(--coral)}
.bell-dot{position:absolute;top:6px;right:6px;min-width:15px;height:15px;background:var(--coral);border-radius:100px;font-size:.48rem;font-weight:900;color:#fff;padding:0 3px;display:flex;align-items:center;justify-content:center;border:2px solid var(--white)}
.nd{position:absolute;top:calc(100% + 8px);right:0;width:300px;background:var(--white);border-radius:20px;box-shadow:0 20px 60px rgba(0,0,0,.14);z-index:500;display:none;overflow:hidden;border:1px solid var(--bdr)}
.nd.open{display:block;animation:popIn .22s var(--easing)}
@keyframes popIn{from{opacity:0;transform:translateY(-8px) scale(.97)}to{opacity:1;transform:none}}
.nd-h{display:flex;align-items:center;justify-content:space-between;padding:.8rem 1rem;border-bottom:1px solid var(--bdr)}
.nd-ht{font-family:'Sora',sans-serif;font-size:.8rem;font-weight:800}
.nd-mark{font-size:.7rem;font-weight:700;color:var(--coral);text-decoration:none;cursor:none}
.nd-mark:hover{opacity:.7}
.nd-list{max-height:240px;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.nd-item{display:flex;align-items:flex-start;gap:.65rem;padding:.65rem 1rem;border-bottom:1px solid rgba(0,0,0,.03);transition:background .2s}
.nd-item:hover{background:var(--surf)}
.nd-item.unr{background:#FFF9F8}
.nd-ico{width:32px;height:32px;border-radius:10px;background:var(--coral-l);display:flex;align-items:center;justify-content:center;font-size:.88rem;flex-shrink:0}
.nd-msg{flex:1;font-size:.74rem;font-weight:600;color:var(--txt);line-height:1.4}
.nd-t{font-size:.6rem;color:var(--txt3);margin-top:.1rem;display:block}
.nd-u{width:7px;height:7px;border-radius:50%;background:var(--coral);flex-shrink:0;margin-top:5px}
.nd-empty{padding:1.5rem;text-align:center;font-size:.76rem;color:var(--txt3)}
.nd-foot{padding:.65rem 1rem;text-align:center;border-top:1px solid var(--bdr)}
.nd-foot a{font-size:.74rem;font-weight:700;color:var(--coral);text-decoration:none}
.nd-foot a:hover{opacity:.7}
.mc-user{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s var(--easing)}
.mc-user:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;}
.mc-uav-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden}
.mc-uav-inner img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}
.mc-body{flex:1;overflow-y:auto;padding:20px 24px 24px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* FRIENDS ROW */
.sec-head{display:flex;align-items:baseline;gap:1rem;margin-bottom:12px}
.sec-title{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:800;color:var(--txt)}
.sec-tabs{display:flex;gap:0;margin-left:4px}
.stab{font-size:.77rem;font-weight:700;color:var(--txt3);text-decoration:none;padding:.1rem .6rem;border-radius:100px;transition:all .25s var(--easing);cursor:none;background:transparent;border:none;font-family:'Nunito',sans-serif}
.stab:hover{color:var(--coral)}
.stab.on{color:var(--coral);font-weight:800}
.sec-link{margin-left:auto;font-size:.73rem;font-weight:700;color:var(--coral);text-decoration:none}
.sec-link:hover{opacity:.7}
.friends-row{display:flex;gap:16px;overflow-x:auto;padding-bottom:6px;margin-bottom:22px;scrollbar-width:none}
.friends-row::-webkit-scrollbar{display:none}
.fr-item{display:flex;flex-direction:column;align-items:center;gap:6px;flex-shrink:0;text-decoration:none;cursor:none}
.fr-av-wrap{position:relative}
.fr-av{
  width:58px;height:58px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  overflow:hidden;
  box-shadow:0 4px 14px rgba(255,107,91,.2);
  transition:transform .3s var(--easing),box-shadow .3s var(--easing);
}
.fr-av-inner{width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.9rem;color:#fff;overflow:hidden}
.fr-av-inner img{width:100%;height:100%;object-fit:cover}
.fr-item:hover .fr-av{transform:translateY(-4px);box-shadow:0 10px 24px rgba(255,107,91,.3)}
.fr-online{position:absolute;bottom:2px;right:2px;width:13px;height:13px;border-radius:50%;background:var(--teal);border:2.5px solid var(--white)}
.fr-name{font-size:.67rem;font-weight:700;color:var(--txt2);text-align:center;max-width:62px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.fr-add-av{width:58px;height:58px;border-radius:50%;background:var(--surf);border:2px dashed var(--bdr);display:flex;align-items:center;justify-content:center;font-size:1.2rem;transition:all .3s var(--easing)}
.fr-item:hover .fr-add-av{background:var(--coral-l);border-color:var(--coral)}

/* VAULTS GRID */
.vault-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px}
.vc{background:var(--white);border-radius:22px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.06);border:1.5px solid var(--bdr);transition:all .3s var(--easing);text-decoration:none;display:block;position:relative;}
.vc:hover{transform:translateY(-6px);box-shadow:0 16px 40px rgba(255,107,91,.16);border-color:rgba(255,107,91,.25)}
.vc-cover{width:100%;height:130px;object-fit:cover;display:block}
.vc-ph{width:100%;height:110px;display:flex;align-items:center;justify-content:center;font-size:2.2rem}
.ph1{background:linear-gradient(135deg,#FFE8D6,#FFCBB8)}
.ph2{background:linear-gradient(135deg,#D6F0E0,#A8DFB8)}
.ph3{background:linear-gradient(135deg,#FFF3CC,#FFE080)}
.ph4{background:linear-gradient(135deg,#E8DFFF,#C8B8FF)}
.vc-new{position:absolute;top:10px;left:10px;background:var(--coral);color:#fff;font-size:.6rem;font-weight:900;padding:.2rem .55rem;border-radius:100px;letter-spacing:.05em}
.vc-body{padding:.85rem 1rem}
.vc-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:.3rem}
.vc-mood{font-size:.6rem;font-weight:800;padding:.16rem .52rem;border-radius:100px;background:var(--coral-l);color:var(--coral)}
.vc-st{font-size:.6rem;font-weight:800;padding:.16rem .52rem;border-radius:100px}
.vc-open{background:var(--teal-l);color:var(--teal)}
.vc-sealed{background:var(--surf);color:var(--txt3)}
.vc-title{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:700;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.2rem}
.vc-date{font-size:.66rem;color:var(--txt3);font-weight:600}
.vc-likes{display:flex;align-items:center;gap:.65rem;margin-top:.45rem;padding-top:.45rem;border-top:1px solid rgba(0,0,0,.04)}
.vc-stat{display:flex;align-items:center;gap:.22rem;font-size:.65rem;font-weight:700;color:var(--txt3)}
.empty-g{grid-column:1/-1;text-align:center;padding:2.5rem;color:var(--txt3)}
.empty-g span{font-size:2.8rem;display:block;margin-bottom:.6rem}
.empty-g h3{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:700;color:var(--txt2);margin-bottom:.3rem}
.empty-btn{display:inline-flex;align-items:center;gap:.3rem;margin-top:.8rem;padding:.48rem 1.1rem;background:var(--coral);border-radius:100px;color:#fff;font-size:.76rem;font-weight:800;text-decoration:none;transition:all .3s var(--easing)}
.empty-btn:hover{background:var(--coral-d);transform:translateY(-2px)}

/* COL 3 — RIGHT HERO PANEL */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12) 0%,transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08) 0%,transparent 50%);pointer-events:none;z-index:0;}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%}
.rp-tabs{display:flex;align-items:center;gap:6px;padding:16px 16px 0;flex-shrink:0}
.rp-tab{flex:1;padding:.45rem .4rem;border-radius:100px;font-size:.75rem;font-weight:800;text-align:center;cursor:none;border:none;font-family:'Nunito',sans-serif;transition:all .3s var(--easing);}
.rp-tab.on{background:#fff;color:var(--coral);box-shadow:0 4px 14px rgba(0,0,0,.12)}
.rp-tab.off{background:rgba(255,255,255,.2);color:rgba(255,255,255,.8)}
.rp-tab.off:hover{background:rgba(255,255,255,.3);color:#fff}
.rp-img-wrap{flex:1;position:relative;margin:14px 16px 0;border-radius:22px;overflow:hidden;min-height:180px}
.rp-img{width:100%;height:100%;object-fit:cover;display:block}
.rp-img-ph{width:100%;height:100%;background:linear-gradient(145deg,rgba(255,255,255,.25),rgba(255,255,255,.05));display:flex;align-items:center;justify-content:center;font-size:5rem}
.rp-overlay{position:absolute;inset:0;background:linear-gradient(to top,rgba(15,5,0,.8) 0%,rgba(15,5,0,.15) 55%,transparent 100%);display:flex;flex-direction:column;justify-content:flex-end;padding:1.1rem}
.rp-mood-pill{display:inline-flex;align-items:center;gap:.28rem;font-size:.6rem;font-weight:800;padding:.18rem .58rem;border-radius:100px;background:rgba(255,255,255,.2);color:#fff;backdrop-filter:blur(6px);margin-bottom:.4rem;width:fit-content;border:1px solid rgba(255,255,255,.25)}
.rp-vault-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;line-height:1.25;margin-bottom:.12rem}
.rp-vault-date{font-size:.62rem;color:rgba(255,255,255,.7);font-weight:600}
.rp-stats{display:flex;align-items:center;justify-content:space-around;padding:.9rem 1rem;flex-shrink:0}
.rp-stat{display:flex;flex-direction:column;align-items:center;gap:2px}
.rp-stat-ico{font-size:1rem}
.rp-stat-val{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;color:#fff;line-height:1}
.rp-stat-lbl{font-size:.55rem;font-weight:700;color:rgba(255,255,255,.6);text-transform:uppercase;letter-spacing:.06em}
.rp-stat-div{width:1px;height:32px;background:rgba(255,255,255,.18)}
.rp-cd{display:flex;gap:6px;padding:0 16px 10px;flex-shrink:0}
.rp-cd-b{flex:1;background:rgba(255,255,255,.15);border-radius:14px;padding:.55rem .3rem;text-align:center;backdrop-filter:blur(4px);border:1px solid rgba(255,255,255,.2)}
.rp-cd-n{font-family:'Sora',sans-serif;font-size:1.3rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-cd-l{font-size:.48rem;font-weight:800;color:rgba(255,255,255,.65);letter-spacing:.08em;text-transform:uppercase;display:block;margin-top:.1rem}
.rp-btns{display:flex;flex-direction:column;gap:6px;padding:0 16px 16px;flex-shrink:0}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.38rem;padding:.65rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.8rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none;}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 16px rgba(0,0,0,.12)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.18)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}
.rp-nonext{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2rem 1.5rem;text-align:center}
.rp-nonext-ico{font-size:3.5rem;margin-bottom:.8rem}
.rp-nonext-t{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:#fff;margin-bottom:.35rem}
.rp-nonext-s{font-size:.72rem;color:rgba(255,255,255,.7);line-height:1.55;margin-bottom:1rem}

@keyframes fadeUp{from{opacity:0;transform:translateY(22px)}to{opacity:1;transform:translateY(0)}}
.l-sidebar{animation:fadeUp .5s var(--easing) both}
.main-card{animation:fadeUp .5s .08s var(--easing) both}
.r-panel{animation:fadeUp .5s .16s var(--easing) both}
.fr-item{animation:fadeUp .4s var(--easing) both}
.vc{animation:fadeUp .45s var(--easing) both}

@media(max-width:900px){.r-panel{display:none}.root{padding:8px;gap:8px}}
@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot"></div>
<div id="cur-ring"></div>

<div class="root">

<!-- ════ COL 1: LEFT SIDEBAR ════ -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle" title="Expand nav">☰</button>
    <span class="ls-brand">TimeVaulth</span>
  </div>

  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="dashboard.php"               class="ls-icon on" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="utilities/my_vaults.php"     class="ls-icon" data-t="My Vaults">🛡️<span class="ls-lbl">My Vaults</span></a>
    <a href="utilities/vault_form.php"    class="ls-icon" data-t="Seal Vault">➕<span class="ls-lbl">Seal Vault</span></a>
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
    <a href="profile.php"                 class="ls-icon" data-t="Settings">⚙️<span class="ls-lbl">Settings</span></a>
    <a href="../logout.php"               class="ls-icon" data-t="Logout" style="color:var(--coral)">🚪<span class="ls-lbl" style="color:var(--coral)">Logout</span></a>
  </nav>

  <div class="ls-bottom">
    <a href="profile.php" class="ls-selfav-wrap">
      <?php $self_brd = $border_css[$user['equipped_border']??'border-none'] ?? $border_css['border-none']; ?>
      <div class="ls-selfav" style="background:<?= $self_brd ?>;padding:2.5px">
        <div class="ls-selfav-inner">
          <?php if(!empty($user['avatar_path'])): ?><img src="../<?= htmlspecialchars($user['avatar_path']) ?>" alt=""><?php else: ?><?= ai($username) ?><?php endif; ?>
        </div>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole"><?= !empty($user['equipped_title']) ? htmlspecialchars($user['equipped_title']) : 'Memory Keeper' ?></span>
      </div>
    </a>
  </div>
</aside>

<!-- ════ COL 2: MAIN WHITE CARD ════ -->
<div class="main-card">

  <!-- topbar -->
  <div class="mc-top">
    <div class="mc-title">Dashboard</div>
    <form class="mc-search" method="GET" action="utilities/feeds.php">
      <span class="mc-search-ico">🔍</span>
      <input type="text" name="q" placeholder="Search vaults, people…" autocomplete="off">
    </form>
    <div class="mc-spacer"></div>
    <a href="utilities/vault_form.php" class="mc-plus" title="New Vault">＋</a>

    <!-- bell + dropdown -->
    <div class="bell-wrap">
      <button class="mc-bell" id="bellBtn">
        🔔<?php if($notif_count): ?><span class="bell-dot"><?= $notif_count>9?'9+':$notif_count ?></span><?php endif; ?>
      </button>
      <div class="nd" id="nd">
        <div class="nd-h">
          <span class="nd-ht">🔔 Notifications</span>
          <a href="core/notif_logic.php?action=mark_all_read" class="nd-mark">Mark all read</a>
        </div>
        <div class="nd-list">
          <?php if($recent_notifs): foreach($recent_notifs as $n): ?>
          <div class="nd-item <?= !$n['is_read']?'unr':'' ?>">
            <div class="nd-ico"><?= ni($n['message']) ?></div>
            <div style="flex:1;min-width:0">
              <div class="nd-msg"><?php if($n['aname']): ?><strong><?= htmlspecialchars(explode('@',$n['aname'])[0]) ?></strong> <?= htmlspecialchars(preg_replace('/^\S+\s/','',$n['message'])) ?><?php else: ?><?= htmlspecialchars($n['message']) ?><?php endif; ?></div>
              <span class="nd-t"><?= ta($n['created_at']) ?></span>
            </div>
            <?php if(!$n['is_read']): ?><div class="nd-u"></div><?php endif; ?>
          </div>
          <?php endforeach; else: ?><div class="nd-empty">No notifications yet 🎉</div><?php endif; ?>
        </div>
        <div class="nd-foot"><a href="utilities/notifications.php">View all activity →</a></div>
      </div>
    </div>

    <a href="profile.php" class="mc-user">
      <?php $top_brd = $border_css[$user['equipped_border']??'border-none'] ?? $border_css['border-none']; ?>
      <div class="mc-uav" style="background:<?= $top_brd ?>;padding:2px">
        <div class="mc-uav-inner">
          <?php if(!empty($user['avatar_path'])): ?><img src="../<?= htmlspecialchars($user['avatar_path']) ?>" alt=""><?php else: ?><?= ai($username) ?><?php endif; ?>
        </div>
      </div>
      <span class="mc-uname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
    </a>
  </div>

  <!-- scrollable body -->
  <div class="mc-body">

    <!-- greeting + stats pills -->
    <div style="margin-bottom:18px;animation:fadeUp .45s var(--easing) both">
      <div style="font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:800;color:var(--txt)"><?= tg() ?>, <?= htmlspecialchars(explode('@',$username)[0]) ?>! 👋</div>
      <div style="font-size:.78rem;color:var(--txt3);margin-top:.18rem;font-weight:600"><?= $user['streak_count']>0?'🔥 '.$user['streak_count'].'-day streak · '.$vault_count.' vault'.($vault_count!=1?'s':'').' sealed':'Welcome back to TimeVaulth' ?></div>
      <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-top:10px">
        <?php
        $pills=[
          ['🛡️',$vault_count,'Vaults','utilities/my_vaults.php'],
          ['👥',$friend_count,'Friends','utilities/friends.php'],
          ['🏆',$badge_count,'Badges','utilities/achievements.php'],
          ['⭐',number_format($user['total_points']),'Points','utilities/leaderboard.php'],
        ];
        foreach($pills as $p): ?>
        <a href="<?= $p[3] ?>" style="display:inline-flex;align-items:center;gap:.35rem;padding:.3rem .78rem;background:var(--white);border:1.5px solid var(--bdr);border-radius:100px;font-size:.72rem;font-weight:700;color:var(--txt2);text-decoration:none;box-shadow:0 2px 8px rgba(0,0,0,.04);transition:all .3s var(--easing);"
           onmouseenter="this.style.borderColor='var(--coral)';this.style.color='var(--coral)'"
           onmouseleave="this.style.borderColor='var(--bdr)';this.style.color='var(--txt2)'">
          <?= $p[0] ?> <strong style="color:var(--txt)"><?= $p[1] ?></strong> <?= $p[2] ?>
        </a>
        <?php endforeach; ?>
        <?php if($user['streak_count']>0): ?>
        <span style="display:inline-flex;align-items:center;gap:.35rem;padding:.3rem .78rem;background:var(--white);border:1.5px solid var(--bdr);border-radius:100px;font-size:.72rem;font-weight:700;color:var(--txt2);box-shadow:0 2px 8px rgba(0,0,0,.04)">🔥 <strong style="color:var(--txt)"><?= $user['streak_count'] ?>d</strong> Streak</span>
        <?php endif; ?>
      </div>
    </div>

    <!-- FRIENDS ROW -->
    <div class="sec-head" style="animation:fadeUp .45s .06s var(--easing) both">
      <span class="sec-title">Your Network</span>
      <div class="sec-tabs">
        <button class="stab on" onclick="setFTab(this,'all')">Recent</button>
        <button class="stab" onclick="setFTab(this,'streak')">Most Active</button>
      </div>
      <a href="utilities/friends.php" class="sec-link">See all →</a>
    </div>

    <div class="friends-row" style="animation:fadeUp .45s .1s var(--easing) both">
      <!-- My Vault bubble -->
      <a href="utilities/vault_form.php" class="fr-item">
        <div class="fr-av-wrap">
          <div class="fr-av" style="background:<?= $self_brd ?>;padding:2.5px">
            <div class="fr-av-inner">
              <?php if(!empty($user['avatar_path'])): ?><img src="../<?= htmlspecialchars($user['avatar_path']) ?>" alt=""><?php else: ?><?= ai($username) ?><?php endif; ?>
            </div>
          </div>
          <div style="position:absolute;bottom:0;right:0;width:18px;height:18px;border-radius:50%;background:var(--coral);border:2.5px solid #fff;display:flex;align-items:center;justify-content:center;font-size:.65rem;color:#fff;font-weight:900">＋</div>
        </div>
        <span class="fr-name" style="color:var(--coral);font-weight:800">My Vault</span>
      </a>

      <?php foreach($friends as $i=>$f):
        $fbrd = $border_css[$f['equipped_border']??'border-none'] ?? $border_css['border-none'];
      ?>
      <a href="utilities/user_profile.php?id=<?= $f['id'] ?>" class="fr-item" style="animation-delay:<?= .05*$i ?>s" data-streak="<?= $f['streak_count'] ?>">
        <div class="fr-av-wrap">
          <div class="fr-av" style="background:<?= $fbrd ?>;padding:2.5px">
            <div class="fr-av-inner">
              <?php if(!empty($f['avatar_path'])): ?><img src="../<?= htmlspecialchars($f['avatar_path']) ?>" alt=""><?php else: ?><?= ai($f['username']) ?><?php endif; ?>
            </div>
          </div>
          <?php if($f['streak_count']>0): ?><div class="fr-online"></div><?php endif; ?>
        </div>
        <span class="fr-name">@<?= htmlspecialchars(explode('@',$f['username'])[0]) ?></span>
      </a>
      <?php endforeach; ?>
      <?php if(!$friends): ?>
      <a href="utilities/friends.php" class="fr-item">
        <div class="fr-av-wrap"><div class="fr-add-av">➕</div></div>
        <span class="fr-name" style="color:var(--txt3)">Add Friend</span>
      </a>
      <?php endif; ?>
    </div>

    <!-- RECENT VAULTS -->
    <div class="sec-head" style="animation:fadeUp .45s .14s var(--easing) both">
      <span class="sec-title">Recent Vaults</span>
      <div class="sec-tabs">
        <button class="stab on" onclick="setVTab(this,'all')">All</button>
        <button class="stab" onclick="setVTab(this,'open')">Open</button>
        <button class="stab" onclick="setVTab(this,'sealed')">Sealed</button>
      </div>
      <a href="utilities/my_vaults.php" class="sec-link">See all →</a>
    </div>

    <div class="vault-grid" id="vaultGrid">
      <?php if($my_vaults):
        foreach($my_vaults as $i=>$v):
          $open=strtotime($v['unlock_date'])<=time();
          $mico=$mood_ico[$v['mood']]??'💜';
          $mbg=$mood_bg[$v['mood']]??'#FFE8E4';
          $is_new=strtotime($v['created_at'])>strtotime('-3 days');
          $ctheme=capsule_theme($v['capsule_color']??'#FF6B5B',$v['capsule_design']??'default');
      ?>
      <a href="utilities/view_vault.php?id=<?= $v['id'] ?>" class="vc"
         data-status="<?= $open?'open':'sealed' ?>"
         style="animation-delay:<?= .05+$i*.06 ?>s;border-top:3px solid <?= htmlspecialchars($v['capsule_color']??'#FF6B5B') ?>">
        <?php if(!empty($v['cover_path'])): ?>
          <img class="vc-cover" src="../<?= htmlspecialchars($v['cover_path']) ?>" onerror="this.style.display='none'">
        <?php else: ?>
          <div class="vc-ph" style="background:<?= $ctheme['gradient'] ?>;color:<?= $ctheme['text'] ?>;height:110px;display:flex;align-items:center;justify-content:center;font-size:2.2rem"><?= $mico ?></div>
        <?php endif; ?>
        <?php if($is_new): ?><span class="vc-new">New</span><?php endif; ?>
        <div class="vc-body">
          <div class="vc-row">
            <span class="vc-mood"><?= $mico ?> <?= htmlspecialchars($v['mood']) ?></span>
            <span class="vc-st <?= $open?'vc-open':'vc-sealed' ?>"><?= $open?'🔓 Open':'🔒 Sealed' ?></span>
          </div>
          <div class="vc-title"><?= htmlspecialchars($v['title']) ?></div>
          <div class="vc-date">📅 <?= date('M j, Y',strtotime($v['unlock_date'])) ?></div>
          <div class="vc-likes">
            <span class="vc-stat">📎 <?= (int)($v['fc']??0) ?> files</span>
            <span class="vc-stat">📅 <?= date('M j',strtotime($v['created_at'])) ?></span>
          </div>
        </div>
      </a>
      <?php endforeach; else: ?>
      <div class="empty-g">
        <span>🛡️</span>
        <h3>No vaults yet</h3>
        <p style="font-size:.76rem">Seal your first memory and lock it in time.</p>
        <a href="utilities/vault_form.php" class="empty-btn">➕ Seal First Vault</a>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /mc-body -->
</div><!-- /main-card -->

<?php
$nv_panel_style = '';
if($next_vault){
    $nv_theme = capsule_theme($next_vault['capsule_color']??'#FF6B5B',$next_vault['capsule_design']??'default');
    $nv_panel_style = 'style="background:'.htmlspecialchars($nv_theme['gradient']).';transition:background .4s ease"';
}
?>
<!-- ════ COL 3: RIGHT HERO PANEL ════ -->
<div class="r-panel" <?= $nv_panel_style ?>>
  <div class="rp-inner">

    <div class="rp-tabs">
      <button class="rp-tab on" onclick="rpTab(this,0)">Next Unlock</button>
      <button class="rp-tab off" onclick="rpTab(this,1)">My Stats</button>
    </div>

    <?php if($next_vault):
      $diff=max(0,strtotime($next_vault['unlock_date'])-time());
      $days=floor($diff/86400);$hrs=floor(($diff%86400)/3600);
      $mins=floor(($diff%3600)/60);$secs=$diff%60;
      $mico=$mood_ico[$next_vault['mood']]??'💜';
      $nv_theme=capsule_theme($next_vault['capsule_color']??'#FF6B5B',$next_vault['capsule_design']??'default');
    ?>

    <div id="rpTab0" style="display:flex;flex-direction:column;flex:1;min-height:0">
      <div class="rp-img-wrap">
        <?php if(!empty($next_vault['cover_path'])): ?>
          <img class="rp-img" src="../<?= htmlspecialchars($next_vault['cover_path']) ?>" alt="">
        <?php else: ?>
          <div class="rp-img-ph" style="background:<?= $nv_theme['gradient'] ?>;color:<?= $nv_theme['text'] ?>"><?= $mico ?></div>
        <?php endif; ?>
        <div class="rp-overlay">
          <span class="rp-mood-pill"><?= $mico ?> <?= htmlspecialchars($next_vault['mood']) ?></span>
          <div class="rp-vault-title"><?= htmlspecialchars($next_vault['title']) ?></div>
          <div class="rp-vault-date">Unlocks <?= date('M j, Y · g:i A',strtotime($next_vault['unlock_date'])) ?></div>
        </div>
      </div>

      <div class="rp-stats">
        <div class="rp-stat">
          <span class="rp-stat-ico">❤️</span>
          <span class="rp-stat-val"><?= $total_likes ?></span>
          <span class="rp-stat-lbl">Likes</span>
        </div>
        <div class="rp-stat-div"></div>
        <div class="rp-stat">
          <span class="rp-stat-ico">💬</span>
          <span class="rp-stat-val"><?= $total_comments ?></span>
          <span class="rp-stat-lbl">Comments</span>
        </div>
        <div class="rp-stat-div"></div>
        <div class="rp-stat">
          <span class="rp-stat-ico">🛡️</span>
          <span class="rp-stat-val"><?= $vault_count ?></span>
          <span class="rp-stat-lbl">Vaults</span>
        </div>
      </div>

      <div class="rp-cd" id="cdRow" data-unlock="<?= strtotime($next_vault['unlock_date']) ?>">
        <div class="rp-cd-b"><span class="rp-cd-n" id="cdD"><?= str_pad($days,2,'0',STR_PAD_LEFT) ?></span><span class="rp-cd-l">Days</span></div>
        <div class="rp-cd-b"><span class="rp-cd-n" id="cdH"><?= str_pad($hrs,2,'0',STR_PAD_LEFT) ?></span><span class="rp-cd-l">Hrs</span></div>
        <div class="rp-cd-b"><span class="rp-cd-n" id="cdM"><?= str_pad($mins,2,'0',STR_PAD_LEFT) ?></span><span class="rp-cd-l">Min</span></div>
        <div class="rp-cd-b"><span class="rp-cd-n" id="cdS"><?= str_pad($secs,2,'0',STR_PAD_LEFT) ?></span><span class="rp-cd-l">Sec</span></div>
      </div>

      <div class="rp-btns">
        <a href="utilities/view_vault.php?id=<?= $next_vault['id'] ?>" class="rp-btn solid">🔒 View This Vault</a>
        <a href="utilities/my_vaults.php" class="rp-btn ghost">📂 All My Vaults</a>
      </div>
    </div>

    <div id="rpTab1" style="display:none;flex:1;flex-direction:column;padding:1rem">
      <?php $stat_items=[
        ['⭐','Total Points',number_format($user['total_points'])],
        ['🔥','Day Streak',$user['streak_count'].'d'],
        ['🏆','Badges',$badge_count],
        ['👥','Friends',$friend_count],
        ['❤️','Total Likes',$total_likes],
        ['💬','Comments',$total_comments],
      ]; foreach($stat_items as $i=>$s): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:.65rem .8rem;background:rgba(255,255,255,.15);border-radius:14px;margin-bottom:6px;backdrop-filter:blur(4px);border:1px solid rgba(255,255,255,.2);animation:fadeUp .35s <?= .04*$i ?>s var(--easing) both">
        <span style="font-size:.8rem;font-weight:700;color:rgba(255,255,255,.9)"><?= $s[0] ?> <?= $s[1] ?></span>
        <span style="font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;color:#fff"><?= $s[2] ?></span>
      </div>
      <?php endforeach; ?>
      <a href="utilities/leaderboard.php" class="rp-btn solid" style="margin-top:auto">📊 Leaderboard →</a>
    </div>

    <?php else: ?>
    <div class="rp-nonext">
      <div class="rp-nonext-ico">🎉</div>
      <div class="rp-nonext-t">All vaults are open!</div>
      <div class="rp-nonext-s">No sealed vaults remaining. Create a new memory to start a countdown.</div>
      <a href="utilities/vault_form.php" class="rp-btn solid" style="width:100%">➕ Seal New Vault</a>
    </div>
    <?php endif; ?>

  </div>
</div><!-- /r-panel -->

</div><!-- /root -->

<script>
/* cursor */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{
  mx=e.clientX;my=e.clientY;
  dot.style.left=mx+'px';dot.style.top=my+'px';
});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.vc,.fr-item,.fr-add-av,.ls-icon,.rp-btn,.mc-plus').forEach(el=>{
  el.addEventListener('mouseenter',()=>{ring.style.width='32px';ring.style.height='32px';dot.style.width='12px';dot.style.height='12px'});
  el.addEventListener('mouseleave',()=>{ring.style.width='26px';ring.style.height='26px';dot.style.width='9px';dot.style.height='9px'});
});

/* sidebar */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){lsb.classList.toggle('wide',lsbExp);lsbt.title=lsbExp?'Collapse':'Expand nav';lsbt.textContent=lsbExp?'✕':'☰';}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb();});

/* notification dropdown */
const bellBtn=document.getElementById('bellBtn'),nd=document.getElementById('nd');
bellBtn.addEventListener('click',e=>{e.stopPropagation();nd.classList.toggle('open');bellBtn.classList.toggle('open');});
document.addEventListener('click',()=>{nd.classList.remove('open');bellBtn.classList.remove('open');});
nd.addEventListener('click',e=>e.stopPropagation());

/* right panel tabs */
function rpTab(btn,idx){
  document.querySelectorAll('.rp-tab').forEach((t,i)=>{t.className='rp-tab '+(i===idx?'on':'off');});
  document.getElementById('rpTab0').style.display=idx===0?'flex':'none';
  const t1=document.getElementById('rpTab1');
  if(t1) t1.style.display=idx===1?'flex':'none';
}

/* friends filter */
function setFTab(btn,filter){
  document.querySelectorAll('.sec-tabs .stab').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
  document.querySelectorAll('.friends-row .fr-item[data-streak]').forEach(it=>{
    it.style.display=(filter==='all'||parseInt(it.dataset.streak||0)>0)?'':'none';
  });
}

/* vault filter */
function setVTab(btn,filter){
  document.querySelectorAll('.sec-tabs .stab').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
  document.querySelectorAll('#vaultGrid .vc').forEach(c=>{
    c.style.display=(filter==='all'||c.dataset.status===filter)?'block':'none';
  });
}

/* countdown */
const cdRow=document.getElementById('cdRow');
if(cdRow){
  const unlock=parseInt(cdRow.dataset.unlock)*1000;
  function tick(){
    const diff=Math.max(0,Math.floor((unlock-Date.now())/1000));
    const d=Math.floor(diff/86400),h=Math.floor((diff%86400)/3600),m=Math.floor((diff%3600)/60),s=diff%60;
    const p=n=>String(n).padStart(2,'0');
    document.getElementById('cdD').textContent=p(d);
    document.getElementById('cdH').textContent=p(h);
    document.getElementById('cdM').textContent=p(m);
    document.getElementById('cdS').textContent=p(s);
    if(diff<=0) location.reload();
  }
  tick(); setInterval(tick,1000);
}
</script>
</body>
</html>