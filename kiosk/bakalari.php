<?php
/* Žákovský přístup do Bakalářů (API v3) pro kiosek.
   Přihlašovací údaje se NIKAM neukládají. Tokeny jsou jen v PHP session na serveru (nikdy v prohlížeči),
   session vyprší po 10 min nečinnosti a zničí se při odhlášení.

   POST ?action=login    (username, password)
   POST ?action=logout
   GET  ?action=me       -> jméno, třída, povolené moduly
   GET  ?action=marks | finalmarks | timetable[&date=YYYY-MM-DD] | permanent | substitutions
        | komens[&box=received|sent|noticeboard] | message&id=&box= | unread | absence | homework[&since=]
        | subjects | events[&type=my|public] | payments | attachment&id=
   PUT  ?action=read&id=  (označí zprávu jako přečtenou)  */
const BAKA_BASE = 'https://bakaweb.cichnovabrno.cz';
const IDLE_LIMIT = 600;

session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_name('BAKASESS');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function wipe(): void { $_SESSION = []; session_destroy(); }

function baka(string $method, string $path, ?array $form = null, ?string $token = null, bool $raw = false) {
    $ch = curl_init(BAKA_BASE . $path);
    $h = ['Accept: application/json'];
    if ($token) $h[] = 'Authorization: Bearer ' . $token;
    if ($form !== null) $h[] = 'Content-Type: application/x-www-form-urlencoded';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $h, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => 'InfokiosekCichnova/1.0']);
    if ($form !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
    if ($body === false) return [0, null, ''];
    return [$code, $raw ? $body : json_decode($body, true), $type];
}

function tokens_from(array $r): void {
    $_SESSION['at'] = $r['access_token']; $_SESSION['rt'] = $r['refresh_token'] ?? '';
    $_SESSION['exp'] = time() + max(60, (int)($r['expires_in'] ?? 600) - 30);
}

/* platný access token (při vypršení obnoví refresh tokenem) */
function token(): string {
    if (empty($_SESSION['at'])) out(['ok' => false, 'error' => 'Nejste přihlášeni.', 'auth' => false], 401);
    if (time() - ($_SESSION['seen'] ?? 0) > IDLE_LIMIT) { wipe(); out(['ok' => false, 'error' => 'Relace vypršela, přihlaste se znovu.', 'auth' => false], 401); }
    $_SESSION['seen'] = time();
    if (time() >= ($_SESSION['exp'] ?? 0)) {
        [$c, $r] = baka('POST', '/api/login', ['client_id' => 'ANDR', 'grant_type' => 'refresh_token', 'refresh_token' => $_SESSION['rt'] ?? '']);
        if ($c !== 200 || empty($r['access_token'])) { wipe(); out(['ok' => false, 'error' => 'Relace vypršela, přihlaste se znovu.', 'auth' => false], 401); }
        tokens_from($r);
    }
    return $_SESSION['at'];
}

function date_arg(string $k): ?string { $v = $_GET[$k] ?? ''; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; }
function id_arg(): string { $v = $_GET['id'] ?? ''; if (!preg_match('/^[\w\-{}.]+$/u', $v)) out(['ok' => false, 'error' => 'Neplatné ID.'], 400); return rawurlencode($v); }
function box_arg(): string { $b = $_GET['box'] ?? 'received'; return in_array($b, ['received', 'sent', 'noticeboard'], true) ? $b : 'received'; }

$action = $_GET['action'] ?? '';

