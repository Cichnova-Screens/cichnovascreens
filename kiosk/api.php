<?php
/**
 * api.php — jednotné API pro admin.html (administrace) a index.php (kiosek).
 *
 * Volání: api.php?resource=<jméno>&op=<operace>
 * Tělo požadavku (u POST/PUT) se čte jako JSON.
 *
 * Veřejné (nevyžadují přihlášení):
 *   resource=public_data  op=get       -> vše potřebné pro vykreslení kiosku
 *   resource=jidelnicek   op=get       -> proxy na app.strava.cz (obchází CORS, krátce cachuje)
 *   resource=hitparada    op=list (GET) | login | whoami | my_votes | add | vote (POST)   -> HitParáda (kiosek i mobil; stačí jméno a příjmení, token v těle požadavku)
 *   resource=flappy       op=list (GET) | start | add (POST)   -> žebříček hry Flappy (start vydá podepsaný token hry, add zapíše jméno + skóre)
 *   resource=flappy       op=chars (GET) | char_img&id=N (GET)  -> vlastní herní postavy (seznam bez obrázků / obrázek jedné postavy)
 *   resource=auth         op=login     -> {email: "...", password: "..."}  (na novém zařízení vrací {tfa: true} a pošle kód e-mailem)
 *   resource=auth         op=verify_2fa | resend_2fa   -> {code, remember}
 *   resource=auth         op=setup     -> první účet (jen když žádný neexistuje)
 *
 * Chráněné (vyžadují platnou admin session, viz auth/login):
 *   resource=auth         op=logout | me
 *   resource=users        op=list | create | delete
 *   resource=invites      op=list | create | delete   (pozvánkové odkazy)
 *   resource=invite       op=check | redeem          (veřejné, token v odkazu)
 *   resource=settings     op=list | update
 *   resource=tiles        op=list | create | update | delete
 *   resource=cards        op=list | create | update | delete
 *   resource=contacts     op=list | create | update | delete
 *   resource=teachers     op=list | create | update | delete
 *   resource=modes        op=list | create | update | delete
 *   resource=kiosk_pin    op=status | set | clear
 *   resource=diag         op=status | repair   (stav / oprava databáze)
 *   resource=hitparada_admin op=list | set_status | create | move | week_close | update | delete | reset_votes   (schvalování písniček; rozpis Po–Pá = settings.hitparada_schedule jako JSON; správa je v cichnovabrno/admin; smí správce kiosku nebo účet se zařízením 'hitparada')
 *   resource=flappy_admin op=char_list | char_create | char_update | char_move | char_delete   (herní postavy Flappy: jméno + obrázek + velikost + pořadí; vestavěné se jednorázově naplní z flappy_seed.json)
 *   resource=flappy_admin op=list | create | update | delete | reset   (správa žebříčku Flappy; správce kiosku; žebříčky se navíc samy mažou každý pátek v 23:59)
 *   resource=app          op=register | login | me | save | logout | delete   (dobrovolný účet v portálu pro studenty, bez Bakalářů)
 *   resource=tvs          op=list | update | create | delete   (televize cichnovabrno)
 *   resource=tv_modes     op=list | create | update | delete   (vlastní režimy TV)
 *   resource=news         op=list | create | update | delete   (novinky TV)
 *   resource=photos       op=list | create | delete | album_create | album_delete
 *   resource=users        op=update_access                     (role + přístup k zařízením)
 *   resource=profile      op=get | update | password | avatar   (jméno, profilovka, heslo; hlavní správce smí upravit kohokoli přes id)
 *   resource=notifs       op=list | send | seen | delete   (oznámení mezi správci, u každého je autor)
 *   resource=notes        op=list | create | update | delete | clear_done   (poznámky a úkoly správců; sdílené, nebo jen pro autora)
 *
 * Veřejné pro televize:
 *   resource=tv_data      op=get  &tv=<id>   -> režim, nastavení, novinky a fotky TV
 *
 * Servisní menu kiosku (veřejné, chráněné PINem):
 *   resource=kiosk        op=unlock | set_mode | lock | maintenance_on | maintenance_off | maintenance_status
 *   resource=mode_buttons op=list | create | delete
 */

declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/../shared/audit.php';
require_once __DIR__ . '/../shared/central-maintenance.php';
require_once __DIR__ . '/../shared/submissions.php';

/* CORS: administrace (cichnovabrno.papousek.eu) a televize volají toto API z jiné subdomény.
   Povolené jsou jen tyto původy; session cookie (SameSite=Lax) putuje v rámci stejného webu papousek.eu. */
