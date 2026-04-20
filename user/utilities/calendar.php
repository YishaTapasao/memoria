<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../../login.php"); exit; }
require '../../includes/db.php';

$uid      = $_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username']);

// All vaults
$stmt = $pdo->prepare("SELECT * FROM vaults WHERE user_id=? AND is_archived=0 ORDER BY unlock_date ASC");
$stmt->execute([$uid]); $all_vaults = $stmt->fetchAll();

// ── URL params ────────────────────────────────────────────
$view   = in_array($_GET['view']??'month', ['month','week','agenda']) ? ($_GET['view']??'month') : 'month';
$month  = (int)($_GET['month'] ?? date('n'));
$year   = (int)($_GET['year']  ?? date('Y'));
$filter_mood   = $_GET['mood']   ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
if ($month < 1)  { $month = 12; $year--; }
if ($month > 12) { $month = 1;  $year++; }

// Week vars
$week_start_offset = (int)($_GET['week_start'] ?? strtotime('monday this week'));
if ($view === 'week') {
    $ws = $week_start_offset ?: strtotime('monday this week');
    // keep within sane range
    $ws = max(mktime(0,0,0,1,1,2020), min($ws, mktime(0,0,0,12,31,2030)));
}

// Nav helpers
$prev_month = $month - 1; $prev_year = $year;
if ($prev_month < 1) { $prev_month = 12; $prev_year--; }
$next_month = $month + 1; $next_year = $year;
if ($next_month > 12) { $next_month = 1; $next_year++; }

$days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$first_day     = date('w', mktime(0,0,0,$month,1,$year));

// ── Apply filters ─────────────────────────────────────────
$filtered_vaults = $all_vaults;
if ($filter_mood !== 'all') {
    $filtered_vaults = array_filter($filtered_vaults, fn($v) => $v['mood'] === $filter_mood);
}
if ($filter_status === 'open') {
    $filtered_vaults = array_filter($filtered_vaults, fn($v) => strtotime($v['unlock_date']) <= time());
} elseif ($filter_status === 'sealed') {
    $filtered_vaults = array_filter($filtered_vaults, fn($v) => strtotime($v['unlock_date']) > time());
}
$filtered_vaults = array_values($filtered_vaults);

// ── Build date maps ───────────────────────────────────────
$vault_map = []; // date → vaults (filtered)
foreach ($filtered_vaults as $v) {
    $d = date('Y-m-d', strtotime($v['unlock_date']));
    $vault_map[$d][] = $v;
}

// ── Stats ─────────────────────────────────────────────────
$total     = count($all_vaults);
$unlocked  = count(array_filter($all_vaults, fn($v) => strtotime($v['unlock_date']) <= time()));
$locked    = $total - $unlocked;
$this_month= count(array_filter($all_vaults, fn($v) =>
    date('Y-m', strtotime($v['unlock_date'])) === date('Y-m', mktime(0,0,0,$month,1,$year))
));

// Mood distribution
$mood_dist = [];
foreach ($all_vaults as $v) $mood_dist[$v['mood']] = ($mood_dist[$v['mood']] ?? 0) + 1;
arsort($mood_dist);

// Upcoming next 5
$upcoming = array_values(array_filter($all_vaults, fn($v) => strtotime($v['unlock_date']) > time()));
$upcoming = array_slice($upcoming, 0, 5);

// Sidebar counts
$nc=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");$nc->execute([$uid]);$notif_count=(int)$nc->fetchColumn();
$mc2=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0");$mc2->execute([$uid]);$msg_count=(int)$mc2->fetchColumn();
$su=$pdo->prepare("SELECT avatar_path, equipped_border FROM users WHERE id=?");$su->execute([$uid]);$me=$su->fetch();
$BORDER_CSS = ['border-none'=>'linear-gradient(135deg,#FF6B5B,#FF9A8B)', 'border-gold'=>'linear-gradient(135deg,#FFD700,#FFA500)', 'border-teal'=>'linear-gradient(135deg,#00E5B0,#00B4D8)', 'border-pink'=>'linear-gradient(135deg,#FF1493,#FF69B4)', 'border-purple'=>'linear-gradient(135deg,#8B00FF,#9B59B6)', 'border-rainbow'=>'linear-gradient(135deg,#FF6B5B,#FFD700,#00E5B0,#8B00FF,#FF1493)', 'border-fire'=>'linear-gradient(135deg,#FF4500,#FF8C00,#FFD700)'];
$my_brd = $BORDER_CSS[$me['equipped_border'] ?? 'border-none'] ?? $BORDER_CSS['border-none'];

$mood_ico = ['Happy'=>'😊','Sad'=>'😢','Excited'=>'🎉','Nostalgic'=>'🥹','Hopeful'=>'✨','Angry'=>'😤'];
$mood_col = ['Happy'=>'#F5A623','Sad'=>'#5B9BD5','Excited'=>'#FF6B5B','Nostalgic'=>'#9B59B6','Hopeful'=>'#1D9E75','Angry'=>'#E24B4A'];
$mood_bg  = ['Happy'=>'#FFF4E0','Sad'=>'#EAF4FF','Excited'=>'#FFE8E4','Nostalgic'=>'#F0EBFF','Hopeful'=>'#E1F5EE','Angry'=>'#FFE8E4'];
$today_str  = date('Y-m-d');
$month_name = date('F Y', mktime(0,0,0,$month,1,$year));