if ($action === 'login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'error' => 'Použijte POST.'], 405);
    $in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $u = trim((string)($in['username'] ?? '')); $p = (string)($in['password'] ?? '');
    if ($u === '' || $p === '') out(['ok' => false, 'error' => 'Zadejte jméno i heslo.'], 400);
    /* brzda proti hádání hesel: 5 pokusů / 5 min z jedné IP */
    $f = sys_get_temp_dir() . '/baka_rl_' . md5($_SERVER['REMOTE_ADDR'] ?? ''); $t = is_file($f) ? array_filter(explode(',', (string)file_get_contents($f)), fn($x) => $x > time() - 300) : [];
    if (count($t) >= 5) out(['ok' => false, 'error' => 'Příliš mnoho pokusů, zkuste to za pár minut.'], 429);
    session_regenerate_id(true);
    [$c, $r] = baka('POST', '/api/login', ['client_id' => 'ANDR', 'grant_type' => 'password', 'username' => $u, 'password' => $p]);
    if ($c !== 200 || empty($r['access_token'])) {
        $t[] = time(); file_put_contents($f, implode(',', $t));
        out(['ok' => false, 'error' => $c === 0 ? 'Bakaláři neodpovídají.' : ($r['error_description'] ?? 'Špatné jméno nebo heslo.')], $c === 0 ? 502 : 401);
    }
    @unlink($f); tokens_from($r); $_SESSION['seen'] = time();
    [$c2, $me] = baka('GET', '/api/3/user', null, $_SESSION['at']);
    out(['ok' => true, 'user' => $me]);
}
if ($action === 'logout') { $at = $_SESSION['at'] ?? null; wipe(); out(['ok' => true]); }

$tk = token();
$get = fn(string $path) => baka('GET', $path, null, $tk);
$map = [
    'me'            => fn() => $get('/api/3/user'),
    'marks'         => fn() => $get('/api/3/marks'),
    'finalmarks'    => fn() => $get('/api/3/marks/final'),
    'newmarks'      => fn() => $get('/api/3/marks/count-new'),
    'timetable'     => fn() => $get('/api/3/timetable/actual?date=' . (date_arg('date') ?? date('Y-m-d'))),
    'permanent'     => fn() => $get('/api/3/timetable/permanent'),
    'substitutions' => fn() => $get('/api/3/substitutions' . ($_GET['from'] ?? '' ? '?from=' . (date_arg('from') ?? date('Y-m-d')) : '')),
    'komens'        => fn() => baka('POST', '/api/3/komens/messages/' . box_arg(), [], $tk),
    'message'       => fn() => $get('/api/3/komens/messages/' . (box_arg() === 'sent' ? 'sent' : 'received') . '/' . id_arg()),
    'unread'        => fn() => [200, ['received' => $get('/api/3/komens/messages/received/unread')[1], 'noticeboard' => $get('/api/3/komens/messages/noticeboard/unread')[1]], ''],
    'absence'       => fn() => $get('/api/3/absence/student'),
    'homework'      => fn() => $get('/api/3/homeworks' . (date_arg('since') ? '?from=' . date_arg('since') : '')),
    'subjects'      => fn() => $get('/api/3/subjects'),
    'events'        => fn() => $get('/api/3/events/' . (($_GET['type'] ?? '') === 'public' ? 'public' : 'my')),
    'payments'      => fn() => $get('/api/3/payments/classfund'),
    'gdpr'          => fn() => $get('/api/3/gdpr/consents/person'),
];

if ($action === 'read') { [$c] = baka('PUT', '/api/3/komens/message/' . id_arg() . '/mark-as-read', [], $tk); out(['ok' => $c === 204 || $c === 200]); }

if ($action === 'attachment') {   // stažení přílohy zprávy přes server (token nejde do prohlížeče)
    [$c, $b, $type] = baka('GET', '/api/3/komens/attachment/' . id_arg(), null, $tk, true);
    if ($c !== 200) out(['ok' => false, 'error' => 'Přílohu se nepodařilo stáhnout.'], 502);
    header_remove('Content-Type'); header('Content-Type: ' . ($type ?: 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="priloha"'); echo $b; exit;
}

if (!isset($map[$action])) out(['ok' => false, 'error' => 'Neznámá akce.'], 400);
[$code, $data] = $map[$action]();
if ($code === 401) { wipe(); out(['ok' => false, 'error' => 'Relace vypršela, přihlaste se znovu.', 'auth' => false], 401); }
if ($code !== 200) out(['ok' => false, 'error' => 'Bakaláři vrátili chybu (' . $code . ') – modul nemusí být pro vás povolen.', 'status' => $code], $code ?: 502);
out(['ok' => true, 'data' => $data]);