const ALLOWED_ORIGINS = ['https://cichnovabrno.papousek.eu', 'https://cichnovainfo.papousek.eu'];
$__origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($__origin !== '' && in_array($__origin, ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $__origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
/* Zápisy z neznámého původu se odmítnou (ochrana proti CSRF z jiných subdomén). */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $__origin !== '' && !in_array($__origin, ALLOWED_ORIGINS, true)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Nepovolený původ požadavku.']);
    exit;
}

session_set_cookie_params([
    'lifetime' => ADMIN_SESSION_LIFETIME,
    'path' => '/',
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']),
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');

/* Každá neošetřená chyba se vrátí jako JSON (administrace pak ukáže skutečnou příčinu, ne jen "HTTP 500").
   Podrobnosti vidí jen přihlášený admin. */
set_exception_handler(function (Throwable $e) {
    error_log('[cichnovainfo api] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => !empty($_SESSION['admin_user_id']) ? $e->getMessage() : 'Chyba serveru.'], JSON_UNESCAPED_UNICODE);
    exit;
});

function input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond($data, int $code = 200): void {
    if(isset($GLOBALS['cs_audit_context'])){
        [$p,$scope,$action,$before]=$GLOBALS['cs_audit_context'];unset($GLOBALS['cs_audit_context']);
        if($code>=200&&$code<300){
            if($scope==='hitparada_admin'||($scope==='tvs'&&in_array($action,['create','delete'],true)))cs_audit_write($p,$scope,$action,null,null);
            elseif($scope==='settings:hitparada_schedule')cs_audit_write($p,$scope,$action,['value'=>$before],['value'=>cs_audit_setting($p,'hitparada_schedule')]);
            else {[$b,$a]=cs_audit_diff($before,cs_audit_rows($p,$scope));if($b)cs_audit_write($p,$scope,$action,$b,$a);}
            $p->commit();
        }elseif($p->inTransaction())$p->rollBack();
    }
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $msg, int $code = 400): void {
    respond(['error' => $msg], $code);
}

function is_logged_in(): bool {
    return !empty($_SESSION['admin_user_id']);
}

/* Oprávnění: role 'superadmin' vidí vše, ostatní jen zařízení z tabulky user_devices
   (id televize, nebo 'kiosk' pro správu kiosku). */
function current_perms(PDO $pdo): array {
    static $p = null;
    if ($p !== null) return $p;
    $uid = (int)($_SESSION['admin_user_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT role FROM admin_users WHERE id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    $role = $row ? (string)$row['role'] : '';
    $devs = [];
    if ($row && !cs_super_role($role)) {
        $s = $pdo->prepare('SELECT device_id FROM user_devices WHERE user_id = ?');
        $s->execute([$uid]);
        $devs = array_column($s->fetchAll(), 'device_id');
    }
    return $p = ['role' => cs_super_role($role)?'superadmin':$role, 'super' => cs_super_role($role), 'devices' => $devs];
}
/* Hlavní správce (MAIN_ADMIN_EMAIL) smí upravovat profily, fotky, úkoly, poznámky a oznámení ostatních. */
function is_main_admin(PDO $pdo): bool {
    static $m = null;
    if ($m !== null) return $m;
    $uid = (int)($_SESSION['admin_user_id'] ?? 0);
    if (!$uid) return $m = false;
    $st = $pdo->prepare('SELECT email FROM admin_users WHERE id = ?');
    $st->execute([$uid]);
    $mail = mb_strtolower((string)$st->fetchColumn());
    $main = mb_strtolower(defined('MAIN_ADMIN_EMAIL') ? (string)MAIN_ADMIN_EMAIL : 'matous@papousek.dev');
    return $m = ($mail !== '' && $mail === $main);
}
/* Adresa profilovky (obrázek se servíruje přes profile&op=avatar a cachuje se podle obsahu). */
function avatar_url(int $id, $avatar): string {
    $avatar = (string)$avatar;
    return $avatar === '' ? '' : '/kiosk/api.php?resource=profile&op=avatar&id=' . $id . '&v=' . dechex(crc32($avatar));
}
function can_device(array $p, string $dev): bool { return $p['super'] || in_array($dev, $p['devices'], true); }
function can_any_tv(array $p): bool {
    if ($p['super']) return true;
    foreach ($p['devices'] as $d) if ($d !== 'kiosk' && $d !== 'hitparada') return true;
    return false;
}
/* Správa HitParády: superadmin, správce kiosku, nebo účet jen na HitParádu (zařízení 'hitparada'). */
function can_hit(array $p): bool { return can_device($p, 'kiosk') || in_array('hitparada', $p['devices'], true); }
/* Účet, který smí jen HitParádu (nemá přístup ke správě kiosku). */
function hit_only(array $p): bool { return !$p['super'] && !in_array('kiosk', $p['devices'], true) && in_array('hitparada', $p['devices'], true); }
function require_super(array $p): void { if (!$p['super']) fail('Nedostatečná oprávnění.', 403); }
/* Nastaví uživateli přístup k zařízením (platná jsou 'kiosk' a id televizí). */
function set_user_devices(PDO $pdo, int $userId, $devices): void {
    $valid = array_column($pdo->query('SELECT id FROM tvs')->fetchAll(), 'id');
    $valid[] = 'kiosk';
    $valid[] = 'hitparada';
    $pdo->prepare('DELETE FROM user_devices WHERE user_id = ?')->execute([$userId]);
    if (!is_array($devices)) return;
    $ins = $pdo->prepare('INSERT IGNORE INTO user_devices (user_id, device_id) VALUES (?, ?)');
    foreach (array_unique(array_map('strval', $devices)) as $dev) {
        if (in_array($dev, $valid, true)) $ins->execute([$userId, $dev]);
    }
}
function user_role_field(array $d): string {
    $r = str_field($d, 'role', 'admin');
    return $r === 'superadmin' ? 'superadmin' : 'admin';
}

function require_login(): void {
    if (!is_logged_in()) {
        fail('Nejste přihlášeni.', 401);
    }
}

function str_field($data, string $key, string $default = ''): string {
    return isset($data[$key]) ? trim((string)$data[$key]) : $default;
}

function int_field($data, string $key, int $default = 0): int {
    return isset($data[$key]) ? (int)$data[$key] : $default;
}

/* Soukromá nastavení (hash PINu, čítače pokusů) se nikdy nevrací klientům. */
function strip_private_settings(array $s): array {
    foreach (array_keys($s) as $k) {
        if (strpos((string)$k, 'kiosk_pin') === 0) unset($s[$k]);
    }
    return $s;
}
function kiosk_setting(PDO $pdo, string $key, string $default = ''): string {
    $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? (string)$row['value'] : $default;
}
function kiosk_setting_set(PDO $pdo, string $key, string $value): void {
    $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->execute([$key, $value]);
}
/* Volání interního JSON API strava.cz (app.strava.cz/api/...). Web strava.cz posílá
   JSON tělo i u "GET", proto se zkusí POST a když neprojde, GET s tělem. */
function strava_call(string $url, array $payload, string &$err = ''): ?array {
    $headers = [
        'Content-Type: text/plain;charset=UTF-8',
        'Accept: application/json',
        'Cookie: NEXT_LOCALE=cs; multiContextSession=%7B%22printOpen%22%3A%7B%22value%22%3Afalse%2C%22expiration%22%3A-1%7D%7D',
        'Referer: https://app.strava.cz/',
    ];
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    foreach (['POST', 'GET'] as $method) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; InfokiosekCichnova/1.0)',
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($resp === false || $cerr) { $err = $cerr ?: 'chyba spojení'; continue; }
        $dec = json_decode($resp, true);
        if (is_array($dec) && ($dec['state'] ?? '') === 'error') { $err = (string)($dec['message'] ?? 'chyba strava.cz'); continue; }
        if ($code < 400 && is_array($dec)) return $dec;
        $err = 'HTTP ' . $code;
    }
    return null;
}

/* Všechny platné PIN hashe: globální (starý) + PIN každého uživatele. */
function all_pin_hashes(PDO $pdo): array {
    $h = [];
    $g = kiosk_setting($pdo, 'kiosk_pin_hash'); if ($g !== '') $h[] = $g;
    foreach ($pdo->query("SELECT pin_hash FROM admin_users WHERE pin_hash <> ''")->fetchAll() as $r) $h[] = $r['pin_hash'];
    return $h;
}
function pin_taken(PDO $pdo, string $pin): bool {
    foreach (all_pin_hashes($pdo) as $h) if (password_verify($pin, $h)) return true;
    return false;
}

/* Ověření servisního PINu (společné pro servisní menu i odblokování údržby):
   omezení pokusů, dočasné zamknutí, při chybě volá fail(). */
function kiosk_verify_pin(PDO $pdo, string $pin): void {
    $lockedUntil = (int)kiosk_setting($pdo, 'kiosk_pin_locked_until', '0');
    if ($lockedUntil > time()) {
        fail('Příliš mnoho pokusů. Zkuste to znovu za ' . ($lockedUntil - time()) . ' s.', 429);
    }
    if (!all_pin_hashes($pdo)) fail('PIN zatím není nastaven (admin.html → Uživatelé).', 403);
    if (!preg_match('/^[0-9]{4,8}$/', $pin) || !pin_taken($pdo, $pin)) {
        $fails = (int)kiosk_setting($pdo, 'kiosk_pin_fails', '0') + 1;
        kiosk_setting_set($pdo, 'kiosk_pin_fails', (string)$fails);
        usleep(500000);
        if ($fails % 5 === 0) {
            $wait = min(3600, 60 * (2 ** (intdiv($fails, 5) - 1)));
            kiosk_setting_set($pdo, 'kiosk_pin_locked_until', (string)(time() + $wait));
            fail('Příliš mnoho pokusů. Zkuste to znovu za ' . $wait . ' s.', 429);
        }
        fail('Nesprávný PIN.', 401);
    }
    kiosk_setting_set($pdo, 'kiosk_pin_fails', '0');
    kiosk_setting_set($pdo, 'kiosk_pin_locked_until', '0');
}

function kiosk_is_unlocked(): bool {
    return (int)($_SESSION['kiosk_unlocked_until'] ?? 0) > time();
}

/* ---------- 2FA při přihlášení na novém zařízení + pomocné funkce pozvánek ---------- */
const TFA_COOKIE = 'cichnova_td';
function tfa_enabled(): bool { return mail_configured() && (!defined('TFA_ENABLED') || TFA_ENABLED); }
function tfa_trust_days(): int { return defined('TFA_TRUST_DAYS') ? max(1, (int)TFA_TRUST_DAYS) : 30; }
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }
function client_ua(): string { return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190); }
function mask_email(string $e): string {
    $p = explode('@', $e, 2);
    return count($p) === 2 ? mb_substr($p[0], 0, 1) . str_repeat('*', max(2, mb_strlen($p[0]) - 1)) . '@' . $p[1] : $e;
}
function td_is_trusted(PDO $pdo, int $uid): bool {
    $t = (string)($_COOKIE[TFA_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{48}$/', $t)) return false;
    $st = $pdo->prepare('SELECT id FROM trusted_devices WHERE user_id = ? AND token_hash = ? AND expires_at > NOW()');
    $st->execute([$uid, hash('sha256', $t)]);
    $id = $st->fetchColumn();
    if (!$id) return false;
    $pdo->prepare('UPDATE trusted_devices SET last_used_at = NOW() WHERE id = ?')->execute([$id]);
    return true;
}
function td_trust(PDO $pdo, int $uid): void {
    $days = tfa_trust_days();
    $pdo->exec('DELETE FROM trusted_devices WHERE expires_at < NOW()');
    $t = bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO trusted_devices (user_id, token_hash, label, last_used_at, expires_at) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))')
        ->execute([$uid, hash('sha256', $t), client_ua(), $days]);
    setcookie(TFA_COOKIE, $t, ['expires' => time() + 86400 * $days, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
}
function login_complete(PDO $pdo, int $uid, string $label): void {
    session_regenerate_id(true);
    unset($_SESSION['tfa']);
    $_SESSION['admin_user_id'] = $uid;
    $_SESSION['admin_label'] = $label;
    $pdo->prepare('UPDATE admin_users SET last_used_at = NOW() WHERE id = ?')->execute([$uid]);
}
/* Vygeneruje a odešle nový kód; stav drží v relaci (kód se ukládá jen jako hash). */
function tfa_start(array $row, string $email, string &$err = ''): bool {
    $code = (string)random_int(100000, 999999);
    $salt = bin2hex(random_bytes(8));
    if (!mail_send_code($email, $code, client_ip(), client_ua(), $err)) return false;
    $_SESSION['tfa'] = ['uid' => (int)$row['id'], 'label' => (string)$row['label'], 'email' => $email, 'salt' => $salt,
                        'hash' => hash('sha256', $salt . $code), 'exp' => time() + 600, 'tries' => 0, 'sent' => time()];
    return true;
}
function valid_devices(PDO $pdo, $devices): array {
    if (!is_array($devices)) return [];
    $valid = array_column($pdo->query('SELECT id FROM tvs')->fetchAll(), 'id');
    $valid[] = 'kiosk';
    $valid[] = 'hitparada';
    return array_values(array_intersect(array_unique(array_map('strval', $devices)), $valid));
}
function invite_link(string $token): string {
    return (defined('INVITE_URL') ? (string)INVITE_URL : 'https://cichnovabrno.papousek.eu/kiosk/invite.html') . '?t=' . $token;
}

$resource = $_GET['resource'] ?? '';
$op = $_GET['op'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$pdo = db();
$central=cs_central_state($pdo);
if($resource==='cs_submissions')cs_submission_handle($pdo,$op,$method,$central);
if($resource==='app' && in_array('app',$central['targets'],true))fail('Aplikace je v režimu údržby.',503);
if(in_array('admin',$central['targets'],true)&&in_array($resource,['users','invites','diag','app_users','settings','tiles','cards','contacts','teachers','modes','mode_buttons','kiosk_pin','flappy_admin','hitparada_admin','tvs','tv_modes','news','photos','profile','notifs','notes'],true)&&!cs_developer($pdo))fail('Administrace je v režimu údržby.',503);

/* Samoopravná kontrola schématu: když v databázi chybí tabulka (user_devices, trusted_devices) nebo sloupce pozvánek,
   dotvoří se hned (jednou za relaci), ne až po ručním "Opravit databázi". */
if (in_array($resource, ['users', 'auth', 'invites', 'invite'], true) && empty($_SESSION['schema_ok'])) {
    try {
        $miss = !$pdo->query("SHOW TABLES LIKE 'user_devices'")->fetch()
             || !$pdo->query("SHOW TABLES LIKE 'trusted_devices'")->fetch()
             || !$pdo->query("SHOW COLUMNS FROM `invites` LIKE 'role'")->fetch();
        if ($miss) db_ensure_schema($pdo, true);
    } catch (Throwable $e) { error_log('[cichnovainfo api] schema self-heal: ' . $e->getMessage()); }
    $_SESSION['schema_ok'] = 1;
}

/* ============================================================
   VEŘEJNÁ DATA PRO KIOSEK (index.php je taky může volat přes AJAX,
   ale primárně si je index.php natáhne rovnou přes PHP/PDO)
   ============================================================ */
if ($resource === 'public_data' && $op === 'get') {
    $settingsRows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
    $settings = [];
    foreach ($settingsRows as $r) $settings[$r['key']] = $r['value'];

    $tiles = $pdo->query('SELECT * FROM tiles ORDER BY sort_order, id')->fetchAll();
    $cards = $pdo->query('SELECT * FROM cards ORDER BY sort_order, id')->fetchAll();
    $contacts = $pdo->query('SELECT * FROM contacts ORDER BY sort_order, id')->fetchAll();
    $teachers = $pdo->query('SELECT * FROM teachers ORDER BY sort_order, id')->fetchAll();
    $modes = $pdo->query('SELECT * FROM modes ORDER BY sort_order, id')->fetchAll();
    foreach ($modes as &$m) {
        $stmt = $pdo->prepare('SELECT * FROM mode_buttons WHERE mode_id = ? ORDER BY sort_order, id');
        $stmt->execute([$m['id']]);
        $m['buttons'] = $stmt->fetchAll();
    }
    unset($m);

    respond([
        'settings' => strip_private_settings($settings),
        'tiles' => $tiles,
        'cards' => $cards,
        'contacts' => $contacts,
        'teachers' => $teachers,
        'modes' => $modes,
    ]);
}

/* ============================================================
   VEŘEJNÁ DATA PRO TELEVIZE (cichnovabrno): režim, nastavení, novinky, fotky
   ============================================================ */
if ($resource === 'tv_data' && $op === 'get') {
    $id = (string)($_GET['tv'] ?? '');
    $stmt = $pdo->prepare('SELECT id, name, current_mode, custom_url, settings FROM tvs WHERE id = ?');
    $stmt->execute([$id]);
    $tv = $stmt->fetch();
    if (!$tv) fail('Neznámá televize.', 404);
    $tv['settings'] = json_decode((string)$tv['settings'], true) ?: new stdClass();
    $news = $pdo->prepare('SELECT id, title, body, image, type, UNIX_TIMESTAMP(created_at) AS ts FROM news WHERE tv_ids = \'\' OR FIND_IN_SET(?, tv_ids) ORDER BY created_at DESC, id DESC LIMIT 20');
    $news->execute([$id]);
    $photos = $pdo->query("SELECT id, album, url, `desc` FROM photos WHERE `desc` <> '__album_placeholder__' ORDER BY created_at DESC, id DESC")->fetchAll();
    header('Cache-Control: no-store');
    respond(['tv' => $tv, 'news' => $news->fetchAll(), 'photos' => $photos]);
}

/* ============================================================
   JÍDELNÍČEK — server-side proxy na app.strava.cz
   Veřejné, bez přihlášení (kiosek to volá přímo z prohlížeče).
   Voláno z prohlížeče přímo by mohlo narazit na CORS a datový tvar
   se u strava.cz může lišit jídelnu od jídelny, proto se tu jen
   stáhne a přepošle syrové JSON — rozpoznání struktury (dny/jídla/
   alergeny) a čištění textu (HTML entity, tagy) dělá až index.php
   na frontendu, defenzivně vůči různým tvarům odpovědi.
   ============================================================ */
if ($resource === 'jidelnicek' && $op === 'get') {
    $settingsRows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
    $settings = [];
    foreach ($settingsRows as $r) $settings[$r['key']] = $r['value'];
    $url = trim((string)($settings['jidelnicek_api_url'] ?? ''));
    if ($url === '') $url = 'https://app.strava.cz/jidelnicky?jidelna=1437'; // výchozí jídelna, dokud se nenastaví v administraci

    // číslo jídelny z URL (jidelna=1437 / cislo=1437), případně samotné číslo
    $q = [];
    parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
    $cislo = (string)($q['jidelna'] ?? $q['cislo'] ?? (preg_match('/^\d+$/', $url) ? $url : ''));
    if (!preg_match('/^\d{1,6}$/', $cislo)) fail('V URL jídelníčku chybí číslo jídelny (např. https://app.strava.cz/jidelnicky?jidelna=1437).', 500);

    $cacheFile = sys_get_temp_dir() . '/kiosek_jidelnicek_v2_' . $cislo . '.json';
    $cacheTtl = 600; // 10 minut

    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtl) {
        $cached = file_get_contents($cacheFile);
        if ($cached !== false) {
            header('X-Jidelnicek-Cache: hit');
            echo $cached;
            exit;
        }
    }

    // 1) adresa serveru jídelny (s5url) z veřejných údajů jídelny
    $err = '';
    $info = strava_call('https://app.strava.cz/api/s4Polozky', [
        'cislo' => $cislo,
        'lang' => 'CZ',
        'polozky' => 'V_NAZEV,V_ULICE,V_MESTO,V_PSC,V_TELEFON,V_UCET,V_EMAIL,V_URL,DATCAS_AKT,VERZE,URLWSDL_S-URL,GPSDELKA,GPSSIRKA,IGN_CERT,TEXT_ANON,LOGO',
    ], $err);
    $s5url = (is_array($info) && isset($info['urlwsdl_s'][0])) ? (string)$info['urlwsdl_s'][0] : '';

    // 2) veřejný jídelníček
    $decoded = strava_call('https://app.strava.cz/api/jidelnicky', [
        'cislo' => $cislo,
        's5url' => $s5url,
        'lang' => 'CZ',
        'ignoreCert' => false,
    ], $err);

    if ($decoded === null) {
        // Když je stará odpověď v cache, radši tu zobrazíme ji než chybu.
        if (is_file($cacheFile)) { header('X-Jidelnicek-Cache: stale'); echo file_get_contents($cacheFile); exit; }
        fail('Jídelníček se nepodařilo načíst (' . ($err ?: 'neznámá chyba') . ').', 502);
    }

    $out = json_encode(['ok' => true, 'source_url' => 'https://app.strava.cz/jidelnicky?jidelna=' . $cislo, 'data' => $decoded], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    @file_put_contents($cacheFile, $out);
    header('X-Jidelnicek-Cache: miss');
    echo $out;
    exit;
}

/* ============================================================
   SERVISNÍ MENU KIOSKU (5x klik na logo -> PIN -> mini administrace)
   PIN se nastavuje v admin.html (resource=kiosk_pin), ukládá se jen jako
   hash. Odemknutí platí 10 minut v session a stačí na změnu režimu.
   ============================================================ */
/* ============================================================
   SERVISNÍ MENU OBRAZOVEK (Áčko, Extra touch, iNavi): 5x klepnutí na logo -> PIN -> výběr playlistu,
   režim údržby, obnovení. PIN = stejné ověření jako u servisního menu kiosku (resource=kiosk&op=unlock).
   Stav údržby je v settings.screen_maint ({"acko":1,...}); přehrávač ho čte z screens/api.php?op=poll.
   ============================================================ */
if ($resource === 'screen_svc') {
    $sid = preg_replace('/[^a-z0-9_-]/i', '', (string)($_GET['s'] ?? ''));
    if ($sid === '') fail('Chybí obrazovka.');
    $maintGet = function() use ($pdo) { $j = json_decode(kiosk_setting($pdo, 'screen_maint', '{}'), true); return is_array($j) ? $j : []; };
    if ($op === 'maint_off' && $method === 'POST') {          // odblokování stránky údržby = PIN přímo na stránce
        $d = input(); kiosk_verify_pin($pdo, (string)($d['pin'] ?? ''));
        $m = $maintGet(); unset($m[$sid]); kiosk_setting_set($pdo, 'screen_maint', json_encode((object)$m));
        respond(['ok' => true]);
    }
    if (!kiosk_is_unlocked()) fail('Servisní relace vypršela. Zadejte PIN znovu.', 403);
    $raw = kiosk_setting($pdo, 'screens_state', ''); $cur = $raw ? json_decode($raw, true) : null;
    if (!is_array($cur) || empty($cur['state'])) fail('Stav obrazovek není k dispozici.', 500);
    if ($op === 'info' && $method === 'GET') {
        $scr = null; foreach ($cur['state']['scr'] ?? [] as $x) if (($x['id'] ?? '') === $sid) $scr = $x;
        if (!$scr) fail('Neznámá obrazovka.', 404);
        $ori = $scr['ori'] ?? 'land'; $pls = [];
        foreach ($cur['state']['lists'] ?? [] as $l) { if (($l['ori'] ?? 'land') === $ori) $pls[] = ['id' => $l['id'], 'name' => (string)($l['name'] ?? $l['id']), 'slides' => count($l['slides'] ?? [])]; }
        respond(['current' => $scr['pl'] ?? '', 'playlists' => $pls, 'maint' => !empty($maintGet()[$sid])]);
    }
    if ($op === 'set_playlist' && $method === 'POST') {
        $d = input(); $pl = (string)($d['pl'] ?? '');
        $pdo->beginTransaction();
        $q = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'screens_state' FOR UPDATE"); $q->execute();
        $now = json_decode((string)$q->fetchColumn(), true);
        if (!is_array($now) || empty($now['state'])) { $pdo->rollBack(); fail('Stav obrazovek není k dispozici.', 500); }
        $okPl = false; foreach ($now['state']['lists'] ?? [] as $l) if (($l['id'] ?? '') === $pl) $okPl = true;
        $okScr = false; foreach ($now['state']['scr'] as $i => $x) if (($x['id'] ?? '') === $sid) { $now['state']['scr'][$i]['pl'] = $pl; $okScr = true; }
        if (!$okPl || !$okScr) { $pdo->rollBack(); fail('Neznámý playlist nebo obrazovka.', 404); }
        $now['rev'] = (int)$now['rev'] + 1;
        kiosk_setting_set($pdo, 'screens_state', json_encode($now, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $pdo->commit(); respond(['ok' => true, 'rev' => $now['rev']]);
    }
    if ($op === 'maint_on' && $method === 'POST') {
        $m = $maintGet(); $m[$sid] = 1; kiosk_setting_set($pdo, 'screen_maint', json_encode((object)$m));
        unset($_SESSION['kiosk_unlocked_until']); respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'kiosk') {
    if ($op === 'unlock' && $method === 'POST') {
        $d = input();
        kiosk_verify_pin($pdo, (string)($d['pin'] ?? ''));
        $_SESSION['kiosk_unlocked_until'] = time() + 600;
        respond(['ok' => true]);
    }
    /* Režim údržby: zapnutí vyžaduje předchozí odemknutí servisní relace (PIN),
       vypnutí se ověřuje PINem přímo na stránce údržby. */
    if ($op === 'maintenance_on' && $method === 'POST') {
        if (!kiosk_is_unlocked()) fail('Servisní relace vypršela. Zadejte PIN znovu.', 403);
        kiosk_setting_set($pdo, 'maintenance', '1');
        unset($_SESSION['kiosk_unlocked_until']);
        respond(['ok' => true]);
    }
    if ($op === 'maintenance_off' && $method === 'POST') {
        $d = input();
        kiosk_verify_pin($pdo, (string)($d['pin'] ?? ''));
        kiosk_setting_set($pdo, 'maintenance', '0');
        respond(['ok' => true]);
    }
    if ($op === 'maintenance_status' && $method === 'GET') {
        respond(['maintenance' => kiosk_setting($pdo, 'maintenance', '0') === '1']);
    }
    if ($op === 'set_mode' && $method === 'POST') {
        if (!kiosk_is_unlocked()) fail('Servisní relace vypršela. Zadejte PIN znovu.', 403);
        $d = input();
        $id = str_field($d, 'mode_id');
        if ($id !== 'native' && !in_array($id, array_column(builtin_modes(), 'id'), true)) {
            $chk = $pdo->prepare('SELECT COUNT(*) c FROM modes WHERE id = ?');
            $chk->execute([$id]);
            if ((int)$chk->fetch()['c'] === 0) fail('Neznámý režim.');
        }
        kiosk_setting_set($pdo, 'active_mode_id', $id);
        respond(['ok' => true]);
    }
    if ($op === 'lock') {
        unset($_SESSION['kiosk_unlocked_until']);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   POZVÁNKA (veřejné, chráněné jednorázovým tokenem v odkazu)
   ============================================================ */
function invite_find(PDO $pdo, string $token): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $st = $pdo->prepare('SELECT id, label, email, role, devices FROM invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
    $st->execute([hash('sha256', $token)]);
    return $st->fetch() ?: null;
}
if ($resource === 'invite') {
    $d = input();
    $inv = invite_find($pdo, (string)($_GET['t'] ?? $d['token'] ?? ''));
    if (!$inv) { usleep(400000); fail('Pozvánka je neplatná, vypršela nebo už byla použita.', 410); }
    if ($op === 'check') respond(['ok' => true, 'label' => $inv['label'], 'email' => $inv['email']]);
    if ($op === 'redeem' && $method === 'POST') {
        $email = mb_strtolower(str_field($d, 'email'));
        $password = (string)($d['password'] ?? '');
        $pin = (string)($d['pin'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Zadejte platný e-mail.');
        if ($inv['email'] !== '' && $email !== mb_strtolower((string)$inv['email'])) fail('Tato pozvánka je určena pro jiný e-mail.');
        if (strlen($password) < 8) fail('Heslo musí mít alespoň 8 znaků.');
        if (!preg_match('/^[0-9]{4,8}$/', $pin)) fail('PIN musí mít 4 až 8 číslic.');
        if (pin_taken($pdo, $pin)) fail('Tento PIN je už obsazený, zvolte jiný.');
        try {
            $pdo->beginTransaction();
            $used = $pdo->prepare('UPDATE invites SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
            $used->execute([$inv['id']]);
            if ($used->rowCount() !== 1) throw new RuntimeException('used');
            $pdo->prepare('INSERT INTO admin_users (email, password_hash, label, pin_hash, role) VALUES (?, ?, ?, ?, ?)')
                ->execute([$email, password_hash($password, PASSWORD_DEFAULT), str_field($d, 'label', $inv['label']) ?: 'Bez popisku', password_hash($pin, PASSWORD_DEFAULT), $inv['role'] === 'superadmin' ? 'superadmin' : 'admin']);
            $newUserId = (int)$pdo->lastInsertId();
            $pdo->commit();
            if ($inv['role'] !== 'superadmin') set_user_devices($pdo, $newUserId, $inv['devices'] === '' ? [] : explode(',', (string)$inv['devices']));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fail('Účet se nepodařilo vytvořit (e-mail už možná existuje).');
        }
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   PŘIHLÁŠENÍ (e-mail + heslo)
   ============================================================ */
if ($resource === 'auth') {
    if ($op === 'login' && $method === 'POST') {
        $d = input();
        $email = mb_strtolower(str_field($d, 'email'));
        $password = (string)($d['password'] ?? '');
        if ($email === '' || $password === '') fail('Vyplňte e-mail i heslo.');
        $stmt = $pdo->prepare('SELECT id, label, password_hash FROM admin_users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($password, $row['password_hash'])) {
            fail('Neplatný e-mail nebo heslo.', 401);
        }
        unset($_SESSION['tfa']);
        /* Nové zařízení (bez důvěryhodné cookie) -> 2FA kód e-mailem. Bez nastaveného SMTP se 2FA přeskočí. */
        if (tfa_enabled() && !td_is_trusted($pdo, (int)$row['id'])) {
            $err = '';
            if (!tfa_start($row, $email, $err)) {
                error_log('[cichnovainfo api] 2FA mail: ' . $err);
                fail('Ověřovací kód se nepodařilo odeslat. Zkontrolujte nastavení SMTP v config.php.', 502);
            }
            respond(['ok' => true, 'tfa' => true, 'email_hint' => mask_email($email)]);
        }
        login_complete($pdo, (int)$row['id'], (string)$row['label']);
        respond(['ok' => true, 'label' => $row['label']]);
    }
    if ($op === 'verify_2fa' && $method === 'POST') {
        $d = input();
        $t = $_SESSION['tfa'] ?? null;
        if (!$t || $t['exp'] < time()) { unset($_SESSION['tfa']); fail('Kód vypršel, přihlaste se znovu.', 410); }
        if ($t['tries'] >= 5) { unset($_SESSION['tfa']); fail('Příliš mnoho pokusů, přihlaste se znovu.', 429); }
        $_SESSION['tfa']['tries']++;
        $code = preg_replace('/\D/', '', (string)($d['code'] ?? ''));
        if (!hash_equals($t['hash'], hash('sha256', $t['salt'] . $code))) { usleep(300000); fail('Nesprávný kód.', 422); }
        login_complete($pdo, (int)$t['uid'], (string)$t['label']);
        if (!empty($d['remember'])) td_trust($pdo, (int)$t['uid']);
        respond(['ok' => true, 'label' => $t['label']]);
    }
    if ($op === 'resend_2fa' && $method === 'POST') {
        $t = $_SESSION['tfa'] ?? null;
        if (!$t) fail('Přihlaste se znovu.', 410);
        if ($t['sent'] + 30 > time()) fail('Další kód lze poslat za ' . ($t['sent'] + 30 - time()) . ' s.', 429);
        $err = '';
        if (!tfa_start(['id' => $t['uid'], 'label' => $t['label']], (string)$t['email'], $err)) { error_log('[cichnovainfo api] 2FA mail: ' . $err); fail('Kód se nepodařilo odeslat.', 502); }
        respond(['ok' => true]);
    }
    if ($op === 'logout') {
        $_SESSION = [];
        session_destroy();
        respond(['ok' => true]);
    }
    if ($op === 'me') {
        $needs = (int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() === 0;
        $pm = is_logged_in() ? current_perms($pdo) : null;
        $meEmail = ''; $meLabel = $_SESSION['admin_label'] ?? null; $meAv = '';
        if ($pm) {
            $e = $pdo->prepare('SELECT email, label, avatar FROM admin_users WHERE id = ?'); $e->execute([(int)$_SESSION['admin_user_id']]);
            $er = $e->fetch() ?: [];
            $meEmail = (string)($er['email'] ?? ''); $meAv = (string)($er['avatar'] ?? '');
            if (trim((string)($er['label'] ?? '')) !== '') $meLabel = trim((string)$er['label']);
        }
        respond(['logged_in' => is_logged_in() && $pm && $pm['role'] !== '', 'label' => $meLabel, 'needs_setup' => $needs,
                 'id' => $pm ? (int)$_SESSION['admin_user_id'] : null, 'email' => $meEmail,
                 'avatar' => $pm ? avatar_url((int)$_SESSION['admin_user_id'], $meAv) : '',
                 'main' => $pm ? is_main_admin($pdo) : false,
                 'developer' => $pm ? cs_developer($pdo) : false,
                 'role' => $pm['role'] ?? null, 'devices' => $pm['devices'] ?? []]);
    }
    /* První spuštění: dokud neexistuje žádný účet, lze založit ten první přímo v administraci. */
    if ($op === 'setup' && $method === 'POST') {
        if ((int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0) fail('Účet už existuje, přihlaste se.', 403);
        $d = input();
        $email = mb_strtolower(str_field($d, 'email'));
        $password = (string)($d['password'] ?? '');
        $label = str_field($d, 'label', 'Správce');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Zadejte platný e-mail.');
        if (strlen($password) < 8) fail('Heslo musí mít alespoň 8 znaků.');
        $pdo->prepare('INSERT INTO admin_users (email, password_hash, label) VALUES (?, ?, ?)')
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT), $label]);
        $_SESSION['admin_user_id'] = (int)$pdo->lastInsertId();
        $_SESSION['admin_label'] = $label;
        respond(['ok' => true, 'label' => $label]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   HITPARÁDA (veřejné – kiosek i mobilní stránka cichnovabrno/hitparada.html)
   Hlasovat a navrhovat písničky může každý, kdo zadá jméno a příjmení (bez hesla, bez ověřování).
   Server z jména vyrobí krátkodobý podepsaný token (jméno + klíč jména bez diacritiky a velikosti písmen);
   hlasy a limity se vážou na hash toho klíče, takže „Jan Novák“ a „jan novak“ je jeden člověk.
   Token drží prohlížeč v paměti, na serveru žádná relace není. Správce vidí jméno u návrhu písničky.
   ============================================================ */
const HIT_TOKEN_TTL = 1800;             // token platí 30 min od přihlášení (kiosek se odhlásí dřív sám)
const HIT_MAX_ADDS_PER_DAY = 3;         // kolik písniček smí jedna osoba navrhnout za 24 h
const HIT_DAYS = ['po', 'ut', 'st', 'ct', 'pa'];
/* Stavy písničky: pending = čeká na schválení, approved = HLASOVÁNÍ (záložka 1), week = HRAJE TENTO TÝDEN (záložka 2),
   played = UŽ HRÁLO (záložka 3), rejected = zamítnuto. */
const HIT_STATUSES = ['pending', 'approved', 'week', 'played', 'rejected'];
function hit_b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function hit_unb64(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }
function hit_secret(): string { return hash('sha256', 'hitparada-token|' . (defined('DB_NAME') ? DB_NAME : '') . '|' . (defined('DB_PASS') ? DB_PASS : '')); }
function hit_token_make(array $u): string {
    $p = hit_b64(json_encode(['u' => $u['uid'], 'n' => $u['name'], 'c' => $u['class'], 'e' => time() + HIT_TOKEN_TTL], JSON_UNESCAPED_UNICODE));
    return $p . '.' . hit_b64(hash_hmac('sha256', $p, hit_secret(), true));
}
function hit_token_user(string $t): ?array {
    $parts = explode('.', $t);
    if (count($parts) !== 2) return null;
    if (!hash_equals(hit_b64(hash_hmac('sha256', $parts[0], hit_secret(), true)), $parts[1])) return null;
    $d = json_decode(hit_unb64($parts[0]), true);
    if (!is_array($d) || (int)($d['e'] ?? 0) < time() || (string)($d['u'] ?? '') === '') return null;
    return ['uid' => (string)$d['u'], 'name' => (string)($d['n'] ?? ''), 'class' => (string)($d['c'] ?? '')];
}
function hit_voter(array $d): array {
    $u = hit_token_user((string)($d['token'] ?? ''));
    if (!$u) fail('Přihlášení vypršelo, přihlas se prosím znovu.', 401);
    $u['hash'] = hash_hmac('sha256', $u['uid'], 'hitparada|' . (defined('DB_NAME') ? DB_NAME : ''));
    return $u;
}
/* Jméno a příjmení: aspoň dvě slova z písmen (povoleno ' . -), velká počáteční písmena, max 60 znaků. */
function hit_name(string $raw): string {
    $v = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    if ($v === '' || mb_strlen($v) > 60) return '';
    $words = explode(' ', $v);
    if (count($words) < 2) return '';
    foreach ($words as $w) if (mb_strlen($w) < 2 || !preg_match("/^\\p{L}[\\p{L}'’.\\-]*$/u", $w)) return '';
    return mb_convert_case(mb_strtolower($v), MB_CASE_TITLE);
}
/* Klíč jména pro rozpoznání téhož člověka: malá písmena bez české diacritiky. */
function hit_name_key(string $name): string {
    $k = mb_strtolower($name);
    $k = strtr($k, ['á'=>'a','ä'=>'a','č'=>'c','ď'=>'d','é'=>'e','ě'=>'e','ë'=>'e','í'=>'i','ň'=>'n','ó'=>'o','ö'=>'o','ř'=>'r','š'=>'s','ť'=>'t','ú'=>'u','ů'=>'u','ü'=>'u','ý'=>'y','ž'=>'z']);
    return 'n:' . preg_replace('/[^a-z0-9 ]+/', '', $k);
}
/* Brzda proti skriptům: nejvýš $max zadání jména za $window s z jedné IP (kiosek i školní Wi‑Fi sdílí adresu, proto štědře). */
function hit_throttle(int $max, int $window): void {
    $f = sys_get_temp_dir() . '/hit_rl_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $t = is_file($f) ? array_values(array_filter(explode(',', (string)file_get_contents($f)), fn($x) => (int)$x > time() - $window)) : [];
    if (count($t) >= $max) fail('Příliš mnoho pokusů, zkus to za pár minut.', 429);
    $t[] = time(); @file_put_contents($f, implode(',', $t));
}
function hit_text(array $d, string $key, int $max): string {
    $v = trim(preg_replace('/\s+/u', ' ', (string)($d[$key] ?? '')));
    return mb_substr($v, 0, $max);
}
/* Rozpis "Co kdy hraje": JSON {"po":[{time,text},...], "ut":[...], ...} (Po–Pá).
   Starý formát (prostý text, řádek "čas | co hraje") se bere jako stejný rozpis pro všechny dny. */
function hit_schedule_parse(string $raw): array {
    $out = array_fill_keys(HIT_DAYS, []);
    $raw = trim($raw);
    if ($raw === '') return $out;
    $j = json_decode($raw, true);
    if (is_array($j)) {
        foreach (HIT_DAYS as $k) {
            foreach ((array)($j[$k] ?? []) as $it) {
                $time = trim((string)($it['time'] ?? '')); $text = trim((string)($it['text'] ?? ''));
                if ($time !== '' || $text !== '') $out[$k][] = ['time' => $time, 'text' => $text];
            }
        }
        return $out;
    }
    $legacy = [];
    foreach (preg_split('/\R/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $p = explode('|', $line, 2);
        $legacy[] = count($p) === 2 ? ['time' => trim($p[0]), 'text' => trim($p[1])] : ['time' => '', 'text' => $line];
    }
    foreach (HIT_DAYS as $k) $out[$k] = $legacy;
    return $out;
}
function hit_schedule(PDO $pdo): array { return hit_schedule_parse(kiosk_setting($pdo, 'hitparada_schedule', '')); }
function hit_today(): string {   // klíč dne, který se má zobrazit jako první (o víkendu pondělí)
    $n = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->format('N');
    return $n >= 1 && $n <= 5 ? HIT_DAYS[$n - 1] : 'po';
}

/* ---------- 3 záložky: hlasování / hraje tento týden / už hrálo ---------- */
function hit_select(): string {
    return "SELECT s.id, s.title, s.artist, s.student_code, s.student_name, s.student_class, s.status, s.created_at, s.played_at, s.week_order, s.votes_final,
        (SELECT COUNT(*) FROM hit_votes v WHERE v.song_id = s.id) AS live_votes FROM hit_songs s";
}
/* Počet srdíček: v hlasování živě, u písniček, které hlasování opustily, zmrazený (votes_final), aby je nulování hlasování nesmazalo. */
function hit_fix(array $rows): array {
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['week_order'] = (int)$r['week_order'];
        $r['votes'] = ($r['status'] === 'approved' || $r['votes_final'] === null) ? (int)$r['live_votes'] : (int)$r['votes_final'];
        unset($r['live_votes'], $r['votes_final']);
    }
    unset($r);
    return $rows;
}
function hit_admin_rows(PDO $pdo): array {
    return hit_fix($pdo->query(hit_select() . " ORDER BY (s.status = 'pending') DESC, s.week_order ASC, s.played_at DESC, live_votes DESC, s.created_at DESC, s.id DESC")->fetchAll());
}
function hit_public_pick(array $rows): array {
    return array_map(fn($r) => ['id' => $r['id'], 'title' => $r['title'], 'artist' => $r['artist'], 'votes' => $r['votes'], 'played_at' => $r['played_at']], $rows);
}
function hit_public_lists(PDO $pdo): array {
    $vote = hit_fix($pdo->query(hit_select() . " WHERE s.status = 'approved' ORDER BY live_votes DESC, s.created_at ASC, s.id ASC")->fetchAll());
    $week = hit_fix($pdo->query(hit_select() . " WHERE s.status = 'week' ORDER BY s.week_order ASC, s.id ASC")->fetchAll());
    $played = hit_fix($pdo->query(hit_select() . " WHERE s.status = 'played' ORDER BY s.played_at DESC, s.id DESC LIMIT 200")->fetchAll());
    return ['songs' => hit_public_pick($vote), 'week' => hit_public_pick($week), 'played' => hit_public_pick($played)];
}
/* Přesun písničky mezi záložkami. Při opuštění hlasování se zmrazí počet srdíček, při návratu se zase počítá živě. */
function hit_set_status(PDO $pdo, int $id, string $status): void {
    if (!in_array($status, HIT_STATUSES, true)) fail('Neplatný stav.');
    $st = $pdo->prepare('SELECT status FROM hit_songs WHERE id = ?');
    $st->execute([$id]);
    $cur = $st->fetchColumn();
    if ($cur === false) fail('Písnička neexistuje.', 404);
    if ($cur === $status) return;
    $sets = ['status = ?']; $args = [$status];
    if ($status === 'approved') {
        $sets[] = 'votes_final = NULL';
    } elseif ($cur === 'approved') {
        $c = $pdo->prepare('SELECT COUNT(*) FROM hit_votes WHERE song_id = ?');
        $c->execute([$id]);
        $sets[] = 'votes_final = ?'; $args[] = (int)$c->fetchColumn();
    }
    if ($status === 'week') { $sets[] = 'week_order = ?'; $args[] = (int)$pdo->query("SELECT COALESCE(MAX(week_order), 0) + 1 FROM hit_songs WHERE status = 'week'")->fetchColumn(); }
    else $sets[] = 'week_order = 0';
    $sets[] = $status === 'played' ? 'played_at = NOW()' : 'played_at = NULL';
    $args[] = $id;
    $pdo->prepare('UPDATE hit_songs SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
}
/* Správce přidá písničku rovnou do vybrané záložky. */
function hit_admin_create(PDO $pdo, array $d): void {
    $title = hit_text($d, 'title', 120);
    if ($title === '') fail('Napiš název písničky.');
    $status = (string)($d['status'] ?? 'approved');
    if (!in_array($status, ['approved', 'week', 'played'], true)) fail('Neplatná záložka.');
    $pdo->prepare("INSERT INTO hit_songs (title, artist, student_code, student_name, student_class, voter_hash, status) VALUES (?,?,?,?,?,?, 'pending')")
        ->execute([$title, hit_text($d, 'artist', 120), '', 'Správce HitParády', '', '']);
    hit_set_status($pdo, (int)$pdo->lastInsertId(), $status);
}
/* Pořadí v „Hraje tento týden“: posun o jedno místo nahoru/dolů a přečíslování. */
function hit_week_move(PDO $pdo, int $id, string $dir): void {
    $ids = array_map('intval', $pdo->query("SELECT id FROM hit_songs WHERE status = 'week' ORDER BY week_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN));
    $i = array_search($id, $ids, true);
    if ($i === false) fail('Písnička není v záložce Hraje tento týden.');
    $j = $i + ($dir === 'up' ? -1 : 1);
    if ($j >= 0 && $j < count($ids)) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
    $up = $pdo->prepare('UPDATE hit_songs SET week_order = ? WHERE id = ?');
    foreach ($ids as $n => $sid) $up->execute([$n + 1, $sid]);
}
/* Konec týdne: všechno z „Hraje tento týden“ přejde do „Už hrálo“. Vrací počet přesunutých písniček. */
function hit_week_close(PDO $pdo): int {
    $st = $pdo->prepare("UPDATE hit_songs SET status = 'played', played_at = NOW(), week_order = 0 WHERE status = 'week'");
    $st->execute();
    return $st->rowCount();
}
/* Nulování srdíček se týká jen písniček, které právě hlasují. */
function hit_reset_votes(PDO $pdo): void {
    $pdo->exec("DELETE FROM hit_votes WHERE song_id IN (SELECT id FROM (SELECT id FROM hit_songs WHERE status = 'approved') x)");
}
if ($resource === 'hitparada') {
    if ($op === 'list' && $method === 'GET') {
        respond(array_merge(['schedule' => hit_schedule($pdo), 'today' => hit_today()], hit_public_lists($pdo)));
    }
    if ($method !== 'POST') fail('Neznámá operace.', 404);
    $d = input();

    if ($op === 'login') {
        hit_throttle(150, 600);
        $name = hit_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Napiš své jméno a příjmení (např. Jan Novák).');
        if (empty($d['consent'])) fail('Nejdřív potvrď souhlas se zpracováním údajů (GDPR). Případně obnov stránku.', 400);
        $u = ['uid' => hit_name_key($name), 'name' => $name, 'class' => ''];
        respond(['ok' => true, 'token' => hit_token_make($u), 'name' => $name, 'class' => '', 'ttl' => HIT_TOKEN_TTL]);
    }

    $me = hit_voter($d);
    if ($op === 'whoami') respond(['ok' => true, 'name' => $me['name'], 'class' => $me['class']]);
    if ($op === 'my_votes') {
        $st = $pdo->prepare('SELECT song_id FROM hit_votes WHERE voter_hash = ?');
        $st->execute([$me['hash']]);
        respond(['ids' => array_map('intval', array_column($st->fetchAll(), 'song_id'))]);
    }
    if ($op === 'add') {
        $title = hit_text($d, 'title', 120);
        $artist = hit_text($d, 'artist', 120);
        if ($title === '') fail('Napiš název písničky.');
        $st = $pdo->prepare("SELECT COUNT(*) FROM hit_songs WHERE voter_hash = ? AND created_at > (NOW() - INTERVAL 1 DAY)");
        $st->execute([$me['hash']]);
        if ((int)$st->fetchColumn() >= HIT_MAX_ADDS_PER_DAY) fail('Dnes jsi už přidal/a ' . HIT_MAX_ADDS_PER_DAY . ' písničky. Zkus to zítra.');
        $st = $pdo->prepare("SELECT status FROM hit_songs WHERE title = ? AND artist = ? AND status IN ('pending','approved','week') LIMIT 1");
        $st->execute([$title, $artist]);
        $dup = $st->fetchColumn();
        if ($dup === 'approved') fail('Tahle písnička už v žebříčku je, stačí jí dát srdíčko.');
        if ($dup === 'week') fail('Tahle písnička už tento týden hraje.');
        if ($dup === 'pending') fail('Tahle písnička už čeká na schválení.');
        $pdo->prepare("INSERT INTO hit_songs (title, artist, student_code, student_name, student_class, voter_hash, status) VALUES (?,?,?,?,?,?, 'pending')")
            ->execute([$title, $artist, mb_substr($me['uid'], 0, 20), mb_substr($me['name'], 0, 190), mb_substr($me['class'], 0, 40), $me['hash']]);
        respond(['ok' => true, 'message' => 'Písnička byla odeslána. V žebříčku se objeví po schválení.']);
    }
    if ($op === 'vote') {
        $sid = int_field($d, 'song_id');
        $st = $pdo->prepare("SELECT COUNT(*) FROM hit_songs WHERE id = ? AND status = 'approved'");
        $st->execute([$sid]);
        if (!(int)$st->fetchColumn()) fail('Písnička není v žebříčku.', 404);
        $del = $pdo->prepare('DELETE FROM hit_votes WHERE song_id = ? AND voter_hash = ?');
        $del->execute([$sid, $me['hash']]);
        $voted = false;
        if ($del->rowCount() === 0) {   // srdíčko ještě nebylo -> přidat; klepnutí podruhé ho vezme zpět
            $pdo->prepare('INSERT IGNORE INTO hit_votes (song_id, voter_hash) VALUES (?, ?)')->execute([$sid, $me['hash']]);
            $voted = true;
        }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM hit_votes WHERE song_id = ?');
        $cnt->execute([$sid]);
        respond(['ok' => true, 'voted' => $voted, 'votes' => (int)$cnt->fetchColumn()]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   FLAPPY ŽEBŘÍČEK (veřejné): start vydá podepsaný token hry, add zapíše jméno + skóre
   ============================================================ */
/* nejkratší možná doba mezi dvěma body v sekundách (vzdálenost trubek / maximální rychlost; musí odpovídat MODES ve flappy.html) */
const FLAPPY_MODES = ['easy' => 290 / 175, 'classic' => 235 / 260, 'hard' => 220 / 310];
const FLAPPY_MAX_SCORE = 999;
const FLAPPY_MAX_PER_HOUR = 200;   // zápisů za hodinu z jedné IP (kiosek i školní Wi‑Fi sdílí adresu)
function flappy_secret(): string { return hash('sha256', 'flappy-token|' . (defined('DB_NAME') ? DB_NAME : '') . '|' . (defined('DB_PASS') ? DB_PASS : '')); }
function flappy_token_make(string $mode): string {
    $p = hit_b64(json_encode(['m' => $mode, 't' => time(), 'n' => bin2hex(random_bytes(8))]));
    return $p . '.' . hash_hmac('sha256', $p, flappy_secret());
}
function flappy_token_read(string $tok): ?array {
    $parts = explode('.', $tok);
    if (count($parts) !== 2) return null;
    if (!hash_equals(hash_hmac('sha256', $parts[0], flappy_secret()), $parts[1])) return null;
    $j = json_decode(hit_unb64($parts[0]), true);
    return (is_array($j) && isset($j['m'], $j['t']) && isset(FLAPPY_MODES[$j['m']])) ? $j : null;
}
function flappy_name(string $s): string {
    $s = preg_replace('/[\p{C}]+/u', '', $s) ?? '';
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, 20);
}
/* Týdenní reset žebříčků: každý pátek v 23:59 (čas Europe/Prague) se žebříčky Flappy smažou.
   Hosting nemusí mít cron, proto se kontrola spouští líně při každém přístupu k žebříčku:
   spočítá se poslední uplynulý "pátek 23:59" a pokud ho ještě nikdo nezpracoval (settings.flappy_last_reset),
   smažou se všechny zápisy vytvořené před ním. Zápisy z nového týdne (od pátku 23:59 dál) zůstanou. */
function flappy_last_reset_boundary(?int $now = null): int {
    $tz = new DateTimeZone('Europe/Prague');
    $d = new DateTime('@' . ($now ?? time()));
    $d->setTimezone($tz);
    $d->setTime(23, 59, 0);
    $back = ((int)$d->format('N') - 5 + 7) % 7;              // N: 1 = pondělí … 5 = pátek
    if ($back > 0) $d->modify('-' . $back . ' days');
    $d->setTime(23, 59, 0);
    if ($d->getTimestamp() > ($now ?? time())) { $d->modify('-7 days'); $d->setTime(23, 59, 0); }
    return $d->getTimestamp();
}
function flappy_weekly_reset(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $boundary = flappy_last_reset_boundary();
        if ((int)kiosk_setting($pdo, 'flappy_last_reset', '0') >= $boundary) return;
        /* nejdřív značka (kdyby běžely dva požadavky naráz, smaže jen jeden), potom smazání starých zápisů.
           Stáří se počítá v sekundách od hranice, aby nezáleželo na časovém pásmu databáze. */
        $upd = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = IF(CAST(`value` AS UNSIGNED) < ?, VALUES(`value`), `value`)');
        $upd->execute(['flappy_last_reset', (string)$boundary, $boundary]);
        if ($upd->rowCount() === 0) return;                    // značku mezitím nastavil jiný požadavek
        $ago = max(0, time() - $boundary);
        $pdo->exec('DELETE FROM flappy_scores WHERE created_at < (NOW() - INTERVAL ' . (int)$ago . ' SECOND)');
    } catch (Throwable $e) {
        error_log('[cichnovainfo flappy reset] ' . $e->getMessage());
    }
}
/* Žebříček jednoho režimu: každé jméno jen jednou (s nejlepším skóre), při shodě vyhrává dřívější zápis. */
/* ---------- vlastní herní postavy (jméno + obrázek) ---------- */
const FLAPPY_CHARS_MAX = 40;            // nejvíc postav celkem
const FLAPPY_CHAR_IMG_MAX = 450000;     // nejvíc bajtů jednoho obrázku po dekódování
/* Jednorázově naplní tabulku vestavěnými postavami ze souboru flappy_seed.json (vedle api.php).
   Potom je lze v administraci upravit i smazat – smazané se už samy nevrátí (settings.seed_flappy_chars). */
function flappy_chars_seed(PDO $pdo): void {
    if (kiosk_setting($pdo, 'seed_flappy_chars', '') === '1') return;
    $file = __DIR__ . '/flappy_seed.json';
    if (!is_file($file)) return;
    $list = json_decode((string)file_get_contents($file), true);
    if (!is_array($list) || !$list) return;
    $locked = (bool)$pdo->query("SELECT GET_LOCK('flappy_chars_seed', 5)")->fetchColumn();   // kiosek a aplikace můžou přijít současně
    try {
        if (kiosk_setting($pdo, 'seed_flappy_chars', '') === '1') return;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM flappy_chars WHERE slug = ?');
        $ins = $pdo->prepare('INSERT INTO flappy_chars (name, img, sort_order, slug, `scale`) VALUES (?,?,?,?,?)');
        foreach (array_values($list) as $i => $c) {
            $slug = mb_substr((string)preg_replace('/[^a-z0-9_-]/i', '', (string)($c['id'] ?? '')), 0, 40);
            if ($slug === '' || empty($c['img'])) continue;
            $chk->execute([$slug]);
            if ((int)$chk->fetchColumn()) continue;
            $ins->execute([flappy_char_name((string)($c['name'] ?? $slug)), (string)$c['img'], $i - 1000, $slug, max(1.0, min(8.0, (float)($c['scale'] ?? 3.5)))]);
        }
        kiosk_setting_set($pdo, 'seed_flappy_chars', '1');
    } finally {
        if ($locked) $pdo->query("SELECT RELEASE_LOCK('flappy_chars_seed')");
    }
}
function flappy_chars_ensure(PDO $pdo): void {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        $miss = !$pdo->query("SHOW TABLES LIKE 'flappy_chars'")->fetch()
             || !$pdo->query("SHOW COLUMNS FROM `flappy_chars` LIKE 'slug'")->fetch()
             || !$pdo->query("SHOW COLUMNS FROM `flappy_chars` LIKE 'scale'")->fetch();
        if ($miss) db_ensure_schema($pdo, true);
        flappy_chars_seed($pdo);
    } catch (Throwable $e) { error_log('[cichnovainfo flappy_chars] ' . $e->getMessage()); }
}
function flappy_char_scale($v, float $default = 3.5): float {
    return ($v === null || $v === '' || !is_numeric($v)) ? $default : max(1.0, min(8.0, round((float)$v, 1)));
}
/* Ověří data URI obrázku (webp / png / jpeg), vrátí [mime, binární data] nebo zavolá fail(). */
function flappy_char_img_check(string $img): array {
    /* jen předpona regulárním výrazem – dlouhý base64 řetězec by mohl narazit na limit PCRE */
    if (!preg_match('~^data:(image/(?:webp|png|jpeg));base64,~', $img, $m)) fail('Obrázek musí být PNG, JPEG nebo WebP.');
    $bin = base64_decode(substr($img, strlen($m[0])), true);
    if ($bin === false || $bin === '') fail('Obrázek je poškozený.');
    if (strlen($bin) > FLAPPY_CHAR_IMG_MAX) fail('Obrázek je moc velký (max ' . (int)(FLAPPY_CHAR_IMG_MAX / 1000) . ' kB).');
    if (function_exists('getimagesizefromstring')) {
        $info = @getimagesizefromstring($bin);
        if (!$info || empty($info[0]) || empty($info[1])) fail('Soubor není platný obrázek.');
        if ($info[0] > 1200 || $info[1] > 1200) fail('Obrázek je moc velký (max 1200 × 1200 px).');
    }
    return [$m[1], $bin];
}

/* jméno postavy: stejné čištění jako herní jméno, ale až 30 znaků (třeba „Šarlota Burianová“) */
function flappy_char_name(string $s): string {
    $s = preg_replace('/[\p{C}]+/u', '', $s) ?? '';
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, 30);
}
function flappy_top(PDO $pdo, string $mode, int $limit): array {
    $st = $pdo->prepare('SELECT id, name, score, entity, created_at FROM flappy_scores WHERE mode = ? ORDER BY score DESC, id ASC LIMIT 500');
    $st->execute([$mode]);
    $seen = []; $out = [];
    foreach ($st->fetchAll() as $r) {
        $k = mb_strtolower((string)$r['name']);
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'score' => (int)$r['score'], 'entity' => (string)$r['entity'], 'created_at' => $r['created_at']];
        if (count($out) >= $limit) break;
    }
    return $out;
}
if ($resource === 'flappy') {
    header('Cache-Control: no-store');
    flappy_weekly_reset($pdo);
    if ($op === 'list' && $method === 'GET') {
        $lim = max(1, min(50, (int)($_GET['limit'] ?? 10)));
        $out = [];
        foreach (array_keys(FLAPPY_MODES) as $m) $out[$m] = flappy_top($pdo, $m, $lim);
        respond(['modes' => $out]);
    }
    if ($op === 'chars' && $method === 'GET') {
        flappy_chars_ensure($pdo);
        $out = [];
        foreach ($pdo->query('SELECT id, name, slug, `scale`, UNIX_TIMESTAMP(COALESCE(updated_at, created_at)) AS v FROM flappy_chars ORDER BY sort_order ASC, id ASC LIMIT ' . FLAPPY_CHARS_MAX)->fetchAll() as $r) {
            $out[] = ['id' => ((string)$r['slug'] !== '' ? (string)$r['slug'] : 'c' . (int)$r['id']), 'num' => (int)$r['id'], 'name' => (string)$r['name'],
                      'scale' => (float)$r['scale'], 'v' => (int)$r['v']];
        }
        respond(['chars' => $out]);
    }
    if ($op === 'char_img' && $method === 'GET') {
        flappy_chars_ensure($pdo);
        $st = $pdo->prepare('SELECT img FROM flappy_chars WHERE id = ?');
        $st->execute([(int)($_GET['id'] ?? 0)]);
        $img = (string)$st->fetchColumn();
        $bin = false; $mime = '';
        if (preg_match('~^data:(image/(?:webp|png|jpeg));base64,~', $img, $m)) { $mime = $m[1]; $bin = base64_decode(substr($img, strlen($m[0])), true); }
        if ($bin === false || $bin === '') { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); echo 'Nenalezeno'; exit; }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: public, max-age=31536000, immutable');   // adresa obsahuje &v=<čas úpravy>, takže se po změně obrázku načte znovu
        header('X-Content-Type-Options: nosniff');
        echo $bin;
        exit;
    }
    if ($method !== 'POST') fail('Neznámá operace.', 404);
    $d = input();
    if ($op === 'start') {
        $m = (string)($d['mode'] ?? '');
        if (!isset(FLAPPY_MODES[$m])) fail('Neplatný režim.');
        respond(['ok' => true, 'token' => flappy_token_make($m)]);
    }
    if ($op === 'add') {
        $t = flappy_token_read((string)($d['token'] ?? ''));
        if (!$t) fail('Skóre se nepodařilo ověřit. Zahraj si prosím další hru.', 403);
        $mode = (string)$t['m'];
        $age = time() - (int)$t['t'];
        if ($age > 6 * 3600) fail('Platnost této hry vypršela. Zahraj si prosím další.', 403);
        if (empty($d['consent'])) fail('Pro zápis jména do žebříčku potvrď souhlas se zpracováním údajů (GDPR). Případně obnov stránku.', 400);
        $score = int_field($d, 'score');
        if ($score < 1 || $score > FLAPPY_MAX_SCORE) fail('Neplatné skóre.');
        if ($age < max(0, $score - 1) * FLAPPY_MODES[$mode] * 0.9) fail('Skóre se nepodařilo ověřit.', 403);
        $name = flappy_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Napiš své herní jméno.');
        $entity = mb_substr((string)preg_replace('/[^a-z0-9_-]/i', '', (string)($d['entity'] ?? '')), 0, 40);
        $iph = hash('sha256', client_ip() . '|' . flappy_secret());
        $st = $pdo->prepare('SELECT COUNT(*) FROM flappy_scores WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $st->execute([$iph]);
        if ((int)$st->fetchColumn() >= FLAPPY_MAX_PER_HOUR) fail('Moc zápisů najednou, zkus to za chvíli.', 429);
        try {
            $pdo->prepare('INSERT INTO flappy_scores (name, score, mode, entity, token_hash, ip_hash) VALUES (?,?,?,?,?,?)')
                ->execute([$name, $score, $mode, $entity, hash('sha256', (string)$d['token']), $iph]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') fail('Tohle skóre už bylo zapsáno.', 409);
            throw $e;
        }
        $newId = (int)$pdo->lastInsertId();
        $all = flappy_top($pdo, $mode, 500);
        $me = null;
        foreach ($all as $i => $r) if (mb_strtolower($r['name']) === mb_strtolower($name)) { $me = $r + ['rank' => $i + 1]; break; }
        respond(['ok' => true, 'id' => $newId, 'mode' => $mode, 'me' => $me, 'rows' => array_slice($all, 0, 10)]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   DOBROVOLNÝ ÚČET V APLIKACI (cichnovabrno portál): přezdívka + heslo, synchronizace úkolů a nastavení.
   Nesouvisí s Bakaláři ani s administrací. Minimum údajů: přezdívka (doporučeno ne reálné jméno),
   hash hesla (bcrypt) a JSON s úkoly/nastavením. Přihlášení = náhodný token (v DB jen jeho hash).
   Neaktivní účty se po 365 dnech samy smažou. resource=app op=register | login | me | save | logout | delete
   ============================================================ */
function app_limit(string $name, int $max, int $window): void {
    $f = sys_get_temp_dir() . '/app_rl_' . $name . '_' . md5(client_ip());
    $t = is_file($f) ? array_values(array_filter(explode(',', (string)file_get_contents($f)), fn($x) => (int)$x > time() - $window)) : [];
    if (count($t) >= $max) fail('Příliš mnoho pokusů, zkus to za chvíli.', 429);
    $t[] = time(); @file_put_contents($f, implode(',', $t));
}
/* Admin práva uživatele aplikace (přidělená v administraci). Vždy se čtou z DB, ne z klienta. */
function app_admin_info(array $u): array {
    $tvs = array_values(array_filter(array_map('trim', explode(',', (string)($u['admin_tvs'] ?? '')))));
    $kiosk = !empty($u['admin_kiosk']);
    return ['is_admin' => !empty($u['is_admin']) && ($tvs || $kiosk), 'admin_tvs' => $tvs, 'admin_kiosk' => $kiosk,
            'admin_hit' => $kiosk || in_array('hitparada', $tvs, true)];   // HitParádu smí spravovat správce kiosku nebo účet s právem 'hitparada'
}
function app_require_hit(array $u): array {
    $a = app_require_admin($u);
    if (!$a['admin_hit']) fail('Ke správě HitParády nemáš oprávnění.', 403);
    return $a;
}
function app_hit_songs(PDO $pdo): array { return hit_admin_rows($pdo); }
function app_require_admin(array $u): array {
    $a = app_admin_info($u);
    if (!$a['is_admin']) fail('Nemáš oprávnění správce.', 403);
    return $a;
}
function app_kiosk_modes(PDO $pdo): array {
    return $pdo->query('SELECT id, name FROM modes ORDER BY sort_order, id')->fetchAll();
}
const APP_KIOSK_FIELDS = ['hero_title', 'hero_text', 'hero_address', 'marquee_items', 'idle_timeout_ms'];
function app_cleanup(PDO $pdo): void {
    try {
        $pdo->exec('DELETE FROM app_users WHERE is_admin = 0 AND updated_at < (NOW() - INTERVAL 365 DAY)');
        $pdo->exec('DELETE FROM app_tokens WHERE last_used_at < (NOW() - INTERVAL 180 DAY) OR user_id NOT IN (SELECT id FROM app_users)');
    } catch (Throwable $e) { error_log('[app cleanup] ' . $e->getMessage()); }
}
function app_auth(PDO $pdo, array $d): ?array {
    $tok = (string)($d['token'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    $st = $pdo->prepare('SELECT u.id, u.nick, u.data, u.updated_at, u.password_hash, u.is_admin, u.admin_tvs, u.admin_kiosk FROM app_tokens t JOIN app_users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.last_used_at > (NOW() - INTERVAL 180 DAY)');
    $st->execute([hash('sha256', $tok)]);
    $u = $st->fetch();
    if (!$u) return null;
    $pdo->prepare('UPDATE app_tokens SET last_used_at = NOW() WHERE token_hash = ?')->execute([hash('sha256', $tok)]);
    return $u;
}
function app_issue(PDO $pdo, int $uid): string {
    $tok = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO app_tokens (user_id, token_hash) VALUES (?, ?)')->execute([$uid, hash('sha256', $tok)]);
    return $tok;
}
function app_data(array $d): string {
    $j = json_encode($d['data'] ?? new stdClass(), JSON_UNESCAPED_UNICODE);
    if ($j === false || strlen($j) > 200000) fail('Data jsou příliš velká.', 413);
    return $j;
}
if ($resource === 'app') {
    header('Cache-Control: no-store');
    if ($method !== 'POST') fail('Neznámá operace.', 404);
    $d = input();
    if ($op === 'register') {
        app_limit('reg', 10, 3600); app_cleanup($pdo);
        $nick = trim((string)($d['nick'] ?? '')); $pw = (string)($d['password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.-]{3,24}$/', $nick)) fail('Přezdívka: 3–24 znaků (písmena bez diakritiky, čísla, _ . -).');
        if (strlen($pw) < 8 || strlen($pw) > 200) fail('Heslo musí mít alespoň 8 znaků.');
        if (empty($d['consent'])) fail('Pro vytvoření účtu je nutný souhlas se zpracováním údajů (GDPR). Obnov stránku a zaškrtni ho.', 400);
        try {
            $pdo->prepare('INSERT INTO app_users (nick, password_hash, data, consent_at) VALUES (?,?,?,NOW())')->execute([$nick, password_hash($pw, PASSWORD_DEFAULT), app_data($d)]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') fail('Tahle přezdívka je obsazená.', 409);
            throw $e;
        }
        respond(['ok' => true, 'token' => app_issue($pdo, (int)$pdo->lastInsertId()), 'nick' => $nick]);
    }
    if ($op === 'login') {
        app_limit('login', 10, 300); app_cleanup($pdo);
        $st = $pdo->prepare('SELECT id, nick, password_hash, data, updated_at, is_admin, admin_tvs, admin_kiosk FROM app_users WHERE nick = ?');
        $st->execute([trim((string)($d['nick'] ?? ''))]);
        $u = $st->fetch();
        if (!$u || !password_verify((string)($d['password'] ?? ''), (string)$u['password_hash'])) { usleep(400000); fail('Špatná přezdívka nebo heslo.', 401); }
        $pdo->prepare('UPDATE app_users SET updated_at = NOW() WHERE id = ?')->execute([$u['id']]);
        respond(['ok' => true, 'token' => app_issue($pdo, (int)$u['id']), 'nick' => $u['nick'], 'data' => json_decode((string)$u['data'], true) ?: new stdClass(), 'updated_at' => $u['updated_at']] + app_admin_info($u));
    }
    $u = app_auth($pdo, $d);
    if (!$u) fail('Přihlášení vypršelo, přihlas se znovu.', 401);
    if ($op === 'me') respond(['ok' => true, 'nick' => $u['nick'], 'data' => json_decode((string)$u['data'], true) ?: new stdClass(), 'updated_at' => $u['updated_at']] + app_admin_info($u));
    if ($op === 'save') {
        $pdo->prepare('UPDATE app_users SET data = ?, updated_at = NOW() WHERE id = ?')->execute([app_data($d), $u['id']]);
        respond(['ok' => true, 'updated_at' => (string)$pdo->query('SELECT NOW()')->fetchColumn()]);
    }
    /* ---- Správce v aplikaci: rychlé změny televizí a kiosku (práva se ověřují při každém volání) ---- */
    if ($op === 'admin_load') {
        $a = app_require_admin($u);
        $tvs = [];
        foreach ($pdo->query('SELECT id, name, current_mode, custom_url, settings FROM tvs ORDER BY sort_order, id')->fetchAll() as $r) {
            if (!in_array($r['id'], $a['admin_tvs'], true)) continue;
            $r['settings'] = json_decode((string)$r['settings'], true) ?: new stdClass();
            $tvs[] = $r;
        }
        $kiosk = null;
        if ($a['admin_kiosk']) {
            $set = [];
            foreach (APP_KIOSK_FIELDS as $k) $set[$k] = kiosk_setting($pdo, $k, $k === 'idle_timeout_ms' ? '45000' : ($k === 'marquee_items' ? '[]' : ''));
            $kiosk = ['active_mode_id' => kiosk_setting($pdo, 'active_mode_id', 'native'), 'modes' => app_kiosk_modes($pdo), 'settings' => $set];
        }
        $hit = $a['admin_hit'] ? ['songs' => app_hit_songs($pdo), 'schedule' => kiosk_setting($pdo, 'hitparada_schedule', '')] : null;
        respond(['ok' => true, 'tvs' => $tvs, 'tv_modes' => $tvs ? $pdo->query('SELECT id, name, url FROM tv_modes ORDER BY sort_order, id')->fetchAll() : [], 'kiosk' => $kiosk, 'hit' => $hit]);
    }
    if ($op === 'admin_tv_update') {
        $a = app_require_admin($u);
        $id = str_field($d, 'id');
        if (!in_array($id, $a['admin_tvs'], true) || !tv_exists($pdo, $id)) fail('K téhle televizi nemáš oprávnění.', 403);
        $sets = []; $vals = [];
        if (array_key_exists('current_mode', $d)) {
            $mode = str_field($d, 'current_mode');
            if (!in_array($mode, ['standard', 'dod', 'hovorove', 'udrzba', 'custom'], true)) fail('Neplatný režim.');
            $sets[] = '`current_mode` = ?'; $vals[] = $mode;
            if ($mode === 'custom') {
                $url = str_field($d, 'custom_url');
                if (!preg_match('#^https?://\S+$#i', $url) || strlen($url) > 500) fail('Zadej platnou adresu začínající http:// nebo https://.');
                $sets[] = '`custom_url` = ?'; $vals[] = $url;
            }
        }
        if (isset($d['settings_patch']) && is_array($d['settings_patch'])) {
            $p = $d['settings_patch']; $patch = [];
            if (array_key_exists('marqueeText', $p)) {
                $t = trim((string)$p['marqueeText']);
                if (mb_strlen($t) > 2000) fail('Běžící text je příliš dlouhý (max. 2000 znaků).');
                $patch['marqueeText'] = $t;
            }
            if (array_key_exists('nightMode', $p)) {
                if (!in_array($p['nightMode'], ['auto', 'on', 'off'], true)) fail('Neplatný noční režim.');
                $patch['nightMode'] = $p['nightMode'];
            }
            if ($patch) {
                $cur = $pdo->prepare('SELECT settings FROM tvs WHERE id = ?'); $cur->execute([$id]);
                $old = json_decode((string)$cur->fetchColumn(), true);
                $sets[] = '`settings` = ?';
                $vals[] = json_encode(array_merge(is_array($old) ? $old : [], $patch), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        if (!$sets) fail('Nic k úpravě.');
        $vals[] = $id;
        $pdo->prepare('UPDATE tvs SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
        respond(['ok' => true]);
    }
    if ($op === 'admin_kiosk_update') {
        $a = app_require_admin($u);
        if (!$a['admin_kiosk']) fail('Ke kiosku nemáš oprávnění.', 403);
        $out = [];
        if (array_key_exists('active_mode_id', $d)) {
            $m = str_field($d, 'active_mode_id');
            if ($m !== 'native' && !in_array($m, array_column(builtin_modes(), 'id'), true)) {
                $chk = $pdo->prepare('SELECT COUNT(*) FROM modes WHERE id = ?'); $chk->execute([$m]);
                if ((int)$chk->fetchColumn() === 0) fail('Neznámý režim kiosku.');
            }
            $out['active_mode_id'] = $m;
        }
        foreach (['hero_title' => 200, 'hero_text' => 2000, 'hero_address' => 300] as $k => $max) {
            if (!array_key_exists($k, $d)) continue;
            $v = trim((string)$d[$k]);
            if (mb_strlen($v) > $max) fail("Pole $k je příliš dlouhé (max. $max znaků).");
            $out[$k] = $v;
        }
        if (array_key_exists('marquee_items', $d)) {
            $items = is_array($d['marquee_items']) ? $d['marquee_items'] : json_decode((string)$d['marquee_items'], true);
            if (!is_array($items) || count($items) > 50) fail('Běžící pás: nejvýše 50 zpráv.');
            $items = array_values(array_filter(array_map(fn($x) => mb_substr(trim((string)$x), 0, 300), $items), fn($x) => $x !== ''));
            $out['marquee_items'] = json_encode($items, JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('idle_timeout_ms', $d)) {
            $ms = (int)$d['idle_timeout_ms'];
            if ($ms < 10000 || $ms > 600000) fail('Nečinnost musí být 10 až 600 sekund.');
            $out['idle_timeout_ms'] = (string)$ms;
        }
        if (!$out) fail('Nic k úpravě.');
        foreach ($out as $k => $v) kiosk_setting_set($pdo, $k, $v);
        respond(['ok' => true]);
    }
    /* ---- Správce v aplikaci: HitParáda (schvalování písniček, rozpis, nulování srdíček) ---- */
    if ($op === 'admin_hit_songs') { app_require_hit($u); respond(['ok' => true, 'songs' => app_hit_songs($pdo)]); }
    if ($op === 'admin_hit_set_status') {
        app_require_hit($u);
        hit_set_status($pdo, int_field($d, 'id'), (string)($d['status'] ?? ''));
        respond(['ok' => true]);
    }
    if ($op === 'admin_hit_create') { app_require_hit($u); hit_admin_create($pdo, $d); respond(['ok' => true]); }
    if ($op === 'admin_hit_move') { app_require_hit($u); hit_week_move($pdo, int_field($d, 'id'), (string)($d['dir'] ?? '') === 'up' ? 'up' : 'down'); respond(['ok' => true]); }
    if ($op === 'admin_hit_week_close') { app_require_hit($u); respond(['ok' => true, 'moved' => hit_week_close($pdo)]); }
    if ($op === 'admin_hit_update') {
        app_require_hit($u);
        $title = hit_text($d, 'title', 120);
        if ($title === '') fail('Název nesmí být prázdný.');
        $pdo->prepare('UPDATE hit_songs SET title = ?, artist = ? WHERE id = ?')->execute([$title, hit_text($d, 'artist', 120), int_field($d, 'id')]);
        respond(['ok' => true]);
    }
    if ($op === 'admin_hit_delete') {
        app_require_hit($u);
        $id = int_field($d, 'id');
        $pdo->prepare('DELETE FROM hit_votes WHERE song_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM hit_songs WHERE id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    if ($op === 'admin_hit_reset') { app_require_hit($u); hit_reset_votes($pdo); respond(['ok' => true]); }
    if ($op === 'admin_hit_schedule') {
        app_require_hit($u);
        $in = $d['schedule'] ?? [];
        if (!is_array($in)) fail('Neplatný rozpis.');
        $out = [];
        foreach (HIT_DAYS as $k) {
            $out[$k] = [];
            $rowsIn = is_array($in[$k] ?? null) ? array_slice($in[$k], 0, 20) : [];
            foreach ($rowsIn as $r) {
                $t = mb_substr(trim((string)($r['time'] ?? '')), 0, 40); $x = mb_substr(trim((string)($r['text'] ?? '')), 0, 200);
                if ($t !== '' || $x !== '') $out[$k][] = ['time' => $t, 'text' => $x];
            }
        }
        kiosk_setting_set($pdo, 'hitparada_schedule', json_encode($out, JSON_UNESCAPED_UNICODE));
        respond(['ok' => true]);
    }
    if ($op === 'logout') {
        $pdo->prepare('DELETE FROM app_tokens WHERE token_hash = ?')->execute([hash('sha256', (string)$d['token'])]);
        respond(['ok' => true]);
    }
    if ($op === 'delete') {   // právo na výmaz: smaže účet i všechna přihlášená zařízení
        if (!password_verify((string)($d['password'] ?? ''), (string)$u['password_hash'])) fail('Špatné heslo.', 401);
        $pdo->prepare('DELETE FROM app_tokens WHERE user_id = ?')->execute([$u['id']]);
        $pdo->prepare('DELETE FROM app_users WHERE id = ?')->execute([$u['id']]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* Od tohoto místa dál je vše chráněno přihlášením */
require_login();

$perm = current_perms($pdo);
if ($perm['role'] === '') { $_SESSION = []; fail('Účet už neexistuje, přihlaste se znovu.', 401); }
if (in_array($resource, ['users', 'invites', 'diag', 'app_users'], true)) require_super($perm);
/* Explicit audit scope after login; authorization failures roll back. */
if($method==='POST' && (isset(cs_audit_tables()[$resource]) || ($resource==='settings' && $op==='update' && array_keys(input())===['hitparada_schedule']) || $resource==='hitparada_admin')){
    cs_audit_init($pdo);$pdo->beginTransaction();
    $scope=$resource==='settings'?'settings:hitparada_schedule':$resource;
    $before=$scope==='hitparada_admin'?null:($scope==='settings:hitparada_schedule'?cs_audit_setting($pdo,'hitparada_schedule'):cs_audit_rows($pdo,$scope));
    $GLOBALS['cs_audit_context']=[$pdo,$scope,(string)$op,$before];
}
/* Účet jen na HitParádu smí z nastavení číst a měnit pouze rozpis HitParády (settings.hitparada_schedule). */
if ($resource === 'settings' && hit_only($perm)) {
    if ($op === 'list' && $method === 'GET') {
        respond(['hitparada_schedule' => kiosk_setting($pdo, 'hitparada_schedule', '')]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        if (array_diff(array_keys($d), ['hitparada_schedule'])) fail('Nedostatečná oprávnění ke správě kiosku.', 403);
        $v = $d['hitparada_schedule'] ?? '';
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['hitparada_schedule', is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}
if (in_array($resource, ['settings', 'tiles', 'cards', 'contacts', 'teachers', 'modes', 'mode_buttons', 'kiosk_pin', 'flappy_admin'], true) && !can_device($perm, 'kiosk')) {
    fail('Nedostatečná oprávnění ke správě kiosku.', 403);
}
if ($resource === 'hitparada_admin' && !can_hit($perm)) {
    fail('Nedostatečná oprávnění ke správě HitParády.', 403);
}
if (in_array($resource, ['tvs', 'tv_modes', 'news', 'photos'], true) && !can_any_tv($perm)) {
    fail('Nedostatečná oprávnění ke správě televizí.', 403);
}

/* ============================================================
   HITPARÁDA (administrace): schvalování, úprava, mazání, nulování hlasů
   ============================================================ */
if ($resource === 'hitparada_admin') {
    if ($op === 'list' && $method === 'GET') respond(hit_admin_rows($pdo));
    if ($method !== 'POST') fail('Neznámá operace.', 404);
    $d = input();
    if ($op === 'set_status') { hit_set_status($pdo, int_field($d, 'id'), (string)($d['status'] ?? '')); respond(['ok' => true]); }
    if ($op === 'create') { hit_admin_create($pdo, $d); respond(['ok' => true]); }
    if ($op === 'move') { hit_week_move($pdo, int_field($d, 'id'), (string)($d['dir'] ?? '') === 'up' ? 'up' : 'down'); respond(['ok' => true]); }
    if ($op === 'week_close') respond(['ok' => true, 'moved' => hit_week_close($pdo)]);
    if ($op === 'update') {
        $title = hit_text($d, 'title', 120);
        if ($title === '') fail('Název nesmí být prázdný.');
        $pdo->prepare('UPDATE hit_songs SET title = ?, artist = ? WHERE id = ?')->execute([$title, hit_text($d, 'artist', 120), int_field($d, 'id')]);
        respond(['ok' => true]);
    }
    if ($op === 'delete') {
        $id = int_field($d, 'id');
        $pdo->prepare('DELETE FROM hit_votes WHERE song_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM hit_songs WHERE id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    if ($op === 'reset_votes') { hit_reset_votes($pdo); respond(['ok' => true]); }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   FLAPPY ŽEBŘÍČEK (administrace): výpis, přidání, úprava, mazání, nulování
   ============================================================ */
if ($resource === 'flappy_admin') {
    flappy_weekly_reset($pdo);
    if ($op === 'list' && $method === 'GET') {
        $m = (string)($_GET['mode'] ?? '');
        if ($m !== '' && !isset(FLAPPY_MODES[$m])) fail('Neplatný režim.');
        $st = $pdo->prepare('SELECT id, name, score, mode, entity, created_at FROM flappy_scores' . ($m !== '' ? ' WHERE mode = ?' : '')
            . " ORDER BY FIELD(mode, 'easy', 'classic', 'hard'), score DESC, id ASC LIMIT 500");
        $st->execute($m !== '' ? [$m] : []);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['score'] = (int)$r['score']; }
        unset($r);
        $counts = array_fill_keys(array_keys(FLAPPY_MODES), 0);
        foreach ($pdo->query('SELECT mode, COUNT(*) AS n FROM flappy_scores GROUP BY mode')->fetchAll() as $c) $counts[(string)$c['mode']] = (int)$c['n'];
        respond(['rows' => $rows, 'counts' => $counts]);
    }
    if ($op === 'char_list' && $method === 'GET') {
        flappy_chars_ensure($pdo);
        $rows = $pdo->query('SELECT id, name, `scale`, LENGTH(img) AS size, UNIX_TIMESTAMP(COALESCE(updated_at, created_at)) AS v FROM flappy_chars ORDER BY sort_order ASC, id ASC')->fetchAll();
        $out = [];
        foreach ($rows as $r) $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'scale' => (float)$r['scale'], 'size' => (int)$r['size'], 'v' => (int)$r['v']];
        respond(['chars' => $out, 'max' => FLAPPY_CHARS_MAX]);
    }
    if ($method !== 'POST') fail('Neznámá operace.', 404);
    $d = input();
    if ($op === 'char_create') {
        flappy_chars_ensure($pdo);
        $name = flappy_char_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Napiš jméno postavy.');
        flappy_char_img_check((string)($d['img'] ?? ''));
        if ((int)$pdo->query('SELECT COUNT(*) FROM flappy_chars')->fetchColumn() >= FLAPPY_CHARS_MAX) fail('Je dosažen maximální počet postav (' . FLAPPY_CHARS_MAX . ').');
        $mx = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM flappy_chars')->fetchColumn();
        $pdo->prepare('INSERT INTO flappy_chars (name, img, sort_order, `scale`) VALUES (?,?,?,?)')->execute([$name, (string)$d['img'], $mx + 1, flappy_char_scale($d['scale'] ?? null)]);
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    if ($op === 'char_update') {
        flappy_chars_ensure($pdo);
        $id = int_field($d, 'id');
        $name = flappy_char_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Jméno nesmí být prázdné.');
        $sets = ['name = ?']; $args = [$name];
        if (isset($d['img']) && $d['img'] !== '') {
            flappy_char_img_check((string)$d['img']);
            $sets[] = 'img = ?'; $args[] = (string)$d['img'];
            $sets[] = 'updated_at = NOW()';          // změní se &v= v adrese obrázku, takže se ve hře načte nový
        }
        if (isset($d['scale']) && is_numeric($d['scale'])) { $sets[] = '`scale` = ?'; $args[] = flappy_char_scale($d['scale']); }
        $args[] = $id;
        $pdo->prepare('UPDATE flappy_chars SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
        respond(['ok' => true]);
    }
    if ($op === 'char_move') {
        flappy_chars_ensure($pdo);
        $id = int_field($d, 'id'); $dir = ((string)($d['dir'] ?? '')) === 'up' ? -1 : 1;
        $ids = array_map('intval', $pdo->query('SELECT id FROM flappy_chars ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_COLUMN));
        $i = array_search($id, $ids, true);
        if ($i === false) fail('Postava nenalezena.', 404);
        $j = $i + $dir;
        if ($j >= 0 && $j < count($ids)) { $tmp = $ids[$i]; $ids[$i] = $ids[$j]; $ids[$j] = $tmp; }
        $up = $pdo->prepare('UPDATE flappy_chars SET sort_order = ? WHERE id = ?');
        foreach ($ids as $n => $cid) $up->execute([$n + 1, $cid]);
        respond(['ok' => true]);
    }
    if ($op === 'char_delete') {
        flappy_chars_ensure($pdo);
        $pdo->prepare('DELETE FROM flappy_chars WHERE id = ?')->execute([int_field($d, 'id')]);
        respond(['ok' => true]);
    }
    if ($op === 'create') {
        $mode = (string)($d['mode'] ?? '');
        if (!isset(FLAPPY_MODES[$mode])) fail('Neplatný režim.');
        $name = flappy_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Jméno nesmí být prázdné.');
        $score = int_field($d, 'score');
        if ($score < 1 || $score > FLAPPY_MAX_SCORE) fail('Skóre musí být 1 až ' . FLAPPY_MAX_SCORE . '.');
        $pdo->prepare('INSERT INTO flappy_scores (name, score, mode, entity, token_hash, ip_hash) VALUES (?,?,?,?,?,?)')
            ->execute([$name, $score, $mode, '', hash('sha256', 'admin|' . bin2hex(random_bytes(12))), '']);
        respond(['ok' => true]);
    }
    if ($op === 'update') {
        $name = flappy_name((string)($d['name'] ?? ''));
        if ($name === '') fail('Jméno nesmí být prázdné.');
        $score = int_field($d, 'score');
        if ($score < 1 || $score > FLAPPY_MAX_SCORE) fail('Skóre musí být 1 až ' . FLAPPY_MAX_SCORE . '.');
        $pdo->prepare('UPDATE flappy_scores SET name = ?, score = ? WHERE id = ?')->execute([$name, $score, int_field($d, 'id')]);
        respond(['ok' => true]);
    }
    if ($op === 'delete') {
        $pdo->prepare('DELETE FROM flappy_scores WHERE id = ?')->execute([int_field($d, 'id')]);
        respond(['ok' => true]);
    }
    if ($op === 'reset') {
        $m = (string)($d['mode'] ?? 'all');
        if ($m === 'all') { $pdo->exec('DELETE FROM flappy_scores'); respond(['ok' => true]); }
        if (!isset(FLAPPY_MODES[$m])) fail('Neplatný režim.');
        $pdo->prepare('DELETE FROM flappy_scores WHERE mode = ?')->execute([$m]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   DIAGNOSTIKA (stav databáze, oprava schématu)
   ============================================================ */
/* Uživatelé aplikace a přidělení admin účtu (jen superadmin) */
if ($resource === 'app_users') {
    if ($op === 'list' && $method === 'GET') {
        $out = [];
        foreach ($pdo->query('SELECT id, nick, created_at, is_admin, admin_tvs, admin_kiosk FROM app_users ORDER BY nick')->fetchAll() as $r) {
            $out[] = ['id' => (int)$r['id'], 'nick' => $r['nick'], 'created_at' => $r['created_at'],
                      'is_admin' => (int)$r['is_admin'] === 1, 'admin_tvs' => array_values(array_filter(explode(',', (string)$r['admin_tvs']))), 'admin_kiosk' => (int)$r['admin_kiosk'] === 1];
        }
        respond($out);
    }
    if ($op === 'set_admin' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        $chk = $pdo->prepare('SELECT COUNT(*) FROM app_users WHERE id = ?'); $chk->execute([$id]);
        if (!$id || (int)$chk->fetchColumn() === 0) fail('Uživatel aplikace neexistuje.', 404);
        $on = !empty($d['is_admin']);
        $valid = array_column($pdo->query('SELECT id FROM tvs')->fetchAll(), 'id');
        $valid[] = 'hitparada';
        $tvs = (isset($d['tvs']) && is_array($d['tvs'])) ? array_values(array_intersect(array_unique(array_map('strval', $d['tvs'])), $valid)) : [];
        $kiosk = !empty($d['kiosk']);
        if ($on && !$tvs && !$kiosk) fail('Vyber alespoň jednu televizi nebo kiosk.');
        if (!$on) { $tvs = []; $kiosk = false; }
        $pdo->prepare('UPDATE app_users SET is_admin = ?, admin_tvs = ?, admin_kiosk = ? WHERE id = ?')->execute([$on ? 1 : 0, implode(',', $tvs), $kiosk ? 1 : 0, $id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'diag') {
    $status = function () use ($pdo) {
        $ext = [];
        foreach (['pdo_mysql', 'curl', 'mbstring', 'json', 'openssl'] as $e) $ext[$e] = extension_loaded($e);
        return ['php' => PHP_VERSION, 'extensions' => $ext, 'tables' => db_schema_status($pdo), 'time' => date('c')];
    };
    if ($op === 'status') respond($status());
    if ($op === 'repair' && $method === 'POST') {
        $report = db_ensure_schema($pdo, true);
        respond(['report' => $report] + $status());
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   PIN KIOSKU (správa z admin.html)
   ============================================================ */
if ($resource === 'kiosk_pin') {
    if ($op === 'status') {
        respond(['has_pin' => kiosk_setting($pdo, 'kiosk_pin_hash') !== '']);
    }
    if ($op === 'set' && $method === 'POST') {
        $d = input();
        $pin = (string)($d['pin'] ?? '');
        if (!preg_match('/^[0-9]{4,8}$/', $pin)) fail('PIN musí mít 4 až 8 číslic.');
        kiosk_setting_set($pdo, 'kiosk_pin_hash', password_hash($pin, PASSWORD_DEFAULT));
        kiosk_setting_set($pdo, 'kiosk_pin_fails', '0');
        kiosk_setting_set($pdo, 'kiosk_pin_locked_until', '0');
        respond(['ok' => true]);
    }
    if ($op === 'clear' && $method === 'POST') {
        kiosk_setting_set($pdo, 'kiosk_pin_hash', '');
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   ADMIN KÓDY
   ============================================================ */
if ($resource === 'invites') {
    if ($op === 'list') respond($pdo->query("SELECT id, label, email, role, devices, created_at, expires_at FROM invites WHERE used_at IS NULL AND expires_at > NOW() ORDER BY id DESC")->fetchAll());
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $hours = max(1, min(720, int_field($d, 'hours', 72)));
        $email = mb_strtolower(str_field($d, 'email'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Zadejte platný e-mail.');
        /* bez pole role (starší administrace) zůstává původní chování: účet se založí jako superadmin */
        $role = array_key_exists('role', $d) ? user_role_field($d) : 'superadmin';
        $devices = $role === 'superadmin' ? [] : valid_devices($pdo, $d['devices'] ?? []);
        $token = bin2hex(random_bytes(24));
        $pdo->prepare('INSERT INTO invites (token_hash, label, email, role, devices, expires_at) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR))')
            ->execute([hash('sha256', $token), str_field($d, 'label'), $email, $role, implode(',', $devices), $hours]);
        $res = ['ok' => true, 'token' => $token, 'link' => invite_link($token), 'sent' => false];
        if ($email !== '') {
            $err = '';
            $res['sent'] = mail_send_invite($email, $res['link'], str_field($d, 'label'), date('j. n. Y H:i', time() + $hours * 3600), $err);
            if (!$res['sent']) { $res['mail_error'] = $err; error_log('[cichnovainfo api] invite mail: ' . $err); }
        }
        respond($res);
    }
    /* Znovu odeslat: stará pozvánka se zneplatní novým tokenem (původní odkaz přestane fungovat). */
    if ($op === 'resend' && $method === 'POST') {
        $d = input();
        $st = $pdo->prepare('SELECT id, label, email FROM invites WHERE id = ? AND used_at IS NULL');
        $st->execute([int_field($d, 'id')]);
        $inv = $st->fetch();
        if (!$inv) fail('Pozvánka neexistuje nebo už byla použita.', 404);
        if ($inv['email'] === '') fail('Pozvánka nemá e-mail, použijte odkaz.');
        $hours = max(1, min(720, int_field($d, 'hours', 72)));
        $token = bin2hex(random_bytes(24));
        $pdo->prepare('UPDATE invites SET token_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR) WHERE id = ?')->execute([hash('sha256', $token), $hours, $inv['id']]);
        $err = '';
        $ok = mail_send_invite((string)$inv['email'], invite_link($token), (string)$inv['label'], date('j. n. Y H:i', time() + $hours * 3600), $err);
        respond(['ok' => true, 'sent' => $ok, 'link' => invite_link($token), 'mail_error' => $ok ? '' : $err]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $pdo->prepare('DELETE FROM invites WHERE id = ?')->execute([int_field(input(), 'id')]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'users') {
    if ($op === 'list' && $method === 'GET') {
        $rows = $pdo->query("SELECT id, email, label, role, created_at, last_used_at, (pin_hash <> '') AS has_pin FROM admin_users ORDER BY id")->fetchAll();
        $map = [];
        foreach ($pdo->query('SELECT user_id, device_id FROM user_devices')->fetchAll() as $ud) $map[(int)$ud['user_id']][] = $ud['device_id'];
        $avs = [];
        foreach ($pdo->query('SELECT id, avatar FROM admin_users')->fetchAll() as $ar) $avs[(int)$ar['id']] = (string)$ar['avatar'];
        foreach ($rows as &$u) { $u['developer']=cs_developer($pdo,(int)$u['id']); if($u['role']==='superadmin_developer')$u['role']='superadmin'; $u['devices'] = $map[(int)$u['id']] ?? []; $u['avatar'] = avatar_url((int)$u['id'], $avs[(int)$u['id']] ?? ''); }
        unset($u);
        respond($rows);
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $email = mb_strtolower(str_field($d, 'email'));
        $password = (string)($d['password'] ?? '');
        $label = str_field($d, 'label', 'Bez popisku');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Zadejte platný e-mail.');
        if (strlen($password) < 8) fail('Heslo musí mít alespoň 8 znaků.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare('INSERT INTO admin_users (email, password_hash, label, role) VALUES (?, ?, ?, ?)');
            $newRole=user_role_field($d);
            if(($d['role']??'')==='superadmin_developer')fail('Developer je vyhrazen pouze účtu matous@papousek.dev.',403);
            $stmt->execute([$email, $hash, $label, $newRole]);
        } catch (PDOException $e) {
            fail('Tento e-mail už je zaregistrovaný.');
        }
        $newId = (int)$pdo->lastInsertId();
        set_user_devices($pdo, $newId, $d['devices'] ?? []);
        respond(['ok' => true, 'id' => $newId]);
    }
    if ($op === 'update_access' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        if (!$id) fail('Chybí id.');
        $role = user_role_field($d);
        $main=is_main_admin($pdo)&&cs_developer($pdo);
        if(($d['role']??'')==='superadmin_developer')fail('Developer je vyhrazen pouze účtu matous@papousek.dev.',403);
        if(cs_developer($pdo,$id))fail('Tento vývojářský účet nelze touto cestou změnit.',403);
        if (!cs_super_role($role)) {
            $left = $pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role IN ('superadmin','superadmin_developer') AND id <> ?");
            $left->execute([$id]);
            if ((int)$left->fetchColumn() === 0) fail('Musí zůstat alespoň jeden superadmin.');
        }
        $pdo->prepare('UPDATE admin_users SET role = ? WHERE id = ?')->execute([$role, $id]);
        set_user_devices($pdo, $id, $d['devices'] ?? []);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        if(cs_developer($pdo,$id))fail('Tento vývojářský účet nelze smazat.',403);
        // nesmí smazat posledního zbývajícího uživatele (aby se admin nezamkl ven)
        $countStmt = $pdo->query('SELECT COUNT(*) c FROM admin_users');
        $count = (int)$countStmt->fetch()['c'];
        if ($count <= 1) fail('Nelze smazat poslední zbývající účet.');
        $stmt = $pdo->prepare('DELETE FROM admin_users WHERE id = ?');
        $stmt->execute([$id]);
        $pdo->prepare('DELETE FROM user_devices WHERE user_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM trusted_devices WHERE user_id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   NASTAVENÍ (klíč -> hodnota)
   ============================================================ */
if ($resource === 'settings') {
    if ($op === 'list' && $method === 'GET') {
        $rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
        $out = [];
        foreach ($rows as $r) $out[$r['key']] = $r['value'];
        respond(strip_private_settings($out));
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        foreach(array_keys($d) as $key)if(!preg_match('/^[a-zA-Z0-9_-]+$/D',(string)$key)||strtolower((string)$key)==='cs_central_maintenance')fail('Tento klíč nelze měnit přes obecné nastavení.',403);
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($d as $key => $value) {
            $stmt->execute([(string)$key, is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE)]);
        }
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   GENERICKÝ CRUD POMOCNÍK pro jednoduché tabulky
   ============================================================ */
function simple_crud(PDO $pdo, string $table, array $fields, string $op, string $method): void {
    if ($op === 'list' && $method === 'GET') {
        respond($pdo->query("SELECT * FROM `$table` ORDER BY sort_order, id")->fetchAll());
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $cols = []; $vals = []; $ph = [];
        foreach ($fields as $f => $type) {
            $cols[] = $f;
            $ph[] = '?';
            $vals[] = $type === 'int' ? int_field($d, $f) : str_field($d, $f);
        }
        $sql = "INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES (" . implode(',', $ph) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($vals);
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        if (!$id) fail('Chybí id.');
        $sets = []; $vals = [];
        foreach ($fields as $f => $type) {
            if (!array_key_exists($f, $d)) continue;
            $sets[] = "`$f` = ?";
            $vals[] = $type === 'int' ? int_field($d, $f) : str_field($d, $f);
        }
        if (!$sets) fail('Nic k úpravě.');
        $vals[] = $id;
        $sql = "UPDATE `$table` SET " . implode(',', $sets) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($vals);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        $stmt = $pdo->prepare("DELETE FROM `$table` WHERE id = ?");
        $stmt->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'tiles') {
    simple_crud($pdo, 'tiles', [
        'icon' => 'str', 'title' => 'str', 'description' => 'str',
        'screen' => 'str', 'iframe_url' => 'str', 'content' => 'str', 'is_soon' => 'int', 'sort_order' => 'int',
    ], $op, $method);
}

if ($resource === 'cards') {
    $cardFields = [
        'section' => 'str', 'tag' => 'str', 'title' => 'str',
        'description' => 'str', 'detail' => 'str', 'sort_order' => 'int',
    ];
    if (ensure_cards_url($pdo)) $cardFields['url'] = 'str';
    simple_crud($pdo, 'cards', $cardFields, $op, $method);
}

if ($resource === 'contacts') {
    simple_crud($pdo, 'contacts', [
        'icon' => 'str', 'label' => 'str', 'value' => 'str', 'sort_order' => 'int',
    ], $op, $method);
}

if ($resource === 'teachers') {
    simple_crud($pdo, 'teachers', [
        'name' => 'str', 'url' => 'str', 'sort_order' => 'int',
        'role' => 'str', 'kabinet' => 'str', 'phone' => 'str', 'email' => 'str', 'subjects' => 'str',
    ], $op, $method);
}

/* ============================================================
   REŽIMY + JEJICH TLAČÍTKA
   ============================================================ */
if ($resource === 'modes') {
    if ($op === 'list' && $method === 'GET') {
        $modes = $pdo->query('SELECT * FROM modes ORDER BY sort_order, id')->fetchAll();
        foreach ($modes as &$m) {
            $stmt = $pdo->prepare('SELECT * FROM mode_buttons WHERE mode_id = ? ORDER BY sort_order, id');
            $stmt->execute([$m['id']]);
            $m['buttons'] = $stmt->fetchAll();
        }
        respond($modes);
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $name = str_field($d, 'name');
        $url = str_field($d, 'url');
        if (!$name || !$url) fail('Vyplňte název i URL.');
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        $id = 'm' . bin2hex(random_bytes(6));
        $stmt = $pdo->prepare('INSERT INTO modes (id, name, url, sort_order) VALUES (?, ?, ?, 0)');
        $stmt->execute([$id, $name, $url]);
        respond(['ok' => true, 'id' => $id]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $id = str_field($d, 'id');
        if (!$id) fail('Chybí id.');
        $sets = []; $vals = [];
        if (array_key_exists('name', $d)) { $sets[] = 'name = ?'; $vals[] = str_field($d, 'name'); }
        if (array_key_exists('url', $d)) {
            $url = str_field($d, 'url');
            if ($url && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            $sets[] = 'url = ?'; $vals[] = $url;
        }
        if (array_key_exists('sort_order', $d)) { $sets[] = 'sort_order = ?'; $vals[] = int_field($d, 'sort_order'); }
        if (!$sets) fail('Nic k úpravě.');
        $vals[] = $id;
        $stmt = $pdo->prepare('UPDATE modes SET ' . implode(',', $sets) . ' WHERE id = ?');
        $stmt->execute($vals);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $d = input();
        $id = str_field($d, 'id');
        $stmt = $pdo->prepare('DELETE FROM modes WHERE id = ?');
        $stmt->execute([$id]);
        // pokud byl smazaný režim aktivní, přepni zpět na nativní
        $active = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'active_mode_id'");
        $active->execute();
        $row = $active->fetch();
        if ($row && $row['value'] === $id) {
            $upd = $pdo->prepare("UPDATE settings SET `value` = 'native' WHERE `key` = 'active_mode_id'");
            $upd->execute();
        }
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'mode_buttons') {
    if ($op === 'list' && $method === 'GET') {
        $modeId = $_GET['mode_id'] ?? '';
        $stmt = $pdo->prepare('SELECT * FROM mode_buttons WHERE mode_id = ? ORDER BY sort_order, id');
        $stmt->execute([$modeId]);
        respond($stmt->fetchAll());
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $modeId = str_field($d, 'mode_id');
        $name = str_field($d, 'name');
        $url = str_field($d, 'url');
        if (!$modeId || !$name || !$url) fail('Vyplňte všechna pole.');
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        $id = 'b' . bin2hex(random_bytes(6));
        $stmt = $pdo->prepare('INSERT INTO mode_buttons (id, mode_id, name, url, sort_order) VALUES (?, ?, ?, ?, 0)');
        $stmt->execute([$id, $modeId, $name, $url]);
        respond(['ok' => true, 'id' => $id]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $id = str_field($d, 'id');
        if (!$id) fail('Chybí id.');
        $sets = []; $vals = [];
        if (array_key_exists('name', $d)) { $sets[] = 'name = ?'; $vals[] = str_field($d, 'name'); }
        if (array_key_exists('url', $d)) {
            $url = str_field($d, 'url');
            if ($url && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            $sets[] = 'url = ?'; $vals[] = $url;
        }
        if (array_key_exists('sort_order', $d)) { $sets[] = 'sort_order = ?'; $vals[] = int_field($d, 'sort_order'); }
        if (!$sets) fail('Nic k úpravě.');
        $vals[] = $id;
        $pdo->prepare('UPDATE mode_buttons SET ' . implode(',', $sets) . ' WHERE id = ?')->execute($vals);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $d = input();
        $id = str_field($d, 'id');
        $stmt = $pdo->prepare('DELETE FROM mode_buttons WHERE id = ?');
        $stmt->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   TELEVIZE (cichnovabrno): seznam, režim, vlastní URL, nastavení (marquee, meme, ...)
   ============================================================ */
function tv_exists(PDO $pdo, string $id): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM tvs WHERE id = ?');
    $s->execute([$id]);
    return (int)$s->fetchColumn() > 0;
}

if ($resource === 'tvs') {
    if ($op === 'list' && $method === 'GET') {
        $out = [];
        foreach ($pdo->query('SELECT id, name, current_mode, custom_url, settings, sort_order FROM tvs ORDER BY sort_order, id')->fetchAll() as $r) {
            if (!can_device($perm, $r['id'])) continue;
            $r['settings'] = json_decode((string)$r['settings'], true) ?: new stdClass();
            $out[] = $r;
        }
        respond($out);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $ids = (isset($d['ids']) && is_array($d['ids'])) ? array_map('strval', $d['ids']) : [str_field($d, 'id')];
        if (!$ids || $ids === ['']) fail('Chybí televize.');
        foreach ($ids as $id) {
            if (!tv_exists($pdo, $id)) fail('Neznámá televize: ' . $id, 404);
            if (!can_device($perm, $id)) fail('Nedostatečná oprávnění k televizi ' . $id . '.', 403);
        }
        foreach ($ids as $id) {
            $sets = []; $vals = [];
            if (array_key_exists('current_mode', $d)) { $sets[] = '`current_mode` = ?'; $vals[] = mb_substr(str_field($d, 'current_mode'), 0, 32); }
            if (array_key_exists('custom_url', $d))   { $sets[] = '`custom_url` = ?';   $vals[] = str_field($d, 'custom_url'); }
            if (isset($d['settings']) && is_array($d['settings'])) {
                foreach(['nightMode','weekendMode'] as $m)if(isset($d['settings'][$m])&&!in_array($d['settings'][$m],['auto','on','off'],true))fail('Neplatný režim.');
                foreach(['nightStart','nightEnd'] as $m)if(isset($d['settings'][$m])&&filter_var($d['settings'][$m],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>23]])===false)fail('Čas musí být 0–23.');
                $cur = $pdo->prepare('SELECT settings FROM tvs WHERE id = ?');
                $cur->execute([$id]);
                $old = json_decode((string)$cur->fetchColumn(), true);
                $merged = array_merge(is_array($old) ? $old : [], $d['settings']);
                $sets[] = '`settings` = ?';
                $vals[] = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (array_key_exists('name', $d) && $perm['super']) { $sets[] = '`name` = ?'; $vals[] = str_field($d, 'name'); }
            if (!$sets) fail('Nic k úpravě.');
            $vals[] = $id;
            $pdo->prepare('UPDATE tvs SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
        }
        respond(['ok' => true]);
    }
    if ($op === 'create' && $method === 'POST') {
        require_super($perm);
        $d = input();
        $id = str_field($d, 'id');
        if (!preg_match('/^[a-z0-9_-]{2,32}$/', $id) || $id === 'kiosk') fail('ID televize: 2–32 znaků a-z, 0-9, _ nebo -.');
        if (tv_exists($pdo, $id)) fail('Televize s tímto ID už existuje.');
        $pdo->prepare('INSERT INTO tvs (id, name, sort_order) VALUES (?, ?, ?)')->execute([$id, str_field($d, 'name', $id), int_field($d, 'sort_order', 99)]);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        require_super($perm);
        $id = str_field(input(), 'id');
        $pdo->prepare('DELETE FROM tvs WHERE id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM user_devices WHERE device_id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* Vlastní režimy televizí (jméno + URL, které se pak zobrazí přes celou obrazovku) */
if ($resource === 'tv_modes') {
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $name = str_field($d, 'name'); $url = str_field($d, 'url');
        if ($name === '' || $url === '') fail('Vyplňte název i URL.');
        $pdo->prepare('INSERT INTO tv_modes (name, url, created_by) VALUES (?, ?, ?)')
            ->execute([$name, $url, (string)($_SESSION['admin_label'] ?? '')]);
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    simple_crud($pdo, 'tv_modes', ['name' => 'str', 'url' => 'str', 'sort_order' => 'int'], $op, $method);
}

/* ============================================================
   NOVINKY TELEVIZÍ (tv_ids prázdné = všechny televize, jinak čárkami oddělená ID)
   ============================================================ */
function news_tv_ids(PDO $pdo, array $d, array $perm): string {
    $ids = (isset($d['tv_ids']) && is_array($d['tv_ids'])) ? array_map('strval', $d['tv_ids']) : [];
    $valid = array_column($pdo->query('SELECT id FROM tvs')->fetchAll(), 'id');
    $ids = array_values(array_intersect($ids, $valid));
    if (!$perm['super']) {
        // omezený admin smí zadat jen své televize; prázdný výběr = všechny jeho
        $ids = $ids ? array_values(array_intersect($ids, $perm['devices'])) : array_values(array_intersect($valid, $perm['devices']));
        if (!$ids) fail('Nemáte přístup k žádné televizi.', 403);
    }
    return implode(',', $ids);
}

function cs_news_write_guard(PDO $pdo,int $id,array $perm): void {
    $q=$pdo->prepare('SELECT tv_ids FROM news WHERE id=?');$q->execute([$id]);$v=$q->fetchColumn();if($v===false)fail('Novinka nenalezena.',404);
    if(!$perm['super']&&($v===''||array_diff(explode(',',(string)$v),$perm['devices'])))fail('Novinku může měnit pouze správce všech cílových televizí.',403);
}
if ($resource === 'news') {
    if ($op === 'list' && $method === 'GET') {
        $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));
        $rows = $pdo->query('SELECT id, title, body, image, type, tv_ids, UNIX_TIMESTAMP(created_at) AS ts FROM news ORDER BY created_at DESC, id DESC LIMIT ' . $limit)->fetchAll();
        if (!$perm['super']) {
            $rows = array_values(array_filter($rows, function ($r) use ($perm) {
                if ($r['tv_ids'] === '') return true;
                return (bool)array_intersect(explode(',', $r['tv_ids']), $perm['devices']);
            }));
        }
        respond($rows);
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $title = str_field($d, 'title'); $body = (string)($d['body'] ?? '');
        if ($title === '' || trim($body) === '') fail('Vyplňte nadpis a text.');
        // volitelné 'ts' (unix čas) slouží k importu starých novinek se zachovaným datem
        $pdo->prepare('INSERT INTO news (title, body, image, type, tv_ids, created_at) VALUES (?, ?, ?, ?, ?, COALESCE(FROM_UNIXTIME(NULLIF(?, 0)), NOW()))')
            ->execute([$title, $body, str_field($d, 'image'), str_field($d, 'type'), news_tv_ids($pdo, $d, $perm), $perm['super'] ? int_field($d, 'ts') : 0]);
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        if (!$id) fail('Chybí id.');
        cs_news_write_guard($pdo,$id,$perm); if(str_field($d,'title')===''||trim((string)($d['body']??''))==='')fail('Vyplňte nadpis a text.');
        $pdo->prepare('UPDATE news SET title = ?, body = ?, image = ?, type = ?, tv_ids = ? WHERE id = ?')
            ->execute([str_field($d, 'title'), (string)($d['body'] ?? ''), str_field($d, 'image'), str_field($d, 'type'), news_tv_ids($pdo, $d, $perm), $id]);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $id=int_field(input(),'id');cs_news_write_guard($pdo,$id,$perm);$pdo->prepare('DELETE FROM news WHERE id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   FOTOGALERIE (alba jsou jen hodnota sloupce album; prázdné album drží zástupný řádek)
   ============================================================ */
if ($resource === 'photos') {
    if($op==='update' && $method==='POST'){
        $d=input();$id=int_field($d,'id');$album=str_field($d,'album');$url=str_field($d,'url');$desc=str_field($d,'desc');
        if(!$id||$album===''||$url===''||$desc==='__album_placeholder__')fail('Vyplňte album a URL.');
        if(!preg_match('~^(https?://|/(?!/))~i',$url))fail('Neplatná URL.');
        $pdo->prepare("UPDATE photos SET album=?,url=?,`desc`=? WHERE id=? AND `desc` <> '__album_placeholder__'")->execute([$album,$url,$desc,$id]);respond(['ok'=>true]);
    }
    if ($op === 'list' && $method === 'GET') {
        respond($pdo->query('SELECT id, album, url, `desc`, UNIX_TIMESTAMP(created_at) AS ts FROM photos ORDER BY created_at DESC, id DESC')->fetchAll());
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $album = str_field($d, 'album'); $url = str_field($d, 'url');
        if ($album === '' || $url === '') fail('Vyplňte album i URL obrázku.');
        if(!preg_match('~^(https?://|/(?!/))~i',$url)||preg_match('/[<>"\x00-\x1F]/',$url))fail('Neplatná URL.');
        $pdo->prepare('INSERT INTO photos (album, url, `desc`, created_at) VALUES (?, ?, ?, COALESCE(FROM_UNIXTIME(NULLIF(?, 0)), NOW()))')
            ->execute([$album, $url, str_field($d, 'desc'), $perm['super'] ? int_field($d, 'ts') : 0]);
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    if ($op === 'album_create' && $method === 'POST') {
        $name = str_field(input(), 'name');
        if ($name === '') fail('Zadejte název alba.');
        $chk = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE album = ?');
        $chk->execute([$name]);
        if ((int)$chk->fetchColumn() > 0) fail('Album s tímto názvem už existuje.');
        $pdo->prepare("INSERT INTO photos (album, url, `desc`) VALUES (?, '', '__album_placeholder__')")->execute([$name]);
        respond(['ok' => true]);
    }
    if ($op === 'album_rename' && $method === 'POST') {
        $d=input();$old=str_field($d,'album');$name=str_field($d,'name');
        if($old===''||$name===''||mb_strlen($name,'UTF-8')>255)fail('Zadejte platný název alba.');
        $q=$pdo->prepare('SELECT COUNT(*) FROM photos WHERE album=?');$q->execute([$old]);if(!(int)$q->fetchColumn())fail('Album neexistuje.',404);
        if($old!==$name){$q->execute([$name]);if((int)$q->fetchColumn())fail('Album s tímto názvem již existuje.',409);}
        $pdo->prepare('UPDATE photos SET album=? WHERE album=?')->execute([$name,$old]);respond(['ok'=>true]);
    }
    if ($op === 'album_delete' && $method === 'POST') {
        $pdo->prepare('DELETE FROM photos WHERE album = ?')->execute([str_field(input(), 'album')]);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $pdo->prepare('DELETE FROM photos WHERE id = ?')->execute([int_field(input(), 'id')]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}


/* ============================================================
   PROFIL (jméno, profilovka, heslo). Hlavní správce smí upravit profil kohokoli.
   ============================================================ */
if ($resource === 'profile') {
    $uid = (int)($_SESSION['admin_user_id'] ?? 0);
    $main = is_main_admin($pdo);
    $target = $uid;
    $reqId = (int)($_GET['id'] ?? 0);
    if ($method === 'POST') { $reqId = int_field(input(), 'id'); }
    if ($reqId > 0 && $reqId !== $uid) {
        if (!$main) fail('Cizí profil smí upravit jen hlavní správce.', 403);
        $target = $reqId;
    }
    if ($op === 'avatar' && $method === 'GET') {
        $st = $pdo->prepare('SELECT avatar FROM admin_users WHERE id = ?');
        $st->execute([$reqId > 0 ? $reqId : $uid]);
        $av = (string)$st->fetchColumn();
        if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', $av, $m)) { http_response_code(404); header('Content-Type: text/plain'); echo 'bez profilovky'; exit; }
        header('Content-Type: ' . $m[1]);
        header('Cache-Control: private, max-age=604800');
        echo base64_decode($m[2]);
        exit;
    }
    if ($op === 'get' && $method === 'GET') {
        $st = $pdo->prepare('SELECT id, email, label, role, avatar, last_used_at, created_at FROM admin_users WHERE id = ?');
        $st->execute([$target]);
        $r = $st->fetch();
        if (!$r) fail('Účet neexistuje.', 404);
        respond(['id' => (int)$r['id'], 'email' => (string)$r['email'], 'label' => (string)$r['label'], 'role' => (string)$r['role'],
                 'avatar' => avatar_url((int)$r['id'], $r['avatar']), 'last_used_at' => $r['last_used_at'], 'created_at' => $r['created_at'],
                 'self' => $target === $uid, 'main' => $main]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $set = []; $val = [];
        if (array_key_exists('label', $d)) {
            $label = mb_substr(trim(str_field($d, 'label')), 0, 80);
            if ($label === '') fail('Jméno nesmí být prázdné.');
            $set[] = 'label = ?'; $val[] = $label;
        }
        if (array_key_exists('avatar', $d)) {
            $av = (string)$d['avatar'];
            if ($av !== '') {
                if (strlen($av) > 400000 || !preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $av)) fail('Profilovka musí být obrázek JPEG, PNG nebo WebP do cca 250 kB.');
            }
            $set[] = 'avatar = ?'; $val[] = $av;
        }
        if (!$set) fail('Není co uložit.');
        $val[] = $target;
        $pdo->prepare('UPDATE admin_users SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($val);
        if ($target === $uid && array_key_exists('label', $d)) $_SESSION['admin_label'] = mb_substr(trim(str_field($d, 'label')), 0, 80);
        respond(['ok' => true]);
    }
    if ($op === 'password' && $method === 'POST') {
        $d = input();
        $st = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = ?');
        $st->execute([$uid]);
        $hash = (string)$st->fetchColumn();
        if (!password_verify((string)($d['current'] ?? ''), $hash)) fail('Současné heslo není správně.', 401);
        $new = (string)($d['new'] ?? '');
        if (strlen($new) < 8) fail('Nové heslo musí mít alespoň 8 znaků.');
        $pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

/* ============================================================
   OZNÁMENÍ mezi správci (zvonek v administraci). Každý přihlášený může psát; u zprávy je vidět, kdo ji poslal.
   to_user = 0 -> všem, jinak konkrétnímu správci. Smazat smí autor nebo hlavní správce.
   ============================================================ */
if ($resource === 'notifs') {
    $uid = (int)($_SESSION['admin_user_id'] ?? 0);
    $main = is_main_admin($pdo);
    $me = $pdo->prepare('SELECT label, email, notif_seen FROM admin_users WHERE id = ?');
    $me->execute([$uid]);
    $meRow = $me->fetch() ?: ['label' => '', 'email' => '', 'notif_seen' => 0];
    $meName = trim((string)$meRow['label']) !== '' ? trim((string)$meRow['label']) : (string)$meRow['email'];
    $seen = (int)$meRow['notif_seen'];

    if ($op === 'list' && $method === 'GET') {
        $st = $pdo->prepare("SELECT n.id, n.user_id, n.author, n.kind, n.title, n.body, n.to_user, UNIX_TIMESTAMP(n.created_at) AS ts,
                                    u.label AS ulabel, u.email AS uemail, u.avatar AS uavatar, t.label AS tlabel, t.email AS temail
                             FROM admin_notifs n LEFT JOIN admin_users u ON u.id = n.user_id LEFT JOIN admin_users t ON t.id = n.to_user
                             WHERE n.to_user = 0 OR n.to_user = ? OR n.user_id = ? ORDER BY n.id DESC LIMIT 60");
        $st->execute([$uid, $uid]);
        $items = []; $unread = 0;
        foreach ($st->fetchAll() as $r) {
            $mine = (int)$r['user_id'] === $uid;
            $isNew = !$mine && (int)$r['id'] > $seen;
            if ($isNew) $unread++;
            $from = trim((string)$r['ulabel']) !== '' ? trim((string)$r['ulabel']) : ((string)$r['uemail'] !== '' ? (string)$r['uemail'] : (string)$r['author']);
            $to = (int)$r['to_user'] === 0 ? '' : (trim((string)$r['tlabel']) !== '' ? trim((string)$r['tlabel']) : (string)$r['temail']);
            $items[] = ['id' => (int)$r['id'], 'from_id' => (int)$r['user_id'], 'from' => $from, 'avatar' => avatar_url((int)$r['user_id'], $r['uavatar']),
                        'kind' => (string)$r['kind'], 'title' => (string)$r['title'], 'body' => (string)($r['body'] ?? ''),
                        'to_id' => (int)$r['to_user'], 'to' => $to, 'ts' => (int)$r['ts'], 'mine' => $mine, 'new' => $isNew, 'can_delete' => $mine || $main];
        }
        $rec = [];
        foreach ($pdo->query('SELECT id, label, email FROM admin_users ORDER BY label, email')->fetchAll() as $u) {
            if ((int)$u['id'] === $uid) continue;
            $rec[] = ['id' => (int)$u['id'], 'name' => trim((string)$u['label']) !== '' ? trim((string)$u['label']) : (string)$u['email']];
        }
        respond(['items' => $items, 'unread' => $unread, 'recipients' => $rec, 'me' => ['id' => $uid, 'name' => $meName, 'main' => $main]]);
    }
    if ($op === 'send' && $method === 'POST') {
        $d = input();
        $title = mb_substr(trim(str_field($d, 'title')), 0, 160);
        $body = mb_substr(trim((string)($d['body'] ?? '')), 0, 2000);
        if ($title === '' && $body === '') fail('Napište text oznámení.');
        if ($title === '') { $title = mb_substr($body, 0, 80); $body = mb_strlen($body) > 80 ? $body : ''; }
        $kind = in_array(($d['kind'] ?? ''), ['info', 'ok', 'warn', 'err'], true) ? (string)$d['kind'] : 'info';
        $to = int_field($d, 'to');
        if ($to > 0) {
            $ex = $pdo->prepare('SELECT COUNT(*) FROM admin_users WHERE id = ?');
            $ex->execute([$to]);
            if (!(int)$ex->fetchColumn()) fail('Příjemce neexistuje.');
        }
        $pdo->prepare('INSERT INTO admin_notifs (user_id, author, kind, title, body, to_user) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$uid, $meName, $kind, $title, $body, $to]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE admin_users SET notif_seen = GREATEST(notif_seen, ?) WHERE id = ?')->execute([$newId, $uid]);
        $pdo->exec('DELETE FROM admin_notifs WHERE created_at < (NOW() - INTERVAL 90 DAY)');
        respond(['ok' => true, 'id' => $newId]);
    }
    if ($op === 'seen' && $method === 'POST') {
        $mx = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM admin_notifs')->fetchColumn();
        $pdo->prepare('UPDATE admin_users SET notif_seen = ? WHERE id = ?')->execute([$mx, $uid]);
        respond(['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $id = int_field(input(), 'id');
        $st = $pdo->prepare('SELECT user_id FROM admin_notifs WHERE id = ?');
        $st->execute([$id]);
        $owner = $st->fetchColumn();
        if ($owner === false) fail('Oznámení neexistuje.', 404);
        if ((int)$owner !== $uid && !$main) fail('Cizí oznámení smí smazat jen hlavní správce.', 403);
        $pdo->prepare('DELETE FROM admin_notifs WHERE id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    fail('Neznámá operace.', 404);
}

if ($resource === 'notes') {
    $uid = (int)($_SESSION['admin_user_id'] ?? 0);
    $who = $pdo->prepare('SELECT email, label FROM admin_users WHERE id = ?');
    $who->execute([$uid]);
    $whoRow = $who->fetch() ?: ['email' => '', 'label' => ''];
    $whoName = trim((string)($whoRow['label'] ?? '')) !== '' ? trim((string)$whoRow['label']) : (string)($whoRow['email'] ?? '');
    $noteColors = ['', 'orange', 'blue', 'green', 'pink', 'violet', 'yellow'];
    $noteCols = 'id, kind, title, body, done, pinned, shared, color, priority, due, user_id, author, done_by, sort_order, UNIX_TIMESTAMP(created_at) AS ts, UNIX_TIMESTAMP(updated_at) AS uts, UNIX_TIMESTAMP(done_at) AS dts';
    $noteOut = function (array $r) use ($uid): array {
        return [
            'id' => (int)$r['id'], 'kind' => (string)$r['kind'], 'title' => (string)$r['title'], 'body' => (string)($r['body'] ?? ''),
            'done' => (int)$r['done'] === 1, 'pinned' => (int)$r['pinned'] === 1, 'shared' => (int)$r['shared'] === 1,
            'color' => (string)$r['color'], 'priority' => (int)$r['priority'], 'due' => $r['due'] ? (string)$r['due'] : '',
            'mine' => (int)$r['user_id'] === $uid, 'author' => (string)$r['author'], 'done_by' => (string)$r['done_by'],
            'sort' => (int)$r['sort_order'], 'ts' => (int)$r['ts'], 'uts' => (int)$r['uts'], 'dts' => $r['dts'] === null ? 0 : (int)$r['dts'],
        ];
    };
    $noteFetch = function (int $id) use ($pdo, $uid, $noteCols): ?array {
        $st = $pdo->prepare("SELECT $noteCols FROM admin_notes WHERE id = ? AND (shared = 1 OR user_id = ?)");
        $st->execute([$id, $uid]);
        $row = $st->fetch();
        return $row ?: null;
    };
    $noteDue = function ($v): ?string {
        $v = trim((string)$v);
        if ($v === '') return null;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) fail('Neplatné datum termínu.');
        return $v;
    };

    if ($op === 'list' && $method === 'GET') {
        $st = $pdo->prepare("SELECT $noteCols FROM admin_notes WHERE shared = 1 OR user_id = ? ORDER BY pinned DESC, sort_order DESC, id DESC LIMIT 1000");
        $st->execute([$uid]);
        respond(array_map($noteOut, $st->fetchAll()));
    }
    if ($op === 'create' && $method === 'POST') {
        $d = input();
        $kind = ($d['kind'] ?? '') === 'note' ? 'note' : 'task';
        $title = mb_substr(str_field($d, 'title'), 0, 255);
        $body = mb_substr((string)($d['body'] ?? ''), 0, 20000);
        if ($kind === 'task' && $title === '') fail('Napište, co je potřeba udělat.');
        if ($kind === 'note' && $title === '' && trim($body) === '') fail('Poznámka je prázdná.');
        $color = in_array(($d['color'] ?? ''), $noteColors, true) ? (string)($d['color'] ?? '') : '';
        $priority = max(0, min(2, int_field($d, 'priority')));
        $shared = array_key_exists('shared', $d) ? (!empty($d['shared']) ? 1 : 0) : 1;
        $due = $kind === 'task' ? $noteDue($d['due'] ?? '') : null;
        $top = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM admin_notes')->fetchColumn() + 1;
        $pdo->prepare('INSERT INTO admin_notes (kind, title, body, pinned, shared, color, priority, due, user_id, author, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$kind, $title, $body, !empty($d['pinned']) ? 1 : 0, $shared, $color, $priority, $due, $uid, $whoName, $top]);
        $row = $noteFetch((int)$pdo->lastInsertId());
        respond($row ? $noteOut($row) : ['ok' => true]);
    }
    if ($op === 'update' && $method === 'POST') {
        $d = input();
        $id = int_field($d, 'id');
        $cur = $id ? $noteFetch($id) : null;
        if (!$cur) fail('Záznam neexistuje nebo k němu nemáte přístup.', 404);
        $set = []; $val = [];
        if (array_key_exists('title', $d)) { $set[] = 'title = ?'; $val[] = mb_substr(str_field($d, 'title'), 0, 255); }
        if (array_key_exists('body', $d)) { $set[] = 'body = ?'; $val[] = mb_substr((string)$d['body'], 0, 20000); }
        if (array_key_exists('pinned', $d)) { $set[] = 'pinned = ?'; $val[] = !empty($d['pinned']) ? 1 : 0; }
        if (array_key_exists('color', $d)) { $set[] = 'color = ?'; $val[] = in_array($d['color'], $noteColors, true) ? (string)$d['color'] : ''; }
        if (array_key_exists('priority', $d)) { $set[] = 'priority = ?'; $val[] = max(0, min(2, int_field($d, 'priority'))); }
        if (array_key_exists('due', $d)) { $set[] = 'due = ?'; $val[] = $noteDue($d['due']); }
        if (array_key_exists('shared', $d) && ((int)$cur['user_id'] === $uid || is_main_admin($pdo))) { $set[] = 'shared = ?'; $val[] = !empty($d['shared']) ? 1 : 0; }
        if (array_key_exists('done', $d)) {
            $nowDone = !empty($d['done']) ? 1 : 0;
            if ($nowDone !== (int)$cur['done']) {
                $set[] = 'done = ?'; $val[] = $nowDone;
                $set[] = 'done_at = ' . ($nowDone ? 'NOW()' : 'NULL');
                $set[] = 'done_by = ?'; $val[] = $nowDone ? $whoName : '';
            }
        }
        if ($set) {
            $set[] = 'updated_at = NOW()';
            $val[] = $id;
            $pdo->prepare('UPDATE admin_notes SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($val);
        }
        $row = $noteFetch($id);
        respond($row ? $noteOut($row) : ['ok' => true]);
    }
    if ($op === 'delete' && $method === 'POST') {
        $id = int_field(input(), 'id');
        if (!$id || !$noteFetch($id)) fail('Záznam neexistuje nebo k němu nemáte přístup.', 404);
        $pdo->prepare('DELETE FROM admin_notes WHERE id = ?')->execute([$id]);
        respond(['ok' => true]);
    }
    if ($op === 'clear_done' && $method === 'POST') {
        $st = $pdo->prepare("DELETE FROM admin_notes WHERE kind = 'task' AND done = 1 AND (shared = 1 OR user_id = ?)");
        $st->execute([$uid]);
        respond(['ok' => true, 'deleted' => $st->rowCount()]);
    }
    fail('Neznámá operace.', 404);
}

fail('Neznámý zdroj (resource).', 404);