// Selected day
$selected_day  = $_GET['day'] ?? null;
$selected_date = $selected_day ? sprintf('%04d-%02d-%02d',$year,$month,(int)$selected_day) : null;
$day_vaults    = $selected_date ? ($vault_map[$selected_date] ?? []) : [];

// ── Week view data ────────────────────────────────────────
$week_days = [];
if ($view === 'week') {
    $ws = $ws ?? strtotime('monday this week');
    for ($i = 0; $i < 7; $i++) {
        $ts = strtotime("+$i day", $ws);
        $ds = date('Y-m-d', $ts);
        $week_days[] = [
            'ts'     => $ts,
            'date'   => $ds,
            'label'  => date('D', $ts),
            'num'    => date('j', $ts),
            'vaults' => $vault_map[$ds] ?? [],
        ];
    }
    $prev_week = $ws - 7*86400;
    $next_week = $ws + 7*86400;
    $week_label= date('M j', $ws).' – '.date('M j, Y', $ws+6*86400);
}

// ── Agenda view ───────────────────────────────────────────
$agenda_vaults = [];
if ($view === 'agenda') {
    // Group all filtered vaults by month
    foreach ($filtered_vaults as $v) {
        $mk = date('Y-m', strtotime($v['unlock_date']));
        $agenda_vaults[$mk][] = $v;
    }
    ksort($agenda_vaults);
}

// ── Year heatmap data (for mini strip) ───────────────────
$year_counts = [];
foreach ($all_vaults as $v) {
    $ym = date('Y-m', strtotime($v['unlock_date']));
    $year_counts[$ym] = ($year_counts[$ym] ?? 0) + 1;
}

// Query param builder helper
function qp(array $overrides): string {
    global $view, $month, $year, $filter_mood, $filter_status;
    $base = ['view'=>$view,'month'=>$month,'year'=>$year,'mood'=>$filter_mood,'status'=>$filter_status];
    $p = array_merge($base, $overrides);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== 'all' && $v !== ''));
}

function ini(string $n): string { return strtoupper(substr($n,0,2)); }
function diff_label(int $ts): string {
    $d = $ts - time();
    if ($d <= 0) return 'Open';
    if ($d < 3600) return floor($d/60).'m';
    if ($d < 86400) return floor($d/3600).'h';
    if ($d < 604800) return floor($d/86400).'d';
    return floor($d/604800).'w';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Calendar — Memoria</title>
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

/* ════ ROOT ════ */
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

/* topbar */
.mc-top{display:flex;align-items:center;gap:10px;padding:16px 22px 12px;flex-shrink:0;border-bottom:1px solid rgba(0,0,0,.04);flex-wrap:wrap}
.mc-title{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:var(--txt);white-space:nowrap}

/* VIEW SWITCHER TABS */
.view-tabs{display:flex;background:var(--surf);border-radius:100px;padding:3px;gap:2px}
.vt{padding:.3rem .85rem;border-radius:100px;font-size:.74rem;font-weight:700;cursor:none;text-decoration:none;color:var(--txt2);transition:all .25s var(--easing);white-space:nowrap}
.vt:hover{color:var(--coral)}
.vt.on{background:var(--white);color:var(--coral);box-shadow:0 2px 8px rgba(0,0,0,.1);font-weight:800}

.mc-spacer{flex:1}
.mc-uav-wrap{display:flex;align-items:center;gap:.45rem;text-decoration:none;cursor:none;flex-shrink:0;padding:.3rem .55rem;border-radius:100px;transition:background .25s}
.mc-uav-wrap:hover{background:var(--surf)}
.mc-uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--coral),#FF9A8B);display:flex;align-items:center;justify-content:center;font-weight:900;font-size:.66rem;color:#fff;overflow:hidden;border:2px solid var(--coral-l)}
.mc-uav img{width:100%;height:100%;object-fit:cover}
.mc-uname{font-size:.8rem;font-weight:800;color:var(--txt)}

/* FILTER BAR */
.filter-bar{display:flex;align-items:center;gap:6px;padding:10px 22px 8px;flex-shrink:0;flex-wrap:wrap;border-bottom:1px solid var(--bdr)}
.filter-label{font-size:.62rem;font-weight:800;color:var(--txt3);letter-spacing:.1em;text-transform:uppercase;margin-right:2px}
.fp{padding:.26rem .72rem;border-radius:100px;font-size:.72rem;font-weight:700;cursor:none;text-decoration:none;border:1.5px solid var(--bdr);color:var(--txt2);transition:all .22s var(--easing);white-space:nowrap;background:transparent}
.fp:hover{border-color:rgba(255,107,91,.35);color:var(--coral)}
.fp.on{border-color:var(--coral);color:var(--coral);background:var(--coral-l)}
.filter-sep{width:1px;height:18px;background:var(--bdr);flex-shrink:0}

/* scrollable body */
.mc-body{flex:1;overflow-y:auto;padding:18px 22px 22px;scrollbar-width:thin;scrollbar-color:var(--coral-l) transparent}
.mc-body::-webkit-scrollbar{width:4px}
.mc-body::-webkit-scrollbar-thumb{background:var(--coral-l);border-radius:10px}

