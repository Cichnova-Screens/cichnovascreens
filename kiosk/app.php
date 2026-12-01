<?php
/**
 * index.php — veřejný infokiosek. Nahrajte na server spolu s config.php,
 * db.php a api.php (do stejné složky). Obsah (texty, dlaždice, karty,
 * kontakty, pedagogové, režimy) se načítá z databáze — spravuje se
 * v admin.html.
 */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
/* Blokace externích webů: iframy smí načítat jen vlastní doménu kiosku (cichnovabrno.papousek.eu). */
header("Content-Security-Policy: frame-src 'self'; object-src 'none'; base-uri 'self'");
/* true = relativní URL nebo stejný host jako kiosk; cokoli jiného je externí web */
function kiosk_is_local_url(string $u): bool {
    $u = trim($u);
    if ($u === '') return true;
    if (!preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $u)) return true; // relativní cesta
    $h = strtolower((string)parse_url(preg_match('~^//~', $u) ? 'https:' . $u : $u, PHP_URL_HOST));
    $me = strtolower(preg_replace('~:\d+$~', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    return $h !== '' && $h === $me;
}
if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) ob_start('ob_gzhandler'); // menší přenos HTML
require_once __DIR__ . '/db.php';
$pdo = db();
require_once __DIR__ . '/../shared/central-maintenance.php';
if(cs_central_on($pdo,'inavi')){header('Cache-Control: no-store');echo '<!doctype html><html lang="cs"><meta charset="utf-8"><title>Údržba</title><body style="background:#101828;color:white;font:20px system-ui"><script src="/shared/central-guard.js" data-target="inavi" data-reload="1"></script></body></html>';exit;}

$settingsRows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
$settings = [];
foreach ($settingsRows as $r) $settings[$r['key']] = $r['value'];

/* Režim údržby: kiosek je zablokovaný, zobrazí se jen jednoduchá stránka (maintenance.php). */
if (($settings['maintenance'] ?? '0') === '1') {
    require __DIR__ . '/maintenance.php';
    exit;
}

$marqueeItems = [];
if (!empty($settings['marquee_items'])) {
    $decoded = json_decode($settings['marquee_items'], true);
    if (is_array($decoded)) $marqueeItems = $decoded;
}
if (!$marqueeItems) $marqueeItems = ['Vítejte na infokiosku.'];

/* Jednorázově přidá dlaždici "Web školy" (potom ji lze upravit/smazat v administraci). */
if (false) { /* dlaždice "Web školy" je zakázaná – externí weby jsou na kiosku blokované */
    try {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE iframe_url = ?');
        $exists->execute(['https://cichnovabrno.cz']);
        if (!(int)$exists->fetchColumn()) {
            $mx = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM tiles')->fetchColumn();
            $pdo->prepare('INSERT INTO tiles (icon, title, description, screen, iframe_url, is_soon, sort_order) VALUES (?,?,?,?,?,?,?)')
                ->execute(['globe', 'Web školy', 'cichnovabrno.cz', '', 'https://cichnovabrno.cz', 0, $mx + 1]);
        }
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['seed_tile_web_skoly', '1']);
    } catch (Throwable $e) { /* kiosek běží dál i bez dlaždice */ }
}
/* Jednorázově přidá dlaždici "Čichnova Flappy Game" (potom ji lze upravit/smazat v administraci). */
if (($settings['seed_tile_flappy'] ?? '') !== '1') {
    try {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE iframe_url = ?');
        $exists->execute(['flappy.html']);
        if (!(int)$exists->fetchColumn()) {
            $mx = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM tiles')->fetchColumn();
            $pdo->prepare('INSERT INTO tiles (icon, title, description, screen, iframe_url, is_soon, sort_order) VALUES (?,?,?,?,?,?,?)')
                ->execute(['gamepad', 'Čichnova Flappy Game', 'Zahraj si hru', '', 'flappy.html', 0, $mx + 1]);
        }
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['seed_tile_flappy', '1']);
    } catch (Throwable $e) { /* kiosek běží dál i bez dlaždice */ }
}
/* Jednorázově přidá dlaždici "HitParáda" (potom ji lze upravit/smazat v administraci). */
if (($settings['seed_tile_hitparada'] ?? '') !== '1') {
    try {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE screen = ?');
        $exists->execute(['hitparada']);
        if (!(int)$exists->fetchColumn()) {
            $mx = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM tiles')->fetchColumn();
            $pdo->prepare('INSERT INTO tiles (icon, title, description, screen, iframe_url, is_soon, sort_order) VALUES (?,?,?,?,?,?,?)')
                ->execute(['music', 'HitParáda', 'Přidej písničku a hlasuj', 'hitparada', '', 0, $mx + 1]);
        }
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['seed_tile_hitparada', '1']);
    } catch (Throwable $e) { /* kiosek běží dál i bez dlaždice */ }
}
/* Záložky uvnitř sloučené sekce Aktuality / Iniciativy / Školní projekty */
$__subtabs = function (string $active): string {
    $h = '<div class="subtabs">';
    foreach ([['aktuality', 'newspaper', 'Aktuality'], ['studenti', 'user-graduate', 'Iniciativy'], ['projekty', 'diagram-project', 'Školní projekty']] as [$id, $ic, $label]) {
        $h .= '<button type="button" class="subtab' . ($id === $active ? ' active' : '') . '" data-subtab="' . $id . '"><i class="fas fa-' . $ic . '"></i>' . $label . '</button>';
    }
    return $h . '</div>';
};
$tiles = $pdo->query('SELECT * FROM tiles ORDER BY sort_order, id')->fetchAll();
ensure_cards_url($pdo);
$allCards = $pdo->query('SELECT * FROM cards ORDER BY sort_order, id')->fetchAll();
$cardsProjekty = array_values(array_filter($allCards, fn($c) => $c['section'] === 'projekty'));
$cardsStudenti = array_values(array_filter($allCards, fn($c) => $c['section'] === 'studenti'));
$cardDetails = [];
foreach ($allCards as $c) {
    $fullText = trim((string)($c['detail'] ?? ''));
    $cardDetails[$c['id']] = [
        'tag' => $c['tag'],
        'title' => $c['title'],
        'text' => $fullText !== '' ? $fullText : (string)$c['description'],
        'url' => '',
    ];
}
/* Dlaždice s vlastním obsahem se otevírají ve stejném okně jako detail karty (klíč t<id>) */
foreach ($tiles as $t) {
    $tc = trim((string)($t['content'] ?? ''));
    if ($tc === '') continue;
    $tu = trim((string)($t['iframe_url'] ?? ''));
    $cardDetails['t' . $t['id']] = [
        'tag' => '',
        'title' => $t['title'],
        'text' => $tc,
        'url' => '',
    ];
}
/* Jednorázový přenos podrobností o pedagozích (kabinet, telefon, e-mail, předměty) do databáze,
   aby šly upravovat v administraci. Dál platí jen databáze. */
$__tdStatic = (($settings['seed_teacher_details'] ?? '') !== '1')
    ? (json_decode(@file_get_contents(__DIR__ . '/teacher_seed.json') ?: '{}', true) ?: [])
    : []; /* soubor se čte jen do prvního přenosu, potom ne */
if (($settings['seed_teacher_details'] ?? '') !== '1' && $__tdStatic) {
    try {
        $up = $pdo->prepare("UPDATE teachers SET role = ?, kabinet = ?, phone = ?, email = ?, subjects = ? WHERE url = ? AND kabinet = '' AND phone = '' AND email = '' AND (subjects IS NULL OR subjects = '')");
        foreach ($__tdStatic as $u => $d) {
            $up->execute([(string)($d['role'] ?? ''), (string)($d['kabinet'] ?? ''), (string)($d['phone'] ?? ''), (string)($d['email'] ?? ''), implode("\n", $d['subjects'] ?? []), $u]);
        }
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')->execute(['seed_teacher_details', '1']);
    } catch (Throwable $e) { /* kiosek běží dál */ }
}
$teachers = $pdo->query('SELECT * FROM teachers ORDER BY sort_order, id')->fetchAll(); /* SELECT * : kiosek běží i když se nové sloupce ještě nepodařilo doplnit */
$__teacherData = [];
foreach ($teachers as $t) {
    if (($t['url'] ?? '') === '') continue;
    foreach (['role', 'kabinet', 'phone', 'email', 'subjects'] as $__k) if (!isset($t[$__k])) $t[$__k] = '';
    $subj = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($t['subjects'] ?? '')))));
    $__teacherData[$t['url']] = ['name' => $t['name'], 'role' => $t['role'], 'kabinet' => $t['kabinet'], 'phone' => $t['phone'], 'email' => $t['email'], 'subjects' => $subj,
        'loaded' => ($t['kabinet'] . $t['phone'] . $t['email'] . $t['role'] !== '' || $subj)];
}

$modes = $pdo->query('SELECT * FROM modes ORDER BY sort_order, id')->fetchAll();
$__btnByMode = [];
foreach ($pdo->query('SELECT * FROM mode_buttons ORDER BY sort_order, id')->fetchAll() as $__b) $__btnByMode[$__b['mode_id']][] = $__b; /* jeden dotaz místo jednoho na každý režim */
foreach ($modes as &$m) { $m['buttons'] = $__btnByMode[$m['id']] ?? []; }
unset($m);
foreach (builtin_modes() as $__bm) { if (!array_filter($modes, fn($m) => $m['id'] === $__bm['id'])) $modes[] = $__bm; }

