<?php
/* Upozornění na hodiny (Web Push).

   Z prohlížeče:
     ?action=key                       -> veřejný klíč pro přihlášení k odběru
     ?action=subscribe   (POST JSON)   -> uloží/aktualizuje zařízení a jeho výběr (třída/učitel, začátek/konec, předstih)
     ?action=unsubscribe (POST JSON)   -> odhlásí zařízení
     ?action=test        (POST JSON)   -> pošle zkušební upozornění
     ?action=msg&id=…                  -> service worker si vyzvedne text upozornění

   Z cronu (každou minutu):
     php /cesta/k/push.php cron                         (příkazová řádka)
     https://…/push.php?action=cron&key=<cron_key>      (např. cron-job.org) */

require __DIR__ . '/push-lib.php';
$cfg = require __DIR__ . '/push-config.php';

$cli = PHP_SAPI === 'cli';
$action = $cli ? ($argv[1] ?? '') : ($_GET['action'] ?? '');
if (!$cli) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); }
function out($d, int $code = 200): void { if (PHP_SAPI !== 'cli') http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL; exit; }
function body_json(): array { $raw = file_get_contents('php://input', false, null, 0, 8192); $d = json_decode((string)$raw, true); return is_array($d) ? $d : []; }
$sid_of = fn(string $endpoint) => hash('sha256', $endpoint);

if ($action === 'cron') {
    if (!$cli && !hash_equals((string)$cfg['cron_key'], (string)($_GET['key'] ?? ''))) out(['ok' => false, 'error' => 'Neplatný klíč.'], 403);
    @set_time_limit(55);
    out(['ok' => true] + run_cron($cfg, fn($t, $i) => fetch_tt_http($cfg, $t, $i), fn($e) => send_push($e, $cfg)));
}

if ($cli) { fwrite(STDERR, "Použití: php push.php cron\n"); exit(1); }

if ($action === 'key') out(['ok' => true, 'key' => $cfg['vapid_public']]);

if ($action === 'msg') {
    $id = (string)($_GET['id'] ?? '');
    if (!preg_match('/^[0-9a-f]{64}$/', $id)) out(['ok' => false], 400);
    $file = subs_file($cfg);
    $msg = with_lock($cfg, function () use ($file, $id) {
        $subs = store_read($file);
        if (empty($subs[$id])) return null;
        $q = $subs[$id]['queue'] ?? [];
        while ($q && (time() - (int)$q[0]['t']) > 1800) array_shift($q);   // starší než 30 min už nedává smysl
        $m = array_shift($q);
        $subs[$id]['queue'] = $q; $subs[$id]['seen'] = time();
        store_write($file, $subs);
        return $m;
    });
    out($msg ? ['ok' => true, 'title' => $msg['title'], 'body' => $msg['body'], 'tag' => $msg['tag']] : ['ok' => false]);
}

if (!in_array($action, ['subscribe', 'unsubscribe', 'test'], true) || $_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'error' => 'Neplatný požadavek.'], 400);
$b = body_json();
$file = subs_file($cfg);

if ($action === 'subscribe') {
    $endpoint = (string)($b['sub']['endpoint'] ?? '');
    $type = (string)($b['type'] ?? ''); $id = (string)($b['id'] ?? '');
    if (!endpoint_ok($endpoint)) out(['ok' => false, 'error' => 'Toto zařízení nepodporuje upozornění.'], 400);
    if (!in_array($type, ['Class', 'Teacher'], true) || !preg_match('/^[\p{L}\p{N}_.\-]{1,40}$/u', $id)) out(['ok' => false, 'error' => 'Neplatný výběr třídy.'], 400);
    $lead = (int)($b['lead'] ?? 0); if (!in_array($lead, [0, 5, 10, 15], true)) $lead = 0;
    $sid = $sid_of($endpoint);
    $res = with_lock($cfg, function () use ($file, $cfg, $sid, $endpoint, $type, $id, $b, $lead) {
        $subs = store_read($file);
        if (!isset($subs[$sid]) && count($subs) >= (int)$cfg['max_subs']) return false;
        $old = $subs[$sid] ?? [];
        $subs[$sid] = [
            'endpoint' => $endpoint, 'type' => $type, 'id' => $id, 'name' => mb_substr(trim((string)($b['name'] ?? '')), 0, 60),
            'start' => !empty($b['start']), 'end' => !empty($b['end']), 'lead' => $lead, 'group' => ($type === 'Class' && in_array((string)($b['group'] ?? ''), ['1', '2'], true)) ? (string)$b['group'] : '',
            'sent' => $old['sent'] ?? [], 'queue' => $old['queue'] ?? [], 'created' => $old['created'] ?? time(), 'seen' => time(),
        ];
        return store_write($file, $subs);
    });
    out($res ? ['ok' => true, 'id' => $sid] : ['ok' => false, 'error' => 'Server je plný nebo ho nejde uložit.'], $res ? 200 : 503);
}

$endpoint = (string)($b['endpoint'] ?? '');
if (!endpoint_ok($endpoint)) out(['ok' => false], 400);
$sid = $sid_of($endpoint);

if ($action === 'unsubscribe') {
    with_lock($cfg, function () use ($file, $sid) { $subs = store_read($file); unset($subs[$sid]); store_write($file, $subs); });
    out(['ok' => true]);
}

/* test */
$sub = with_lock($cfg, function () use ($file, $sid) {
    $subs = store_read($file);
    if (empty($subs[$sid])) return null;
    if (time() - (int)($subs[$sid]['test'] ?? 0) < 20) return false;
    $subs[$sid]['test'] = time();
    $subs[$sid]['queue'][] = ['title' => 'Čichnova Brno', 'body' => 'Upozornění fungují. Takhle ti napíšu, kdy začíná a končí hodina a kde.', 'tag' => 'test', 't' => time()];
    store_write($file, $subs);
    return $subs[$sid];
});
if ($sub === null) out(['ok' => false, 'error' => 'Zařízení není přihlášené k upozorněním.'], 404);
if ($sub === false) out(['ok' => false, 'error' => 'Chvilku počkej a zkus to znovu.'], 429);
$code = send_push($sub['endpoint'], $cfg);
out(['ok' => $code >= 200 && $code < 300, 'status' => $code]);
