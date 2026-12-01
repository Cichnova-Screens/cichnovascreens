<?php
/* screens/api.php – řízení obrazovek (TV + kiosky) přes smyčky (v kódu „playlisty“).
   Úložiště: data/state.json (zamykané flock), media/ (nahrané soubory). Bez změn v databázi.
   Přehrávače (public): ?op=poll&s=<id>&since=<rev>   Admin: state / save / upload (vyžaduje přihlášení do /admin). */

const SCREENS_OPEN_DEMO = false;   // true = admin bez přihlášení (jen pro lokální test!)
const MAX_UPLOAD = 25 * 1024 * 1024;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../kiosk/db.php';
require_once __DIR__ . '/../shared/audit.php';
require_once __DIR__ . '/../shared/central-maintenance.php';   // ukládání do databáze (tabulka settings) – žádná práva na složky nejsou potřeba
$DIR = __DIR__ . '/data'; $LEGACY = $DIR . '/state.json';
@mkdir(__DIR__ . '/media', 0775, true);
function kv_get(string $k): ?string { $q = db()->prepare('SELECT `value` FROM settings WHERE `key` = ?'); $q->execute([$k]); $v = $q->fetchColumn(); return $v === false ? null : (string)$v; }
function kv_set(string $k, string $v): void {
    $pdo=db(); $audit=$pdo->inTransaction() && !empty($_SESSION['admin_user_id']) && in_array($k,cs_audit_keys(),true);
    $before=$audit?cs_audit_setting($pdo,$k):null;
    $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')->execute([$k,$v]);
    if($audit)cs_audit_write($pdo,'settings:'.$k,(string)($_GET['op']??'save'),['value'=>$before],['value'=>$v]);
}

