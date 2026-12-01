<?php
/* Oprava televizí Infocentrum / Vrátnice / Domov mládeže v ŽIVÉ databázi.
   Spusť v prohlížeči, když jsi přihlášený v /admin:   /screens/opravit-tv.php
   Co dělá (bezpečné spustit opakovaně, před změnou uloží zálohu do settings.screens_state_backup):
   1) každé TV přiřadí její vlastní playlist (id = id televize), případně ho znovu vytvoří,
   2) v tom playlistu nechá jedinou stránku /tv-<id>/ (jiné playlisty nemění),
   3) zruší „Vlastní URL“ obrazovky, pokud míří na stránku jiné televize,
   4) v tabulce tvs vrátí režim na standardní, pokud televize má režim „vlastní URL“ na jinou TV.
   Po použití soubor můžeš smazat. */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../kiosk/db.php';
if (session_status() === PHP_SESSION_NONE) @session_start(['read_and_close' => true]);
if (empty($_SESSION['admin_user_id'])) { http_response_code(401); exit('<meta charset="utf-8"><p>Nejste přihlášen. Přihlaste se v <a href="/admin/login.html">/admin/login.html</a> a stránku obnovte.</p>'); }

$pdo = db();
$q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'screens_state'"); $q->execute();
$raw = $q->fetchColumn();
$cur = $raw ? json_decode((string)$raw, true) : null;
$fromFile = false;
if (!is_array($cur) || empty($cur['state']['lists'])) {
    $f = __DIR__ . '/data/state.json';
    $cur = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    $fromFile = true;
    if (!is_array($cur) || empty($cur['state']['lists'])) exit('<meta charset="utf-8"><p>Stav obrazovek nenalezen. Otevři nejdřív <a href="/screens/admin.html">správu obrazovek</a>.</p>');
}
if ($raw) { $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')->execute(['screens_state_backup', $raw]); }

$S = $cur['state']; $msg = [];
$TV = ['infocentrum' => 'Infocentrum', 'vratnice' => 'Vrátnice', 'domovmladeze' => 'Domov mládeže'];
$isTvUrl = function ($u) { return (bool)preg_match('~^(?:https?://[^/]+)?/(?:tv-)?(infocentrum|vratnice|domovmladeze)(?:/(?:index\.html)?)?(?:[?#].*)?$~', trim((string)$u)); };
$base = ['tpl'=>'Educo','tz'=>'Europe/Prague (CET)','pag'=>'Skrytá','clock'=>'Skrýt','weather'=>'Skrýt','lat'=>'49.1913','lon'=>'16.5849',
         'main'=>'#ed6b06','acc'=>'#f29100','bg'=>'#e8edf4','tx'=>'#0f172a','foot'=>'Střední škola a vyšší odborná škola informatiky a financí Brno',
         'footShow'=>'Skrýt','ss'=>'Vypnuto','idle'=>'30','hide'=>'5'];
$listIds = array_column($S['lists'], 'id');

foreach ($TV as $id => $name) {
    $want = '/tv-' . $id . '/';
    // playlist
    $li = array_search($id, $listIds, true);
    if ($li === false) {
        $S['lists'][] = ['id'=>$id,'name'=>$name,'pub'=>true,'ori'=>'land','set'=>$base,'slides'=>[['id'=>substr(md5($id), 0, 6),'dur'=>60,'layout'=>'single','cells'=>['a'=>['k'=>'embed','d'=>['url'=>$want,'bg'=>'#26262c']]]]]];
        $listIds[] = $id; $msg[] = "Playlist „$name“ chyběl – vytvořen.";
    } else {
        $L = &$S['lists'][$li];
        $ok = count($L['slides'] ?? []) === 1 && (($L['slides'][0]['cells']['a']['k'] ?? '') === 'embed') && (($L['slides'][0]['cells']['a']['d']['url'] ?? '') === $want);
        if (!$ok) {
            $L['slides'] = [['id'=>substr(md5($id), 0, 6),'dur'=>60,'layout'=>'single','cells'=>['a'=>['k'=>'embed','d'=>['url'=>$want,'bg'=>'#26262c']]]]];
            $L['ori'] = 'land'; $L['pub'] = true;
            $msg[] = "Playlist „$name“ nastaven na stránku $want.";
        }
        unset($L);
    }
    // obrazovka
    $si = null; foreach ($S['scr'] as $k => $x) if ($x['id'] === $id) $si = $k;
    if ($si === null) { $S['scr'][] = ['id'=>$id,'name'=>$name,'type'=>'tv','ori'=>'land','pl'=>$id]; $msg[] = "Obrazovka „$name“ chyběla – přidána."; continue; }
    $X = &$S['scr'][$si];
    if (($X['pl'] ?? '') !== $id) { $msg[] = "Obrazovka „$name“ měla přiřazený playlist „" . ($X['pl'] ?? '') . "“ → nyní „$id“."; $X['pl'] = $id; }
    if (!empty($X['url']) && $isTvUrl($X['url'])) { $msg[] = "Obrazovka „$name“ měla Vlastní URL „{$X['url']}“ → zrušeno."; $X['url'] = ''; }
    unset($X);
}

// tabulka tvs: režim „vlastní URL“ mířící na jinou televizi
try {
    foreach ($pdo->query('SELECT id, current_mode, custom_url FROM tvs')->fetchAll() as $r) {
        if (!isset($TV[$r['id']])) continue;
        if ((string)$r['current_mode'] === 'custom' && $isTvUrl($r['custom_url'])) {
            $pdo->prepare("UPDATE tvs SET current_mode = 'standard', custom_url = '' WHERE id = ?")->execute([$r['id']]);
            $msg[] = "Televize {$r['id']} měla režim „vlastní URL“ ({$r['custom_url']}) → vráceno na standardní.";
        }
    }
} catch (Throwable $e) { $msg[] = 'Tabulku tvs se nepodařilo zkontrolovat: ' . $e->getMessage(); }

if (!$msg) $msg[] = 'Přiřazení ani playlisty televizí nebyly v nepořádku – nic se nezměnilo.';
else {
    $out = ['rev' => (int)$cur['rev'] + 1, 'state' => ['lists'=>$S['lists'],'media'=>$S['media'] ?? [],'em'=>$S['em'] ?? null,'scr'=>$S['scr']]];
    $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
        ->execute(['screens_state', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}
if ($fromFile) $msg[] = 'Pozor: v databázi dosud nebyl uložený stav, vzal se výchozí state.json.';

$rows = '';
foreach ($S['scr'] as $x) $rows .= '<tr><td>' . htmlspecialchars($x['id']) . '</td><td>' . htmlspecialchars($x['pl'] ?? '') . '</td><td>' . htmlspecialchars($x['url'] ?? '') . '</td></tr>';
echo '<meta charset="utf-8"><body style="font:16px system-ui;max-width:720px;margin:40px auto"><h2>Hotovo</h2><ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $msg)) . '</li></ul>'
   . '<h3>Obrazovky a jejich playlisty</h3><table border="1" cellpadding="6" style="border-collapse:collapse"><tr><th>obrazovka</th><th>playlist</th><th>vlastní URL</th></tr>' . $rows . '</table>'
   . '<p>Teď obnov <a href="/screens/admin.html">správu obrazovek</a> (Ctrl+F5). Televize se přepnou do pár sekund.</p>';