$activeModeId = $settings['active_mode_id'] ?? 'native';
if ($activeModeId !== 'native' && !array_filter($modes, fn($m) => $m['id'] === $activeModeId)) {
    $activeModeId = 'native'; // aktivní režim byl mezitím smazán
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<script>
/* po obnovení vždy čistý start nahoře (prohlížeč si jinak pamatuje pozici rolování) */
try{ history.scrollRestoration='manual'; }catch(e){}
(function(){
  function top(){ try{ window.scrollTo({top:0,left:0,behavior:'instant'}); var m=document.querySelector('main'); if(m) m.scrollTo({top:0,left:0,behavior:'instant'}); }catch(e){} }
  window.addEventListener('DOMContentLoaded',top); window.addEventListener('load',top); window.addEventListener('pageshow',top);
})();
</script>
<script src="kiosk-lock.js?v=2"></script>
<title><?php echo htmlspecialchars($settings['page_title'] ?? 'Infokiosek'); ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
  --orange:#ED6B06; --blue:#00A0DD; --cyan:#00C8D2;
  padding-top:env(safe-area-inset-top,0px); padding-bottom:env(safe-area-inset-bottom,0px); box-sizing:border-box;
}
*{box-sizing:border-box;}
html,body{height:100%;margin:0;}
body{
  font-family:'Inter',sans-serif;color:#e2e8f0;display:flex;overflow:hidden;position:relative;
  background:linear-gradient(135deg,#0a0a2a 0%,#1a1a3a 100%);
}
body::before{content:'';position:fixed;inset:0;z-index:-2;
  background:radial-gradient(ellipse at 20% 30%, rgba(237,107,6,.28) 0%, transparent 50%),
             radial-gradient(ellipse at 80% 60%, rgba(0,160,221,.28) 0%, transparent 50%),
             radial-gradient(ellipse at 50% 85%, rgba(0,200,210,.18) 0%, transparent 60%);
}

h1,h2,h3,.brand{font-family:'Inter',sans-serif;}
.glass{background:rgba(20,20,50,.9);border:1px solid rgba(255,255,255,.08);box-shadow:0 10px 40px rgba(0,0,0,.3);}

/* ---------- STÁLE NĚCO HLEDÁTE? (20 s nečinnosti -> dotaz, +10 s -> obnovení stránky) ---------- */
#still{position:fixed;inset:0;z-index:200;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.9);padding:30px;}
#still.open{display:flex;}
#still .sbox{width:100%;max-width:520px;text-align:center;background:linear-gradient(135deg,#1a1a3a,#0a0a2a);border:1px solid rgba(255,255,255,.14);border-radius:28px;padding:34px 28px;box-shadow:0 16px 50px rgba(0,0,0,.5);}
#still h2{margin:0 0 10px;font-size:30px;font-weight:800;color:#fff;}
#still p{margin:0 0 22px;font-size:18px;color:#94a3b8;}
#still p b{color:var(--orange);font-weight:800;}
#still button{font:inherit;font-weight:800;font-size:20px;color:#fff;background:var(--orange);border:0;border-radius:16px;padding:16px 34px;cursor:pointer;}
/* ---------- IDLE ---------- */
#idle{position:fixed;inset:0;z-index:50;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:28px;cursor:pointer;background:rgba(5,5,20,.9);}
.idle-logo{background:#fff;border-radius:26px;padding:22px 30px;box-shadow:0 16px 50px rgba(0,0,0,.5);}
.idle-logo img{width:150px;display:block;}
#idle .tap{font-weight:800;font-size:22px;color:#fff;letter-spacing:.02em;}
#idle .tap span{color:var(--orange);}
.pulse{width:64px;height:64px;border-radius:50%;border:2px solid var(--orange);display:flex;align-items:center;justify-content:center;color:#fff;position:relative;}
.pulse::after{content:'';position:absolute;inset:-2px;border-radius:50%;border:2px solid rgba(237,107,6,.6);animation:pulse 1.8s ease-out infinite;will-change:transform,opacity;}
@keyframes pulse{0%{transform:scale(1);opacity:.8;}100%{transform:scale(1.9);opacity:0;}}

/* ---------- SIDEBAR ---------- */
nav.side{width:130px;flex-shrink:0;background:rgba(10,10,42,.97);border-right:1px solid rgba(255,255,255,.1);
  display:flex;flex-direction:column;align-items:center;padding:24px 0;height:var(--app-h,100vh);position:relative;z-index:10;overflow-y:auto;overflow-x:hidden;scrollbar-width:none;}
nav.side::-webkit-scrollbar{display:none;}
.logo-plate{background:#fff;border-radius:16px;padding:10px 12px;margin-bottom:14px;box-shadow:0 6px 18px rgba(0,0,0,.35);}
.logo-mark{width:72px;display:block;}
.brand{font-size:10px;text-align:center;line-height:1.3;color:#94a3b8;padding:0 10px;margin-bottom:20px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;}
.navbtn{width:102px;padding:14px 6px;margin-bottom:8px;border-radius:14px;background:transparent;border:none;color:#94a3b8;font-weight:700;font-size:12.5px;
  display:flex;flex-direction:column;align-items:center;gap:7px;cursor:pointer;transition:background .15s ease,color .15s ease,box-shadow .15s ease;}
.navbtn .ic{font-size:19px;}
.navbtn.active{background:linear-gradient(135deg,var(--orange),#ff8c3d);color:#fff;box-shadow:0 6px 18px rgba(237,107,6,.45);}
.navbtn:active{transform:scale(.95);}
.navbtn.home{width:64px;height:64px;padding:0;border-radius:50%;background:#fff;color:#0a0a2a;margin:0 auto 16px;box-shadow:0 6px 16px rgba(0,0,0,.35);display:flex;justify-content:center;align-items:center;}
.navbtn.home .ic{font-size:20px;display:flex;align-items:center;justify-content:center;line-height:1;}
.navbtn.home span:last-child{display:none;}
.navbtn.home.active{background:linear-gradient(135deg,var(--orange),#ff8c3d);color:#fff;}
.nav-divider{width:56px;height:1px;background:rgba(255,255,255,.12);margin:0 0 16px;}
.clock{margin-top:auto;text-align:center;color:#64748b;font-size:11px;line-height:1.5;}
.clock b{display:block;font-size:20px;color:#fff;font-variant-numeric:tabular-nums;}

/* ---------- POSUVNÁ LIŠTA (jednotná, tenká, v barvách kiosku) ---------- */
*{scrollbar-width:thin;scrollbar-color:rgba(237,107,6,.75) rgba(255,255,255,.04);}
::-webkit-scrollbar{width:10px;height:10px;}
::-webkit-scrollbar-track{background:rgba(255,255,255,.04);border-radius:10px;margin:8px 0;}
::-webkit-scrollbar-thumb{background:linear-gradient(180deg,var(--orange),#ff8c3d 55%,var(--cyan));border-radius:10px;border:2px solid rgba(10,10,42,.9);min-height:48px;}
::-webkit-scrollbar-thumb:hover{background:linear-gradient(180deg,#ff8c3d,var(--cyan));}
::-webkit-scrollbar-corner{background:transparent;}

/* ---------- MAIN ---------- */
main{flex:1;height:var(--app-h,100vh);overflow-y:auto;position:relative;z-index:5;}
.screen{display:none;}
.screen.active{display:block;animation:fade .3s ease;}
@keyframes fade{from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);}}

.pagehead{padding:36px 44px 18px;}
.eyebrow{color:var(--orange);font-weight:800;font-size:12.5px;letter-spacing:.04em;text-transform:uppercase;}
.pagehead h1{font-size:28px;margin:6px 0 8px;font-weight:800;color:#fff;}
.pagehead p{color:#94a3b8;font-size:15px;max-width:600px;margin:0;}
.body-pad{padding:0 44px 44px;}

/* Hero panel (home) */
.hero-panel{margin:24px 44px 20px;border-radius:22px;overflow:hidden;}
.hero-top{background:linear-gradient(135deg, rgba(237,107,6,.9), rgba(0,160,221,.85));padding:34px 38px;}
.hero-top h1{font-size:30px;margin:6px 0 8px;font-weight:800;color:#fff;}
.hero-top p{color:rgba(255,255,255,.9);margin:0;max-width:520px;font-size:15px;}
.hero-top .addr{font-size:13px;color:rgba(255,255,255,.75);margin-top:16px;}
.marquee-wrap{background:rgba(0,0,0,.35);overflow:hidden;white-space:nowrap;padding:11px 0;border-top:1px solid rgba(255,255,255,.08);}
.marquee{display:inline-block;will-change:transform;animation:marquee 32s linear infinite;font-weight:700;font-size:13px;color:#fff;}
.marquee i{color:var(--orange);margin:0 10px 0 30px;}
html.paused .marquee{animation-play-state:paused;}
@keyframes marquee{0%{transform:translateX(0);}100%{transform:translateX(-50%);}}

/* Tiles */
.tiles{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;}
.tile{position:relative;border-radius:18px;padding:22px;cursor:pointer;transition:transform .12s ease,box-shadow .12s ease;}
.tile:active{transform:scale(.97);}
.tile:not(.soon):hover{box-shadow:0 12px 30px rgba(237,107,6,.15);}
.tile.soon{border-style:dashed;border-color:rgba(237,107,6,.4)!important;}
.tile .ic-badge{width:44px;height:44px;border-radius:12px;background:rgba(237,107,6,.18);border:1px solid rgba(237,107,6,.35);display:flex;align-items:center;justify-content:center;margin-bottom:14px;color:var(--orange);font-size:18px;}
.tile h3{margin:0 0 6px;font-size:16px;color:#fff;}
.tile span.desc{color:#94a3b8;font-size:12.5px;}
.badge-soon{position:absolute;top:14px;right:14px;background:rgba(237,107,6,.18);color:var(--orange);font-size:9.5px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;padding:4px 9px;border-radius:20px;border:1px solid rgba(237,107,6,.4);}

/* Category header bars per section */
.cat-panel{border-radius:22px;overflow:hidden;margin-bottom:0;}
.cat-bar{padding:16px 26px;color:#fff;font-weight:800;font-size:17px;display:flex;align-items:center;gap:10px;}
.cat-bar.orange{background:linear-gradient(90deg,var(--orange),#d92b2b);}
.cat-bar.blue{background:linear-gradient(90deg,#2563eb,#4f46e5);}
.cat-bar.teal{background:linear-gradient(90deg,#0d9488,var(--cyan));}
.cat-bar.amber{background:linear-gradient(90deg,#d97706,var(--orange));}
.cat-bar.slate{background:linear-gradient(90deg,#334155,#0a0a2a);}

/* Cards */
.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:24px;}
.card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:20px;cursor:pointer;transition:transform .12s ease,border-color .12s ease,background .12s ease;}
.card:active{transform:scale(.97);}
.card.expand:hover{border-color:rgba(237,107,6,.4);background:rgba(255,255,255,.07);}
.card.expand .more{margin-top:2px;color:var(--orange);font-size:11.5px;font-weight:800;letter-spacing:.02em;display:flex;align-items:center;gap:6px;}
.info-row.expand{cursor:pointer;transition:border-color .12s ease,background .12s ease;}
.info-row.expand:hover{border-color:rgba(237,107,6,.4);background:rgba(255,255,255,.07);}
.card .tag{display:inline-block;background:rgba(0,160,221,.15);color:#38bdf8;font-weight:800;font-size:10.5px;padding:4px 10px;border-radius:20px;margin-bottom:10px;letter-spacing:.02em;}
.card h3{font-size:16.5px;margin:0 0 8px;color:#fff;}
.card p{color:#94a3b8;font-size:13.5px;line-height:1.55;margin:0 0 10px;}
.card .date{color:#64748b;font-size:12px;font-weight:700;}

.info-row{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:18px 20px;display:flex;gap:14px;align-items:flex-start;}
.info-row .ic{font-size:18px;color:var(--orange);margin-top:2px;}
.info-row b{display:block;font-size:13.5px;color:#fff;margin-bottom:2px;}
.info-row span{color:#94a3b8;font-size:13px;}
.contact-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:24px;}

.section-title{font-size:18px;font-weight:800;margin:6px 0 14px;color:#fff;padding:0 24px;}

/* Jidelnicek */
.jd-days{display:flex;gap:10px;padding:20px 24px 4px;overflow-x:auto;scrollbar-width:none;}
.jd-days::-webkit-scrollbar{display:none;}
.jd-day-tab{flex:0 0 auto;min-width:78px;display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 14px 9px;border-radius:14px;
  background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);color:#cbd5e1;cursor:pointer;font-family:inherit;line-height:1.2;}
.jd-day-tab:active{transform:scale(.95);}
.jd-dow{font-weight:800;font-size:15px;color:#fff;}
.jd-date{font-weight:600;font-size:12px;color:#94a3b8;font-variant-numeric:tabular-nums;}
.jd-today{font-weight:800;font-size:10.5px;color:var(--orange);margin-top:1px;}
.jd-day-tab.active{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;box-shadow:0 6px 16px rgba(237,107,6,.35);}
.jd-day-tab.active .jd-date,.jd-day-tab.active .jd-today{color:rgba(255,255,255,.9);}
.jd-head{display:flex;align-items:baseline;gap:12px;padding:22px 26px 6px;}
.jd-head h2{margin:0;font-size:22px;font-weight:800;color:#fff;}
.jd-nowpill{font-size:11.5px;font-weight:800;color:var(--orange);border:1px solid rgba(237,107,6,.5);border-radius:20px;padding:2px 10px;}
.jd-list{padding:6px 26px 10px;}
.jd-meal{display:grid;grid-template-columns:150px 1fr;column-gap:22px;align-items:baseline;padding:15px 0;border-top:1px solid rgba(255,255,255,.07);}
.jd-meal:first-child{border-top:none;}
.jd-cat{color:#ffa565;font-weight:800;font-size:14px;}
.jd-name{color:#f1f5f9;font-size:16.5px;line-height:1.45;}
.jd-meal.main{padding:17px 18px;margin:4px -18px;border-top-color:transparent;border-radius:14px;background:linear-gradient(90deg,rgba(237,107,6,.16),rgba(237,107,6,.03) 75%);}
.jd-meal.main + .jd-meal{border-top-color:transparent;}
.jd-meal.main .jd-name{font-size:19.5px;font-weight:700;color:#fff;}
.jd-allergens{margin-top:8px;display:flex;flex-wrap:wrap;gap:5px;}
.jd-al{min-width:26px;height:22px;padding:0 6px;display:inline-flex;align-items:center;justify-content:center;border-radius:7px;
  background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:#cbd5e1;font-size:11.5px;font-weight:800;font-variant-numeric:tabular-nums;}
.jd-legend{margin:6px 26px 24px;padding-top:14px;border-top:1px solid rgba(255,255,255,.08);display:flex;flex-wrap:wrap;gap:6px 18px;color:#94a3b8;font-size:12.5px;line-height:1.4;}
.jd-legend b{color:#cbd5e1;font-weight:800;}
.jd-legend span{display:inline-flex;align-items:center;gap:6px;}
.jd-legend .jd-al{min-width:22px;height:20px;font-size:11px;}
.jd-empty,.jd-error{text-align:center;padding:34px 24px;color:#94a3b8;font-size:13.5px;}
.jd-error i,.jd-empty i{font-size:26px;color:var(--orange);margin-bottom:12px;display:block;}
html.narrow .jd-meal{grid-template-columns:1fr;row-gap:4px;}

/* Pedagogove */
.search-wrap{position:relative;margin:0 44px 22px;}
.search-wrap i{position:absolute;left:20px;top:50%;transform:translateY(-50%);color:#64748b;font-size:16px;}
.search-input{width:100%;padding:16px 20px 16px 50px;border-radius:16px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.05);color:#fff;font-size:15px;font-family:inherit;font-weight:600;}
.search-input::placeholder{color:#64748b;font-weight:500;}
.search-input:focus{outline:none;border-color:var(--orange);background:rgba(255,255,255,.08);}
.teacher-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;padding:0 44px 44px;}
.teacher-btn{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:14px 16px;cursor:pointer;text-align:left;transition:transform .12s ease,border-color .12s ease,background .12s ease;font-family:inherit;}
.teacher-btn:active{transform:scale(.97);}
.teacher-btn:hover{border-color:rgba(237,107,6,.4);background:rgba(255,255,255,.07);}
.teacher-btn .tic{flex-shrink:0;width:36px;height:36px;border-radius:10px;background:rgba(0,160,221,.18);border:1px solid rgba(0,160,221,.35);display:flex;align-items:center;justify-content:center;color:#38bdf8;font-size:14px;}
.teacher-btn .tname{color:#fff;font-size:13.5px;font-weight:700;line-height:1.3;}
.teacher-btn.hidden{display:none;}
.no-results{grid-column:1/-1;text-align:center;color:#64748b;padding:30px 0;font-size:14px;display:none;}
.no-results.show{display:block;}

/* Teacher detail modal (data card, no iframe) */
#teacher-modal{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.9);padding:30px;}
#teacher-modal.open{display:flex;}
.tm-box{width:100%;max-width:520px;max-height:calc(var(--app-h,100vh)*.85);overflow-y:auto;border-radius:22px;background:#12123a;border:1px solid rgba(255,255,255,.12);box-shadow:0 20px 60px rgba(0,0,0,.5);}
.tm-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;padding:26px 26px 18px;background:linear-gradient(135deg, rgba(237,107,6,.25), rgba(0,160,221,.2));border-bottom:1px solid rgba(255,255,255,.08);}
.tm-head .tm-avatar{width:52px;height:52px;border-radius:14px;background:rgba(237,107,6,.22);border:1px solid rgba(237,107,6,.4);display:flex;align-items:center;justify-content:center;color:var(--orange);font-size:22px;flex-shrink:0;}
.tm-head h2{margin:0 0 4px;font-size:19px;color:#fff;font-weight:800;line-height:1.3;}
.tm-head .tm-role{color:#94a3b8;font-size:12.5px;font-weight:600;}
.tm-close{background:rgba(255,255,255,.1);border:none;color:#fff;width:36px;height:36px;border-radius:12px;font-size:15px;cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.tm-close:active{transform:scale(.92);}
.tm-body{padding:22px 26px 26px;}
.tm-row{display:flex;align-items:center;gap:14px;padding:12px 0;border-bottom:1px solid rgba(255,255,255,.06);color:#e2e8f0;text-decoration:none;}
.tm-row:last-of-type{border-bottom:none;}
.tm-row .tm-ic{width:34px;height:34px;border-radius:10px;background:rgba(0,160,221,.15);color:#38bdf8;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;}
.tm-row .tm-label{font-size:10.5px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;font-weight:800;margin-bottom:2px;}
.tm-row .tm-value{font-size:14.5px;color:#fff;font-weight:700;}
.tm-subjects{margin-top:16px;}
.tm-subjects .tm-label{font-size:10.5px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;font-weight:800;margin-bottom:10px;}
.tm-chips{display:flex;flex-wrap:wrap;gap:8px;}
.tm-chip{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#cbd5e1;font-size:12px;font-weight:600;padding:6px 12px;border-radius:20px;}
.tm-empty{text-align:center;padding:20px 10px 6px;}
.tm-empty i{font-size:30px;color:#64748b;margin-bottom:14px;display:block;}
.tm-empty p{color:#94a3b8;font-size:13.5px;margin:0 0 20px;}
button.tm-openlink{border:none;font-family:inherit;cursor:pointer;}
.tm-openlink:active{transform:scale(.96);}
.cm-actions{padding:0 26px 26px;}
.tm-openlink{display:inline-flex;align-items:center;gap:10px;background:linear-gradient(135deg,var(--orange),#ff8c3d);color:#fff;text-decoration:none;font-weight:800;font-size:13.5px;padding:13px 22px;border-radius:30px;}

/* News detail modal (data card, no iframe) */
#news-modal{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.9);padding:30px;}
#news-modal.open{display:flex;}
#card-modal{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.9);padding:30px;}
#card-modal.open{display:flex;}
.nm-box{max-width:640px;}
.nm-content{color:#cbd5e1;font-size:14.5px;line-height:1.75;}
.nm-content p{margin:0 0 14px;}
.nm-content img{max-width:100%;height:auto;border-radius:14px;margin:6px 0 16px;display:block;}
.nm-content a{color:#38bdf8;}
.nm-content h1,.nm-content h2,.nm-content h3,.nm-content h4{color:#fff;font-size:16.5px;margin:18px 0 10px;}
.nm-content ul,.nm-content ol{margin:0 0 14px;padding-left:20px;}
.nm-content blockquote{border-left:3px solid var(--orange);margin:0 0 14px;padding:4px 0 4px 14px;color:#94a3b8;font-style:italic;}
.nm-content figure{margin:0 0 16px;}
.nm-content figcaption{color:#64748b;font-size:12px;margin-top:6px;}
.nm-loading{text-align:center;padding:30px 0;color:#94a3b8;font-size:13.5px;}
.nm-loading i{font-size:26px;color:var(--orange);margin-bottom:12px;display:block;}

/* Coming soon */
#soon .body-pad{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;height:var(--app-h,100vh);padding-top:0;}
.soon-badge{width:96px;height:96px;border-radius:26px;background:rgba(237,107,6,.15);border:2px dashed var(--orange);display:flex;align-items:center;justify-content:center;font-size:36px;color:var(--orange);margin-bottom:24px;}
#soon h1{font-size:26px;margin:0 0 10px;color:#fff;}
#soon p{color:#94a3b8;max-width:420px;margin:0 0 26px;}
.backbtn{background:linear-gradient(135deg,var(--orange),#ff8c3d);color:#fff;border:none;padding:14px 26px;border-radius:30px;font-weight:800;font-size:14px;cursor:pointer;}
.backbtn:active{transform:scale(.96);}

/* ---------- Záložky sloučené sekce + HitParáda ---------- */
.subtabs{display:flex;gap:10px;padding:0 44px 18px;flex-wrap:wrap;}
.subtab{display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);color:#cbd5e1;font-family:inherit;font-weight:800;font-size:14px;padding:12px 20px;border-radius:30px;cursor:pointer;}
.subtab:active{transform:scale(.96);}
.subtab.active{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;color:#fff;box-shadow:0 6px 18px rgba(237,107,6,.4);}
.hit-sched{padding:8px 24px 16px;}
.hit-sched-row{display:flex;gap:16px;align-items:baseline;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.07);font-size:14.5px;color:#e2e8f0;font-weight:600;}
.hit-sched-row:last-child{border-bottom:none;}
.hit-sched-row b{min-width:120px;color:var(--orange);font-weight:800;}
.hit-form{display:grid;grid-template-columns:1fr 1.4fr 1fr auto;gap:14px;align-items:end;padding:22px 24px 8px;}
.hit-form label{display:flex;flex-direction:column;gap:6px;color:#94a3b8;font-size:12px;font-weight:800;letter-spacing:.03em;text-transform:uppercase;}
.hit-in{padding:14px 18px!important;text-transform:none;letter-spacing:0;}
.hit-msg{display:none;margin:6px 24px 20px;padding:12px 16px;border-radius:12px;font-size:14px;font-weight:700;}
.hit-msg.ok{background:rgba(34,197,94,.15);color:#86efac;border:1px solid rgba(34,197,94,.35);}
.hit-msg.err{background:rgba(239,68,68,.15);color:#fca5a5;border:1px solid rgba(239,68,68,.35);}
.hit-empty{padding:26px 24px;color:#94a3b8;font-weight:700;font-size:14px;}
.hit-row{display:flex;align-items:center;gap:16px;padding:14px 24px;border-bottom:1px solid rgba(255,255,255,.07);}
.hit-row:last-child{border-bottom:none;}
.hit-rank{flex:none;width:40px;height:40px;border-radius:50%;background:rgba(255,255,255,.08);display:flex;align-items:center;justify-content:center;font-weight:800;color:#cbd5e1;}
.hit-row:nth-child(1) .hit-rank{background:linear-gradient(135deg,#fbbf24,#f59e0b);color:#1f1300;}
.hit-row:nth-child(2) .hit-rank{background:linear-gradient(135deg,#e2e8f0,#94a3b8);color:#0f172a;}
.hit-row:nth-child(3) .hit-rank{background:linear-gradient(135deg,#f59e6b,#c2410c);color:#fff;}
.hit-song{flex:1;min-width:0;}
.hit-song b{display:block;color:#fff;font-size:16px;}
.hit-song span{color:#94a3b8;font-size:13.5px;}
.hit-vote{flex:none;display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);color:#e2e8f0;font-family:inherit;font-weight:800;font-size:14px;padding:11px 18px;border-radius:30px;cursor:pointer;}
.hit-vote:active{transform:scale(.95);}
.hit-vote.on{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;color:#fff;}
@media (max-width:1100px){.hit-form{grid-template-columns:1fr 1fr;}}
.hit-form.hit-login{grid-template-columns:1fr auto;}
.hit-form.hit-addf{grid-template-columns:1.2fr 1fr auto;padding-top:14px;}
.hit-consent{display:flex;flex-wrap:wrap;align-items:center;gap:12px 32px;padding:6px 24px 4px}
.hit-gc{display:flex;gap:12px;align-items:center;padding:0;margin:0;font-size:15px;font-weight:700;letter-spacing:0;text-transform:none;color:#e2e8f0;cursor:pointer}.hit-gc input{flex:none;width:26px;height:26px;margin:0;accent-color:#ED6B06;cursor:pointer}
.hit-gn{flex:1 0 100%;margin:0;padding:0 0 4px;color:#94a3b8;font-size:12.5px;line-height:1.5;font-weight:500;max-width:980px}.hit-gn b{color:#e2e8f0}
.hit-note{padding:0 24px 18px;color:#94a3b8;font-size:12.5px;font-weight:600;}
.hit-who{display:flex;align-items:center;gap:14px;padding:18px 24px 0;}
.hit-who>i{font-size:32px;color:var(--orange);}
.hit-who>div{flex:1;min-width:0;}
.hit-who b{display:block;color:#fff;font-size:17px;}
.hit-who span{color:#94a3b8;font-size:13px;font-weight:700;}
.hit-who button{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);color:#e2e8f0;font-family:inherit;font-weight:800;font-size:13px;padding:10px 18px;border-radius:24px;cursor:pointer;}
.hit-days{display:flex;gap:8px;flex-wrap:wrap;padding:14px 24px 0;}
.hit-day{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.14);color:#cbd5e1;font-family:inherit;font-weight:800;font-size:13.5px;padding:9px 18px;border-radius:24px;cursor:pointer;}
.hit-day.on{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;color:#fff;}
.hit-day small{font-size:10px;font-weight:800;margin-left:6px;opacity:.85;text-transform:uppercase;letter-spacing:.04em;}
.hit-mobile{display:flex;align-items:center;gap:18px;padding:16px 24px;}
.hit-mobile .qr{flex:none;width:96px;height:96px;background:#fff;padding:6px;border-radius:12px;}
.hit-mobile .qr svg{width:100%;height:100%;display:block;}
.hit-mobile b{display:block;color:#fff;font-size:15px;margin-bottom:3px;}
.hit-mobile span{color:#94a3b8;font-size:13px;font-weight:600;}
.hit-tabs{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px;}
.hit-tab{display:flex;align-items:center;gap:10px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.14);color:#cbd5e1;font-family:inherit;font-weight:800;font-size:15px;padding:13px 22px;border-radius:30px;cursor:pointer;}
.hit-tab.on{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;color:#fff;}
.hit-tab:active{transform:scale(.96);}
.hit-tab .n{min-width:22px;padding:2px 7px;border-radius:12px;background:rgba(0,0,0,.28);font-size:12px;text-align:center;}
.hit-tab .n:empty{display:none;}
.hit-pane[hidden]{display:none;}
.hit-count{flex:none;display:flex;align-items:center;gap:7px;color:#94a3b8;font-weight:800;font-size:14px;padding:0 6px;}
.hit-count .fa-heart{color:#f43f5e;}
.hit-row.plain .hit-rank{background:rgba(255,255,255,.08)!important;color:#cbd5e1!important;}
.hit-when{display:block;color:#94a3b8;font-size:12.5px;font-weight:700;margin-top:2px;}
.hit-vote .fa-heart{font-size:16px;}
.hit-vote.on .fa-heart{color:#fff;}
@media (max-width:1100px){.hit-form.hit-login{grid-template-columns:1fr auto;}.hit-form.hit-addf{grid-template-columns:1fr 1fr;}}

/* ---------- LINK / MODE IFRAME OVERLAYS ---------- */
#link-frame-overlay{position:fixed;inset:0;z-index:90;display:none;flex-direction:column;background:#0a0a2a;}
#link-frame-overlay.open{display:flex;}
.lf-bar{flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;background:rgba(10,10,42,.95);border-bottom:1px solid rgba(255,255,255,.1);}
.lf-bar span{color:#fff;font-weight:700;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.lf-bar button{background:linear-gradient(135deg,var(--orange),#ff8c3d);border:none;color:#fff;font-weight:800;font-size:13px;padding:10px 18px;border-radius:24px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;gap:8px;}
.lf-bar button:active{transform:scale(.95);}
#link-frame-iframe{flex:1;width:100%;border:0;background:#fff;}
#lf-qr{flex:1;display:none;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:32px;gap:18px;background:radial-gradient(circle at 50% 30%,rgba(0,160,221,.14),transparent 60%),#0a0a2a;}
#link-frame-overlay.qr #lf-qr{display:flex;}
.lf-btns{display:flex;align-items:center;gap:10px;flex-shrink:0;}
.lf-bar button.lf-alt{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.25);}
#link-frame-overlay.qr #lf-qrbtn{display:none;}
#mode-qrbtn{position:absolute;right:16px;bottom:16px;z-index:6;background:rgba(10,10,42,.92);border:1px solid rgba(255,255,255,.3);color:#fff;font-weight:800;font-size:13px;padding:10px 16px;border-radius:24px;cursor:pointer;display:flex;align-items:center;gap:8px;box-shadow:0 6px 20px rgba(0,0,0,.4);}
#mode-qrbtn:active{transform:scale(.95);}
#link-frame-overlay.qr #link-frame-iframe{display:none;}
/* hra (flappy.html): celá obrazovka, bez horní lišty — zavírá se tlačítkem ✕ ve hře */
#link-frame-overlay.game .lf-bar{display:none;}
#link-frame-overlay.game #link-frame-iframe{background:#0a0a2a;}
#lf-qr .qr-box{width:min(300px,46vh);aspect-ratio:1;background:#fff;border-radius:20px;padding:14px;box-shadow:0 20px 60px rgba(0,0,0,.45);}
#lf-qr .qr-box svg{width:100%;height:100%;display:block;}
#lf-qr h2{margin:0;color:#fff;font-size:24px;font-weight:800;}
#lf-qr p{margin:0;color:#94a3b8;max-width:440px;font-size:15px;line-height:1.5;}
#lf-qr .qr-url{font-size:12px;color:#64748b;word-break:break-all;max-width:520px;}

#mode-frame{display:none;flex-direction:column;flex:1;height:var(--app-h,100vh);position:relative;z-index:5;background:#fff;}
#mode-frame.active{display:flex;}
#mode-iframe{flex:1;width:100%;border:0;background:#fff;}

.logo-plate{user-select:none;-webkit-user-select:none;-webkit-touch-callout:none;}
/* ---------- ROZVRH ---------- */
.rz-body{padding:24px;}
.rz-official{width:100%;height:calc(var(--app-h,100vh) - 300px);min-height:520px;border:0;border-radius:16px;background:#fff;display:block;}
.rz-types{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;}
.rz-type{display:flex;flex-direction:column;align-items:center;gap:14px;padding:38px 16px;border-radius:18px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);color:#fff;font-family:inherit;font-weight:800;font-size:19px;cursor:pointer;transition:transform .12s ease,border-color .12s ease;}
.rz-type i{font-size:36px;color:var(--orange);}
.rz-type:hover{border-color:rgba(237,107,6,.5);}
.rz-type:active{transform:scale(.96);}
.rz-toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px;}
.rz-title{flex:1;min-width:140px;margin:0;font-size:20px;font-weight:800;color:#fff;}
.rz-back,.rz-week{background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:#e2e8f0;font-family:inherit;font-weight:800;font-size:13px;padding:11px 18px;border-radius:24px;cursor:pointer;display:inline-flex;align-items:center;gap:8px;}
.rz-back:active,.rz-week:active{transform:scale(.95);}
.rz-weeks{display:flex;gap:8px;flex-wrap:wrap;}
.rz-week.active{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;color:#fff;box-shadow:0 6px 16px rgba(237,107,6,.3);}
.rz-search{margin:0 0 16px;}
.rz-search .search-input{margin:0;}
.rz-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;}
.rz-pick{min-height:58px;padding:10px 12px;border-radius:14px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);color:#fff;font-family:inherit;font-weight:700;font-size:15px;cursor:pointer;transition:transform .12s ease,border-color .12s ease;}
.rz-pick:hover{border-color:rgba(237,107,6,.5);}
.rz-pick:active{transform:scale(.96);}
.rz-table-wrap{overflow-x:auto;}
.rz-table{width:100%;border-collapse:separate;border-spacing:4px;table-layout:fixed;}
.rz-table th{color:#cbd5e1;font-size:13.5px;font-weight:800;padding:8px 4px;text-align:center;}
.rz-table th.today{color:var(--orange);}
.rz-date{color:#64748b;font-size:11px;font-weight:600;}
.rz-table th.rz-hcell,.rz-table td.rz-hcell{width:64px;text-align:center;color:#94a3b8;font-size:10.5px;font-weight:600;vertical-align:middle;}
.rz-hcell b{display:block;color:#fff;font-size:16px;font-weight:800;}
.rz-cell{vertical-align:top;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.06);border-radius:10px;padding:6px 7px;height:62px;overflow:hidden;}
.rz-cell.today{background:rgba(237,107,6,.08);border-color:rgba(237,107,6,.25);}
.rz-les + .rz-les{margin-top:5px;padding-top:5px;border-top:1px dashed rgba(255,255,255,.14);}
.rz-sub{font-weight:800;color:#fff;font-size:13px;line-height:1.2;}
.rz-meta{color:#94a3b8;font-size:10.5px;line-height:1.3;margin-top:2px;}
.rz-chg{color:#ffa565;font-size:10.5px;font-weight:700;margin-top:2px;}
.rz-les.chg .rz-sub{color:#ffa565;}
.rz-les.rem .rz-sub{text-decoration:line-through;color:#f87171;}
/* ---------- ŠKÁLOVÁNÍ (kiosek i malý notebook) ----------
   Stránka se kreslí v "logických" pixelech a JS (skript v hlavičce stránky)
   ji přes --ui-scale zvětší/zmenší na skutečné okno. Na velkém kiosku
   (>= 1920x1080) je měřítko 1.75 jako dřív, na menších displejích se
   úměrně zmenšuje, takže se nic neusekne. */
html{overflow:hidden;background:#0a0a2a;}
body{position:fixed;left:0;top:0;width:var(--app-w,100vw);height:var(--app-h,100vh);transform:scale(var(--ui-scale,1));transform-origin:0 0;}
.logo-plate{touch-action:manipulation;cursor:default;}

/* Kompaktní postranní panel, když je logická výška malá (notebook) */
html.compact nav.side{padding:12px 0;}
html.compact .logo-plate{padding:7px 9px;margin-bottom:8px;border-radius:12px;}
html.compact .logo-mark{width:56px;}
html.compact .brand{margin-bottom:8px;font-size:9px;}
html.compact .navbtn{padding:8px 6px;margin-bottom:4px;gap:4px;font-size:12px;}
html.compact .navbtn .ic{font-size:16px;}
html.compact .navbtn.home{width:50px;height:50px;margin-bottom:8px;}
html.compact .nav-divider{margin-bottom:8px;}
html.compact .clock{font-size:10px;}
html.compact .clock b{font-size:17px;}
html.compact .pagehead{padding:26px 44px 14px;}
html.compact .hero-top{padding:26px 34px;}
html.compact .hero-panel{margin-top:16px;}

/* Velmi úzké okno (telefon / úzké okno prohlížeče) */
html.narrow .tiles{grid-template-columns:1fr 1fr;}
html.narrow .grid,html.narrow .contact-grid{grid-template-columns:1fr;}
html.narrow .teacher-grid{grid-template-columns:1fr 1fr;}
html.narrow nav.side{width:96px;}
html.narrow .navbtn{width:80px;font-size:11px;}

/* Jídelníček — chyba + zkusit znovu */
.jd-retry{margin-left:10px;background:linear-gradient(135deg,var(--orange),#ff8c3d);border:none;color:#fff;font-weight:800;font-size:12.5px;padding:8px 16px;border-radius:20px;cursor:pointer;font-family:inherit;}
.jd-retry:active{transform:scale(.95);}

/* ---------- SERVISNÍ MENU (PIN + mini administrace) ---------- */
#pin-modal,#svc-modal{position:fixed;inset:0;z-index:200;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.92);padding:20px;}
#pin-modal.open,#svc-modal.open{display:flex;}
.pin-box{width:100%;max-width:340px;border-radius:22px;padding:26px 24px 18px;background:#12123a;border:1px solid rgba(255,255,255,.12);box-shadow:0 20px 60px rgba(0,0,0,.5);text-align:center;}
.pin-title{font-weight:800;font-size:18px;color:#fff;}
.pin-title i{color:var(--orange);margin-right:8px;}
.pin-sub{color:#94a3b8;font-size:13px;margin:6px 0 16px;}
.pin-dots{display:flex;justify-content:center;gap:12px;height:16px;margin-bottom:10px;}
.pin-dots span{width:14px;height:14px;border-radius:50%;border:2px solid rgba(255,255,255,.35);}
.pin-dots span.on{background:var(--orange);border-color:var(--orange);}
.pin-err{min-height:18px;color:#f87171;font-size:12.5px;font-weight:700;margin-bottom:8px;}
.pin-pad{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;}
.pin-key{height:54px;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.06);color:#fff;font-size:20px;font-weight:800;font-family:inherit;cursor:pointer;}
.pin-key:active{transform:scale(.94);background:rgba(255,255,255,.16);}
.pin-key.ok{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;}
.pin-cancel{margin-top:12px;background:none;border:none;color:#94a3b8;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit;padding:8px 14px;}
.svc-body{padding:20px 24px 24px;display:flex;flex-direction:column;gap:10px;}
.svc-label{color:#64748b;font-size:10.5px;text-transform:uppercase;letter-spacing:.04em;font-weight:800;margin-top:6px;}
.svc-btn{display:flex;align-items:center;gap:12px;width:100%;padding:14px 16px;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.05);color:#fff;font-weight:700;font-size:14px;font-family:inherit;cursor:pointer;text-align:left;}
.svc-btn:active{transform:scale(.97);}
.svc-btn i{color:var(--orange);width:20px;text-align:center;}
.svc-btn.active{border-color:var(--orange);background:rgba(237,107,6,.15);}
.svc-btn small{margin-left:auto;color:#94a3b8;font-size:11px;font-weight:700;}
.svc-msg{min-height:16px;font-size:12.5px;font-weight:700;color:#f87171;}
</style>
<script>
/* Přizpůsobení velikosti oknu: 1.75x na velkém kiosku (>=1920x1080), menší displej = úměrně menší měřítko. */
(function(){
  var de = document.documentElement;
  function fit(){
    var w = window.innerWidth || de.clientWidth, h = window.innerHeight || de.clientHeight;
    var s = Math.max(0.6, 1.75 * Math.min(1, w / 1920, h / 1080));
    var aw = w / s, ah = h / s;
    de.style.setProperty('--ui-scale', s.toFixed(4));
    de.style.setProperty('--app-w', aw.toFixed(2) + 'px');
    de.style.setProperty('--app-h', ah.toFixed(2) + 'px');
    de.classList.toggle('compact', ah < 830);
    de.classList.toggle('narrow', aw < 960);
  }
  fit();
  window.addEventListener('resize', fit);
  window.addEventListener('orientationchange', fit);
})();
</script>
<script src="qrcode.js"></script>
</head>
<body>
<div id="still"><div class="sbox"><h2>Stále něco hledáte?</h2><p>Bez dotyku se kiosek za <b id="still-n">10</b> s obnoví.</p><button type="button">Ano, hledám dál</button></div></div>



<div id="idle">
  <div class="idle-logo"><img src="data:image/webp;base64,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" alt="Čichnova Brno"></div>
  <div class="pulse"><i class="fas fa-hand-pointer"></i></div>
  <div class="tap">Dotkněte se <span>obrazovky</span></div>
</div>

<nav class="side">
  <div class="logo-plate" id="kiosk-logo"><img class="logo-mark" src="data:image/webp;base64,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" alt="Čichnova Brno logo"></div>
  <div class="brand"><?php echo htmlspecialchars($settings['brand_line'] ?? ''); ?></div>

  <div id="standard-nav">
    <button class="navbtn home active" data-screen="home"><span class="ic"><i class="fas fa-house"></i></span><span>Domů</span></button>
    <div class="nav-divider"></div>
    <button class="navbtn" data-screen="aktuality"><span class="ic"><i class="fas fa-newspaper"></i></span>Aktuality</button>
    <button class="navbtn" data-screen="projekty"><span class="ic"><i class="fas fa-diagram-project"></i></span>Projekty</button>
    <button class="navbtn" data-screen="studenti"><span class="ic"><i class="fas fa-user-graduate"></i></span>Iniciativy</button>
    <button class="navbtn" data-screen="pedagogove"><span class="ic"><i class="fas fa-chalkboard-user"></i></span>Pedagogové</button>
    <button class="navbtn" data-screen="jidelnicek"><span class="ic"><i class="fas fa-utensils"></i></span>Jídelníček</button>
  </div>
  <div id="mode-nav" style="display:none;"></div>

  <div class="clock"><b id="time">--:--</b><span id="date">–</span></div>
</nav>

<main>

  <!-- HOME -->
  <section class="screen active" id="home">
    <div class="hero-panel glass">
      <div class="hero-top">
        <div class="eyebrow" style="color:#fff;">Vítejte</div>
        <h1><?php echo htmlspecialchars($settings['hero_title'] ?? ''); ?></h1>
        <p><?php echo htmlspecialchars($settings['hero_text'] ?? ''); ?></p>
        <div class="addr"><i class="fas fa-location-dot"></i>&nbsp; <?php echo htmlspecialchars($settings['hero_address'] ?? ''); ?></div>
      </div>
      <div class="marquee-wrap">
        <div class="marquee">
          <?php foreach ($marqueeItems as $mi): ?><i class="fas fa-star"></i><?php echo htmlspecialchars($mi); ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="body-pad">
      <div class="tiles">
        <?php $__mergedDone = false;
        $__isMergeable = function (array $t): bool {
          if (trim((string)($t['content'] ?? '')) !== '' || trim((string)($t['iframe_url'] ?? '')) !== '') return false;
          if (in_array(trim((string)($t['screen'] ?? '')), ['aktuality', 'projekty', 'studenti'], true)) return true;
          return (bool)preg_match('/^(aktualit|iniciativ|student|projekt|školní projekt)/iu', trim((string)($t['title'] ?? '')));
        };
        foreach ($tiles as $tile):
          $tContent = trim((string)($tile['content'] ?? ''));
          /* Aktuality + Iniciativy/Studenti + Školní projekty = jedna dlaždice (uvnitř jsou přepínací záložky).
             Sloučí se jen dlaždice bez vlastního obsahu / iframe URL; první z nich zůstane na svém místě, ostatní se přeskočí. */
          if ($__isMergeable($tile)) {
            if ($__mergedDone) continue;
            $__mergedDone = true;
            $tile['title'] = 'Aktuality, iniciativy a školní projekty';
            $tile['description'] = 'Novinky, studentské iniciativy a projekty školy';
            $tile['icon'] = 'newspaper';
            $tile['screen'] = 'aktuality';
            $tile['is_soon'] = 0;
          }
          if ($tContent === '' && preg_match('/kontakt|\bmap[auyěo]\b|plán budov|plan budov/iu', (string)$tile['title'] . ' ' . (string)($tile['screen'] ?? ''))) continue;
          /* Cíl dlaždice: Iframe URL > Obrazovka > "Připravujeme". Příznak "Připravujeme" platí
             jen u dlaždice, která nemá žádný cíl (přesně jak stojí v nápovědě v administraci). */
          $tScreen = trim((string)($tile['screen'] ?? ''));
          $tIframe = trim((string)($tile['iframe_url'] ?? ''));
          // strava.cz nejde vložit do iframe (odmítne zobrazení) — pro jídelníček je vlastní obrazovka
          if ($tIframe !== '' && stripos($tIframe, 'strava.cz') !== false) { $tScreen = 'jidelnicek'; $tIframe = ''; }
          // Externí web (cizí doména) – dlaždice se na kiosku vůbec nezobrazí
          if ($tIframe !== '' && !kiosk_is_local_url($tIframe)) continue;
          // Dlaždice bez cíle, jejíž název odpovídá hotové obrazovce (Jídelníček), se otevře — příznak "Připravujeme" je pak jen zapomenutý
          if ($tScreen === '' && $tIframe === '' && preg_match('/^(jídeln|jideln|oběd|obed|strava)/iu', trim((string)$tile['title']))) $tScreen = 'jidelnicek';
          // Přihlášení žáka (Bakaláři / e-žák / student.html) se na kiosku nezobrazuje – dlaždice je vyřazena
          if (preg_match('/bakal|e-?žák|ezak|př?ihlá[sš]ení|prihla[sš]eni/iu', trim((string)$tile['title'])) || stripos($tIframe, 'bakaweb.') !== false || strcasecmp(basename($tIframe), 'student.html') === 0) continue;
          $tIcon = htmlspecialchars((string)$tile['icon']);
          $tTitle = htmlspecialchars((string)$tile['title'], ENT_QUOTES);
          $tInner = '<div class="ic-badge"><i class="fas fa-' . $tIcon . '"></i></div><h3>' . htmlspecialchars((string)$tile['title']) . '</h3><span class="desc">' . htmlspecialchars((string)$tile['description']) . '</span>';
          if ($tContent !== ''): ?>
        <div class="tile glass" role="button" tabindex="0" data-tile-detail="t<?php echo (int)$tile['id']; ?>"><?php echo $tInner; ?></div>
        <?php elseif ($tIframe !== ''): ?>
        <div class="tile glass" role="button" tabindex="0" data-iframe-url="<?php echo htmlspecialchars($tIframe, ENT_QUOTES); ?>" data-iframe-title="<?php echo $tTitle; ?>"><?php echo $tInner; ?></div>
        <?php elseif ($tScreen !== '' || empty($tile['is_soon'])): ?>
        <div class="tile glass" role="button" tabindex="0" data-tile-screen="<?php echo htmlspecialchars($tScreen, ENT_QUOTES); ?>" data-tile-title="<?php echo $tTitle; ?>"><?php echo $tInner; ?></div>
        <?php else: ?>
        <div class="tile glass soon" role="button" tabindex="0" data-soon="<?php echo $tTitle; ?>"><span class="badge-soon">Připravujeme</span><?php echo $tInner; ?></div>
        <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- AKTUALITY -->
  <section class="screen" id="aktuality">
    <div class="pagehead"><div class="eyebrow">Co je nového</div><h1>Aktuality</h1><p>Nejnovější zprávy ze školního života a úspěchy studentů.</p></div>
    <?php echo $__subtabs('aktuality'); ?>
    <div style="padding:0 44px 44px;">
      <div class="cat-panel glass">
        <div class="cat-bar blue"><i class="fas fa-newspaper"></i>Poslední zprávy</div>
        <p id="aktuality-status" style="padding:18px 24px 0;color:#94a3b8;font-size:13.5px;font-weight:700;">Načítám aktuality…</p>
        <div class="grid" id="aktuality-grid"></div>
      </div>
    </div>
  </section>

  <!-- PROJEKTY -->
  <section class="screen" id="projekty">
    <div class="pagehead"><div class="eyebrow">Škola v pohybu</div><h1>Školní projekty</h1><p>Škola je zapojena do řady krajských, národních i mezinárodních projektů.</p></div>
    <?php echo $__subtabs('projekty'); ?>
    <div style="padding:0 44px 44px;">
      <div class="cat-panel glass">
        <div class="cat-bar teal"><i class="fas fa-diagram-project"></i>Aktuální projekty</div>
        <div class="grid">
          <?php foreach ($cardsProjekty as $c): ?>
          <div class="card expand" data-card-id="<?php echo (int)$c['id']; ?>"><span class="tag"><?php echo htmlspecialchars($c['tag']); ?></span><h3><?php echo htmlspecialchars($c['title']); ?></h3><p><?php echo htmlspecialchars($c['description']); ?></p><span class="more"><i class="fas fa-arrow-right"></i>Zobrazit více</span></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </section>

  <!-- STUDENTI -->
  <section class="screen" id="studenti">
    <div class="pagehead"><div class="eyebrow">Život na škole</div><h1>Studentské iniciativy</h1><p>Spolky a projekty, které vedou sami studenti.</p></div>
    <?php echo $__subtabs('studenti'); ?>
    <div style="padding:0 44px 44px;">
      <div class="cat-panel glass">
        <div class="cat-bar amber"><i class="fas fa-user-graduate"></i>Kluby a iniciativy</div>
        <div class="grid">
          <?php foreach ($cardsStudenti as $c): ?>
          <div class="card expand" data-card-id="<?php echo (int)$c['id']; ?>"><span class="tag"><?php echo htmlspecialchars($c['tag']); ?></span><h3><?php echo htmlspecialchars($c['title']); ?></h3><p><?php echo htmlspecialchars($c['description']); ?></p><span class="more"><i class="fas fa-arrow-right"></i>Zobrazit více</span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="section-title">Kde bydlí mimobrněnští žáci</div>
      <div class="info-row expand" style="margin:0 24px;"><span class="ic"><i class="fas fa-house-chimney"></i></span><div><b>Domov mládeže</b><span>Ubytování, volnočasové aktivity a zázemí pro žáky dojíždějící z jiných měst.</span></div></div>
    </div>
  </section>

  <!-- PEDAGOGOVE -->
  <section class="screen" id="pedagogove">
    <div class="pagehead"><div class="eyebrow">Kdo nás učí</div><h1>Pedagogové</h1><p>Vyhledejte učitele podle jména a zobrazte si jeho profil.</p></div>
    <div class="search-wrap"><i class="fas fa-magnifying-glass"></i><input type="text" id="teacher-search" class="search-input" placeholder="Hledat jméno pedagoga…" autocomplete="off"></div>
    <div class="teacher-grid" id="teacher-grid">
<?php foreach ($teachers as $t): ?>
          <button class="teacher-btn" data-name="<?php echo htmlspecialchars(mb_strtolower($t['name']), ENT_QUOTES); ?>" data-url="<?php echo htmlspecialchars($t['url'], ENT_QUOTES); ?>" data-title="<?php echo htmlspecialchars($t['name'], ENT_QUOTES); ?>"><span class="tic"><i class="fas fa-user"></i></span><span class="tname"><?php echo htmlspecialchars($t['name']); ?></span></button>
          <?php endforeach; ?>
      <div class="no-results" id="no-results">Žádný pedagog neodpovídá hledání.</div>
    </div>
  </section>


  <!-- JÍDELNÍČEK -->
  <section class="screen" id="jidelnicek">
    <div class="pagehead"><div class="eyebrow">Školní jídelna</div><h1>Jídelníček</h1><p>Aktuální nabídka obědů, napojená přímo na systém strava.cz.</p></div>
    <div style="padding:0 44px 44px;">
      <div class="cat-panel glass">
        <div class="cat-bar orange"><i class="fas fa-utensils"></i>Nabídka jídel</div>
        <p id="jidelnicek-status" style="padding:18px 24px 0;color:#94a3b8;font-size:13.5px;font-weight:700;">Načítám jídelníček…</p>
        <div class="jd-days" id="jidelnicek-days"></div>
        <div id="jidelnicek-body"></div>
      </div>
    </div>
  </section>

  <!-- ROZVRH -->
  <section class="screen" id="rozvrh">
    <div class="pagehead"><div class="eyebrow">Kdy a kde se učí</div><h1>Rozvrh</h1><p id="rz-sub">Vyberte, jaký rozvrh chcete zobrazit.</p></div>
    <div style="padding:0 44px 44px;">
      <div class="cat-panel glass">
        <div class="cat-bar teal"><i class="fas fa-calendar-days"></i><span id="rz-bar">Rozvrh</span></div>
        <div class="rz-body" id="rz-body"></div>
      </div>
    </div>
  </section>

  <!-- HITPARÁDA -->
  <section class="screen" id="hitparada">
    <div class="pagehead"><div class="eyebrow">Hudba o přestávkách</div><h1>HitParáda</h1><p>Hlasuj pro písničky, podívej se, co hraje tento týden a co už zaznělo.</p></div>
    <div style="padding:0 44px 44px;">
      <div class="hit-tabs" id="hit-tabs" role="tablist">
        <button type="button" class="hit-tab on" role="tab" data-hit-tab="vote"><i class="fas fa-heart"></i>Hlasování<span class="n" id="hit-n-vote"></span></button>
        <button type="button" class="hit-tab" role="tab" data-hit-tab="week"><i class="fas fa-radio"></i>Hraje tento týden<span class="n" id="hit-n-week"></span></button>
        <button type="button" class="hit-tab" role="tab" data-hit-tab="played"><i class="fas fa-clock-rotate-left"></i>Už hrálo<span class="n" id="hit-n-played"></span></button>
      </div>

      <!-- 1) HLASOVÁNÍ -->
      <div class="hit-pane" id="hit-pane-vote">
        <div class="cat-panel glass" style="margin-bottom:18px;">
          <div class="cat-bar amber"><i class="fas fa-music"></i>Zadej své jméno, přidej písničku a hlasuj</div>
          <div id="hit-login">
            <div class="hit-form hit-login">
              <label>Jméno a příjmení<input type="text" id="hit-user" class="search-input hit-in" maxlength="60" autocomplete="off" autocapitalize="words" autocorrect="off" spellcheck="false" placeholder="např. Jan Novák"></label>
              <button type="button" class="backbtn" id="hit-signin">Pokračovat</button>
            </div>
            <div class="hit-consent">
              <label class="hit-gc"><input type="checkbox" id="hit-age"><span>Je mi 15 let nebo více.</span></label>
              <label class="hit-gc"><input type="checkbox" id="hit-gc"><span>Souhlasím se zpracováním osobních údajů a s pravidly používání aplikace (GDPR).</span></label>
              <div class="hit-gn">Používáním aplikace souhlasíte se zpracováním dat nutných ke správné funkci aplikace a zároveň se zavazujete, že zadáváte správné a pravdivé informace. <b>Pravidla:</b> Zavazujete se, že nebudete zadávat nepravdivý, vulgární, rasistický nebo protiprávní obsah. Správci mají v takovém případě právo obsah smazat a předat k prozkoumání či dořešení vedení školy.</div>
            </div>
            <div class="hit-note">Jméno a příjmení stačí, žádné heslo. U navržené písničky ho uvidí správce HitParády. Každý může dát jedno srdíčko jedné písničce.</div>
          </div>
          <div id="hit-userbox" style="display:none;">
            <div class="hit-who"><i class="fas fa-circle-user"></i><div><b id="hit-who-name"></b><span id="hit-who-class"></span></div><button type="button" id="hit-signout">Změnit jméno</button></div>
            <div class="hit-form hit-addf">
              <label>Název písničky<input type="text" id="hit-title" class="search-input hit-in" maxlength="120" autocomplete="off"></label>
              <label>Interpret<input type="text" id="hit-artist" class="search-input hit-in" maxlength="120" autocomplete="off"></label>
              <button type="button" class="backbtn" id="hit-add">Odeslat ke schválení</button>
            </div>
          </div>
          <div class="hit-msg" id="hit-msg"></div>
          <div class="hit-mobile" id="hit-mobile" style="display:none;"><div class="qr" id="hit-qr"></div><div><b>Hlasuj i z mobilu</b><span>Naskenuj kód a zadej své jméno. Funguje kdekoli, nemusíš být u kiosku.</span></div></div>
        </div>
        <div class="cat-panel glass">
          <div class="cat-bar orange"><i class="fas fa-ranking-star"></i>Žebříček – o čem se hlasuje</div>
          <div id="hit-list"><div class="hit-empty">Načítám žebříček…</div></div>
        </div>
      </div>

      <!-- 2) HRAJE TENTO TÝDEN -->
      <div class="hit-pane" id="hit-pane-week" hidden>
        <div class="cat-panel glass" style="margin-bottom:18px;">
          <div class="cat-bar amber"><i class="fas fa-radio"></i>Tento týden hraje</div>
          <div id="hit-week-list"><div class="hit-empty">Načítám…</div></div>
        </div>
        <div class="cat-panel glass" id="hit-sched-panel" style="display:none;">
          <div class="cat-bar slate"><i class="fas fa-clock"></i>Co kdy hraje</div>
          <div class="hit-days" id="hit-days"></div>
          <div class="hit-sched" id="hit-sched"></div>
        </div>
      </div>

      <!-- 3) UŽ HRÁLO -->
      <div class="hit-pane" id="hit-pane-played" hidden>
        <div class="cat-panel glass">
          <div class="cat-bar slate"><i class="fas fa-clock-rotate-left"></i>Už hrálo</div>
          <div id="hit-played-list"><div class="hit-empty">Načítám…</div></div>
        </div>
      </div>
    </div>
  </section>

  <!-- COMING SOON -->
  <section class="screen" id="soon">
    <div class="body-pad">
      <div class="soon-badge"><i class="fas fa-screwdriver-wrench"></i></div>
      <h1 id="soon-title">Tato funkce se připravuje</h1>
      <p id="soon-text">Pracujeme na tom, aby tu brzy byla. Zatím se prosím podívejte na ostatní sekce kiosku.</p>
      <button class="backbtn" onclick="goTo('home')">Zpět na hlavní stránku</button>
    </div>
  </section>

</main>

<div id="mode-frame"><iframe id="mode-iframe" src="about:blank" sandbox="allow-scripts allow-same-origin allow-forms allow-modals allow-downloads"></iframe></div>

<div id="link-frame-overlay">
  <div class="lf-bar">
    <span id="lf-title">Načítání…</span>
    <div class="lf-btns"><button id="lf-close"><i class="fas fa-xmark"></i>Zpět</button></div>
  </div>
  <iframe id="link-frame-iframe" src="about:blank" sandbox="allow-scripts allow-same-origin allow-forms" referrerpolicy="no-referrer"></iframe>
  <div id="lf-qr"></div>
</div>

<div id="teacher-modal">
  <div class="tm-box">
    <div class="tm-head">
      <div class="tm-avatar"><i class="fas fa-user"></i></div>
      <div style="flex:1;"><h2 id="tm-title">Pedagog</h2><div class="tm-role" id="tm-role"></div></div>
      <button class="tm-close" id="tm-close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="tm-body" id="tm-body"></div>
  </div>
</div>

<div id="card-modal">
  <div class="tm-box">
    <div class="tm-head">
      <div class="tm-avatar"><i class="fas fa-circle-info"></i></div>
      <div style="flex:1;">
        <span class="tag" id="cm-tag" style="margin-bottom:8px;"></span>
        <h2 id="cm-title">Detail</h2>
      </div>
      <button class="tm-close" id="cm-close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="tm-body nm-content" id="cm-body"></div>
  </div>
</div>

<div id="news-modal">
  <div class="tm-box nm-box">
    <div class="tm-head">
      <div class="tm-avatar"><i class="fas fa-newspaper"></i></div>
      <div style="flex:1;">
        <span class="tag" id="nm-tag" style="margin-bottom:8px;"></span>
        <h2 id="nm-title">Aktualita</h2>
        <div class="tm-role" id="nm-date"></div>
      </div>
      <button class="tm-close" id="nm-close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="tm-body">
      <div class="nm-content" id="nm-content"></div>
    </div>
  </div>
</div>

<div id="pin-modal">
  <div class="pin-box">
    <div class="pin-title"><i class="fas fa-lock"></i>Servisní menu</div>
    <div class="pin-sub">Zadejte PIN</div>
    <div class="pin-dots" id="pin-dots"></div>
    <div class="pin-err" id="pin-err"></div>
    <div class="pin-pad" id="pin-pad"></div>
    <button type="button" class="pin-cancel" id="pin-cancel">Zrušit</button>
  </div>
</div>

<div id="svc-modal">
  <div class="tm-box">
    <div class="tm-head">
      <div class="tm-avatar"><i class="fas fa-screwdriver-wrench"></i></div>
      <div style="flex:1;"><h2>Servisní menu</h2><div class="tm-role">Správa kiosku</div></div>
      <button type="button" class="tm-close" id="svc-close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="svc-body">
      <div class="svc-label">Režim kiosku</div>
      <div id="svc-modes" style="display:flex;flex-direction:column;gap:10px;"></div>
      <div class="svc-label">Akce</div>
      <button type="button" class="svc-btn" id="svc-reload"><i class="fas fa-rotate"></i>Obnovit stránku</button>
      <button type="button" class="svc-btn" id="svc-admin"><i class="fas fa-gear"></i>Administrace obsahu</button>
      <button type="button" class="svc-btn" id="svc-maint"><i class="fas fa-hammer"></i><span id="svc-maint-t">Zapnout režim údržby</span></button>
      <div class="svc-msg" id="svc-msg"></div>
    </div>
  </div>
</div>

<script>
const TEACHER_DATA = <?php echo json_encode($__teacherData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;

function resolveScreen(id){
  const raw = String(id || '').trim();
  const direct = document.querySelector('section.screen[id="' + raw.replace(/"/g,'') + '"]');
  if(direct) return direct.id;
  const n = raw.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
  const byNorm = document.querySelector('section.screen[id="' + n.replace(/"/g,'') + '"]');
  if(byNorm) return byNorm.id;
  if(n.indexOf('jidel') === 0 || n.indexOf('obed') === 0 || n.indexOf('strava') >= 0) return 'jidelnicek';
  if(n.indexOf('iniciativ') === 0 || n.indexOf('student') === 0) return 'studenti';
  return null;
}
function goTo(id){
  let target = resolveScreen(id);
  if(!target){
    // neznámá obrazovka (např. překlep v administraci) — nikdy nenechat prázdnou stránku
    document.getElementById('soon-title').textContent = 'Tato sekce se připravuje';
    target = 'soon';
  }
  document.querySelectorAll('.screen').forEach(s=>s.classList.remove('active'));
  document.getElementById(target).classList.add('active');
  document.querySelectorAll('.navbtn').forEach(b=>b.classList.toggle('active', b.dataset.screen===target));
  document.querySelector('main').scrollTo(0,0);
  if(target === 'jidelnicek' && typeof loadJidelnicek === 'function') loadJidelnicek(false);
  if(target === 'rozvrh') rzReset(); /* rozvrh vždy začíná výběrem Třída / Učitel / Učebna */
  if(target === 'hitparada'){ if(typeof loadHit === 'function') loadHit(); } else if(typeof hitClear === 'function') hitClear(); /* odchod z HitParády smaže zadané číslo */
}
document.querySelectorAll('.navbtn[data-screen]').forEach(el=>el.addEventListener('click', ()=>goTo(el.dataset.screen)));
function showSoon(title){
  document.getElementById('soon-title').textContent = title ? title + ' — připravujeme' : 'Tato sekce se připravuje';
  document.getElementById('soon-text').textContent = 'Pracujeme na tom, aby tu brzy byla. Zatím se prosím podívejte na ostatní sekce kiosku.';
  goTo('soon');
}
/* Dlaždice na domovské stránce: obrazovka z administrace, případně odvozená z názvu dlaždice
   (např. "Jídelníček"). Když se nedá určit, otevře se "Připravujeme" — ne tiché nic. */
document.querySelectorAll('.tile[data-tile-screen]').forEach(el=>{
  const open = ()=>{
    const target = resolveScreen(el.dataset.tileScreen) || resolveScreen(el.dataset.tileTitle);
    if(target) goTo(target); else showSoon(el.dataset.tileTitle);
  };
  el.addEventListener('click', open);
  el.addEventListener('keydown', e=>{ if(e.key==='Enter' || e.key===' '){ e.preventDefault(); open(); } });
});
document.querySelectorAll('[data-iframe-url]').forEach(el=>el.addEventListener('click', (e)=>{
  e.stopPropagation();
  openLinkFrame(el.dataset.iframeUrl, el.dataset.iframeTitle || '');
}));
/* Dlaždice s vlastním obsahem (text z administrace) */
document.querySelectorAll('[data-tile-detail]').forEach(el=>{
  const open = ()=> openCardDetail(el.dataset.tileDetail);
  el.addEventListener('click', (e)=>{ e.stopPropagation(); open(); });
  el.addEventListener('keydown', e=>{ if(e.key==='Enter' || e.key===' '){ e.preventDefault(); open(); } });
});
document.querySelectorAll('[data-soon]').forEach(el=>el.addEventListener('click', (e)=>{
  e.stopPropagation();
  showSoon(el.dataset.soon);
}));
const CARD_DETAILS = <?php echo json_encode($cardDetails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const cardModal = document.getElementById('card-modal');
function escHtml(s){ const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
function textToHtml(s){
  return String(s || '').split(/\n{2,}/).map(para =>
    '<p>' + escHtml(para).replace(/\n/g,'<br>') + '</p>'
  ).join('');
}
function openCardDetail(id){
  const d = CARD_DETAILS[id];
  if(!d) return;
  document.getElementById('cm-tag').textContent = d.tag || '';
  document.getElementById('cm-tag').style.display = d.tag ? '' : 'none';
  document.getElementById('cm-title').textContent = d.title || 'Detail';
  document.getElementById('cm-body').innerHTML = textToHtml(d.text) || '<p>Zatím tu není žádný další text.</p>';
  cardModal.classList.add('open');
}
function closeCardDetail(){ cardModal.classList.remove('open'); }
document.getElementById('cm-close').addEventListener('click', closeCardDetail);
cardModal.addEventListener('click', (e)=>{ if(e.target === cardModal) closeCardDetail(); });

document.querySelectorAll('.expand').forEach(el=>el.addEventListener('click', (e)=>{
  e.stopPropagation();
  if(el.dataset.cardId){
    openCardDetail(el.dataset.cardId);
    return;
  }
  const h = el.querySelector('h3, b');
  const title = h ? h.textContent.trim() : 'Detail';
  document.getElementById('soon-title').textContent = title;
  document.getElementById('soon-text').textContent = 'Plné znění a fotky tu budou už brzy — zatím tuto část kiosku doplňujeme.';
  goTo('soon');
}));
function tick(){
  const now=new Date();
  document.getElementById('time').textContent=now.toLocaleTimeString('cs-CZ',{hour:'2-digit',minute:'2-digit'});
  document.getElementById('date').textContent=now.toLocaleDateString('cs-CZ',{weekday:'long',day:'numeric',month:'numeric'});
}
tick(); setInterval(tick,15000);

/* --- Aktuality: načtení z WordPress REST API (cichnovabrno.cz) --- */
const NEWS_API_URL = <?php echo json_encode($settings['news_api_url'] ?? ''); ?>;
const newsGrid = document.getElementById('aktuality-grid');
const newsStatusEl = document.getElementById('aktuality-status');

function stripHtml(html){
  const d = document.createElement('div');
  d.innerHTML = html || '';
  return (d.textContent || d.innerText || '').replace(/\s+/g, ' ').trim();
}
function truncateText(text, max){
  if(text.length <= max) return text;
  return text.slice(0, max).replace(/\s+\S*$/, '') + '…';
}
function formatNewsDate(iso){
  const d = new Date(iso);
  if(isNaN(d)) return '';
  return d.toLocaleDateString('cs-CZ', {day:'numeric', month:'numeric', year:'numeric'});
}
function newsCategoryLabel(post){
  const classes = post.class_list || [];
  if(classes.includes('category-podnikava-skola')) return 'Podnikavá škola';
  return 'Aktuality';
}
/* Odstraní nebezpečné/nepotřebné prvky z HTML obsahu článku (script, iframe, on* atributy),
   ale zachová běžné formátování (nadpisy, odstavce, obrázky, odkazy). */
function sanitizeNewsContent(html){
  const d = document.createElement('div');
  d.innerHTML = html || '';
  /* Obrázky se z obsahu článků záměrně odstraňují - načítání z webu školy
     bylo bez nich výrazně rychlejší. */
  d.querySelectorAll('script,style,iframe,object,embed,form,img,picture,source,video,svg').forEach(n=>n.remove());
  d.querySelectorAll('figure').forEach(fig=>{
    if(!fig.querySelector('img,picture,video')){ /* už bez obrázku */ }
    if(!fig.textContent.trim()) fig.remove();
  });
  d.querySelectorAll('*').forEach(n=>{
    [...n.attributes].forEach(a=>{
      if(/^on/i.test(a.name)) n.removeAttribute(a.name);
    });
    if(n.tagName === 'A') n.removeAttribute('target');
  });
  /* odkazy se z článků odstraní (zůstane jen text) – externí weby jsou na kiosku blokované */
  d.querySelectorAll('a').forEach(a=>a.replaceWith(...a.childNodes));
  return d.innerHTML;
}

const NEWS_DATA = {};
const newsModal = document.getElementById('news-modal');
const nmTag = document.getElementById('nm-tag');
const nmTitle = document.getElementById('nm-title');
const nmDate = document.getElementById('nm-date');
const nmContent = document.getElementById('nm-content');

function openNews(id){
  const post = NEWS_DATA[id];
  if(!post) return;
  nmTag.textContent = post.tag;
  nmTitle.textContent = post.title;
  nmDate.textContent = post.date;
  nmContent.innerHTML = post.content
    ? sanitizeNewsContent(post.content)
    : `<p>${esc(post.excerpt)}</p>`;
  newsModal.classList.add('open');
}
function closeNews(){
  newsModal.classList.remove('open');
}
document.getElementById('nm-close').addEventListener('click', closeNews);
newsModal.addEventListener('click', (e)=>{ if(e.target === newsModal) closeNews(); });
/* Odkazy uvnitř textu článku nikam nevedou. */
nmContent.addEventListener('click', (e)=>{ if(e.target.closest('a')) e.preventDefault(); });

async function loadNews(){
  if(!newsGrid) return;
  try{
    const res = await fetch(NEWS_API_URL);
    if(!res.ok) throw new Error('HTTP ' + res.status);
    const posts = await res.json();
    if(!Array.isArray(posts) || !posts.length) throw new Error('Žádné příspěvky');
    newsGrid.innerHTML = posts.map(post=>{
      const title = stripHtml(post.title && post.title.rendered);
      const excerpt = truncateText(stripHtml(post.excerpt && post.excerpt.rendered), 160);
      const date = formatNewsDate(post.date);
      const tag = newsCategoryLabel(post);
      NEWS_DATA[post.id] = {
        title, date, tag,
        excerpt: stripHtml(post.excerpt && post.excerpt.rendered),
        content: post.content && post.content.rendered,
        link: post.link || ''
      };
      return `<div class="card expand" data-news-id="${post.id}"><span class="tag">${esc(tag)}</span><h3>${esc(title)}</h3><p>${esc(excerpt)}</p><span class="date">${esc(date)}</span><span class="more"><i class="fas fa-arrow-right"></i>Zobrazit více</span></div>`;
    }).join('');
    newsGrid.querySelectorAll('[data-news-id]').forEach(card=>{
      card.addEventListener('click', ()=>{
        openNews(card.dataset.newsId);
      });
    });
    newsStatusEl.style.display = 'none';
  }catch(err){
    newsStatusEl.textContent = 'Aktuality se nepodařilo načíst — zkontrolujte prosím připojení k internetu.';
  }
}
loadNews();

/* --- Jídelníček: server-side proxy na app.strava.cz (viz api.php).
   Strava.cz nemá napříč jídelnami jednotný tvar JSON odpovědi, takže
   se struktura (dny/jídla/alergeny) hledá defenzivně podle obvyklých
   názvů klíčů a každý zobrazený text se čistí přes stripHtml (odstraní
   HTML tagy i entity), aby se nikdy nezobrazil syrový/rozbitý text. --- */
const jdStatus = document.getElementById('jidelnicek-status');
const jdBody = document.getElementById('jidelnicek-body');
const jdDays = document.getElementById('jidelnicek-days');
let jdLoadedAt = 0, jdLoading = false;
let JD_DAYS = [];

function jdClean(v){
  if(v === null || v === undefined) return '';
  return stripHtml(String(v));
}
function jdFirstKey(obj, keys){
  for(const k of keys){ if(obj[k] !== undefined && obj[k] !== null && obj[k] !== '') return obj[k]; }
  return '';
}
const JD_DATE_KEYS = ['datum','date','den_datum','datum_dne','datumDne'];
const JD_ALLERGEN_NAMES = {1:'Obiloviny obsahující lepek',2:'Korýši',3:'Vejce',4:'Ryby',5:'Arašídy',6:'Sójové boby',7:'Mléko',8:'Skořápkové plody',9:'Celer',10:'Hořčice',11:'Sezamová semena',12:'Oxid siřičitý a siřičitany',13:'Vlčí bob',14:'Měkkýši'};

/* Datum z hodnoty nebo z klíče objektu: 2026-09-29, 29.9.2026, 29. 9., 20260929. Vrací Date (půlnoc) nebo null. */
function jdParseDate(v){
  if(v === null || v === undefined || typeof v === 'object') return null;
  const s = String(v).trim();
  let m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/) || s.match(/^(\d{4})(\d{2})(\d{2})$/);
  if(m) return new Date(+m[1], +m[2]-1, +m[3]);
  m = s.match(/(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})?/);
  if(m){ return new Date(m[3] ? +m[3] : new Date().getFullYear(), +m[2]-1, +m[1]); }
  return null;
}
function jdDateKey(d){ return d ? d.getFullYear() + '-' + (d.getMonth()+1) + '-' + d.getDate() : 'none'; }
function jdIsMeal(o){
  return o && typeof o === 'object' && !Array.isArray(o) && (o.nazev || o.name || o.popis || o.jidlo);
}
/* Projde libovolně zanořená data (pole dní, objekt s klíči = data, plochý seznam, table0 …)
   a ke každému jídlu přiřadí datum — z jeho vlastních polí, nebo z nadřazeného dne / klíče. */
function jdCollect(node, ctxDate, out, depth){
  if(node === null || typeof node !== 'object' || depth > 7) return;
  if(Array.isArray(node)){ node.forEach(n => jdCollect(n, ctxDate, out, depth+1)); return; }
  let own = null;
  for(const k of JD_DATE_KEYS){ if(node[k]){ own = jdParseDate(node[k]); if(own) break; } }
  if(jdIsMeal(node)){ out.push({meal: node, date: own || ctxDate}); return; }
  const here = own || ctxDate;
  for(const k in node){
    const v = node[k];
    if(v === null || typeof v !== 'object') continue;
    const keyDate = /^\d/.test(k) ? jdParseDate(k) : null;
    jdCollect(v, keyDate || here, out, depth+1);
  }
}
function jdAllergen(a){
  if(a === null || a === undefined) return null;
  let code = '', name = '';
  if(Array.isArray(a)){ code = jdClean(a[0]); name = jdClean(a[1]); }
  else if(typeof a === 'object'){ code = jdClean(jdFirstKey(a, ['kod','code','cislo','id'])); name = jdClean(jdFirstKey(a, ['nazev','name','popis','text'])); }
  else {
    const t = jdClean(a);
    const m = t.match(/^(\d{1,2})\s*[,.:;)\-–]\s*(.+)$/);
    if(m){ code = m[1]; name = m[2]; }
    else if(/^\d{1,2}$/.test(t)) code = t;
    else name = t;
  }
  code = code.replace(/^0+(?=\d)/, '');
  if(!name && JD_ALLERGEN_NAMES[code]) name = JD_ALLERGEN_NAMES[code];
  return (code || name) ? {code, name} : null;
}
function jdAllergenList(raw){
  if(raw === null || raw === undefined || raw === '') return [];
  let list = raw;
  if(typeof raw === 'string'){
    list = /^[\d\s,;.]+$/.test(raw) ? raw.split(/[,;.\s]+/).filter(Boolean) : raw.split(/[;\n|]+/);
  } else if(!Array.isArray(raw)){
    list = Object.values(raw);
  }
  return list.map(jdAllergen).filter(Boolean);
}
function jdSentence(s){
  return (s && s === s.toUpperCase()) ? s.charAt(0) + s.slice(1).toLowerCase() : s;
}
function jdNormalize(raw){
  const found = [];
  jdCollect(raw, null, found, 0);
  const groups = new Map();
  found.forEach(({meal, date})=>{
    const cat = jdSentence(jdClean(jdFirstKey(meal, ['nazevKategorie','kategorie','druh_popis','druh_chod','druh','type','nazev_kategorie'])));
    const name = jdClean(jdFirstKey(meal, ['nazev','name','popis','description','jidlo']));
    if(!name) return;
    let allergensRaw = jdFirstKey(meal, ['alergeny','allergens']);
    if(Array.isArray(allergensRaw) && !allergensRaw.length) allergensRaw = jdFirstKey(meal, ['alergeny_text']);
    const key = jdDateKey(date);
    if(!groups.has(key)) groups.set(key, {key, date, meals: []});
    groups.get(key).meals.push({cat, name, main: /ob[ěe]d/i.test(cat), allergens: jdAllergenList(allergensRaw)});
  });
  let days = Array.from(groups.values()).sort((a,b)=> (a.date ? a.date.getTime() : Infinity) - (b.date ? b.date.getTime() : Infinity));
  // kiosek ukazuje dnešek a budoucnost; minulé dny jen když už nic novějšího není
  const today = new Date(); today.setHours(0,0,0,0);
  const upcoming = days.filter(d => !d.date || d.date >= today);
  if(upcoming.length) days = upcoming;
  return days;
}
function jdCap(s){ return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
function jdIsToday(d){ const t = new Date(); return !!d && d.getFullYear()===t.getFullYear() && d.getMonth()===t.getMonth() && d.getDate()===t.getDate(); }
function jdRenderDay(idx){
  document.querySelectorAll('.jd-day-tab').forEach(t=>t.classList.toggle('active', Number(t.dataset.jdDay) === idx));
  const day = JD_DAYS[idx];
  if(!day){ jdBody.innerHTML = '<div class="jd-empty"><i class="fas fa-utensils"></i>Pro tento den nejsou žádná jídla.</div>'; return; }
  const title = day.date ? jdCap(day.date.toLocaleDateString('cs-CZ', {weekday:'long', day:'numeric', month:'long'})) : 'Nabídka jídel';
  // legenda alergenů jen pro ty, které se ten den opravdu vyskytují
  const legend = new Map();
  day.meals.forEach(m => m.allergens.forEach(a => { if(a.code && !legend.has(a.code)) legend.set(a.code, a.name); }));
  const legendItems = Array.from(legend.entries()).sort((x,y)=>Number(x[0])-Number(y[0]));
  jdBody.innerHTML =
    `<div class="jd-head"><h2>${esc(title)}</h2>${jdIsToday(day.date) ? '<span class="jd-nowpill">Dnes</span>' : ''}</div>` +
    `<div class="jd-list">` + day.meals.map(m => `
      <div class="jd-meal${m.main ? ' main' : ''}">
        <div class="jd-cat">${esc(m.cat)}</div>
        <div>
          <div class="jd-name">${esc(m.name)}</div>
          ${m.allergens.length ? `<div class="jd-allergens">${m.allergens.map(a=>`<span class="jd-al" title="${esc(a.name)}">${esc(a.code || a.name)}</span>`).join('')}</div>` : ''}
        </div>
      </div>`).join('') + `</div>` +
    (legendItems.length ? `<div class="jd-legend"><b>Alergeny</b>${legendItems.map(([c,n])=>`<span><span class="jd-al">${esc(c)}</span>${esc(n)}</span>`).join('')}</div>` : '');
}
async function loadJidelnicek(force){
  if(!jdBody || jdLoading) return;
  if(!force && JD_DAYS.length && (Date.now() - jdLoadedAt) < 10*60*1000) return; // čerstvá data
  jdLoading = true;
  if(!JD_DAYS.length){ jdStatus.style.display = ''; jdStatus.textContent = 'Načítám jídelníček…'; }
  try{
    const res = await fetch('api.php?resource=jidelnicek&op=get', {cache:'no-store', credentials:'same-origin'});
    let payload = null;
    try{ payload = await res.json(); }catch(e){}
    if(!res.ok || !payload || payload.ok === false) throw new Error((payload && payload.error) || ('HTTP ' + res.status));
    const days = jdNormalize(payload.data);
    if(!days.length){ console.error('Jídelníček: nerozpoznaná struktura dat', payload.data); throw new Error('Jídelníček je momentálně prázdný.'); }
    JD_DAYS = days; jdLoadedAt = Date.now();
    jdDays.innerHTML = days.map((d,i)=>{
      const dow = d.date ? jdCap(d.date.toLocaleDateString('cs-CZ', {weekday:'short'}).replace('.','')) : 'Menu';
      const dt = d.date ? d.date.getDate() + '. ' + (d.date.getMonth()+1) + '.' : '';
      return `<button type="button" class="jd-day-tab" data-jd-day="${i}"><span class="jd-dow">${esc(dow)}</span>${dt ? `<span class="jd-date">${esc(dt)}</span>` : ''}${jdIsToday(d.date) ? '<span class="jd-today">dnes</span>' : ''}</button>`;
    }).join('');
    jdDays.querySelectorAll('.jd-day-tab').forEach(t=>t.addEventListener('click', ()=>jdRenderDay(Number(t.dataset.jdDay))));
    jdRenderDay(0);
    jdStatus.style.display = 'none';
  }catch(err){
    console.error('Jídelníček se nepodařilo načíst:', err);
    if(!JD_DAYS.length){
      jdStatus.style.display = '';
      jdStatus.innerHTML = '<i class="fas fa-triangle-exclamation" style="color:var(--orange);margin-right:8px;"></i>Jídelníček se teď nepodařilo načíst. <button type="button" class="jd-retry" id="jd-retry">Zkusit znovu</button>';
      const rb = document.getElementById('jd-retry');
      if(rb) rb.addEventListener('click', ()=>loadJidelnicek(true));
    }
  }finally{
    jdLoading = false;
  }
}
loadJidelnicek(true);

/* --- Pedagogove: vyhledavani + detail v iframe --- */
const tSearch = document.getElementById('teacher-search');
const tGrid = document.getElementById('teacher-grid');
const tButtons = Array.from(tGrid.querySelectorAll('.teacher-btn'));
const noResults = document.getElementById('no-results');

function normalize(str){
  return str.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
}

tSearch.addEventListener('input', ()=>{
  const q = normalize(tSearch.value.trim());
  let visible = 0;
  tButtons.forEach(btn=>{
    const match = normalize(btn.dataset.name).includes(q);
    btn.classList.toggle('hidden', !match);
    if(match) visible++;
  });
  noResults.classList.toggle('show', visible===0);
});

const tModal = document.getElementById('teacher-modal');
const tmTitle = document.getElementById('tm-title');
const tmRole = document.getElementById('tm-role');
const tmBody = document.getElementById('tm-body');

function esc(s){
  const d = document.createElement('div');
  d.textContent = s;
  return d.innerHTML;
}

function openTeacher(url, dbName){
  const d = (typeof TEACHER_DATA !== 'undefined' && TEACHER_DATA[url]) || null;
  /* jméno primárně z administrace (databáze), TEACHER_DATA je jen doplněk s kontakty */
  const name = dbName || (d && d.name) || url;
  tmTitle.textContent = name;
  tmRole.textContent = d && d.role ? d.role : '';

  let html = '';
  if(d && d.loaded){
    if(d.kabinet){
      html += `<div class="tm-row"><span class="tm-ic"><i class="fas fa-door-open"></i></span><div><div class="tm-label">Kabinet</div><div class="tm-value">${esc(d.kabinet)}</div></div></div>`;
    }
    if(d.phone){
      const tel = d.phone.replace(/\s+/g,'');
      html += `<div class="tm-row"><span class="tm-ic"><i class="fas fa-phone"></i></span><div><div class="tm-label">Telefon</div><div class="tm-value">${esc(d.phone)}</div></div></div>`;
    }
    if(d.email){
      html += `<div class="tm-row"><span class="tm-ic"><i class="fas fa-envelope"></i></span><div><div class="tm-label">E-mail</div><div class="tm-value">${esc(d.email)}</div></div></div>`;
    }
    if(d.subjects && d.subjects.length){
      html += `<div class="tm-subjects"><div class="tm-label">Předměty</div><div class="tm-chips">`;
      d.subjects.forEach(s => html += `<span class="tm-chip">${esc(s)}</span>`);
      html += `</div></div>`;
    }
  }
  if(!html){
    html = `<div class="tm-empty"><i class="fas fa-clock-rotate-left"></i><p>Podrobné údaje tohoto pedagoga zatím nemáme.</p></div>`;
  }
  tmBody.innerHTML = html;
  tModal.classList.add('open');
}
function closeTeacher(){
  tModal.classList.remove('open');
}
tButtons.forEach(btn=>{
  btn.addEventListener('click', ()=>{
    openTeacher(btn.dataset.url, btn.dataset.title);
  });
});
document.getElementById('tm-close').addEventListener('click', closeTeacher);
tModal.addEventListener('click', (e)=>{ if(e.target === tModal) closeTeacher(); });

const idle=document.getElementById('idle');
let idleTimer;
const IDLE_TIMEOUT_MS = <?php echo (int)($settings['idle_timeout_ms'] ?? 45000); ?>;
/* Klepání uvnitř iframe (Bakaláři apod.) kiosek nezaznamená, proto se při otevřeném iframe
   nečinnost počítá až po FRAME_IDLE_MS od jeho otevření. */
const FRAME_IDLE_MS = Math.max(IDLE_TIMEOUT_MS, 120000);
const ADMIN_IDLE_MS = 30 * 60 * 1000;   // rozšířená administrace: delší limit, ať se uprostřed práce nezavře
function idleCheck(){
  if(svcOpen()){ resetIdle(); return; }
  if(typeof ACTIVE_MODE_ID !== 'undefined' && ACTIVE_MODE_ID === 'hovorove'){ resetIdle(); return; }   /* Hovorové hodiny: kiosek neusíná */
  if(lfOverlay.classList.contains('open')){
    const left = (isAdminUrl(lfCurrentUrl) ? ADMIN_IDLE_MS : FRAME_IDLE_MS) - (Date.now() - lfOpenedAt);
    if(left > 0){ idleTimer = setTimeout(idleCheck, left); return; }
  }
  endKioskSession();
  idle.style.display='flex';
  updPaused();
}
/* Návrat na \"Dotkněte se obrazovky\": zavře vše, odhlásí Bakaláře a vrátí kiosek na úvod. */
function endKioskSession(){
  if(lfOverlay.classList.contains('open')) closeLinkFrame();
  closeCardDetail(); closeNews(); closeTeacher();
  goTo('home');
  /* vestavěný režim (Veřejnost / Den otevřených dveří): stránka v rámu se vrátí na úvod */
  try{ const bm = MODES_DATA.find(m => m.id === ACTIVE_MODE_ID); if(bm && bm.builtin && modeIframe.contentWindow && modeIframe.contentWindow.go) modeIframe.contentWindow.go('home'); }catch(e){}
}
function updPaused(){ let o=false; try{ o = lfOverlay.classList.contains('open'); }catch(e){} /* lfOverlay se deklaruje níž */
  document.documentElement.classList.toggle('paused', idle.style.display==='flex' || o); }
function resetIdle(){ idle.style.display='none'; clearTimeout(idleTimer); idleTimer=setTimeout(idleCheck, IDLE_TIMEOUT_MS); updPaused(); }
idle.addEventListener('click', resetIdle);
document.addEventListener('click', resetIdle);
resetIdle();

/* ============================================================
   ROZVRH: vlastní výběr (Třída / Učitel / Učebna) a vlastní tabulka.
   Data dodává rozvrh.php, které čte veřejný rozvrh Bakalářů.
   ============================================================ */
const RZ_TYPES = [
  {key:'Class',   label:'Třída',  icon:'users',           listKey:'classes',  hint:'Vyberte třídu.'},
  {key:'Teacher', label:'Učitel', icon:'chalkboard-user', listKey:'teachers', hint:'Vyberte učitele.'},
  {key:'Room',    label:'Učebna', icon:'door-open',       listKey:'rooms',    hint:'Vyberte učebnu.'}
];
const RZ_WEEKS = [{key:'Actual', label:'Tento týden'}, {key:'Next', label:'Příští týden'}, {key:'Permanent', label:'Stálý rozvrh'}];
const rz = {step:'type', type:null, item:null, week:'Actual', lists:null, listsAt:0, req:0};
const rzBody = document.getElementById('rz-body');
const rzBar = document.getElementById('rz-bar');
const rzSubEl = document.getElementById('rz-sub');
function rzEsc(v){ return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function rzNorm(v){ return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase(); }
function rzReset(){ rz.step = 'type'; rz.type = null; rz.item = null; rz.week = 'Actual'; rzRender(); }
function rzTypeInfo(){ return RZ_TYPES.find(t=>t.key === rz.type); }
function rzError(msg, retry){
  return '<div class="jd-error"><i class="fas fa-triangle-exclamation"></i>' + rzEsc(msg) +
    (retry ? '<button type="button" class="jd-retry" data-rz-retry="1">Zkusit znovu</button>' : '') + '</div>';
}
function rzRender(){
  rz.req++;
  if(rz.step === 'type'){
    rzBar.textContent = 'Rozvrh';
    rzSubEl.textContent = 'Vyberte, jaký rozvrh chcete zobrazit.';
    rzBody.innerHTML = '<div class="rz-types">' + RZ_TYPES.map(t =>
      '<button type="button" class="rz-type" data-rz-type="' + t.key + '"><i class="fas fa-' + t.icon + '"></i>' + t.label + '</button>'
    ).join('') + '</div>';
    return;
  }
  const t = rzTypeInfo();
  if(rz.step === 'list'){
    rzBar.textContent = t.label;
    rzSubEl.textContent = t.hint;
    rzRenderList(t);
  } else {
    rzBar.textContent = t.label + ': ' + rz.item.name;
    rzSubEl.textContent = 'Rozvrh můžete přepínat mezi týdny.';
    rzRenderView(t);
  }
}
async function rzGetLists(){
  if(rz.lists && (Date.now() - rz.listsAt) < 30 * 60 * 1000) return rz.lists;
  const res = await fetch('rozvrh.php?action=list', {cache:'no-store'});
  const data = await res.json();
  if(!data || !data.ok) throw new Error((data && data.error) || 'Seznam se nepodařilo načíst.');
  rz.lists = data; rz.listsAt = Date.now();
  return data;
}
async function rzRenderList(t){
  const my = rz.req;
  rzBody.innerHTML = '<div class="jd-empty"><i class="fas fa-spinner fa-spin"></i>Načítám seznam…</div>';
  try{
    const lists = await rzGetLists();
    if(my !== rz.req) return;
    const items = lists[t.listKey] || [];
    if(!items.length) throw new Error('Seznam je prázdný.');
    rzBody.innerHTML =
      '<div class="rz-toolbar"><button type="button" class="rz-back" data-rz-back="type"><i class="fas fa-arrow-left"></i>Zpět</button></div>' +
      (items.length > 16 ? '<div class="search-wrap rz-search"><i class="fas fa-magnifying-glass"></i><input type="text" id="rz-search" class="search-input" placeholder="Hledat…" autocomplete="off"></div>' : '') +
      '<div class="rz-grid" id="rz-grid"></div>';
    const grid = document.getElementById('rz-grid');
    const fill = q => {
      const n = rzNorm(q).trim();
      const f = n ? items.filter(i => rzNorm(i.name).includes(n)) : items;
      grid.innerHTML = f.length
        ? f.map(i => '<button type="button" class="rz-pick" data-rz-id="' + rzEsc(i.id) + '" data-rz-name="' + rzEsc(i.name) + '">' + rzEsc(i.name) + '</button>').join('')
        : '<div class="jd-empty" style="grid-column:1/-1;">Nic nenalezeno.</div>';
    };
    fill('');
    const inp = document.getElementById('rz-search');
    if(inp) inp.addEventListener('input', () => fill(inp.value));
  }catch(err){
    if(my !== rz.req) return;
    rzBody.innerHTML = '<div class="rz-toolbar"><button type="button" class="rz-back" data-rz-back="type"><i class="fas fa-arrow-left"></i>Zpět</button></div>' +
      rzError('Seznam se teď nepodařilo načíst.', true);
  }
}
function rzToolbarView(){
  return '<div class="rz-toolbar"><button type="button" class="rz-back" data-rz-back="list"><i class="fas fa-arrow-left"></i>Zpět na výběr</button>' +
    '<h2 class="rz-title">' + rzEsc(rz.item.name) + '</h2>' +
    '<div class="rz-weeks">' + RZ_WEEKS.map(w => '<button type="button" class="rz-week' + (w.key === rz.week ? ' active' : '') + '" data-rz-week="' + w.key + '">' + w.label + '</button>').join('') + '</div></div>';
}
async function rzRenderView(t){
  const my = rz.req;
  rzBody.innerHTML = rzToolbarView() + '<div id="rz-table"><div class="jd-empty"><i class="fas fa-spinner fa-spin"></i>Načítám rozvrh…</div></div>';
  try{
    const url = 'rozvrh.php?action=get&type=' + t.key + '&id=' + encodeURIComponent(rz.item.id) + '&week=' + rz.week;
    const res = await fetch(url, {cache:'no-store'});
    const data = await res.json();
    if(my !== rz.req) return;
    if(!data || !data.ok) throw new Error((data && data.error) || 'Chyba');
    if(!data.lessons || !data.lessons.length){ rzShowOfficial(t); return; }   // server lekce nepřečetl -> ukázat oficiální rozvrh z Bakalářů
    document.getElementById('rz-table').innerHTML = rzTable(data, t.key);
  }catch(err){
    if(my !== rz.req) return;
    rzShowOfficial(t);
  }
}
/* Rozvrh se nepodařilo načíst: externí web (Bakaláři) se na kiosku neotevírá, jen nabídneme nový pokus */
function rzShowOfficial(t){
  const box = document.getElementById('rz-table');
  if(!box) return;
  box.innerHTML = '<div class="jd-empty"><i class="fas fa-calendar-xmark"></i>Rozvrh se teď nepodařilo načíst.<button type="button" class="jd-retry" data-rz-retry="view" style="margin-top:14px;">Zkusit znovu</button></div>';
}
function rzLesson(l, viewType){
  let subj = l.subject || l.short || '?';
  if(subj.length > 24 && l.short) subj = l.short;
  const seen = new Set([rzNorm(subj)]);
  const bits = [];
  const add = v => { v = String(v || '').trim(); const k = rzNorm(v); if(v && !seen.has(k)){ seen.add(k); bits.push(v); } };
  if(viewType !== 'Teacher') add(l.teacher);
  if(viewType !== 'Room') add(l.room);
  add(l.group);
  if(viewType !== 'Class') add(l.top);
  const cls = l.removed ? ' rem' : (l.change ? ' chg' : '');
  return '<div class="rz-les' + cls + '"><div class="rz-sub">' + rzEsc(subj) + '</div>' +
    (bits.length ? '<div class="rz-meta">' + rzEsc(bits.join(' · ')) + '</div>' : '') +
    (l.change ? '<div class="rz-chg">' + rzEsc(l.change) + '</div>' : '') + '</div>';
}
function rzTable(d, viewType){
  if(!d.lessons || !d.lessons.length){
    const dbg = d.debug ? '<div style="margin-top:10px;font-size:11px;opacity:.55;">Načteno ' + rzEsc(d.debug.detail_nodes) + ' bloků, přečteno ' + rzEsc(d.debug.lessons) + (d.debug.title ? ' · ' + rzEsc(d.debug.title) : '') + '</div>' : '';
    return '<div class="jd-empty"><i class="fas fa-calendar-xmark"></i>V tomto rozvrhu teď nejsou žádné hodiny.' + dbg +
      '<button type="button" class="jd-retry" data-rz-retry="view" style="margin-top:14px;">Zkusit znovu</button></div>';
  }
  const now = new Date();
  const todayKey = now.getDate() + '.' + (now.getMonth() + 1) + '.';
  const isToday = day => rz.week !== 'Permanent' && day.key && day.key === todayKey;
  const cells = {};
  d.lessons.forEach(l => { const k = l.day + '-' + l.hour; (cells[k] = cells[k] || []).push(l); });
  let h = '<div class="rz-table-wrap"><table class="rz-table"><thead><tr><th class="rz-hcell"></th>' +
    d.days.map(day => '<th class="' + (isToday(day) ? 'today' : '') + '">' + rzEsc(day.label) +
      (day.date && rz.week !== 'Permanent' ? '<br><span class="rz-date">' + rzEsc(day.date) + '</span>' : '') + '</th>').join('') + '</tr></thead><tbody>';
  d.hours.forEach((hr, hri) => {
    h += '<tr><td class="rz-hcell"><b>' + hr.n + '</b>' + rzEsc(hr.from ? hr.from + '–' + hr.to : '') + '</td>';
    d.days.forEach((day, i) => {
      const ls = cells[i + '-' + hr.n] || [];
      if(day.off && !d.lessons.some(l => l.day === i)){   // státní svátek / volno: jedna buňka přes celý den
        if(hri === 0) h += '<td class="rz-cell" rowspan="' + d.hours.length + '" style="text-align:center;vertical-align:middle;color:#94a3b8;font-weight:700;font-size:13px;"><i class="fas fa-umbrella-beach" style="display:block;color:var(--orange);font-size:20px;margin-bottom:8px;"></i>' + rzEsc(day.off) + '</td>';
        return;
      }
      h += '<td class="rz-cell' + (isToday(day) ? ' today' : '') + '">' + ls.map(l => rzLesson(l, viewType)).join('') + '</td>';
    });
    h += '</tr>';
  });
  return h + '</tbody></table></div>';
}
rzBody.addEventListener('click', e => {
  const b = e.target.closest('button');
  if(!b || !rzBody.contains(b)) return;
  if(b.dataset.rzType){ rz.type = b.dataset.rzType; rz.step = 'list'; rzRender(); }
  else if(b.dataset.rzId !== undefined){ rz.item = {id: b.dataset.rzId, name: b.dataset.rzName}; rz.step = 'view'; rz.week = 'Actual'; rzRender(); }
  else if(b.dataset.rzBack){ rz.step = b.dataset.rzBack; if(rz.step === 'type'){ rz.type = null; } rz.item = null; rzRender(); }
  else if(b.dataset.rzWeek){ rz.week = b.dataset.rzWeek; rz.req++; rzRenderView(rzTypeInfo()); }
  else if(b.dataset.rzRetry === 'view'){ rz.req++; rzRenderView(rzTypeInfo()); }
  else if(b.dataset.rzRetry){ rz.lists = null; rzRender(); }
});

/* ============================================================
   HITPARÁDA: rozpis Po–Pá, žebříček se srdíčky, návrh písničky.
   Stačí jméno a příjmení -> server vrátí krátký token. Token i jméno žijí jen v paměti
   této stránky: zapomene se po 30 s nečinnosti, po odeslání písničky, po odchodu z obrazovky i při nečinnosti kiosku.
   ============================================================ */
const HIT_MOBILE_URL = 'https://cichnovabrno.papousek.eu/hitparada.html';
const HIT_IDLE_MS = 30000;
const HIT_DAYS = [['po','Pondělí'],['ut','Úterý'],['st','Středa'],['ct','Čtvrtek'],['pa','Pátek']];
const hitEl = {
  user: document.getElementById('hit-user'), signin: document.getElementById('hit-signin'),
  loginBox: document.getElementById('hit-login'), userBox: document.getElementById('hit-userbox'),
  whoName: document.getElementById('hit-who-name'), whoClass: document.getElementById('hit-who-class'), signout: document.getElementById('hit-signout'),
  title: document.getElementById('hit-title'), artist: document.getElementById('hit-artist'),
  add: document.getElementById('hit-add'), msg: document.getElementById('hit-msg'), list: document.getElementById('hit-list'),
  schedPanel: document.getElementById('hit-sched-panel'), sched: document.getElementById('hit-sched'), days: document.getElementById('hit-days'),
  mobile: document.getElementById('hit-mobile'), qr: document.getElementById('hit-qr'),
  weekList: document.getElementById('hit-week-list'), playedList: document.getElementById('hit-played-list')
};
const HIT_TABS = ['vote', 'week', 'played'];
let hitTab = 'vote', hitWeek = [], hitPlayed = [];
let hitToken = '', hitVoted = new Set(), hitIdleT = null, hitSched = null, hitDay = 'po', hitSongs = [];
function hitSay(t, ok){ hitEl.msg.textContent = t || ''; hitEl.msg.className = 'hit-msg ' + (ok ? 'ok' : 'err'); hitEl.msg.style.display = t ? 'block' : 'none'; }
function hitTouch(){ clearTimeout(hitIdleT); if(hitToken) hitIdleT = setTimeout(()=>hitLogout('Z důvodu nečinnosti bylo jméno smazáno.'), HIT_IDLE_MS); }
function hitShowState(){
  hitEl.loginBox.style.display = hitToken ? 'none' : '';
  hitEl.userBox.style.display = hitToken ? '' : 'none';
}
function hitLogout(note){
  hitToken = ''; hitVoted = new Set(); clearTimeout(hitIdleT);
  try{
    hitEl.user.value = ''; hitEl.title.value = ''; hitEl.artist.value = '';
    document.getElementById('hit-gc').checked = false; document.getElementById('hit-age').checked = false;
    hitEl.whoName.textContent = ''; hitEl.whoClass.textContent = '';
    hitShowState(); hitSay(note || '', true); if(hitSongs.length) hitRender(hitSongs);
  }catch(e){}
}
function hitClear(){ hitLogout(''); hitSwitch('vote'); }   /* odchod z obrazovky smaže přihlášení i rozepsaný formulář */
async function hitApi(op, body){
  const opts = {cache:'no-store', credentials:'omit'};
  if(body){ opts.method = 'POST'; opts.headers = {'Content-Type':'application/json'}; opts.body = JSON.stringify(op === 'login' ? body : Object.assign({token: hitToken}, body)); }
  const res = await fetch('api.php?resource=hitparada&op=' + op, opts);
  let d = {}; try{ d = await res.json(); }catch(e){}
  if(res.status === 401 && op !== 'login' && hitToken){ hitLogout(''); throw new Error(d.error || 'Platnost vypršela, zadej prosím znovu své jméno.'); }
  if(!res.ok) throw new Error(d.error || 'Něco se nepovedlo, zkus to prosím znovu.');
  return d;
}
function hitRender(songs){
  hitSongs = songs || [];
  if(!hitSongs.length){ hitEl.list.innerHTML = '<div class="hit-empty">Žebříček je zatím prázdný. Přidej první písničku!</div>'; return; }
  hitEl.list.innerHTML = hitSongs.map((s, i) => {
    const on = hitVoted.has(s.id);
    return '<div class="hit-row"><div class="hit-rank">' + (i + 1) + '</div>' +
      '<div class="hit-song"><b>' + escHtml(s.title) + '</b><span>' + escHtml(s.artist || '') + '</span></div>' +
      '<button type="button" class="hit-vote' + (on ? ' on' : '') + '" data-hit-vote="' + s.id + '" aria-label="Srdíčko"><i class="' + (on ? 'fas' : 'far') + ' fa-heart"></i>' + s.votes + '</button></div>';
  }).join('');
}
function hitSwitch(tab){
  if(HIT_TABS.indexOf(tab) < 0) tab = 'vote';
  hitTab = tab;
  document.querySelectorAll('[data-hit-tab]').forEach(b => { const on = b.dataset.hitTab === tab; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
  HIT_TABS.forEach(t => { document.getElementById('hit-pane-' + t).hidden = (t !== tab); });
  if(tab !== 'vote') hitSay('');
}
function hitFmtDate(v){ const m = /^(\d{4})-(\d\d)-(\d\d)/.exec(v || ''); return m ? (+m[3]) + '. ' + (+m[2]) + '.' : ''; }
function hitHeart(n){ return '<div class="hit-count"><i class="fas fa-heart"></i>' + n + '</div>'; }
function hitRenderWeek(){
  if(!hitWeek.length){ hitEl.weekList.innerHTML = '<div class="hit-empty">Tento týden zatím nic nehraje. Písničky, které správce vybere, se objeví tady.</div>'; return; }
  hitEl.weekList.innerHTML = hitWeek.map((s, i) =>
    '<div class="hit-row"><div class="hit-rank">' + (i + 1) + '</div><div class="hit-song"><b>' + escHtml(s.title) + '</b><span>' + escHtml(s.artist || '') + '</span></div>' + hitHeart(s.votes) + '</div>').join('');
}
function hitRenderPlayed(){
  if(!hitPlayed.length){ hitEl.playedList.innerHTML = '<div class="hit-empty">Zatím nic neodehráno.</div>'; return; }
  hitEl.playedList.innerHTML = hitPlayed.map(s => {
    const d = hitFmtDate(s.played_at);
    return '<div class="hit-row plain"><div class="hit-rank"><i class="fas fa-music"></i></div><div class="hit-song"><b>' + escHtml(s.title) + '</b><span>' + escHtml(s.artist || '') + '</span>' +
      (d ? '<span class="hit-when">Hrálo ' + d + '</span>' : '') + '</div>' + hitHeart(s.votes) + '</div>';
  }).join('');
}
function hitRenderCounts(){
  document.getElementById('hit-n-vote').textContent = hitSongs.length || '';
  document.getElementById('hit-n-week').textContent = hitWeek.length || '';
  document.getElementById('hit-n-played').textContent = hitPlayed.length || '';
}
function hitRenderSched(){
  if(!hitSched) return;
  const any = HIT_DAYS.some(([k]) => (hitSched.schedule[k] || []).length);
  hitEl.schedPanel.style.display = any ? '' : 'none';
  hitEl.days.innerHTML = HIT_DAYS.map(([k, n]) => '<button type="button" class="hit-day' + (k === hitDay ? ' on' : '') + '" data-hit-day="' + k + '">' + n + (k === hitSched.today ? '<small>dnes</small>' : '') + '</button>').join('');
  const rows = hitSched.schedule[hitDay] || [];
  hitEl.sched.innerHTML = rows.length
    ? rows.map(r => '<div class="hit-sched-row"><b>' + escHtml(r.time || '') + '</b><span>' + escHtml(r.text || '') + '</span></div>').join('')
    : '<div class="hit-sched-row"><span>Na tento den zatím nic není zadáno.</span></div>';
}
async function loadHit(){
  try{
    const d = await hitApi('list');
    const first = !hitSched;
    hitSched = {schedule: d.schedule || {}, today: d.today || 'po'};
    if(first || !hitSched.schedule[hitDay]) hitDay = hitSched.today;
    hitRenderSched();
    hitRender(d.songs || []);
    hitWeek = d.week || []; hitPlayed = d.played || [];
    hitRenderWeek(); hitRenderPlayed(); hitRenderCounts();
    if(!hitEl.qr.innerHTML && typeof qrSvg === 'function'){ const svg = qrSvg(HIT_MOBILE_URL); if(svg){ hitEl.qr.innerHTML = svg; hitEl.mobile.style.display = ''; } }
  }catch(e){ const m = '<div class="hit-empty">Žebříček se nepodařilo načíst.</div>'; hitEl.list.innerHTML = m; hitEl.weekList.innerHTML = m; hitEl.playedList.innerHTML = m; }
}
async function hitLoadMyVotes(){
  try{ const d = await hitApi('my_votes', {}); hitVoted = new Set((d.ids || []).map(Number)); }catch(e){ hitVoted = new Set(); }
  hitRender(hitSongs);
}
async function hitSignIn(){
  const u = hitEl.user.value.trim();
  if(u.split(/\s+/).filter(Boolean).length < 2){ hitSay('Napiš jméno i příjmení (např. Jan Novák).'); hitEl.user.focus(); return; }
  if(!document.getElementById('hit-age').checked){ hitSay('Potvrď, že je ti 15 let nebo více.'); return; }
  if(!document.getElementById('hit-gc').checked){ hitSay('Nejdřív potvrď souhlas se zpracováním údajů.'); return; }
  hitEl.signin.disabled = true; hitSay('');
  try{
    const d = await hitApi('login', {name: u, consent: true});
    hitToken = d.token; hitEl.user.value = ''; document.getElementById('hit-gc').checked = false; document.getElementById('hit-age').checked = false;   // kiosek: souhlas se nepamatuje, hraje víc lidí
    hitEl.whoName.textContent = d.name || ''; hitEl.whoClass.textContent = '';
    hitShowState(); hitSay(''); hitTouch();
    await hitLoadMyVotes();
  }catch(e){ hitSay(e.message); }
  hitEl.signin.disabled = false;
}
hitEl.signin.addEventListener('click', hitSignIn);
hitEl.user.addEventListener('keydown', e => { if(e.key === 'Enter'){ e.preventDefault(); hitSignIn(); } });
hitEl.signout.addEventListener('click', ()=>hitLogout(''));
hitEl.add.addEventListener('click', async ()=>{
  if(!hitToken){ hitSay('Nejdřív zadej své jméno.'); return; }
  if(!hitEl.title.value.trim()){ hitSay('Napiš název písničky.'); hitEl.title.focus(); return; }
  hitEl.add.disabled = true;
  try{
    const d = await hitApi('add', {title: hitEl.title.value, artist: hitEl.artist.value});
    hitLogout((d.message || 'Písnička byla odeslána ke schválení.') + ' Jméno bylo z obrazovky smazáno.');
  }catch(e){ hitSay(e.message); }
  hitEl.add.disabled = false;
});
document.getElementById('hit-tabs').addEventListener('click', e => {
  const b = e.target.closest('[data-hit-tab]'); if(b) hitSwitch(b.dataset.hitTab);
});
hitEl.days.addEventListener('click', e => {
  const b = e.target.closest('[data-hit-day]'); if(!b) return;
  hitDay = b.dataset.hitDay; hitRenderSched();
});
hitEl.list.addEventListener('click', async (e)=>{
  const b = e.target.closest('[data-hit-vote]');
  if(!b) return;
  if(!hitToken){ hitSay('Nejdřív zadej své jméno a příjmení, pak můžeš dát srdíčko.'); hitEl.user.scrollIntoView({block:'center', behavior:'smooth'}); hitEl.user.focus(); return; }
  b.disabled = true;
  try{
    const d = await hitApi('vote', {song_id: Number(b.dataset.hitVote)});
    if(d.voted) hitVoted.add(Number(b.dataset.hitVote)); else hitVoted.delete(Number(b.dataset.hitVote));
    hitSay('');
    await loadHit();
  }catch(err){ hitSay(err.message); b.disabled = false; }
});
document.getElementById('hitparada').addEventListener('pointerdown', hitTouch, true);
document.querySelectorAll('[data-subtab]').forEach(el=>el.addEventListener('click', ()=>goTo(el.dataset.subtab)));

/* ============================================================
   ODKAZY VŽDY V IFRAME (nikdy v novém okně/kartě)
   ============================================================ */
const lfOverlay = document.getElementById('link-frame-overlay');
const lfTitle = document.getElementById('lf-title');
let lfIframe = document.getElementById('link-frame-iframe');
let lfOpenedAt = 0;
let lfSecure = false;
/* Bakaláři: po zavření se relace odhlásí a iframe zahodí. Přihlašovací údaje kiosek nikam neukládá. */
const BAKA_HOST = 'bakaweb.cichnovabrno.cz';
const BAKA_LOGOUT_URL = 'https://bakaweb.cichnovabrno.cz/logout';
/* Same-origin reverse proxy Bakalářů (nginx location /baka/ -> https://bakaweb.cichnovabrno.cz/, viz ZABEZPECENI-KIOSKU.md).
   Prázdné = Bakaláři jedou přímo (cross-origin) a naši klávesnici do nich nejde dostat. S proxy se do přihlášení
   vloží vkeyboard.js + kiosk-lock.js, takže píše jen naše klávesnice a fyzická klávesnice je mrtvá. */
const BAKA_PROXY = '';
function bakaProxied(url){
  if(!BAKA_PROXY) return url;
  try{ const u = new URL(url, location.href); if(u.hostname.toLowerCase() === BAKA_HOST) return location.origin + BAKA_PROXY.replace(/\/?$/, '/') + u.pathname.replace(/^\//, '') + u.search + u.hash; }catch(e){}
  return url;
}
/* po každém načtení rámu (jen same-origin) se dovnitř přidá naše klávesnice a zámek */
function hardenFrame(f){
  try{ if(window.__kioskLockFrame) window.__kioskLockFrame(f); }catch(e){}
  f.addEventListener('load', ()=>{
    try{
      const d = f.contentDocument; if(!d || !d.head || d.getElementById('kl-boot')) return;
      ['vkeyboard.js?v=4'].forEach(src=>{ const s = d.createElement('script'); s.id = 'kl-boot'; s.src = new URL(src, location.href).href; d.head.appendChild(s); });
    }catch(e){ /* cizí web (cross-origin) – nelze */ }
  });
}
function freshLinkFrame(secure){
  const f = document.createElement('iframe');
  f.id = 'link-frame-iframe';
  f.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms allow-modals');
  f.setAttribute('referrerpolicy', 'no-referrer');
  f.setAttribute('autocomplete', 'off');
  /* credentialless: iframe má vlastní dočasné úložiště (cookies), nic z něj nezůstane v prohlížeči */
  if(secure) f.setAttribute('credentialless', '');
  f.src = 'about:blank';
  hardenFrame(f);
  lfIframe.replaceWith(f);
  lfIframe = f;
}
function isBakaUrl(url){
  try{ return new URL(url, location.href).hostname.toLowerCase() === BAKA_HOST; }catch(e){ return false; }
}
/* Weby, které vložení do iframe odmítají nebo je nechceme otevírat přímo na kiosku -> místo toho QR kód pro telefon */
const QR_ONLY_HOSTS = ['substack.com','strava.cz','facebook.com','fb.com','instagram.com','youtube.com','youtu.be','x.com','twitter.com','tiktok.com','linkedin.com','pinterest.com','whatsapp.com','wa.me','t.me','discord.com','discord.gg','reddit.com','maps.google.com','google.com/maps','goo.gl','drive.google.com','docs.google.com','forms.gle','zoom.us','teams.microsoft.com'];
/* Tyto weby se na kiosku vždy otevírají v okně (iframe), QR kód je jen navíc (tlačítko v liště). Nastavení frame_hosts v administraci se k nim jen přidává. */
const ALLOWED_FRAME_HOSTS = []; /* žádné externí weby – povolená je jen doména kiosku a administrace za PINem */
/* Rozšířená administrace (cichnovabrno) běží na jiné subdoméně než kiosek – bez výjimky by ji filtr zablokoval jako cizí web. */
const ADMIN_URL = 'https://cichnovabrno.papousek.eu/admin/';
function isAdminUrl(url){
  try{ const a = new URL(ADMIN_URL), u = new URL(url, location.href); return u.origin === a.origin && u.pathname.indexOf(a.pathname) === 0; }catch(e){ return false; }
}
function isQrOnlyUrl(url){
  try{
    const u = new URL(url, location.href);
    if(u.protocol !== 'http:' && u.protocol !== 'https:') return true;
    if(isAdminUrl(url)) return false;
    const h = u.hostname.toLowerCase().replace(/^www\./,'');
    if(h === location.hostname.toLowerCase()) return false;
    /* výchozí zákaz: v iframe se otevře jen web školy, cokoli jiného jen jako QR kód pro telefon */
    return !ALLOWED_FRAME_HOSTS.some(b => h === b || h.endsWith('.' + b));
  }catch(e){ return true; }
}
function qrSvg(url){
  if(typeof qrcode !== 'function') return '';
  try{ const qr = qrcode(0, 'M'); qr.addData(url); qr.make(); return qr.createSvgTag({cellSize:4, margin:0, scalable:true}); }catch(e){ return ''; }
}
function isSchoolUrl(url){
  try{ const h = new URL(url, location.href).hostname.toLowerCase().replace(/^www\./,''); return h === 'cichnovabrno.cz' || h.endsWith('.cichnovabrno.cz'); }catch(e){ return false; }
}
function showQrFrame(url, title){
  const svg = qrSvg(url);
  const school = isSchoolUrl(url);
  document.getElementById('lf-qr').innerHTML =
    '<h2>' + (school ? 'Web nelze načíst' : 'Stránka je blokovaná') + '</h2>' +
    '<p>' + (school ? 'Pracujeme na opravě, zatím můžete použít telefon: naskenujte QR kód fotoaparátem.' : 'Pokračujte na telefonu: naskenujte QR kód fotoaparátem.') + '</p>' +
    '<div class="qr-box">' + svg + '</div>' +
    '<div class="qr-url">' + escHtml(url) + '</div>';
  lfTitle.textContent = title || url;
  lfOverlay.classList.add('open', 'qr');
}
let lfCurrentUrl = '', lfCurrentTitle = '';
function isGameUrl(url){
  try{ const u = new URL(url, location.href); return u.hostname === location.hostname && /\/flappy\.html$/i.test(u.pathname); }catch(e){ return false; }
}
function openLinkFrame(url, title){
  lfCurrentUrl = url; lfCurrentTitle = title || '';
  if(isQrOnlyUrl(url)) return; /* externí web – blokováno, bez QR kódu */
  lfOverlay.classList.remove('qr');
  lfOverlay.classList.toggle('game', isGameUrl(url));
  lfSecure = isBakaUrl(url);
  freshLinkFrame(lfSecure);
  lfTitle.textContent = title || url;
  lfIframe.src = bakaProxied(url);
  lfOpenedAt = Date.now();
  lfOverlay.classList.add('open');
  updPaused();
}
function closeLinkFrame(){
  if(isAdminUrl(lfCurrentUrl)){
    lfCurrentUrl = '';
    fetch('/kiosk/api.php?resource=auth&op=logout', {method:'POST', credentials:'include', headers:{'Content-Type':'application/json'}, body:'{}'}).catch(()=>{});
  }
  lfOverlay.classList.remove('game');
  if(lfOverlay.classList.contains('qr')){ lfOverlay.classList.remove('open', 'qr'); document.getElementById('lf-qr').innerHTML = ''; return; }
  lfOverlay.classList.remove('open');
  updPaused();
  const f = lfIframe;
  const wasSecure = lfSecure;
  lfSecure = false;
  if(!wasSecure){ f.src = 'about:blank'; return; }
  /* nejdřív odhlášení na straně Bakalářů, potom iframe zahodit */
  let done = false;
  const finish = ()=>{
    if(done) return; done = true;
    try{ f.src = 'about:blank'; }catch(e){}
    setTimeout(()=>{ if(lfIframe === f && !lfOverlay.classList.contains('open')) freshLinkFrame(false); }, 300);
  };
  f.addEventListener('load', ()=> setTimeout(finish, 400), {once:true});
  setTimeout(finish, 3000);
  f.src = bakaProxied(BAKA_LOGOUT_URL);
}
document.getElementById('lf-close').addEventListener('click', closeLinkFrame);
/* Zprávy z hry: 'close' = tlačítko ✕ / Zpět na kiosek, 'active' = hráč hraje (nepřepínat na úvodní obrazovku) */
window.addEventListener('message', (e)=>{
  if(e.origin !== location.origin || !e.data || !e.data.flappy) return;
  if(!lfIframe || e.source !== lfIframe.contentWindow) return;
  if(e.data.flappy === 'close' && lfOverlay.classList.contains('open')) closeLinkFrame();
  else if(e.data.flappy === 'active'){ lfOpenedAt = Date.now(); resetIdle(); }
});
/* Odkazy s cílem "nová karta" / na cizí web a window.open na kiosku nikam nevedou -> QR kód pro telefon */
document.addEventListener('click', (e)=>{
  const a = e.target.closest && e.target.closest('a[href]');
  if(!a || a.closest('#lf-qr')) return;
  let u; try{ u = new URL(a.href, location.href); }catch(x){ return; }
  if(u.protocol !== 'http:' && u.protocol !== 'https:') return;
  if((a.target && a.target !== '_self') || u.hostname !== location.hostname){
    e.preventDefault(); e.stopPropagation(); /* externí web / nová karta – blokováno */
  }
}, true);
window.open = function(){ return null; };

/* ============================================================
   REŽIMY (přepínání celého obsahu kiosku na jiné URL v iframe)
   Zdrojem pravdy je databáze — režimy i aktivní režim se spravují
   v samostatné administraci (admin.html). Tady se jen vykreslují.
   ============================================================ */
const modeFrame = document.getElementById('mode-frame');
const modeIframe = document.getElementById('mode-iframe');
let modeCurrentUrl = '';
const mainEl = document.querySelector('main');
const standardNavEl = document.getElementById('standard-nav');
const modeNavEl = document.getElementById('mode-nav');
const MODES_DATA = <?php echo json_encode($modes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const ACTIVE_MODE_ID = <?php echo json_encode($activeModeId); ?>;

function renderSidebarForMode(){
  if(ACTIVE_MODE_ID === 'native'){
    standardNavEl.style.display = '';
    modeNavEl.style.display = 'none';
    modeNavEl.innerHTML = '';
    return;
  }
  const mode = MODES_DATA.find(m => m.id === ACTIVE_MODE_ID);
  standardNavEl.style.display = 'none';
  modeNavEl.style.display = '';
  if(!mode){ modeNavEl.innerHTML = ''; return; }
  let html = `<button class="navbtn home active" data-mode-url="${esc(mode.url)}"><span class="ic"><i class="fas fa-house"></i></span><span>Hlavní</span></button><div class="nav-divider"></div>`;
  (mode.buttons || []).filter(b=>!isQrOnlyUrl(b.url)).forEach(b=>{
    html += `<button class="navbtn" data-mode-url="${esc(b.url)}"><span class="ic"><i class="fas fa-link"></i></span>${esc(b.name)}</button>`;
  });
  modeNavEl.innerHTML = html;
  modeNavEl.querySelectorAll('[data-mode-url]').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      modeNavEl.querySelectorAll('.navbtn').forEach(b=>b.classList.remove('active'));
      btn.classList.add('active');
      modeCurrentUrl = btn.dataset.modeUrl;
      modeIframe.src = isQrOnlyUrl(btn.dataset.modeUrl) ? 'about:blank' : btn.dataset.modeUrl;
    });
  });
}

function initMode(){
  if(ACTIVE_MODE_ID === 'native'){
    modeFrame.classList.remove('active');
    mainEl.style.display = '';
    renderSidebarForMode();
    return;
  }
  const mode = MODES_DATA.find(m => m.id === ACTIVE_MODE_ID);
  if(!mode){ renderSidebarForMode(); return; }
  mainEl.style.display = 'none';
  modeCurrentUrl = mode.url;
  modeIframe.src = isQrOnlyUrl(mode.url) ? 'about:blank' : mode.url;
  modeFrame.classList.add('active');
  if(mode.builtin){
    /* vestavěný režim má vlastní menu i logo (5x klepnutí -> PIN se předá kiosku), panel kiosku se skryje */
    document.querySelector('nav.side').style.display = 'none';
  }
  renderSidebarForMode();
}
initMode();

/* ============================================================
   SERVISNÍ MENU: 5x rychle klepnout na logo Čichnovy -> zadat PIN
   (nastavuje se v admin.html) -> mini administrace (obnovit stránku,
   změna režimu, otevřít administraci obsahu). PIN se ověřuje na
   serveru (api.php?resource=kiosk), v kódu stránky není.
   ============================================================ */
const pinModal = document.getElementById('pin-modal');
const svcModal = document.getElementById('svc-modal');
const pinDots = document.getElementById('pin-dots');
const pinErr = document.getElementById('pin-err');
const pinPad = document.getElementById('pin-pad');
const svcMsg = document.getElementById('svc-msg');
let pinBuf = '', pinBusy = false, logoTaps = 0, logoLast = 0;

function svcOpen(){ return pinModal.classList.contains('open') || svcModal.classList.contains('open'); }

pinPad.innerHTML = ['1','2','3','4','5','6','7','8','9','back','0','ok'].map(k=>{
  if(k === 'back') return '<button type="button" class="pin-key" data-k="back"><i class="fas fa-delete-left"></i></button>';
  if(k === 'ok') return '<button type="button" class="pin-key ok" data-k="ok"><i class="fas fa-check"></i></button>';
  return '<button type="button" class="pin-key" data-k="' + k + '">' + k + '</button>';
}).join('');

function pinRender(){
  const n = Math.max(4, pinBuf.length);
  let h = '';
  for(let i = 0; i < n; i++) h += '<span' + (i < pinBuf.length ? ' class="on"' : '') + '></span>';
  pinDots.innerHTML = h;
}
function pinPress(k){
  if(pinBusy) return;
  pinErr.textContent = '';
  if(k === 'back') pinBuf = pinBuf.slice(0, -1);
  else if(k === 'ok') { pinSubmit(); return; }
  else if(pinBuf.length < 8) pinBuf += k;
  pinRender();
}
function openPin(){ pinBuf = ''; pinErr.textContent = ''; pinRender(); pinModal.classList.add('open'); }
function closePin(){ pinModal.classList.remove('open'); pinBuf = ''; }
async function svcApi(op, body){
  const res = await fetch('api.php?resource=kiosk&op=' + op, {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json'}, body: JSON.stringify(body || {})
  });
  let data = null;
  try{ data = await res.json(); }catch(e){}
  if(!res.ok || !data || data.ok === false) throw new Error((data && data.error) || ('HTTP ' + res.status));
  return data;
}
async function pinSubmit(){
  if(pinBusy) return;
  if(pinBuf.length < 4){ pinErr.textContent = 'PIN má alespoň 4 číslice.'; return; }
  pinBusy = true;
  try{
    await svcApi('unlock', {pin: pinBuf});
    closePin();
    openSvc();
  }catch(err){
    pinBuf = ''; pinRender();
    pinErr.textContent = err.message || 'Chyba spojení.';
  }finally{
    pinBusy = false;
  }
}
pinPad.addEventListener('click', (e)=>{
  const b = e.target.closest('[data-k]');
  if(b) pinPress(b.dataset.k);
});
document.getElementById('pin-cancel').addEventListener('click', closePin);
pinModal.addEventListener('click', (e)=>{ if(e.target === pinModal) closePin(); });
document.addEventListener('keydown', (e)=>{
  if(!pinModal.classList.contains('open')) return;
  if(/^[0-9]$/.test(e.key)){ pinPress(e.key); e.preventDefault(); }
  else if(e.key === 'Backspace'){ pinPress('back'); e.preventDefault(); }
  else if(e.key === 'Enter'){ pinPress('ok'); e.preventDefault(); }
  else if(e.key === 'Escape'){ closePin(); e.preventDefault(); }
});

function openSvc(){
  svcMsg.textContent = '';
  let h = '<button type="button" class="svc-btn' + (ACTIVE_MODE_ID === 'native' ? ' active' : '') + '" data-mode="native"><i class="fas fa-house"></i>Domácí kiosek' + (ACTIVE_MODE_ID === 'native' ? '<small>aktivní</small>' : '') + '</button>';
  MODES_DATA.forEach(m=>{
    h += '<button type="button" class="svc-btn' + (ACTIVE_MODE_ID === m.id ? ' active' : '') + '" data-mode="' + esc(m.id) + '"><i class="fas fa-window-maximize"></i>' + esc(m.name) + (ACTIVE_MODE_ID === m.id ? '<small>aktivní</small>' : '') + '</button>';
  });
  document.getElementById('svc-modes').innerHTML = h;
  svcModal.classList.add('open');
}
function closeSvc(){
  svcModal.classList.remove('open');
  svcApi('lock').catch(()=>{});
}
document.getElementById('svc-modes').addEventListener('click', async (e)=>{
  const b = e.target.closest('[data-mode]');
  if(!b) return;
  if(b.dataset.mode === ACTIVE_MODE_ID) return;
  try{
    await svcApi('set_mode', {mode_id: b.dataset.mode});
    location.reload();
  }catch(err){ svcMsg.textContent = err.message || 'Změna režimu se nepodařila.'; }
});
document.getElementById('svc-reload').addEventListener('click', ()=>location.reload());
document.getElementById('svc-admin').addEventListener('click', ()=>{
  svcModal.classList.remove('open');
  openLinkFrame(ADMIN_URL, 'Administrace kiosku');
});
document.getElementById('svc-maint').addEventListener('click', async ()=>{
  const btn = document.getElementById('svc-maint'), t = document.getElementById('svc-maint-t');
  if(!btn.dataset.armed){
    btn.dataset.armed = '1';
    t.textContent = 'Klepněte znovu pro potvrzení';
    setTimeout(()=>{ delete btn.dataset.armed; t.textContent = 'Zapnout režim údržby'; }, 4000);
    return;
  }
  try{
    await svcApi('maintenance_on');
    location.reload();
  }catch(err){ svcMsg.textContent = err.message || 'Zapnutí údržby se nepodařilo.'; }
});
document.getElementById('svc-close').addEventListener('click', closeSvc);
svcModal.addEventListener('click', (e)=>{ if(e.target === svcModal) closeSvc(); });

document.getElementById('kiosk-logo').addEventListener('click', ()=>{
  const now = Date.now();
  logoTaps = (now - logoLast > 1500) ? 1 : logoTaps + 1;
  logoLast = now;
  if(logoTaps >= 5){ logoTaps = 0; openPin(); }
});

/* ============================================================
   AUTOMATICKÉ OBNOVENÍ STRÁNKY
   Kiosek běží dlouhodobě bez interakce — pravidelné obnovení
   zajistí, že se projeví změny provedené v administraci (nové
   aktuality, texty, pedagogové, aktivní režim…).
   ============================================================ */
(function scheduleReload(){
  setTimeout(()=>{ if(svcOpen() || (lfOverlay.classList.contains('open') && isAdminUrl(lfCurrentUrl))) scheduleReload(); else location.reload(); }, 20 * 60 * 1000);
})();
</script>
<script>
/* Nečinnost: mimo výchozí obrazovku (úvod) po 20 s bez dotyku dotaz „Stále něco hledáte?“, po dalších 10 s obnovení stránky (jako F5),
   aby zmizely filtry, rozepsané výběry a otevřená okna. Nehlídá se na úvodní obrazovce, když kiosek spí,
   v Hovorových hodinách, v servisním menu, při otevřeném cizím okně (Bakaláři, administrace apod.)
   a v rámu režimu, do kterého nelze dohlédnout (cizí web). */
(function(){
  var ASK_MS = 20000, RELOAD_S = 10, tAsk, tGo, tick, left;
  var box = document.getElementById('still'), num = document.getElementById('still-n');
  var EV = ['pointerdown','touchstart','mousedown','keydown','wheel'];
  function clear(){ clearTimeout(tAsk); clearTimeout(tGo); clearInterval(tick); }
  function arm(){ clear(); box.classList.remove('open'); tAsk = setTimeout(ask, ASK_MS); }
  function frameVisible(){
    try{
      if(typeof modeFrame === 'undefined' || !modeFrame.classList.contains('active')) return true;
      var d = modeIframe.contentDocument;                      // cizí web (cross-origin) vyhodí výjimku
      return !!(d && d.location.href !== 'about:blank');
    }catch(e){ return false; }
  }
  /* výchozí obrazovka = úvod (#home) bez otevřeného detailu; v rámu režimu aktivní obrazovka #home */
  function atHome(){
    try{
      var a;
      if(typeof modeFrame !== 'undefined' && modeFrame.classList.contains('active')){
        var d = modeIframe.contentDocument; a = d && d.querySelector('.screen.active');
        return !!(a && a.id === 'home');
      }
      a = document.querySelector('main .screen.active');
      if(!a || a.id !== 'home') return false;
      return !['teacher-modal','news-modal','card-modal'].some(function(id){
        var e = document.getElementById(id); return e && e.classList.contains('open');
      });
    }catch(e){ return false; }
  }
  function blocked(){
    try{
      if(atHome()) return true;
      if(typeof svcOpen === 'function' && svcOpen()) return true;
      if(typeof idle !== 'undefined' && idle.style.display === 'flex') return true;
      if(typeof ACTIVE_MODE_ID !== 'undefined' && ACTIVE_MODE_ID === 'hovorove') return true;
      if(typeof lfOverlay !== 'undefined' && lfOverlay.classList.contains('open')) return true;
    }catch(e){}
    return !frameVisible();
  }
  function ask(){
    if(blocked()){ arm(); return; }
    left = RELOAD_S; num.textContent = left; box.classList.add('open');
    tick = setInterval(function(){ left--; if(left >= 0) num.textContent = left; }, 1000);
    tGo = setTimeout(function(){ location.reload(); }, RELOAD_S * 1000);
  }
  function act(){ if(!box.classList.contains('open')) arm(); }   /* dotaz se zavře až klepnutím na něj (ať klepnutí neprojde na stránku pod ním) */
  box.addEventListener('click', arm);
  function hook(doc){
    try{
      if(!doc || doc.__stillHook) return; doc.__stillHook = true;
      EV.forEach(function(ev){ doc.addEventListener(ev, act, {capture:true, passive:true}); });
    }catch(e){}
  }
  hook(document);
  // vestavěné a vlastní režimy žijí v rámu: dotyky uvnitř se k rodiči nedostanou, proto se hlídají i tam
  try{
    modeIframe.addEventListener('load', function(){ try{ hook(modeIframe.contentDocument); modeIframe.contentWindow.scrollTo({top:0,left:0,behavior:'instant'}); }catch(e){} arm(); });
    hook(modeIframe.contentDocument);
  }catch(e){}
  arm();
})();
</script>
<script src="vkeyboard.js?v=4"></script>
<script src="/shared/central-guard.js" data-target="inavi"></script></body>
</html>