/* ── MONTH NAV ── */
.month-nav{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}
.month-name{font-family:'Sora',sans-serif;font-size:1.15rem;font-weight:800;color:var(--txt)}
.nav-btns{display:flex;align-items:center;gap:.4rem}
.mnav-btn{width:32px;height:32px;border-radius:10px;background:var(--surf);border:1.5px solid var(--bdr);display:flex;align-items:center;justify-content:center;text-decoration:none;color:var(--txt2);font-size:.88rem;transition:all .22s var(--easing);cursor:none}
.mnav-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}
.today-btn{padding:.34rem .85rem;border-radius:100px;background:var(--surf);border:1.5px solid var(--bdr);font-size:.74rem;font-weight:700;color:var(--txt2);text-decoration:none;cursor:none;transition:all .22s var(--easing)}
.today-btn:hover{background:var(--coral-l);color:var(--coral);border-color:rgba(255,107,91,.3)}

/* ══════════════════════════
   MONTH VIEW
══════════════════════════ */
.cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:5px;margin-bottom:18px}
.cal-header{text-align:center;font-size:.62rem;font-weight:800;color:var(--txt3);letter-spacing:.08em;text-transform:uppercase;padding-bottom:8px}
.cal-day{aspect-ratio:1;border-radius:14px;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;padding:.4rem .25rem .3rem;border:1.5px solid transparent;transition:all .25s var(--easing);cursor:none;position:relative;text-decoration:none;min-height:54px}
.cal-day:hover{background:var(--surf);border-color:var(--bdr)}
.cal-day.has-vault{background:var(--coral-l);border-color:rgba(255,107,91,.18)}
.cal-day.has-vault:hover{border-color:var(--coral);transform:translateY(-2px);box-shadow:0 5px 16px rgba(255,107,91,.14)}
.cal-day.today{background:var(--coral);border-color:var(--coral);box-shadow:0 4px 14px rgba(255,107,91,.3)}
.cal-day.today .day-num{color:#fff;font-weight:900}
.cal-day.selected{border-color:var(--coral);box-shadow:0 0 0 3px rgba(255,107,91,.18)}
.cal-day.empty,.cal-day.other-pad{pointer-events:none;opacity:.4}
.day-num{font-size:.8rem;font-weight:700;color:var(--txt);line-height:1;margin-bottom:3px}
.cal-day.today .day-num,.cal-day.today .day-mood{color:#fff!important}
.day-emojis{display:flex;gap:2px;flex-wrap:wrap;justify-content:center}
.day-mood{font-size:.72rem;line-height:1}
.day-dot{width:5px;height:5px;border-radius:50%;background:var(--coral)}
.cal-day.today .day-dot{background:rgba(255,255,255,.8)}
.day-more{font-size:.52rem;font-weight:900;color:var(--coral)}
.cal-day.today .day-more{color:rgba(255,255,255,.85)}

/* ══════════════════════════
   WEEK VIEW
══════════════════════════ */
.week-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:8px}
.week-col{border-radius:18px;border:1.5px solid var(--bdr);overflow:hidden;display:flex;flex-direction:column;min-height:320px;background:var(--white)}
.week-col.today-col{border-color:var(--coral);box-shadow:0 0 0 2px rgba(255,107,91,.15)}
.week-col-head{padding:.6rem .7rem;background:var(--surf);border-bottom:1px solid var(--bdr);text-align:center;flex-shrink:0}
.wc-day-name{font-size:.6rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.1em;display:block}
.wc-day-num{font-family:'Sora',sans-serif;font-size:1.1rem;font-weight:900;color:var(--txt);display:block;margin-top:1px}
.week-col.today-col .wc-day-num{color:var(--coral)}
.week-col-body{flex:1;padding:.5rem;display:flex;flex-direction:column;gap:5px;overflow-y:auto;scrollbar-width:none}
.week-col-body::-webkit-scrollbar{display:none}
.week-vault{display:block;padding:.42rem .55rem;border-radius:10px;text-decoration:none;transition:all .22s var(--easing);cursor:none;border:1px solid rgba(0,0,0,.05)}
.week-vault:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(0,0,0,.08)}
.wv-mood{font-size:.72rem;margin-bottom:2px;display:block}
.wv-title{font-size:.7rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.wv-time{font-size:.58rem;color:var(--txt3);display:block;margin-top:1px}
.wv-badge{font-size:.54rem;font-weight:800;padding:.1rem .35rem;border-radius:100px;display:inline-block;margin-top:2px}
.week-empty{text-align:center;padding:1.5rem .5rem;color:var(--txt3);font-size:.7rem}

/* ══════════════════════════
   AGENDA VIEW
══════════════════════════ */
.agenda-group{margin-bottom:22px}
.agenda-month-hd{display:flex;align-items:center;gap:.6rem;margin-bottom:10px}
.agenda-month-label{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:800;color:var(--txt)}
.agenda-month-badge{background:var(--coral-l);color:var(--coral);font-size:.6rem;font-weight:900;padding:.14rem .52rem;border-radius:100px}
.agenda-month-line{flex:1;height:1px;background:var(--bdr)}
.agenda-row{display:flex;align-items:center;gap:.9rem;padding:.78rem 1rem;border-radius:16px;background:var(--white);border:1.5px solid var(--bdr);margin-bottom:6px;text-decoration:none;transition:all .25s var(--easing);cursor:none;animation:fadeUp .35s var(--easing) both}
.agenda-row:hover{border-color:rgba(255,107,91,.3);transform:translateX(4px);box-shadow:0 4px 16px rgba(255,107,91,.08)}
/* date column */
.ag-date{width:48px;text-align:center;flex-shrink:0}
.ag-date-num{font-family:'Sora',sans-serif;font-size:1.2rem;font-weight:900;color:var(--txt);line-height:1;display:block}
.ag-date-day{font-size:.58rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.08em;display:block}
.ag-date-divider{width:1px;height:40px;background:var(--bdr);flex-shrink:0}
/* mood icon */
.ag-ico{width:42px;height:42px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0}
/* content */
.ag-content{flex:1;min-width:0}
.ag-title{font-size:.86rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.12rem}
.ag-meta{font-size:.66rem;color:var(--txt3);display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
.ag-tag{display:inline-flex;align-items:center;gap:.18rem;padding:.1rem .42rem;border-radius:100px;font-size:.6rem;font-weight:700}
/* right */
.ag-right{display:flex;flex-direction:column;align-items:flex-end;gap:.25rem;flex-shrink:0}
.ag-status{font-size:.64rem;font-weight:800;padding:.2rem .58rem;border-radius:100px}
.ags-open{background:var(--teal-l);color:var(--teal)}
.ags-sealed{background:var(--surf);color:var(--txt3);border:1px solid var(--bdr)}
.ag-cd{font-size:.6rem;color:var(--txt3);font-weight:700}
/* today highlight in agenda */
.agenda-row.today-row{border-color:rgba(255,107,91,.3);background:var(--coral-l)}
.agenda-row.today-row .ag-date-num{color:var(--coral)}

/* ══════════════════════════
   DAY DETAIL PANEL
══════════════════════════ */
.day-detail{background:var(--surf);border-radius:20px;padding:1.2rem 1.4rem;border:1.5px solid var(--bdr);animation:fadeUp .3s var(--easing);margin-top:4px}
.dd-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.dd-date{font-family:'Sora',sans-serif;font-size:.92rem;font-weight:800;color:var(--txt)}
.dd-close{width:28px;height:28px;border-radius:9px;background:var(--white);border:1px solid var(--bdr);display:flex;align-items:center;justify-content:center;cursor:none;color:var(--txt2);text-decoration:none;font-size:.8rem;transition:all .22s}
.dd-close:hover{background:var(--coral-l);color:var(--coral)}
.dd-vaults{display:flex;flex-direction:column;gap:7px}
.dd-vault{display:flex;align-items:center;gap:.82rem;padding:.72rem .95rem;background:var(--white);border-radius:14px;border:1.5px solid var(--bdr);text-decoration:none;transition:all .25s var(--easing);cursor:none}
.dd-vault:hover{border-color:rgba(255,107,91,.3);transform:translateX(3px);box-shadow:0 4px 14px rgba(255,107,91,.08)}
.dd-v-ico{width:38px;height:38px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0}
.dd-v-info{flex:1;min-width:0}
.dd-v-title{font-size:.83rem;font-weight:800;color:var(--txt);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dd-v-meta{font-size:.64rem;color:var(--txt3);margin-top:.05rem}
.dd-v-st{font-size:.6rem;font-weight:800;padding:.15rem .5rem;border-radius:100px;flex-shrink:0}
.dvs-open{background:var(--teal-l);color:var(--teal)}
.dvs-locked{background:var(--surf);color:var(--txt3);border:1px solid var(--bdr)}

/* ══════════════════════════
   YEAR HEATMAP STRIP
══════════════════════════ */
.year-strip{display:flex;gap:5px;margin-bottom:18px;overflow-x:auto;scrollbar-width:none;padding-bottom:4px}
.year-strip::-webkit-scrollbar{display:none}
.ys-cell{flex-shrink:0;width:38px;border-radius:10px;padding:.4rem .25rem;text-align:center;border:1.5px solid var(--bdr);text-decoration:none;transition:all .22s var(--easing);cursor:none}
.ys-cell:hover{border-color:rgba(255,107,91,.35);transform:translateY(-2px)}
.ys-cell.active-month{border-color:var(--coral);background:var(--coral-l)}
.ys-month{font-size:.55rem;font-weight:800;color:var(--txt3);text-transform:uppercase;letter-spacing:.06em;display:block}
.ys-count{font-family:'Sora',sans-serif;font-size:.88rem;font-weight:900;color:var(--txt);display:block;margin-top:1px}
.ys-cell.has-vaults .ys-count{color:var(--coral)}
.ys-dot{width:5px;height:5px;border-radius:50%;background:var(--coral);margin:3px auto 0}

/* ════ RIGHT PANEL ════ */
.r-panel{width:290px;min-width:290px;background:var(--coral);border-radius:28px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(255,107,91,.3);flex-shrink:0;position:relative;animation:fadeUp .5s .16s var(--easing) both}
.r-panel::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.12),transparent 60%),radial-gradient(circle at 10% 80%,rgba(255,255,255,.08),transparent 50%);pointer-events:none;z-index:0}
.rp-inner{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;overflow-y:auto;scrollbar-width:none}
.rp-inner::-webkit-scrollbar{display:none}
.rp-head{padding:20px 18px 12px;flex-shrink:0}
.rp-head-t{font-family:'Sora',sans-serif;font-size:1rem;font-weight:800;color:#fff;margin-bottom:.15rem}
.rp-head-s{font-size:.68rem;color:rgba(255,255,255,.65);font-weight:600}
.rp-stats{display:grid;grid-template-columns:1fr 1fr;gap:7px;padding:0 16px 12px;flex-shrink:0}
.rp-stat{background:rgba(255,255,255,.18);border-radius:13px;padding:.75rem .5rem;text-align:center;border:1px solid rgba(255,255,255,.2)}
.rp-stat-v{font-family:'Sora',sans-serif;font-size:1.25rem;font-weight:900;color:#fff;display:block;line-height:1}
.rp-stat-l{font-size:.5rem;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.07em;margin-top:.1rem;display:block}
.rp-div{height:1px;background:rgba(255,255,255,.15);margin:0 16px 12px}
.rp-sec{font-size:.58rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.6);padding:0 18px 7px;flex-shrink:0}
/* mood dist */
.rp-moods{padding:0 14px 12px;display:flex;flex-direction:column;gap:6px;flex-shrink:0}
.rp-mood-row{display:flex;align-items:center;gap:.55rem}
.rp-mood-ico{font-size:.85rem;width:22px;text-align:center;flex-shrink:0}
.rp-mood-bar-wrap{flex:1;height:6px;background:rgba(255,255,255,.15);border-radius:100px;overflow:hidden}
.rp-mood-bar{height:100%;border-radius:100px;background:rgba(255,255,255,.75);transition:width .8s var(--easing)}
.rp-mood-count{font-size:.64rem;font-weight:800;color:rgba(255,255,255,.7);width:18px;text-align:right;flex-shrink:0}
/* upcoming */
.rp-upcoming{padding:0 14px 10px;display:flex;flex-direction:column;gap:6px;flex-shrink:0}
.rp-up{display:flex;align-items:center;gap:.6rem;padding:.58rem .75rem;background:rgba(255,255,255,.15);border-radius:12px;border:1px solid rgba(255,255,255,.18);text-decoration:none;transition:all .22s var(--easing);cursor:none}
.rp-up:hover{background:rgba(255,255,255,.25);transform:translateX(3px)}
.rp-up-ico{font-size:.95rem;flex-shrink:0}
.rp-up-info{flex:1;min-width:0}
.rp-up-t{font-size:.72rem;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.rp-up-d{font-size:.6rem;color:rgba(255,255,255,.65)}
.rp-cd{font-size:.6rem;font-weight:800;padding:.1rem .42rem;background:rgba(255,255,255,.2);border-radius:100px;color:#fff;flex-shrink:0}
/* CTAs */
.rp-cta{padding:0 14px 16px;margin-top:auto;flex-shrink:0;display:flex;flex-direction:column;gap:6px}
.rp-btn{display:flex;align-items:center;justify-content:center;gap:.35rem;padding:.62rem;border-radius:14px;font-family:'Nunito',sans-serif;font-size:.78rem;font-weight:800;cursor:none;text-decoration:none;transition:all .3s var(--easing);border:none}
.rp-btn.solid{background:#fff;color:var(--coral);box-shadow:0 4px 14px rgba(0,0,0,.1)}
.rp-btn.solid:hover{transform:translateY(-2px);box-shadow:0 10px 26px rgba(0,0,0,.15)}
.rp-btn.ghost{background:rgba(255,255,255,.2);color:#fff;border:1.5px solid rgba(255,255,255,.3)}
.rp-btn.ghost:hover{background:rgba(255,255,255,.3);transform:translateY(-2px)}

@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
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
    <a href="group_chat.php"              class="ls-icon" data-t="Group Chat">🫂<span class="ls-lbl">Group Chat</span></a>
    <div class="ls-div"></div>
    <span class="ls-section">Explore</span>
    <a href="calendar.php"                class="ls-icon on" data-t="Calendar">📅<span class="ls-lbl">Calendar</span></a>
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
      <div class="ls-selfav" style="background:<?= $my_brd ?>; padding: 2.5px; border: none;">
    <div style="width:100%; height:100%; border-radius:50%; background:linear-gradient(135deg,var(--coral),#FF9A8B); display:flex; align-items:center; justify-content:center; overflow:hidden;">
      <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
    </div>
  </div>
      <div class="ls-selfinfo"><span class="ls-selfname"><?=htmlspecialchars(explode('@',$username)[0])?></span><span class="ls-selfrole">Memory Keeper</span></div>
    </a>
  </div>
</aside>

<!-- ════ MAIN CARD ════ -->
<div class="main-card">

  <!-- topbar -->
  <div class="mc-top">
    <div class="mc-title">📅 Calendar</div>
    <!-- view switcher -->
    <div class="view-tabs">
      <a href="<?=qp(['view'=>'month','day'=>''])?>" class="vt <?=$view==='month'?'on':''?>">📅 Month</a>
      <a href="<?=qp(['view'=>'week','day'=>'','week_start'=>$view==='week'?($ws??''):strtotime('monday this week')])?>" class="vt <?=$view==='week'?'on':''?>">📆 Week</a>
      <a href="<?=qp(['view'=>'agenda','day'=>''])?>" class="vt <?=$view==='agenda'?'on':''?>">📋 Agenda</a>
    </div>
    <div class="mc-spacer"></div>
    <a href="../profile.php" class="mc-uav-wrap">
      <div class="mc-uav" style="background:<?= $my_brd ?>; padding: 2.5px; border: none;">
    <div style="width:100%; height:100%; border-radius:50%; background:linear-gradient(135deg,var(--coral),#FF9A8B); display:flex; align-items:center; justify-content:center; overflow:hidden;">
      <?php if(!empty($me['avatar_path'])):?><img src="../../<?=htmlspecialchars($me['avatar_path'])?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else:?><?=ini($username)?><?php endif;?>
    </div>
  </div>
      <span class="mc-uname"><?=htmlspecialchars(explode('@',$username)[0])?></span>
    </a>
  </div>

  <!-- filter bar -->
  <div class="filter-bar">
    <span class="filter-label">Mood</span>
    <a href="<?=qp(['mood'=>'all'])?>" class="fp <?=$filter_mood==='all'?'on':''?>">All</a>
    <?php foreach($mood_ico as $m=>$ico):?>
    <a href="<?=qp(['mood'=>$m])?>" class="fp <?=$filter_mood===$m?'on':''?>"><?=$ico?> <?=$m?></a>
    <?php endforeach;?>
    <div class="filter-sep"></div>
    <span class="filter-label">Status</span>
    <a href="<?=qp(['status'=>'all'])?>"    class="fp <?=$filter_status==='all'?'on':''?>">All</a>
    <a href="<?=qp(['status'=>'open'])?>"   class="fp <?=$filter_status==='open'?'on':''?>">🔓 Open</a>
    <a href="<?=qp(['status'=>'sealed'])?>" class="fp <?=$filter_status==='sealed'?'on':''?>">🔒 Sealed</a>
  </div>

  <div class="mc-body">

    <?php if($view==='month'): ?>
    <!-- ════ MONTH VIEW ════ -->

    <!-- year heatmap strip -->
    <div class="year-strip">
      <?php for($m=1;$m<=12;$m++):
        $ym  = sprintf('%04d-%02d', $year, $m);
        $cnt = $year_counts[$ym] ?? 0;
        $isActive = $m === $month;
      ?>
      <a href="<?=qp(['month'=>$m,'year'=>$year,'day'=>''])?>" class="ys-cell <?=$isActive?'active-month':''?> <?=$cnt>0?'has-vaults':''?>">
        <span class="ys-month"><?=date('M',mktime(0,0,0,$m,1,$year))?></span>
        <span class="ys-count"><?=$cnt?></span>
        <?php if($cnt>0 && !$isActive):?><div class="ys-dot"></div><?php endif;?>
      </a>
      <?php endfor;?>
    </div>

    <!-- month nav -->
    <div class="month-nav">
      <div class="month-name"><?=$month_name?></div>
      <div class="nav-btns">
        <a href="<?=qp(['month'=>$prev_month,'year'=>$prev_year,'day'=>''])?>" class="mnav-btn">‹</a>
        <a href="<?=qp(['month'=>date('n'),'year'=>date('Y'),'day'=>''])?>" class="today-btn">Today</a>
        <a href="<?=qp(['month'=>$next_month,'year'=>$next_year,'day'=>''])?>" class="mnav-btn">›</a>
      </div>
    </div>

    <!-- grid -->
    <div class="cal-grid">
      <?php foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $dh):?>
      <div class="cal-header"><?=$dh?></div>
      <?php endforeach;?>
      <?php for($i=0;$i<$first_day;$i++):?><div class="cal-day empty"></div><?php endfor;?>
      <?php for($d=1;$d<=$days_in_month;$d++):
        $ds   = sprintf('%04d-%02d-%02d',$year,$month,$d);
        $dvs  = $vault_map[$ds] ?? [];
        $cls  = 'cal-day';
        if($ds===$today_str)   $cls.=' today';
        if(!empty($dvs))       $cls.=' has-vault';
        if($ds===$selected_date) $cls.=' selected';
      ?>
      <a href="<?=qp(['day'=>$d,'month'=>$month,'year'=>$year])?>" class="<?=$cls?>">
        <span class="day-num"><?=$d?></span>
        <?php if(!empty($dvs)):?>
        <div class="day-emojis">
          <?php $shown=0; foreach($dvs as $v):
            if($shown>=3) break;
            echo '<span class="day-mood">'.($mood_ico[$v['mood']]??'💜').'</span>';
            $shown++;
          endforeach;
          if(count($dvs)>3) echo '<span class="day-more">+'. (count($dvs)-3).'</span>';
          ?>
        </div>
        <?php endif;?>
      </a>
      <?php endfor;?>
    </div>

    <!-- day detail -->
    <?php if($selected_date):
      $disp = date('l, F j, Y', strtotime($selected_date));
    ?>
    <div class="day-detail">
      <div class="dd-head">
        <span class="dd-date">📅 <?=$disp?></span>
        <a href="<?=qp(['day'=>''])?>" class="dd-close">✕</a>
      </div>
      <?php if($day_vaults):?>
      <div class="dd-vaults">
        <?php foreach($day_vaults as $v):
          $open = strtotime($v['unlock_date']) <= time();
          $mico = $mood_ico[$v['mood']]??'💜';
          $mcol = $mood_col[$v['mood']]??'#FF6B5B';
          $mbg  = $mood_bg[$v['mood']] ??'#FFE8E4';
        ?>
        <a href="view_vault.php?id=<?=$v['id']?>" class="dd-vault">
          <div class="dd-v-ico" style="background:<?=$mbg?>;color:<?=$mcol?>"><?=$mico?></div>
          <div class="dd-v-info">
            <div class="dd-v-title"><?=htmlspecialchars($v['title'])?></div>
            <div class="dd-v-meta">🕐 <?=date('g:i A',strtotime($v['unlock_date']))?> · <?=htmlspecialchars($v['mood'])?> · <?=htmlspecialchars($v['visibility'])?></div>
          </div>
          <span class="dd-v-st <?=$open?'dvs-open':'dvs-locked'?>"><?=$open?'🔓 Open':'🔒 Sealed'?></span>
        </a>
        <?php endforeach;?>
      </div>
      <?php else:?>
      <div style="text-align:center;padding:1.2rem;color:var(--txt3)">
        <div style="font-size:1.8rem;margin-bottom:.4rem">📭</div>
        <div style="font-size:.8rem;font-weight:700;color:var(--txt2);margin-bottom:.6rem">No capsules on this day</div>
        <a href="vault_form.php" style="font-size:.75rem;font-weight:700;color:var(--coral);text-decoration:none">➕ Seal a vault →</a>
      </div>
      <?php endif;?>
    </div>
    <?php endif;?>

    <?php elseif($view==='week'): ?>
    <!-- ════ WEEK VIEW ════ -->
    <div class="month-nav">
      <div class="month-name" style="font-size:1rem"><?=$week_label?></div>
      <div class="nav-btns">
        <a href="<?=qp(['view'=>'week','week_start'=>$prev_week,'day'=>''])?>" class="mnav-btn">‹</a>
        <a href="<?=qp(['view'=>'week','week_start'=>strtotime('monday this week'),'day'=>''])?>" class="today-btn">This Week</a>
        <a href="<?=qp(['view'=>'week','week_start'=>$next_week,'day'=>''])?>" class="mnav-btn">›</a>
      </div>
    </div>
    <div class="week-grid">
      <?php foreach($week_days as $wd):
        $isToday = $wd['date'] === $today_str;
      ?>
      <div class="week-col <?=$isToday?'today-col':''?>">
        <div class="week-col-head">
          <span class="wc-day-name"><?=$wd['label']?></span>
          <span class="wc-day-num"><?=$wd['num']?></span>
        </div>
        <div class="week-col-body">
          <?php if($wd['vaults']):
            foreach($wd['vaults'] as $v):
              $open = strtotime($v['unlock_date']) <= time();
              $mico = $mood_ico[$v['mood']]??'💜';
              $mcol = $mood_col[$v['mood']]??'#FF6B5B';
              $mbg  = $mood_bg[$v['mood']] ??'#FFE8E4';
          ?>
          <a href="view_vault.php?id=<?=$v['id']?>" class="week-vault" style="background:<?=$mbg?>">
            <span class="wv-mood"><?=$mico?></span>
            <span class="wv-title"><?=htmlspecialchars($v['title'])?></span>
            <span class="wv-time"><?=date('g:i A',strtotime($v['unlock_date']))?></span>
            <span class="wv-badge" style="background:<?=$open?'var(--teal-l)':'var(--surf)'?>;color:<?=$open?'var(--teal)':'var(--txt3)'?>"><?=$open?'🔓':'🔒'?></span>
          </a>
          <?php endforeach;
          else:?>
          <div class="week-empty">–</div>
          <?php endif;?>
        </div>
      </div>
      <?php endforeach;?>
    </div>

    <?php elseif($view==='agenda'): ?>
    <!-- ════ AGENDA VIEW ════ -->
    <?php if($agenda_vaults):
      foreach($agenda_vaults as $ym=>$vaults):
        $grp_label = date('F Y', strtotime($ym.'-01'));
        $grp_cnt   = count($vaults);
    ?>
    <div class="agenda-group">
      <div class="agenda-month-hd">
        <span class="agenda-month-label"><?=$grp_label?></span>
        <span class="agenda-month-badge"><?=$grp_cnt?> vault<?=$grp_cnt!==1?'s':''?></span>
        <div class="agenda-month-line"></div>
      </div>
      <?php foreach($vaults as $idx=>$v):
        $open  = strtotime($v['unlock_date']) <= time();
        $mico  = $mood_ico[$v['mood']]??'💜';
        $mcol  = $mood_col[$v['mood']]??'#FF6B5B';
        $mbg   = $mood_bg[$v['mood']] ??'#FFE8E4';
        $isToday = date('Y-m-d',strtotime($v['unlock_date'])) === $today_str;
        $cd    = diff_label(strtotime($v['unlock_date']));
      ?>
      <a href="view_vault.php?id=<?=$v['id']?>" class="agenda-row <?=$isToday?'today-row':''?>" style="animation-delay:<?=.03*min($idx,15)?>s">
        <div class="ag-date">
          <span class="ag-date-num"><?=date('j',strtotime($v['unlock_date']))?></span>
          <span class="ag-date-day"><?=date('D',strtotime($v['unlock_date']))?></span>
        </div>
        <div class="ag-date-divider"></div>
        <div class="ag-ico" style="background:<?=$mbg?>;color:<?=$mcol?>"><?=$mico?></div>
        <div class="ag-content">
          <div class="ag-title"><?=htmlspecialchars($v['title'])?></div>
          <div class="ag-meta">
            <span>🕐 <?=date('g:i A',strtotime($v['unlock_date']))?></span>
            <span class="ag-tag" style="background:<?=$mbg?>;color:<?=$mcol?>"><?=$mico?> <?=htmlspecialchars($v['mood'])?></span>
            <span style="display:inline-flex;align-items:center;gap:.18rem">
              <?=$v['visibility']==='public'?'🌍':($v['visibility']==='friends'?'👥':'🔒')?>
              <?=ucfirst($v['visibility'])?>
            </span>
          </div>
        </div>
        <div class="ag-right">
          <span class="ag-status <?=$open?'ags-open':'ags-sealed'?>"><?=$open?'🔓 Open':'🔒 Sealed'?></span>
          <?php if(!$open):?><span class="ag-cd">⏳ <?=$cd?></span><?php endif;?>
        </div>
      </a>
      <?php endforeach;?>
    </div>
    <?php endforeach;
    else:?>
    <div style="text-align:center;padding:4rem;color:var(--txt3)">
      <div style="font-size:3rem;margin-bottom:.6rem">📋</div>
      <div style="font-family:'Sora',sans-serif;font-size:.9rem;font-weight:700;color:var(--txt2);margin-bottom:.4rem">No capsules match your filters</div>
      <a href="vault_form.php" style="font-size:.78rem;font-weight:700;color:var(--coral);text-decoration:none">➕ Seal your first capsule →</a>
    </div>
    <?php endif;?>

    <?php endif;?>

  </div><!-- /mc-body -->
</div><!-- /main-card -->

<!-- ════ RIGHT PANEL ════ -->
<div class="r-panel">
  <div class="rp-inner">
    <div class="rp-head">
      <div class="rp-head-t">Vault Timeline</div>
      <div class="rp-head-s"><?=$total?> total · <?=$locked?> sealed</div>
    </div>
    <div class="rp-stats">
      <div class="rp-stat"><span class="rp-stat-v"><?=$total?></span><span class="rp-stat-l">Total</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$this_month?></span><span class="rp-stat-l"><?=$month_name?></span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$unlocked?></span><span class="rp-stat-l">Unlocked</span></div>
      <div class="rp-stat"><span class="rp-stat-v"><?=$locked?></span><span class="rp-stat-l">Sealed</span></div>
    </div>
    <div class="rp-div"></div>
    <!-- mood breakdown -->
    <?php if($mood_dist): $maxm=max($mood_dist);?>
    <div class="rp-sec">Mood Breakdown</div>
    <div class="rp-moods">
      <?php foreach($mood_dist as $m=>$cnt): $pct=round(($cnt/$maxm)*100);?>
      <div class="rp-mood-row">
        <span class="rp-mood-ico"><?=$mood_ico[$m]??'💜'?></span>
        <div class="rp-mood-bar-wrap"><div class="rp-mood-bar" style="width:<?=$pct?>%"></div></div>
        <span class="rp-mood-count"><?=$cnt?></span>
      </div>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <!-- upcoming -->
    <?php if($upcoming):?>
    <div class="rp-sec">Upcoming Unlocks</div>
    <div class="rp-upcoming">
      <?php foreach($upcoming as $v):
        $mico = $mood_ico[$v['mood']]??'💜';
        $cd   = diff_label(strtotime($v['unlock_date']));
      ?>
      <a href="view_vault.php?id=<?=$v['id']?>" class="rp-up">
        <span class="rp-up-ico"><?=$mico?></span>
        <div class="rp-up-info">
          <span class="rp-up-t"><?=htmlspecialchars($v['title'])?></span>
          <span class="rp-up-d"><?=date('M j · g:i A',strtotime($v['unlock_date']))?></span>
        </div>
        <span class="rp-cd">⏳ <?=$cd?></span>
      </a>
      <?php endforeach;?>
    </div>
    <div class="rp-div"></div>
    <?php endif;?>
    <div class="rp-cta">
      <a href="vault_form.php" class="rp-btn solid">➕ Seal New Vault</a>
      <a href="my_vaults.php"  class="rp-btn ghost">🛡️ My Capsules</a>
    </div>
  </div>
</div>

</div><!-- /root -->
<script>
const dot=document.getElementById('cur-dot'),ring=document.getElementById('cur-ring');
let mx=0,my=0,rx=0,ry=0;
document.addEventListener('mousemove',e=>{mx=e.clientX;my=e.clientY;dot.style.left=mx+'px';dot.style.top=my+'px'});
(function t(){rx+=(mx-rx)*.14;ry+=(my-ry)*.14;ring.style.left=rx+'px';ring.style.top=ry+'px';requestAnimationFrame(t)})();
document.querySelectorAll('a,button,.cal-day.has-vault,.week-vault,.agenda-row,.rp-up,.ys-cell').forEach(el=>{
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