function out($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function is_admin(): bool {
    if (SCREENS_OPEN_DEMO) return true;
    if (session_status() === PHP_SESSION_NONE) @session_start(['read_and_close' => true]);   // stejná relace jako /admin
    return !empty($_SESSION['admin_user_id']);
}
function need_admin() {
    if (!is_admin()) out(['error' => 'Nejste přihlášen. Přihlaste se v /admin/login.html a obnovte stránku.'], 401);
    if(!cs_audit_super(db()))out(['error'=>'Globální konfiguraci obrazovek smí měnit pouze superadmin.'],403);
    cs_audit_init(db());
    // CSRF: vlastní hlavička se z cizího webu bez CORS neodešle
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'screens') out(['error' => 'Chybí hlavička požadavku.'], 403);
}
function load_state(): array {
    global $LEGACY;
    $raw = kv_get('screens_state');
    if ($raw === null && is_file($LEGACY)) { $raw = (string)@file_get_contents($LEGACY); if ($raw !== '') kv_set('screens_state', $raw); }   // jednorázový převod ze souboru
    $j = $raw ? json_decode($raw, true) : null;
    return is_array($j) && isset($j['rev']) ? $j : ['rev' => 0, 'state' => null];
}
$op = $_GET['op'] ?? '';
if($op==='central_maintenance'){
    if($_SERVER['REQUEST_METHOD']!=='GET')out(['error'=>'Neplatná metoda.'],405);
    out(cs_central_state(db()));
}
if($op==='central_maintenance_set'){
    if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'Neplatná metoda.'],405);
    if(!is_admin()||!cs_developer(db()))out(['error'=>'Pouze SuperAdmin – Developer.'],403);
    if(($_SERVER['HTTP_X_REQUESTED_WITH']??'')!=='screens')out(['error'=>'Chybí hlavička požadavku.'],403);
    $in=json_decode((string)file_get_contents('php://input'),true);
    if(!is_array($in['targets']??null))out(['error'=>'Neplatný výběr.'],400);
    foreach($in['targets'] as $x)if(!is_string($x)||!in_array($x,cs_central_keys(),true))out(['error'=>'Neznámý cíl.'],400);
    $pdo=db();
    // Maintenance must remain recoverable even when the hosting account cannot create the audit table.
    $audit=true;try{cs_audit_init($pdo);}catch(Throwable $e){$audit=false;error_log('[screens maintenance audit init] '.$e->getMessage());}
    try{
        $pdo->beginTransaction();
        $pdo->exec("INSERT IGNORE INTO settings (`key`,`value`) VALUES ('cs_central_maintenance','{}')");
        $old=cs_central_state($pdo,true);
        if((int)($in['base']??-1)!==$old['rev']){$pdo->rollBack();out(['error'=>'Stav byl změněn jiným správcem.'],409);}
        $new=['rev'=>$old['rev']+1,'targets'=>array_values(array_intersect(cs_central_keys(),$in['targets']))];
        kv_set('cs_central_maintenance',cs_audit_json($new));
        if($audit){try{cs_audit_write($pdo,'central_maintenance',count($new['targets'])?'maintenance on ('.count($new['targets']).')':'maintenance off',null,$new);}catch(Throwable $e){$audit=false;error_log('[screens maintenance audit write] '.$e->getMessage());}}
        $pdo->commit();$new['audit_logged']=$audit;out($new);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[screens maintenance save] '.$e->getMessage());out(['error'=>'Uložení údržby selhalo. Zkontrolujte PHP error log a oprávnění databáze k tabulce settings.'],500);}
}
$central=cs_central_state(db());
if(in_array('admin',$central['targets'],true) && (in_array($op,['state','save','upload','lite','lite_set','modes','panelsave','prezsave','dodsave','history','restore'],true)||($op==='poll'&&($_GET['full']??'')==='1'))){
    if(!is_admin()||!cs_developer(db()))out(['error'=>'Administrace je v režimu údržby.'],503);
}
$cur = load_state();
if ($op === 'history' || $op === 'restore') {
    if(!is_admin())out(['error'=>'Přihlaste se.'],401);
    if(!cs_audit_super(db()))out(['error'=>'Historii smí spravovat pouze superadmin.'],403);
    cs_audit_init(db());
    if($op==='history'&&$_SERVER['REQUEST_METHOD']==='GET'){
        $rows=db()->query('SELECT id,actor,scope,action,created_at,(before_data IS NOT NULL AND after_data IS NOT NULL) AS reversible FROM cs_audit ORDER BY id DESC LIMIT 200')->fetchAll();out(['rows'=>$rows]);
    }
    if($op==='restore'&&$_SERVER['REQUEST_METHOD']==='POST'){need_admin();$in=json_decode((string)file_get_contents('php://input'),true);try{cs_audit_restore(db(),(int)($in['id']??0));out(['ok'=>true]);}catch(RuntimeException $e){out(['error'=>$e instanceof PDOException?'Obnovení se nezdařilo.':$e->getMessage()],409);}}
    out(['error'=>'Neplatná metoda.'],405);
}
if($op==='dod'||$op==='dodsave'){
    $raw=kv_get('dod_content');$cfg=json_decode((string)$raw,true)?:['rev'=>0,'cfg'=>null];
    if($op==='dod')out($cfg);
    if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'Neplatná metoda.'],405);
    need_admin(); if(!cs_audit_super(db()))out(['error'=>'DOD smí měnit pouze superadmin.'],403);
    $in=json_decode((string)file_get_contents('php://input'),true);if(!is_array($in['cfg']??null))out(['error'=>'Neplatný obsah.'],400);
    $clean=[];foreach(['title','body','image','caption'] as $k){$clean[$k]=cut_u(trim((string)($in['cfg'][$k]??'')),$k==='body'?3000:500);}
    $clean['sections']=[];foreach(['obory','prijimacky','zivot','prohlidka','kontakt'] as $sid){
        $section=$in['cfg']['sections'][$sid]??null;if(!is_array($section))continue;$item=[];
        foreach(['title','body','image'] as $k)$item[$k]=cut_u(trim((string)($section[$k]??'')),$k==='body'?3000:500);
        if($item['image']!==''&&panel_url($item['image'])==='')out(['error'=>'Neplatná URL fotografie v sekci.'],400);
        $clean['sections'][$sid]=$item;
    }
    if($clean['image']!==''&&panel_url($clean['image'])==='')out(['error'=>'Obrázek musí být HTTPS nebo lokální cesta.'],400);
    $pdo=db();$pdo->beginTransaction();$old=json_decode((string)cs_audit_setting($pdo,'dod_content'),true)?:['rev'=>0];
    if((int)($in['base']??-1)!==(int)$old['rev']){$pdo->rollBack();out(['error'=>'Obsah byl mezitím změněn. Obnovte stránku.'],409);}
    $new=['rev'=>(int)$old['rev']+1,'cfg'=>$clean];kv_set('dod_content',cs_audit_json($new));$pdo->commit();out($new);
}

