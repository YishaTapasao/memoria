<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid        = $_SESSION['user_id'];
$username   = htmlspecialchars($_SESSION['username']);
$pick_mode  = isset($_GET['pick']) && $_GET['pick'] == '1';
$vault_id   = (int)($_GET['vault_id'] ?? 0);
$return_url = 'vault_form.php' . ($vault_id ? '?id='.$vault_id : '');
$cur_lat    = is_numeric($_GET['cur_lat'] ?? '') ? (float)$_GET['cur_lat'] : null;
$cur_lng    = is_numeric($_GET['cur_lng'] ?? '') ? (float)$_GET['cur_lng'] : null;

// Fetch geo-tagged vaults visible to the user
$stmt = $pdo->prepare("
    SELECT v.id, v.title, v.mood, v.story, v.unlock_date, v.cover_path,
           v.target_lat AS lat, v.target_lng AS lng,
           v.visibility, v.user_id AS owner_id,
           u.username AS owner, u.avatar_path AS owner_avatar,
           u.equipped_title, u.equipped_border,
           (v.unlock_date <= NOW()) AS is_open,
           (SELECT COUNT(*) FROM vault_likes    WHERE vault_id=v.id) AS likes,
           (SELECT COUNT(*) FROM vault_comments WHERE vault_id=v.id) AS comments
    FROM vaults v JOIN users u ON v.user_id = u.id
    WHERE v.target_lat IS NOT NULL AND v.target_lat != 0
      AND v.is_archived = 0
      AND (
          v.visibility = 'public'
          OR v.user_id = ?
          OR (v.visibility = 'friends' AND EXISTS (
              SELECT 1 FROM friendships
              WHERE status='accepted'
                AND ((user_id=? AND friend_id=v.user_id) OR (friend_id=? AND user_id=v.user_id))
          ))
      )
    ORDER BY v.unlock_date DESC
");
$stmt->execute([$uid, $uid, $uid]);
$vaults = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_pins = count($vaults);
$open_pins  = count(array_filter($vaults, fn($v) => $v['is_open']));
$my_pins    = count(array_filter($vaults, fn($v) => (int)$v['owner_id'] === $uid));
$sealed_pins= $total_pins - $open_pins;

// Sidebar counts
$nc = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$nc->execute([$uid]); $notif_count = (int)$nc->fetchColumn();
$mc = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");
$mc->execute([$uid]); $msg_count = (int)$mc->fetchColumn();

// User info for sidebar avatar
$su = $pdo->prepare("SELECT avatar_path FROM users WHERE id=?");
$su->execute([$uid]); $me = $su->fetch();

$mood_ico   = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mood_color = ['Happy'=>'#FF6B5B','Sad'=>'#6eb5ff','Excited'=>'#f050b0','Nostalgic'=>'#a882ff','Hopeful'=>'#1D9E75','Angry'=>'#ff4f6a'];
$vaults_json = json_encode(array_values($vaults));

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $pick_mode ? 'Pick Location' : 'Time Map' ?> — Memoria</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
<style>
/* ══════════════════════════════════════
   DESIGN TOKENS
══════════════════════════════════════ */
:root{
  --coral:#FF6B5B; --coral-l:#FFE8E4; --coral-d:#E8503F;
  --peach:#FFF0ED; --white:#FFFFFF; --surf:#F8F8F8;
  --bdr:rgba(0,0,0,.07); --txt:#222; --txt2:#777; --txt3:#BDBDBD;
  --teal:#1D9E75; --teal-l:#E0F5EE;
  --gold:#F5A623;
  --easing:cubic-bezier(.25,1,.5,1);
  /* Map glass panel tokens */
  --glass:rgba(255,255,255,.92);
  --glass-bdr:rgba(255,107,91,.2);
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%;overflow:hidden}
body{font-family:'Nunito',sans-serif;background:var(--peach);color:var(--txt);cursor:none;display:flex}

/* ── CURSOR ── */
#cur-dot{position:fixed;width:9px;height:9px;background:var(--coral);border-radius:50%;pointer-events:none;z-index:9999;transform:translate(-50%,-50%);transition:width .15s,height .15s,background .25s}
#cur-ring{position:fixed;width:26px;height:26px;border:2px solid var(--coral);border-radius:50%;pointer-events:none;z-index:9998;transform:translate(-50%,-50%);transition:left .08s var(--easing),top .08s var(--easing),width .2s,height .2s,border-color .25s,opacity .2s;opacity:.45}
/* Pick mode cursor */
#cur-dot.pick{background:#f050b0;width:13px;height:13px}
#cur-ring.pick{border-color:#f050b0;width:34px;height:34px;opacity:.7}

/* ════════════════════════════════
   LEFT SIDEBAR (exact match)
════════════════════════════════ */
.l-sidebar{
  width:72px;min-width:72px;display:flex;flex-direction:column;align-items:center;
  gap:0;padding:0 0 12px;overflow:hidden;flex-shrink:0;
  transition:width .35s var(--easing),min-width .35s var(--easing);
  z-index:600;
}
.l-sidebar.wide{width:200px;min-width:200px}
.ls-top{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--bdr);flex-shrink:0;min-height:58px;width:100%;background:var(--white)}
.ls-brand{font-family:'Sora',sans-serif;font-size:.85rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing);flex:1}
.l-sidebar.wide .ls-brand{opacity:1;max-width:120px}
.ls-hamburger{width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:transparent;border:none;color:var(--txt2);font-size:1rem;cursor:none;transition:all .25s var(--easing)}
.ls-hamburger:hover{background:var(--coral-l);color:var(--coral)}
.ls-nav{flex:1;overflow-y:auto;overflow-x:hidden;display:flex;flex-direction:column;gap:2px;width:100%;padding:.4rem .5rem;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent;background:var(--white)}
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
.ls-bottom{padding:.75rem .5rem;border-top:1px solid var(--bdr);flex-shrink:0;width:100%;background:var(--white)}
.ls-selfav-wrap{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:14px;text-decoration:none;transition:background .25s var(--easing);overflow:hidden;cursor:none}
.ls-selfav-wrap:hover{background:var(--coral-l)}
.ls-selfav{width:36px;height:36px;min-width:36px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.68rem;color:#fff;overflow:hidden;border:2.5px solid var(--coral-l)}
.ls-selfav img{width:100%;height:100%;object-fit:cover}
.ls-selfinfo{overflow:hidden;opacity:0;max-width:0;transition:opacity .2s .05s,max-width .3s var(--easing)}
.l-sidebar.wide .ls-selfinfo{opacity:1;max-width:130px}
.ls-selfname{font-size:.76rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.ls-selfrole{font-size:.6rem;color:var(--txt3);display:block;white-space:nowrap}

/* ════════════════════════════════
   MAP COLUMN
════════════════════════════════ */
.map-col{flex:1;display:flex;flex-direction:column;min-width:0;height:100vh;overflow:hidden;position:relative}

/* ── TOPBAR ── */
.topbar{
  display:flex;align-items:center;gap:10px;
  padding:0 16px;height:54px;min-height:54px;
  background:var(--white);
  border-bottom:1.5px solid var(--bdr);
  flex-shrink:0;z-index:500;
  box-shadow:0 2px 12px rgba(255,107,91,.06);
}
.tb-title{
  font-family:'Sora',sans-serif;font-size:.95rem;
  font-weight:800;color:var(--txt);white-space:nowrap;
}
.tb-sep{width:1px;height:18px;background:var(--bdr);flex-shrink:0}

/* Stat pills (Level 1) */
.tb-stat{
  display:inline-flex;align-items:center;gap:.28rem;
  padding:.24rem .65rem;border-radius:100px;
  background:var(--surf);border:1.5px solid var(--bdr);
  font-size:.7rem;font-weight:700;color:var(--txt2);
  white-space:nowrap;transition:all .22s var(--easing);cursor:default;
}
.tb-stat:hover{border-color:rgba(255,107,91,.25);color:var(--coral);background:var(--coral-l)}
.tb-stat b{color:var(--txt);font-weight:900}
.tb-stat.mine b{color:var(--coral)}
.tb-stat.open-s b{color:var(--teal)}

.tb-space{flex:1}

/* Topbar action buttons */
.tb-btn{
  display:inline-flex;align-items:center;gap:.28rem;
  padding:.34rem .8rem;border-radius:100px;
  font-size:.74rem;font-weight:700;
  border:1.5px solid var(--bdr);background:var(--surf);
  color:var(--txt2);cursor:none;transition:all .22s var(--easing);
  white-space:nowrap;font-family:'Nunito',sans-serif;
  text-decoration:none;flex-shrink:0;
}
.tb-btn:hover,.tb-btn.on{
  background:var(--coral-l);color:var(--coral);
  border-color:rgba(255,107,91,.3);
}
.tb-btn.primary{
  background:var(--coral);color:#fff;border-color:var(--coral);
  box-shadow:0 4px 12px rgba(255,107,91,.28);
}
.tb-btn.primary:hover{background:var(--coral-d);transform:translateY(-1px)}

/* ── PICK MODE BANNER ── */
.pick-banner{
  display:flex;align-items:center;justify-content:space-between;
  padding:.65rem 1.4rem;
  background:linear-gradient(90deg,var(--coral-l),#FFD9D4);
  border-bottom:2px solid rgba(255,107,91,.25);
  flex-shrink:0;gap:1rem;
}
.pbl{display:flex;align-items:center;gap:.72rem;min-width:0}
.pbl-dot{
  width:11px;height:11px;border-radius:50%;
  background:var(--coral);flex-shrink:0;
  animation:pdot 1.8s ease-in-out infinite;
}
@keyframes pdot{
  0%,100%{box-shadow:0 0 0 0 rgba(255,107,91,.5)}
  60%{box-shadow:0 0 0 9px rgba(255,107,91,0)}
}
.pbl-text{font-size:.8rem;font-weight:700;color:var(--txt);line-height:1.35}
.pbl-text span{color:var(--coral);font-weight:900}
.pbl-coords{font-size:.68rem;color:var(--txt2);margin-top:.1rem;font-weight:600}
.pbr{display:flex;align-items:center;gap:.45rem;flex-shrink:0}
.pb-confirm{
  padding:.42rem 1.1rem;background:var(--coral);border:none;
  border-radius:100px;color:#fff;font-family:'Nunito',sans-serif;
  font-size:.76rem;font-weight:800;cursor:none;
  transition:all .22s var(--easing);
  opacity:.35;pointer-events:none;
  box-shadow:0 4px 14px rgba(255,107,91,.3);
}
.pb-confirm.ready{opacity:1;pointer-events:all}
.pb-confirm.ready:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(255,107,91,.4)}
.pb-cancel{
  padding:.42rem .85rem;background:transparent;
  border:1.5px solid var(--bdr);border-radius:100px;
  color:var(--txt2);font-family:'Nunito',sans-serif;
  font-size:.76rem;font-weight:700;cursor:none;
  transition:all .22s;text-decoration:none;
}
.pb-cancel:hover{color:var(--coral);border-color:rgba(255,107,91,.3);background:var(--coral-l)}

/* ── MAP CONTAINER ── */
.map-container{flex:1;position:relative;min-height:0}
#map{width:100%;height:100%;z-index:1}

/* ══════════════════════════════════════
   MAP OVERLAY PANELS — glass (Level 1)
══════════════════════════════════════ */
.ov{
  position:absolute;z-index:400;
  background:var(--glass);
  backdrop-filter:blur(14px);
  border:1.5px solid var(--glass-bdr);
  border-radius:16px;
  font-family:'Nunito',sans-serif;
  box-shadow:0 4px 20px rgba(255,107,91,.1);
}

/* ── GEO SEARCH — top left (Level 1) ── */
.ov-search{
  top:14px;left:14px;
  display:flex;align-items:center;
  overflow:hidden;border-radius:100px;
  min-width:220px;
}
.ov-search input{
  padding:.45rem .9rem;flex:1;
  background:transparent;border:none;
  color:var(--txt);font-family:'Nunito',sans-serif;
  font-size:.78rem;outline:none;
}
.ov-search input::placeholder{color:var(--txt3)}
.ov-search-btn{
  padding:.45rem .88rem;
  background:var(--coral);border:none;
  border-left:1.5px solid var(--glass-bdr);
  color:#fff;font-size:.72rem;font-weight:800;
  cursor:none;transition:all .2s;
  font-family:'Nunito',sans-serif;white-space:nowrap;
}
.ov-search-btn:hover{background:var(--coral-d)}

/* ── LAYER SWITCHER — top right (Level 1) ── */
.ov-layers{
  top:14px;right:14px;
  display:flex;gap:2px;padding:4px;border-radius:100px;
}
.lyr{
  padding:.3rem .65rem;border-radius:100px;
  font-size:.68rem;font-weight:800;cursor:none;
  border:none;background:transparent;color:var(--txt2);
  transition:all .2s;white-space:nowrap;
  font-family:'Nunito',sans-serif;
}
.lyr:hover{color:var(--coral)}
.lyr.on{background:var(--coral);color:#fff;box-shadow:0 2px 8px rgba(255,107,91,.3)}

/* ── ZOOM + ACTIONS — bottom right (Level 1) ── */
.ov-actions{
  bottom:60px;right:14px;
  display:flex;flex-direction:column;
  gap:2px;padding:5px;border-radius:16px;
  align-items:center;
}
.act{
  width:34px;height:34px;
  display:flex;align-items:center;justify-content:center;
  border-radius:10px;background:transparent;border:none;
  color:var(--txt2);cursor:none;font-size:1rem;font-weight:900;
  transition:all .2s;font-family:'Nunito',sans-serif;
}
.act:hover{background:var(--coral-l);color:var(--coral)}
.act-sep{width:22px;height:1px;background:var(--bdr);margin:1px auto}

/* ── FILTER PILLS — bottom center (Level 1) ── */
.ov-filters{
  bottom:14px;left:50%;transform:translateX(-50%);
  display:flex;align-items:center;gap:2px;padding:4px;
  border-radius:100px;overflow-x:auto;scrollbar-width:none;
  max-width:calc(100% - 260px);white-space:nowrap;
}
.ov-filters::-webkit-scrollbar{display:none}
.fil{
  padding:.28rem .7rem;border-radius:100px;
  font-size:.68rem;font-weight:800;cursor:none;
  border:none;background:transparent;color:var(--txt2);
  transition:all .2s;flex-shrink:0;
  font-family:'Nunito',sans-serif;
}
.fil:hover{color:var(--coral)}
.fil.on{background:var(--coral);color:#fff;box-shadow:0 2px 8px rgba(255,107,91,.3)}

/* ── PIN COUNT — bottom left ── */
.ov-count{
  bottom:14px;left:14px;
  padding:.28rem .8rem;border-radius:100px;
  font-size:.68rem;font-weight:700;color:var(--txt2);
  pointer-events:none;
}
.ov-count b{color:var(--coral);font-weight:900}

/* ══════════════════════════════════════
   VAULT LIST DRAWER (Level 2 panel)
══════════════════════════════════════ */
.vl-drawer{
  position:absolute;top:0;right:0;bottom:0;width:290px;
  background:var(--white);
  border-left:1.5px solid var(--bdr);
  z-index:500;display:flex;flex-direction:column;
  transform:translateX(100%);
  transition:transform .32s var(--easing);
  box-shadow:-8px 0 32px rgba(255,107,91,.1);
}
.vl-drawer.open{transform:translateX(0)}

.vld-head{
  padding:.9rem 1rem;border-bottom:1.5px solid var(--bdr);
  display:flex;align-items:center;justify-content:space-between;
  flex-shrink:0;background:var(--white);
}
.vld-title{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--txt)}
.vld-close{
  width:28px;height:28px;border-radius:10px;
  background:var(--surf);border:1.5px solid var(--bdr);
  color:var(--txt2);cursor:none;font-size:.72rem;
  display:flex;align-items:center;justify-content:center;
  transition:all .2s;
}
.vld-close:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}

/* Drawer stats strip */
.vld-stats{
  display:flex;gap:0;border-bottom:1.5px solid var(--bdr);
  flex-shrink:0;
}
.vld-stat{
  flex:1;padding:.55rem .4rem;text-align:center;
  border-right:1px solid var(--bdr);
}
.vld-stat:last-child{border-right:none}
.vlds-val{font-family:'Sora',sans-serif;font-size:.95rem;font-weight:900;color:var(--txt);display:block;line-height:1}
.vlds-lbl{font-size:.56rem;font-weight:700;color:var(--txt3);text-transform:uppercase;letter-spacing:.06em}

.vld-search-wrap{
  padding:.6rem .9rem;border-bottom:1.5px solid var(--bdr);
  flex-shrink:0;position:relative;
}
.vld-search-ico{position:absolute;left:1.35rem;top:50%;transform:translateY(-50%);font-size:.75rem;color:var(--txt3);pointer-events:none}
.vld-search-input{
  width:100%;padding:.4rem .75rem .4rem 2rem;
  background:var(--surf);border:1.5px solid transparent;
  border-radius:100px;color:var(--txt);
  font-family:'Nunito',sans-serif;font-size:.76rem;outline:none;
  transition:all .25s var(--easing);
}
.vld-search-input::placeholder{color:var(--txt3)}
.vld-search-input:focus{border-color:var(--coral);background:#fff;box-shadow:0 0 0 3px rgba(255,107,91,.1)}

.vld-list{flex:1;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.vld-list::-webkit-scrollbar{width:3px}
.vld-list::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

.vld-item{
  display:flex;align-items:center;gap:.65rem;
  padding:.65rem .9rem;
  border-bottom:1px solid rgba(0,0,0,.04);
  cursor:none;transition:all .2s var(--easing);
}
.vld-item:hover{background:var(--coral-l)}
.vld-item:hover .vld-name{color:var(--coral)}
.vld-ico{
  width:34px;height:34px;border-radius:10px;
  background:var(--coral-l);
  display:flex;align-items:center;justify-content:center;
  font-size:.95rem;flex-shrink:0;
  transition:transform .2s var(--easing);
}
.vld-item:hover .vld-ico{transform:scale(1.1)}
.vld-info{flex:1;min-width:0}
.vld-name{font-size:.78rem;font-weight:700;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;transition:color .2s}
.vld-meta{font-size:.61rem;color:var(--txt3);margin-top:.06rem;font-weight:600}
.vld-tag{font-size:.58rem;font-weight:800;padding:.12rem .45rem;border-radius:100px;flex-shrink:0}
.t-open{background:var(--teal-l);color:var(--teal)}
.t-lock{background:var(--coral-l);color:var(--coral)}
.vld-empty{text-align:center;padding:2.5rem 1rem;color:var(--txt3);font-size:.8rem;line-height:1.8}

/* ══════════════════════════════════════
   LEAFLET POPUP — coral/white theme
══════════════════════════════════════ */
.leaflet-control-zoom{display:none}
.leaflet-popup-content-wrapper{
  background:var(--white)!important;
  border:1.5px solid var(--bdr)!important;
  border-radius:22px!important;
  box-shadow:0 16px 48px rgba(255,107,91,.16)!important;
  padding:0!important;overflow:hidden;min-width:250px;
}
.leaflet-popup-content{margin:0!important;padding:0!important}
.leaflet-popup-tip-container{display:none}
.leaflet-popup-close-button{
  color:var(--txt3)!important;top:10px!important;right:12px!important;
  font-size:16px!important;z-index:10!important;
  transition:color .2s!important;
}
.leaflet-popup-close-button:hover{color:var(--coral)!important}

/* Popup body */
.pop-img{width:100%;height:95px;object-fit:cover;display:block}
.pop-ph{height:76px;display:flex;align-items:center;justify-content:center;font-size:2.2rem;background:var(--coral-l)}
.pop-body{padding:.9rem 1rem .85rem}
.pop-mood{
  display:inline-flex;align-items:center;gap:.25rem;
  font-size:.6rem;font-weight:800;padding:.15rem .52rem;
  border-radius:100px;margin-bottom:.45rem;
  background:var(--coral-l);color:var(--coral);
}
.pop-title{font-family:'Sora',sans-serif;font-size:.9rem;font-weight:800;color:var(--txt);margin-bottom:.18rem;line-height:1.3}
.pop-by{font-size:.64rem;color:var(--txt2);margin-bottom:.55rem;font-weight:600}
.pop-by a{color:var(--coral);text-decoration:none;font-weight:700}
.pop-by a:hover{text-decoration:underline}
.pop-stats{display:flex;gap:.7rem;font-size:.64rem;color:var(--txt2);margin-bottom:.65rem;font-weight:600}
.pop-acts{display:flex;gap:.4rem;flex-wrap:wrap}
.pbtn{
  padding:.3rem .75rem;border-radius:100px;
  font-size:.7rem;font-weight:800;cursor:pointer;
  border:none;font-family:'Nunito',sans-serif;
  transition:all .22s var(--easing);
  text-decoration:none;display:inline-flex;align-items:center;gap:.22rem;
}
.pbtn-open{background:var(--coral);color:#fff;box-shadow:0 3px 10px rgba(255,107,91,.3)}
.pbtn-open:hover{background:var(--coral-d);transform:translateY(-1px)}
.pbtn-sealed{background:var(--surf);color:var(--txt2);border:1.5px solid var(--bdr)}
.pbtn-pick{background:var(--teal-l);color:var(--teal);border:1.5px solid rgba(29,158,117,.25)}
.pbtn-pick:hover{background:#c8f0e2}
.pbtn-owner{background:var(--gold-l,#FEF9C3);color:#b45309;border:1.5px solid rgba(245,166,35,.3)}

/* Vault pin markers */
.vault-pin{
  width:36px;height:36px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-size:1rem;border:2.5px solid var(--white);
  box-shadow:0 4px 14px rgba(255,107,91,.25),0 0 0 4px rgba(255,107,91,.1);
  transition:transform .2s var(--easing);
}
.vault-pin:hover{transform:scale(1.18)}
.vault-pin.mine{
  border-color:var(--coral);
  box-shadow:0 4px 14px rgba(255,107,91,.4),0 0 0 5px rgba(255,107,91,.15);
}
.vault-pin.locked{opacity:.65;filter:grayscale(.2)}

/* Pick mode drop pin */
.pin-pick{
  width:26px;height:26px;border-radius:50%;
  background:var(--coral);border:3px solid #fff;
  box-shadow:0 2px 14px rgba(255,107,91,.65);
  animation:pp 1.4s ease-in-out infinite;
}
@keyframes pp{
  0%,100%{box-shadow:0 2px 14px rgba(255,107,91,.65),0 0 0 0 rgba(255,107,91,.4)}
  50%{box-shadow:0 2px 14px rgba(255,107,91,.65),0 0 0 14px rgba(255,107,91,0)}
}

/* Marker cluster — coral theme */
.marker-cluster-small,.marker-cluster-medium,.marker-cluster-large{
  background:rgba(255,107,91,.18)!important;
}
.marker-cluster-small div,.marker-cluster-medium div,.marker-cluster-large div{
  background:var(--coral)!important;color:#fff!important;
  font-family:'Sora',sans-serif!important;font-weight:900!important;
  box-shadow:0 4px 12px rgba(255,107,91,.4)!important;
}

@media(max-width:600px){.l-sidebar{display:none}}
</style>
</head>
<body>
<div id="cur-dot" class="<?= $pick_mode ? 'pick' : '' ?>"></div>
<div id="cur-ring" class="<?= $pick_mode ? 'pick' : '' ?>"></div>

<!-- ════ LEFT SIDEBAR ════ -->
<aside class="l-sidebar" id="lsb">
  <div class="ls-top">
    <button class="ls-hamburger" id="lsbToggle">☰</button>
    <span class="ls-brand">Memoria</span>
  </div>
  <nav class="ls-nav">
    <span class="ls-section">Main</span>
    <a href="../dashboard.php"  class="ls-icon" data-t="Dashboard">🏠<span class="ls-lbl">Dashboard</span></a>
    <a href="my_vaults.php"     class="ls-icon" data-t="My Capsules">🛡️<span class="ls-lbl">My Capsules</span></a>
    <a href="vault_form.php"    class="ls-icon" data-t="Seal Capsule">➕<span class="ls-lbl">Seal Capsule</span></a>
    <a href="feeds.php"         class="ls-icon" data-t="Global Feed">🌍<span class="ls-lbl">Global Feed</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Social</span>
    <a href="friends.php"       class="ls-icon" data-t="Friends">👥<span class="ls-lbl">Friends</span></a>
    <a href="messages.php"      class="ls-icon" data-t="Messages">💬<span class="ls-lbl">Messages</span><?php if($msg_count): ?><span class="ls-ibadge"><?= $msg_count ?></span><?php endif; ?></a>
    <a href="notifications.php" class="ls-icon" data-t="Notifications">🔔<span class="ls-lbl">Notifications</span><?php if($notif_count): ?><span class="ls-ibadge"><?= $notif_count ?></span><?php endif; ?></a>
    <a href="group_chat.php"    class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"      class="ls-icon" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
    <a href="map.php"           class="ls-icon on" data-t="Time Map">📍<span class="ls-lbl">Time Map</span></a>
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
      <div class="ls-selfav">
        <?php if(!empty($me['avatar_path'])): ?>
          <img src="../../<?= htmlspecialchars($me['avatar_path']) ?>" alt="">
        <?php else: ?>
          <?= ini($username) ?>
        <?php endif; ?>
      </div>
      <div class="ls-selfinfo">
        <span class="ls-selfname"><?= htmlspecialchars(explode('@',$username)[0]) ?></span>
        <span class="ls-selfrole">Memory Keeper</span>
      </div>
    </a>
  </div>
</aside>

<!-- ════ MAP COLUMN ════ -->
<div class="map-col">

  <!-- ── TOPBAR ── -->
  <div class="topbar">
    <span class="tb-title">
      <?= $pick_mode ? '📍 Pick Location' : '📍 Time Map' ?>
    </span>
    <div class="tb-sep"></div>

    <!-- Level 1: stat pills -->
    <span class="tb-stat" title="Total pinned capsules">🗺️ <b><?= $total_pins ?></b> pins</span>
    <span class="tb-stat open-s" title="Open capsules">🔓 <b><?= $open_pins ?></b> open</span>
    <span class="tb-stat mine" title="My capsules">🛡️ <b><?= $my_pins ?></b> mine</span>

    <div class="tb-space"></div>

    <?php if(!$pick_mode): ?>
    <button class="tb-btn" id="listBtn" onclick="toggleDrawer()">📋 Capsule List</button>
    <button class="tb-btn" onclick="locateMe()">📍 My Location</button>
    <a href="../dashboard.php" class="tb-btn">🏠 Home</a>
    <?php else: ?>
    <span style="font-size:.74rem;color:var(--coral);font-weight:800;display:flex;align-items:center;gap:.3rem">
      <span style="width:8px;height:8px;border-radius:50%;background:var(--coral);display:inline-block;animation:pdot 1.8s ease-in-out infinite"></span>
      Pick Location Mode
    </span>
    <button class="tb-btn" onclick="locateMe()">📍 Use My GPS</button>
    <a href="<?= htmlspecialchars($return_url) ?>" class="tb-btn">← Back to Form</a>
    <?php endif; ?>
  </div>

  <!-- ── PICK MODE BANNER ── -->
  <?php if($pick_mode): ?>
  <div class="pick-banner">
    <div class="pbl">
      <div class="pbl-dot"></div>
      <div>
        <div class="pbl-text"><span>Click anywhere on the map</span> to pin your vault's location</div>
        <div class="pbl-coords" id="pbCoords">No location selected yet — click the map to begin</div>
      </div>
    </div>
    <div class="pbr">
      <button class="pb-confirm" id="pbConfirm" onclick="confirmPick()">✓ Use This Location</button>
      <a href="<?= htmlspecialchars($return_url) ?>" class="pb-cancel">✕ Cancel</a>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── MAP ── -->
  <div class="map-container">
    <div id="map"></div>

    <!-- GEO SEARCH — top left (Level 1) -->
    <div class="ov ov-search">
      <input type="text" id="geoSearch" placeholder="🔍 Search a place…" autocomplete="off">
      <button class="ov-search-btn" onclick="geocodeSearch()">Go</button>
    </div>

    <!-- LAYER SWITCHER — top right (Level 1) -->
    <div class="ov ov-layers">
      <button class="lyr on" data-l="street"    onclick="switchLayer('street',this)">🗺️ Street</button>
      <button class="lyr"    data-l="satellite" onclick="switchLayer('satellite',this)">🛰️ Sat</button>
      <button class="lyr"    data-l="terrain"   onclick="switchLayer('terrain',this)">🏔️ Terrain</button>
      <button class="lyr"    data-l="dark"      onclick="switchLayer('dark',this)">🌑 Dark</button>
    </div>

    <!-- ZOOM + ACTIONS — bottom right (Level 1) -->
    <div class="ov ov-actions">
      <button class="act" onclick="map.zoomIn()" title="Zoom in">＋</button>
      <div class="act-sep"></div>
      <button class="act" onclick="map.zoomOut()" title="Zoom out">－</button>
      <div class="act-sep"></div>
      <button class="act" onclick="locateMe()" title="My location" style="font-size:.85rem">📍</button>
      <div class="act-sep"></div>
      <button class="act" onclick="fitAll()" title="Fit all pins" style="font-size:.82rem">⊞</button>
    </div>

    <!-- FILTER PILLS — bottom center (Level 1) -->
    <div class="ov ov-filters">
      <button class="fil on" data-f="all"    onclick="setFilter('all',this)">All (<?= $total_pins ?>)</button>
      <button class="fil"    data-f="mine"   onclick="setFilter('mine',this)">🛡️ Mine (<?= $my_pins ?>)</button>
      <button class="fil"    data-f="open"   onclick="setFilter('open',this)">🔓 Open (<?= $open_pins ?>)</button>
      <button class="fil"    data-f="sealed" onclick="setFilter('sealed',this)">🔒 Sealed (<?= $sealed_pins ?>)</button>
      <?php foreach($mood_ico as $m => $ico): ?>
      <button class="fil" data-f="mood-<?= strtolower($m) ?>" onclick="setFilter('mood-<?= strtolower($m) ?>',this)"><?= $ico ?> <?= $m ?></button>
      <?php endforeach; ?>
    </div>

    <!-- PIN COUNT — bottom left -->
    <div class="ov ov-count"><b id="visCount"><?= $total_pins ?></b> of <?= $total_pins ?> pins visible</div>

    <!-- VAULT LIST DRAWER (Level 2) -->
    <div class="vl-drawer" id="vlDrawer">
      <div class="vld-head">
        <span class="vld-title">📋 Vault List</span>
        <button class="vld-close" onclick="toggleDrawer()">✕</button>
      </div>
      <!-- Drawer stats -->
      <div class="vld-stats">
        <div class="vld-stat">
          <span class="vlds-val"><?= $total_pins ?></span>
          <span class="vlds-lbl">Total</span>
        </div>
        <div class="vld-stat">
          <span class="vlds-val" style="color:var(--teal)"><?= $open_pins ?></span>
          <span class="vlds-lbl">Open</span>
        </div>
        <div class="vld-stat">
          <span class="vlds-val" style="color:var(--coral)"><?= $sealed_pins ?></span>
          <span class="vlds-lbl">Sealed</span>
        </div>
        <div class="vld-stat">
          <span class="vlds-val" style="color:var(--coral)"><?= $my_pins ?></span>
          <span class="vlds-lbl">Mine</span>
        </div>
      </div>
      <!-- Drawer search -->
      <div class="vld-search-wrap">
        <span class="vld-search-ico">🔍</span>
        <input class="vld-search-input" type="text" placeholder="Filter capsules…" oninput="filterList(this.value)" autocomplete="off">
      </div>
      <div class="vld-list" id="vldList"></div>
    </div>

  </div><!-- /map-container -->
</div><!-- /map-col -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script>
/* ── Custom cursor ── */
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
const PICK=<?= $pick_mode ? 'true' : 'false' ?>;
document.querySelectorAll('a,button,.vld-item,.tb-stat').forEach(el=>{
  el.addEventListener('mouseenter',()=>{
    ring.style.width='32px';ring.style.height='32px';
    dot.style.width=PICK?'14px':'12px';dot.style.height=PICK?'14px':'12px';
  });
  el.addEventListener('mouseleave',()=>{
    ring.style.width=PICK?'34px':'26px';ring.style.height=PICK?'34px':'26px';
    dot.style.width=PICK?'13px':'9px';dot.style.height=PICK?'13px':'9px';
  });
});

/* ── Sidebar ── */
const lsb=document.getElementById('lsb'),lsbt=document.getElementById('lsbToggle');
let lsbExp=localStorage.getItem('lsb-exp')==='1';
function applyLsb(){
  lsb.classList.toggle('wide',lsbExp);
  lsbt.textContent=lsbExp?'✕':'☰';
  setTimeout(()=>map.invalidateSize(),360);
}
applyLsb();
lsbt.addEventListener('click',()=>{lsbExp=!lsbExp;localStorage.setItem('lsb-exp',lsbExp?'1':'0');applyLsb()});

/* ── Map data ── */
const VAULTS=<?= $vaults_json ?>;
const MY_UID=<?= $uid ?>;
const RETURN_URL='<?= addslashes($return_url) ?>';
const CUR_LAT=<?= $cur_lat !== null ? $cur_lat : 'null' ?>;
const CUR_LNG=<?= $cur_lng !== null ? $cur_lng : 'null' ?>;
const MI={Happy:'😊',Sad:'😢',Excited:'🎉',Nostalgic:'🥹',Hopeful:'✨',Angry:'😤'};
const MC={Happy:'#FF6B5B',Sad:'#6eb5ff',Excited:'#f050b0',Nostalgic:'#a882ff',Hopeful:'#1D9E75',Angry:'#ff4f6a'};

/* ── Init map — default to Street tiles ── */
const map=L.map('map',{center:[20,0],zoom:3,zoomControl:false,attributionControl:false});
const TILES={
  street:   L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19}),
  satellite:L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',{maxZoom:19}),
  terrain:  L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',{maxZoom:17}),
  dark:     L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',{maxZoom:19}),
};
let al='street'; TILES.street.addTo(map);

function switchLayer(k,btn){
  map.removeLayer(TILES[al]);TILES[k].addTo(map);al=k;
  document.querySelectorAll('.lyr').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
}

/* ── Marker cluster ── */
const cluster=L.markerClusterGroup({showCoverageOnHover:false,maxClusterRadius:50,chunkedLoading:true});
map.addLayer(cluster);

/* ── Build marker icon ── */
function makeIcon(v){
  const ico=MI[v.mood]||'📍',col=MC[v.mood]||'#FF6B5B';
  const mine=parseInt(v.owner_id)===MY_UID,open=parseInt(v.is_open);
  const bg=open?col+'22':'rgba(248,248,248,.95)';
  const border=mine?'var(--coral)':col+'88';
  return L.divIcon({
    html:`<div class="vault-pin ${mine?'mine':''} ${!open?'locked':''}" style="background:${bg};border-color:${border}">${open?ico:'🔒'}</div>`,
    className:'',iconSize:[36,36],iconAnchor:[18,36],popupAnchor:[0,-40]
  });
}

/* ── Build popup HTML ── */
function makePopup(v){
  const ico=MI[v.mood]||'📍';
  const open=parseInt(v.is_open),mine=parseInt(v.owner_id)===MY_UID;
  const cover=v.cover_path
    ?`<img class="pop-img" src="../../${v.cover_path}" onerror="this.style.display='none'">`
    :`<div class="pop-ph">${ico}</div>`;
  const who=mine
    ?`<a href="../profile.php">@${v.owner}</a>`
    :`<a href="user_profile.php?id=${v.owner_id}">@${v.owner}</a>`;
  const unlock=new Date(v.unlock_date).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
  let acts='';
  if(PICK){
    acts=`<button class="pbtn pbtn-pick" onclick="dropPin(${parseFloat(v.lat)},${parseFloat(v.lng)});map.closePopup()">📍 Use This Area</button>`;
    if(open) acts+=` <a href="view_vault.php?id=${v.id}" class="pbtn pbtn-open">👁 View</a>`;
  } else {
    if(open) acts=`<a href="view_vault.php?id=${v.id}" class="pbtn pbtn-open">🔓 Open Vault</a>`;
    else     acts=`<span class="pbtn pbtn-sealed">🔒 Opens ${unlock}</span>`;
    if(mine) acts+=` <a href="vault_form.php?id=${v.id}" class="pbtn pbtn-owner">✏️ Edit</a>`;
  }
  return `${cover}<div class="pop-body">
    <div class="pop-mood">${ico} ${v.mood}</div>
    <div class="pop-title">${v.title.replace(/</g,'&lt;')}</div>
    <div class="pop-by">by ${who}${v.equipped_title?` · <em style="color:var(--coral);font-style:normal">${v.equipped_title}</em>`:''}</div>
    <div class="pop-stats">
      <span>❤️ ${v.likes||0}</span>
      <span>💬 ${v.comments||0}</span>
      ${mine?'<span style="color:var(--teal);font-weight:700">✓ Mine</span>':''}
    </div>
    <div class="pop-acts">${acts}</div>
  </div>`;
}

/* ── Build all markers ── */
const mmap={};
function buildMarkers(list){
  cluster.clearLayers();Object.keys(mmap).forEach(k=>delete mmap[k]);let n=0;
  list.forEach(v=>{
    if(!v.lat||!v.lng)return;
    const m=L.marker([parseFloat(v.lat),parseFloat(v.lng)],{icon:makeIcon(v)});
    m.bindPopup(makePopup(v),{maxWidth:280,minWidth:250});
    mmap[v.id]=m;cluster.addLayer(m);n++;
  });
  document.getElementById('visCount').textContent=n;
}
buildMarkers(VAULTS);

/* ── Fit all pins on load ── */
function fitAll(){
  if(!VAULTS.length)return;
  const la=VAULTS.map(v=>parseFloat(v.lat)).filter(Boolean);
  const lo=VAULTS.map(v=>parseFloat(v.lng)).filter(Boolean);
  if(la.length) map.fitBounds(
    [[Math.min(...la)-1,Math.min(...lo)-1],[Math.max(...la)+1,Math.max(...lo)+1]],
    {padding:[60,60],maxZoom:12}
  );
}
fitAll();

/* ── Filter (Level 1) ── */
function setFilter(f,btn){
  document.querySelectorAll('.fil').forEach(b=>b.classList.remove('on'));
  btn.classList.add('on');
  let list=VAULTS;
  if(f==='mine')        list=VAULTS.filter(v=>parseInt(v.owner_id)===MY_UID);
  else if(f==='open')   list=VAULTS.filter(v=>parseInt(v.is_open));
  else if(f==='sealed') list=VAULTS.filter(v=>!parseInt(v.is_open));
  else if(f.startsWith('mood-')){const m=f.replace('mood-','');list=VAULTS.filter(v=>v.mood.toLowerCase()===m);}
  buildMarkers(list);populateList(list);
}

/* ── Drawer toggle (Level 2) ── */
let drawerOpen=false;
function toggleDrawer(){
  drawerOpen=!drawerOpen;
  document.getElementById('vlDrawer').classList.toggle('open',drawerOpen);
  document.getElementById('listBtn')?.classList.toggle('on',drawerOpen);
  setTimeout(()=>map.invalidateSize(),340);
}

/* ── Populate drawer list ── */
function populateList(list){
  const el=document.getElementById('vldList');
  if(!list.length){
    el.innerHTML='<div class="vld-empty">🗺️<br>No capsules match<br>this filter.</div>';
    return;
  }
  el.innerHTML=list.map(v=>{
    const open=parseInt(v.is_open);
    const date=new Date(v.unlock_date).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
    return `<div class="vld-item" onclick="focusVault(${v.id},${v.lat},${v.lng})">
      <div class="vld-ico">${MI[v.mood]||'📍'}</div>
      <div class="vld-info">
        <div class="vld-name">${v.title.replace(/</g,'&lt;')}</div>
        <div class="vld-meta">@${v.owner} · ${date}</div>
      </div>
      <span class="vld-tag ${open?'t-open':'t-lock'}">${open?'🔓':'🔒'}</span>
    </div>`;
  }).join('');
}

/* ── Filter drawer list (Level 1) ── */
function filterList(q){
  document.querySelectorAll('.vld-item').forEach(el=>{
    el.style.display=(!q||el.querySelector('.vld-name').textContent.toLowerCase().includes(q.toLowerCase()))?'':'none';
  });
}

/* ── Focus a vault from drawer ── */
function focusVault(id,lat,lng){
  map.setView([parseFloat(lat),parseFloat(lng)],14,{animate:true});
  setTimeout(()=>{if(mmap[id])mmap[id].openPopup();},560);
}
populateList(VAULTS);

/* ── Geocode search (Level 1) ── */
async function geocodeSearch(){
  const q=document.getElementById('geoSearch').value.trim();
  if(!q)return;
  try{
    const r=await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`);
    const d=await r.json();
    if(d.length) map.setView([parseFloat(d[0].lat),parseFloat(d[0].lon)],13,{animate:true});
    else{
      // Show brief "not found" feedback on search box (Level 1 inline state)
      const inp=document.getElementById('geoSearch');
      inp.style.borderColor='var(--coral)';
      inp.placeholder='Place not found — try again';
      setTimeout(()=>{inp.style.borderColor='';inp.placeholder='🔍 Search a place…';},2200);
    }
  }catch(e){}
}
document.getElementById('geoSearch').addEventListener('keydown',e=>{if(e.key==='Enter')geocodeSearch()});

/* ── Locate me ── */
function locateMe(){
  if(!navigator.geolocation){alert('Geolocation not supported.');return;}
  navigator.geolocation.getCurrentPosition(pos=>{
    const{latitude:lat,longitude:lng}=pos.coords;
    map.setView([lat,lng],14,{animate:true});
    L.circleMarker([lat,lng],{
      radius:10,color:'var(--coral)',
      fillColor:'#FF6B5B',fillOpacity:.25,weight:2.5
    }).addTo(map)
    .bindPopup('<div style="font-family:Nunito,sans-serif;font-size:.8rem;font-weight:800;color:var(--coral);padding:.2rem">📍 You are here</div>')
    .openPopup();
    if(PICK) dropPin(lat,lng);
  },()=>alert('Could not get your location.'));
}

/* ── Pick mode ── */
let pickMark=null,pLat=null,pLng=null;
if(PICK) {
  map.on('click',e=>dropPin(e.latlng.lat,e.latlng.lng));
  
  // Start the map right exactly at the existing pin if passed!
  if (CUR_LAT !== null && CUR_LNG !== null) {
    map.setView([CUR_LAT, CUR_LNG], 15, {animate: false});
    dropPin(CUR_LAT, CUR_LNG);
  }
}

function dropPin(lat,lng){
  pLat=lat.toFixed(6);pLng=lng.toFixed(6);
  if(pickMark) map.removeLayer(pickMark);
  pickMark=L.marker([lat,lng],{
    icon:L.divIcon({html:'<div class="pin-pick"></div>',className:'',iconSize:[26,26],iconAnchor:[13,13]}),
    zIndexOffset:2000
  }).addTo(map);
  const coordsEl=document.getElementById('pbCoords');
  if(coordsEl) coordsEl.textContent=`📍 ${parseFloat(pLat).toFixed(5)}, ${parseFloat(pLng).toFixed(5)} — ready to confirm!`;
  const btn=document.getElementById('pbConfirm');
  if(btn) btn.classList.add('ready');
}

function confirmPick(){
  if(!pLat||!pLng)return;
  const sep=RETURN_URL.includes('?')?'&':'?';
  window.location.href=RETURN_URL+sep+'lat='+pLat+'&lng='+pLng;
}

/* ── Keyboard shortcuts (Level 1) ── */
document.addEventListener('keydown',e=>{
  const tag=document.activeElement.tagName.toLowerCase();
  if(['input','textarea'].includes(tag)) return;
  if(e.key==='Escape'){map.closePopup();if(drawerOpen)toggleDrawer();}
  if(e.key==='f'){document.getElementById('geoSearch').focus();e.preventDefault();}
  if(e.key==='l'){toggleDrawer();}
  if(e.key==='+'){map.zoomIn();}
  if(e.key==='-'){map.zoomOut();}
});
</script>
</body>
</html>