if ($op === 'poll') {                       // přehrávač i admin: jen rev + stav obrazovek; data jen když se změnila
    $since = (int)($_GET['since'] ?? -1); $s = preg_replace('/[^a-z0-9_-]/i', '', (string)($_GET['s'] ?? ''));
    $adminView = ($_GET['full'] ?? '') === '1' && is_admin();
    if ($s !== '' && ($_GET['pv'] ?? '') !== '1') {   // heartbeat (zapisuje se nejvýš jednou za 5 s na obrazovku; chyba nic nerozbije)
        try {
            $all = json_decode((string)kv_get('screens_status'), true) ?: [];
            if (time() - (int)($all[$s]['seen'] ?? 0) >= 5 || (int)($all[$s]['slide'] ?? -1) !== (int)($_GET['slide'] ?? 0)) {
                $all[$s] = ['seen' => time(), 'slide' => (int)($_GET['slide'] ?? 0), 'pl' => (string)($_GET['pl'] ?? '')];
                kv_set('screens_status', json_encode($all));
            }
        } catch (Throwable $e) {}
    }
    $res = ['rev' => $cur['rev'], 'now' => time()];
    if ($s !== '') { $res['central_maint'] = in_array($s,$central['targets'],true) ? 1 : 0; try { $mm = json_decode((string)kv_get('screen_maint'), true); $res['maint'] = (!empty($mm[$s]) || in_array($s,$central['targets'],true)) ? 1 : 0; } catch (Throwable $e) {} }   // servisní menu: režim údržby obrazovky
    if ($adminView) $res['status'] = json_decode((string)kv_get('screens_status'), true) ?: new stdClass();
    if ($since !== $cur['rev'] && $cur['state']) {
        $S = $cur['state'];
        if ($adminView) $res['state'] = $S;
        else {
            $scr = null; foreach ($S['scr'] ?? [] as $x) if ($x['id'] === $s) $scr = $x;
            $pl = null; if ($scr) foreach ($S['lists'] ?? [] as $l) if ($l['id'] === ($scr['pl'] ?? '')) $pl = $l;
            $res['screen'] = $scr; $res['playlist'] = $pl; $res['em'] = $S['em'] ?? null;
        }
    }
    out($res);
}
if ($op === 'night') {   // veřejné: noční režim televizí (kioskové panely se ztmavují spolu s nimi)
    $o = [];
    try {
        foreach (db()->query('SELECT id, current_mode, settings FROM tvs ORDER BY sort_order, id')->fetchAll() as $r) {
            $set = json_decode((string)$r['settings'], true);
            $m = is_array($set) ? (string)($set['nightMode'] ?? 'auto') : 'auto';
            $o[] = ['id' => $r['id'], 'mode' => (string)$r['current_mode'], 'nightMode' => in_array($m, ['auto', 'on', 'off'], true) ? $m : 'auto','weekendMode'=>$set['weekendMode']??'auto','nightStart'=>(int)($set['nightStart']??18),'nightEnd'=>(int)($set['nightEnd']??6)];
        }
    } catch (Throwable $e) {}
    out(['tvs' => $o]);
}
if ($op === 'modes') {   // všechny televize a jejich režimy (pro admin)
    if (!is_admin()) out(['error' => 'Nejste přihlášen.'], 401);
    $pdo = db(); $o = ['tvs' => [], 'modes' => []];
    foreach ($pdo->query('SELECT id, name, current_mode, custom_url FROM tvs ORDER BY sort_order, id')->fetchAll() as $r) $o['tvs'][] = $r;
    foreach ($pdo->query('SELECT id, name, url FROM modes ORDER BY sort_order, id')->fetchAll() as $r) $o['modes'][] = ['id' => 'k' . $r['id'], 'name' => $r['name'], 'url' => '/kiosk/' . ltrim($r['url'], '/')];
    foreach ($pdo->query('SELECT id, name, url FROM tv_modes ORDER BY sort_order, id')->fetchAll() as $r) $o['modes'][] = ['id' => 'tv' . $r['id'], 'name' => $r['name'], 'url' => $r['url']];
    out($o);
}
/* ---------- Panely Áčko / Extra touch: pořadí a obsah bloků (dash.js) ----------
   Veřejně: ?op=panel&p=acko|extratouch&since=<rev>     Admin: POST ?op=panelsave {base, panels:{acko:{blocks:[…]}, extratouch:{…}}} */
function panel_load(): array { $j = json_decode((string)kv_get('panel_cfg'), true); return is_array($j) && isset($j['rev']) ? $j : ['rev' => 0, 'panels' => []]; }
function cut_u(string $s, int $n): string { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); }
function panel_url($u): string { $u = trim((string)$u); return preg_match('~^(https?://|/(?!/))~i', $u) ? cut_u($u, 500) : ''; }
function panel_clean($p): ?array {
    if (!is_array($p) || !isset($p['blocks']) || !is_array($p['blocks'])) return null;
    $types = ['welcome', 'weather', 'contact', 'poster', 'stack', 'text']; $out = []; $seen = [];
    foreach (array_slice($p['blocks'], 0, 60) as $b) {
        if (!is_array($b)) continue;
        $id = preg_replace('/[^a-z0-9_-]/i', '', (string)($b['id'] ?? '')); $t = (string)($b['type'] ?? '');
        if ($id === '' || isset($seen[$id]) || !in_array($t, $types, true)) continue;
        $x = ['id' => substr($id, 0, 40), 'type' => $t, 'name' => cut_u(trim((string)($b['name'] ?? '')), 60), 'on' => !empty($b['on']), 'dur' => max(3, min(300, (int)($b['dur'] ?? 12)))];
        if ($t === 'poster') { $u = panel_url($b['url'] ?? ''); if ($u === '') continue; $x['url'] = $u; }
        if ($t === 'stack') { $us = []; foreach (array_slice((array)($b['urls'] ?? []), 0, 2) as $u) { $u = panel_url($u); if ($u !== '') $us[] = $u; } if (!$us) continue; $x['urls'] = $us; }
        foreach (['kick', 't1', 't2', 'em', 'title'] as $f) if (isset($b[$f])) $x[$f] = cut_u(trim((string)$b[$f]), 120);
        foreach (['sub'] as $f) if (isset($b[$f])) $x[$f] = cut_u(trim((string)$b[$f]), 300);
        foreach (['body', 'items'] as $f) if (isset($b[$f])) $x[$f] = cut_u((string)$b[$f], 1500);
        $seen[$id] = 1; $out[] = $x;
    }
    $r = ['blocks' => $out];
    if (isset($p['frame']) && is_array($p['frame'])) $r['frame'] = ['logo' => panel_url($p['frame']['logo'] ?? ''), 'foot' => cut_u(trim((string)($p['frame']['foot'] ?? '')), 250)];
    return $r;
}
if ($op === 'panel') {
    $c = panel_load(); $p = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? '')); $since = (int)($_GET['since'] ?? -1);
    $res = ['rev' => $c['rev']];
    if ($since !== $c['rev']) $res['cfg'] = $p !== '' ? ($c['panels'][$p] ?? null) : (object)$c['panels'];
    out($res);
}
if ($op === 'panelsave' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    need_admin();
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !isset($in['panels']) || !is_array($in['panels'])) out(['error' => 'Neplatná data.'], 400);
    $pdo = db(); $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'panel_cfg' FOR UPDATE"); $q->execute();
    $raw = $q->fetchColumn(); $now = $raw ? (json_decode((string)$raw, true) ?: ['rev' => 0, 'panels' => []]) : ['rev' => 0, 'panels' => []];
    if ((int)($in['base'] ?? -1) !== (int)$now['rev']) { $pdo->rollBack(); out(['error' => 'conflict', 'rev' => $now['rev'], 'panels' => (object)$now['panels']], 409); }
    foreach (['acko', 'extratouch'] as $k) { if (isset($in['panels'][$k])) { $c = panel_clean($in['panels'][$k]); if ($c === null) { $pdo->rollBack(); out(['error' => 'Neplatná data panelu ' . $k . '.'], 400); } $now['panels'][$k] = $c; } }
    $now['rev'] = (int)$now['rev'] + 1;
    kv_set('panel_cfg', json_encode($now, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $pdo->commit();
    out(['ok' => true, 'rev' => $now['rev']]);
}

/* ---------- Prezentace školy (TV / iNavi / Áčko + Extra touch): texty a nastavení. Veřejně: ?op=prez&since=<rev>   Admin: POST ?op=prezsave {base, cfg} ---------- */
function prez_clean($v, int $d = 0) {
    if (is_string($v)) return cut_u($v, 800);
    if (is_int($v) || is_float($v) || is_bool($v)) return $v;
    if (!is_array($v) || $d > 4) return null;
    $o = []; $n = 0;
    foreach ($v as $k => $x) { if (++$n > 60) break; $c = prez_clean($x, $d + 1); if ($c === null) continue; $o[is_int($k) ? $k : preg_replace('/[^a-z0-9_]/i', '', (string)$k)] = $c; }
    return $o;
}
if ($op === 'prez') {
    $j = json_decode((string)kv_get('prez_cfg'), true); $r = is_array($j) ? (int)($j['rev'] ?? 0) : 0; $res = ['rev' => $r];
    if ((int)($_GET['since'] ?? -1) !== $r) $res['cfg'] = is_array($j) ? ($j['cfg'] ?? null) : null;
    out($res);
}
if ($op === 'prezsave' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    need_admin();
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !isset($in['cfg']) || !is_array($in['cfg'])) out(['error' => 'Neplatná data.'], 400);
    $pdo = db(); $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'prez_cfg' FOR UPDATE"); $q->execute();
    $raw = $q->fetchColumn(); $now = $raw ? (json_decode((string)$raw, true) ?: ['rev' => 0]) : ['rev' => 0];
    if ((int)($in['base'] ?? -1) !== (int)$now['rev']) { $pdo->rollBack(); out(['error' => 'conflict', 'rev' => $now['rev']], 409); }
    $now = ['rev' => (int)$now['rev'] + 1, 'cfg' => prez_clean($in['cfg'])];
    kv_set('prez_cfg', json_encode($now, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $pdo->commit();
    out(['ok' => true, 'rev' => $now['rev']]);
}

/* ---------- Lite administrace pro telefony (admin/lite.html): jen přepnutí playlistu, nouzový režim, údržba panelů, obnovení ---------- */
if ($op === 'lite') {
    if (!is_admin()) out(['error' => 'Nejste přihlášen.'], 401);
    $S = $cur['state']; if (!$S) out(['error' => 'Stav obrazovek není k dispozici.'], 500);
    $mm = json_decode((string)kv_get('screen_maint'), true); if (!is_array($mm)) $mm = [];
    $st = json_decode((string)kv_get('screens_status'), true); if (!is_array($st)) $st = [];
    $scr = []; foreach ($S['scr'] ?? [] as $x) { $id = (string)($x['id'] ?? ''); $seen = (int)($st[$id]['seen'] ?? 0);
        $scr[] = ['id' => $id, 'name' => (string)($x['name'] ?? $id), 'type' => (string)($x['type'] ?? 'tv'), 'ori' => (string)($x['ori'] ?? 'land'), 'pl' => (string)($x['pl'] ?? ''), 'online' => $seen > 0 && time() - $seen < 30, 'maint' => (!empty($mm[$id]) || in_array($id,$central['targets'],true))]; }
    $lists = []; foreach ($S['lists'] ?? [] as $l) $lists[] = ['id' => (string)($l['id'] ?? ''), 'name' => (string)($l['name'] ?? $l['id'] ?? ''), 'ori' => (string)($l['ori'] ?? 'land'), 'pub' => !empty($l['pub']), 'panel' => (string)($l['panel'] ?? '')];
    $em = is_array($S['em'] ?? null) ? $S['em'] : []; 
    out(['rev' => $cur['rev'], 'em' => ['on' => !empty($em['on']), 'title' => (string)($em['title'] ?? '')], 'screens' => $scr, 'lists' => $lists]);
}
if ($op === 'lite_set' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    need_admin();
    $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) out(['error' => 'Neplatná data.'], 400);
    $act = (string)($in['act'] ?? ''); $sid = preg_replace('/[^a-z0-9_-]/i', '', (string)($in['s'] ?? ''));
    $pdo = db(); $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'screens_state' FOR UPDATE"); $q->execute();
    $now = json_decode((string)$q->fetchColumn(), true);
    if (!is_array($now) || empty($now['state']['scr'])) { $pdo->rollBack(); out(['error' => 'Stav obrazovek není k dispozici.'], 500); }
    $found = -1; foreach ($now['state']['scr'] as $i => $x) if (($x['id'] ?? '') === $sid) $found = $i;
    if (in_array($act, ['pl', 'reload', 'maint'], true) && $found < 0 && !($act === 'reload' && !empty($in['all']))) { $pdo->rollBack(); out(['error' => 'Neznámá obrazovka.'], 404); }
    if ($act === 'em') {
        if (!is_array($now['state']['em'] ?? null)) $now['state']['em'] = [];
        $now['state']['em']['on'] = !empty($in['on']);
    } elseif ($act === 'pl') {
        $pl = (string)($in['pl'] ?? ''); $ok = false; foreach ($now['state']['lists'] ?? [] as $l) if (($l['id'] ?? '') === $pl) $ok = true;
        if (!$ok) { $pdo->rollBack(); out(['error' => 'Neznámá smyčka.'], 404); }
        $now['state']['scr'][$found]['pl'] = $pl;
    } elseif ($act === 'reload') {
        $ms = (int)(microtime(true) * 1000);
        if (!empty($in['all'])) foreach ($now['state']['scr'] as $i => $x) $now['state']['scr'][$i]['reload'] = $ms; else $now['state']['scr'][$found]['reload'] = $ms;
    } elseif ($act === 'maint') {
        $mm = json_decode((string)kv_get('screen_maint'), true); if (!is_array($mm)) $mm = [];
        if (!empty($in['on'])) $mm[$sid] = 1; else unset($mm[$sid]);
        kv_set('screen_maint', json_encode((object)$mm)); $pdo->commit(); out(['ok' => true]);
    } else { $pdo->rollBack(); out(['error' => 'Neznámá akce.'], 400); }
    $now['rev'] = (int)$now['rev'] + 1;
    kv_set('screens_state', json_encode($now, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $pdo->commit();
    out(['ok' => true, 'rev' => $now['rev']]);
}
if ($op === 'state') { if (!is_admin()) out(['error' => 'Nejste přihlášen.'], 401); out($cur); }

if ($op === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    need_admin();
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !isset($in['state']['lists'], $in['state']['scr'])) out(['error' => 'Neplatná data.'], 400);
    $pdo = db(); $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'screens_state' FOR UPDATE"); $q->execute();
    $raw = $q->fetchColumn();
    $now = $raw ? (json_decode((string)$raw, true) ?: ['rev' => 0, 'state' => null]) : load_state();
    if ($now['state'] && (int)($in['base'] ?? -1) !== $now['rev']) {   // mezitím uložil někdo jiný
        $pdo->rollBack(); out(['error' => 'conflict', 'rev' => $now['rev'], 'state' => $now['state']], 409);
    }
    $new = ['rev' => $now['rev'] + 1, 'state' => ['lists' => $in['state']['lists'], 'media' => $in['state']['media'] ?? [], 'em' => $in['state']['em'] ?? null, 'scr' => $in['state']['scr']]];
    kv_set('screens_state', json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $pdo->commit();
    out(['ok' => true, 'rev' => $new['rev']]);
}

if ($op === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    need_admin();
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) out(['error' => 'Nahrání selhalo (zkontrolujte upload_max_filesize v PHP).'], 400);
    if ($f['size'] > MAX_UPLOAD) out(['error' => 'Soubor je větší než 25 MB.'], 413);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'application/pdf' => 'pdf'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($ext[$mime])) out(['error' => 'Nepovolený typ souboru (obrázky, mp4/webm, PDF).'], 415);
    $name = bin2hex(random_bytes(8)) . '.' . $ext[$mime];     // přípona jen z ověřeného typu, nikdy .php
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/media/' . $name)) out(['error' => 'Soubor se nepodařilo uložit (práva složky media/).'], 500);
    out(['ok' => true, 'url' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/media/' . $name, 'size' => $f['size'], 'type' => strpos($mime, 'image') === 0 ? 'image' : (strpos($mime, 'video') === 0 ? 'video' : 'doc')]);
}
out(['error' => 'Neznámá operace.'], 404);
