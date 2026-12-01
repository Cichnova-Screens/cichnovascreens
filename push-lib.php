<?php
/* Upozornění na hodiny – funkce pro push.php (Web Push bez šifrovaného obsahu).
   Princip: server každou minutu projde přihlášená zařízení, zjistí, jestli někomu právě začíná nebo končí hodina,
   uloží zprávu do fronty zařízení a pošle „prázdný“ push. Service worker v telefonu si po probuzení zprávu
   vyzvedne (push.php?action=msg) a zobrazí ji. Díky tomu nejsou potřeba žádné knihovny ani šifrování. */

date_default_timezone_set('Europe/Prague');

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/* ---------- VAPID (podpis ES256) ---------- */
function der_to_raw(string $der): string {
    $o = 0;
    if (ord($der[$o++]) !== 0x30) throw new RuntimeException('Neplatný podpis');
    $len = ord($der[$o++]);
    if ($len & 0x80) $o += $len & 0x7f;
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        if (ord($der[$o++]) !== 0x02) throw new RuntimeException('Neplatný podpis');
        $l = ord($der[$o++]);
        $v = ltrim(substr($der, $o, $l), "\x00");
        $o += $l;
        $parts[] = str_pad($v, 32, "\x00", STR_PAD_LEFT);
    }
    return $parts[0] . $parts[1];
}

function vapid_auth(string $endpoint, array $cfg, ?int $now = null): string {
    $u = parse_url($endpoint);
    $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $in = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.'
        . b64u(json_encode(['aud' => $aud, 'exp' => ($now ?? time()) + 12 * 3600, 'sub' => $cfg['subject']], JSON_UNESCAPED_SLASHES));
    $key = openssl_pkey_get_private($cfg['vapid_private_pem']);
    if (!$key || !openssl_sign($in, $der, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Podpis VAPID se nepodařil');
    return 'vapid t=' . $in . '.' . b64u(der_to_raw($der)) . ', k=' . $cfg['vapid_public'];
}

/* Posíláme jen na známé push služby prohlížečů (ochrana proti zneužití serveru). */
function endpoint_ok(string $e): bool {
    $u = parse_url($e);
    if (!$u || ($u['scheme'] ?? '') !== 'https' || empty($u['host']) || (isset($u['port']) && (int)$u['port'] !== 443)) return false;
    $h = strtolower($u['host']);
    foreach (['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'] as $d) {
        if ($h === $d || substr($h, -strlen($d) - 1) === '.' . $d) return true;
    }
    return false;
}

function send_push(string $endpoint, array $cfg): int {
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: ' . vapid_auth($endpoint, $cfg), 'TTL: 600', 'Urgency: high', 'Content-Length: 0'],
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

/* ---------- úložiště (soubory s PHP hlavičkou, aby nešly stáhnout přes web) ---------- */
function data_dir(array $cfg): string {
    $d = rtrim($cfg['data_dir'], '/\\');
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
        @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($d . '/index.html', '');
    }
    return $d;
}
function store_read(string $file): array {
    if (!is_file($file)) return [];
    $raw = (string)file_get_contents($file);
    if (strncmp($raw, '<?php', 5) === 0) { $p = strpos($raw, "\n"); $raw = $p === false ? '' : substr($raw, $p + 1); }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function store_write(string $file, array $d): bool {
    $tmp = $file . '.tmp';
    if (file_put_contents($tmp, "<?php http_response_code(403); exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) return false;
    return rename($tmp, $file);
}
function subs_file(array $cfg): string { return data_dir($cfg) . '/subs.json.php'; }
function with_lock(array $cfg, callable $fn) {
    $fp = fopen(data_dir($cfg) . '/push.lock', 'c');
    flock($fp, LOCK_EX);
    try { return $fn(); } finally { flock($fp, LOCK_UN); fclose($fp); }
}

/* ---------- skupiny (sk.1 / sk.2) a odborný výcvik – stejná pravidla jako v aplikaci ---------- */
function grp_tokens(string $g): array {
    $out = [];
    if (preg_match_all('/(?:^|[^a-z0-9])(?:sk|skup\w*)\.?\s*([12])(?!\d)/iu', $g, $m)) foreach ($m[1] as $x) $out[$x] = 1;
    if (preg_match_all('/(?:^|[^0-9])([12])\s*\.?\s*(?:sk|skup)/iu', $g, $m)) foreach ($m[1] as $x) $out[$x] = 1;
    return $out;
}
function is_ov(array $l): bool {
    $t = mb_strtolower(trim((string)($l['subject'] ?? '') . ' ' . (string)($l['short'] ?? '')));
    $t = strtr($t, ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z']);
    return preg_match('/odborn\w*\s+vycvik/', $t) === 1 || preg_match('/(^|\s)ov(\s|$)/', $t) === 1;
}
/* odborný výcvik: 1. hodina 7:15–9:00, 2. hodina 9:15–11:00, 3. hodina 11:30–14:00 (4.–6. se skryjí); hodiny druhé skupiny se vynechají */
function tune_tt(array $tt, string $type, string $group): array {
    $ov = [1 => ['7:15', '9:00'], 2 => ['9:15', '11:00'], 3 => ['11:30', '14:00']];
    $out = [];
    foreach (($tt['lessons'] ?? []) as $l) {
        if (is_ov($l)) {
            $h = $ov[(int)($l['hour'] ?? 0)] ?? null;
            if ((int)($l['hour'] ?? 0) > 3) continue;   // z Bakalářů chodí 6 hodin, zobrazí se jen první 3
            if ($h) { $l['from'] = $h[0]; $l['to'] = $h[1]; }
        } elseif ($type === 'Class' && ($group === '1' || $group === '2')) {
            $s = grp_tokens((string)($l['group'] ?? ''));
            if ($s && !isset($s[$group])) continue;
        }
        $out[] = $l;
    }
    $tt['lessons'] = $out;
    return $tt;
}

/* ---------- rozvrh -> události ---------- */
function mins(?string $t): ?int { return preg_match('/(\d+):(\d+)/', (string)$t, $m) ? (int)$m[1] * 60 + (int)$m[2] : null; }
function hm(int $m): string { return intdiv($m, 60) . ':' . sprintf('%02d', $m % 60); }
function fmt_min(int $m): string { return $m >= 60 ? intdiv($m, 60) . ' h' . ($m % 60 ? ' ' . ($m % 60) . ' min' : '') : $m . ' min'; }

function day_slots(array $tt, int $dow): array {
    $by = [];
    foreach (($tt['lessons'] ?? []) as $l) {
        if ((int)($l['day'] ?? -1) !== $dow || !empty($l['removed'])) continue;
        $f = mins($l['from'] ?? ''); $t = mins($l['to'] ?? '');
        if ($f === null || $t === null || $t <= $f) continue;
        $k = $f . '-' . $t;
        if (!isset($by[$k])) $by[$k] = ['from' => $f, 'to' => $t, 'hour' => $l['hour'] ?? null, 'les' => []];
        $by[$k]['les'][] = $l;
    }
    uasort($by, fn($a, $b) => $a['from'] <=> $b['from']);
    return array_values($by);
}

/* [předmět, podrobnosti "3. hodina · učebna 214 · Novák · 8:00–8:45"] */
function slot_text(array $slot, string $type): array {
    $subj = $room = $who = $chg = [];
    foreach ($slot['les'] as $l) {
        $s = trim((string)($l['subject'] ?? '')) ?: trim((string)($l['short'] ?? ''));
        if ($s === '') $s = 'Hodina';
        if (mb_strlen($s) > 24 && !empty($l['short'])) $s = $l['short'];
        $subj[$s] = 1;
        if (!empty($l['room'])) $room[$l['room']] = 1;
        if ($type === 'Teacher') { $w = $l['top'] ?? '' ?: ($l['group'] ?? ''); if ($w !== '') $who[$w] = 1; }
        elseif (!empty($l['teacher'])) $who[$l['teacher']] = 1;
        if (!empty($l['change'])) $chg[$l['change']] = 1;
    }
    $bits = [];
    if (!empty($slot['hour'])) $bits[] = $slot['hour'] . '. hodina';
    if ($room) $bits[] = 'učebna ' . implode(' / ', array_keys($room));
    if ($who) $bits[] = implode(', ', array_keys($who));
    $bits[] = hm($slot['from']) . '–' . hm($slot['to']);
    if ($chg) $bits[] = implode(', ', array_keys($chg));
    return [implode(' / ', array_keys($subj)), implode(' · ', $bits)];
}

/* Co se má v tuto minutu oznámit. Tolerance 2 minuty, kdyby cron zpozdil. */
function due_events(array $tt, string $type, array $sub, int $dow, int $nowMin, string $todayKey): array {
    $day = $tt['days'][$dow] ?? [];
    if (!empty($day['off'])) return [];
    if (!empty($day['key']) && $day['key'] !== $todayKey) return [];   // rozvrh jiného týdne
    $slots = day_slots($tt, $dow); $ev = []; $lead = max(0, (int)($sub['lead'] ?? 0));
    foreach ($slots as $i => $s) {
        if (!empty($sub['start'])) {
            $d = $nowMin - ($s['from'] - $lead);
            if ($d >= 0 && $d <= 2) {
                [$name, $det] = slot_text($s, $type); $rem = $s['from'] - $nowMin;
                $ev[] = ['k' => 's' . $s['from'] . '_' . $lead, 'title' => ($rem > 0 ? 'Za ' . fmt_min($rem) . ': ' : 'Začíná: ') . $name, 'body' => $det];
            }
        }
        if (!empty($sub['end'])) {
            $d = $nowMin - $s['to'];
            if ($d >= 0 && $d <= 2) {
                [$name] = slot_text($s, $type); $next = $slots[$i + 1] ?? null;
                if ($next) { [$n2, $d2] = slot_text($next, $type); $gap = $next['from'] - $nowMin; $body = 'Další: ' . $n2 . ' · ' . $d2 . ($gap > 0 ? ' (za ' . fmt_min($gap) . ')' : ''); }
                else $body = 'Byla to poslední hodina dne.';
                $ev[] = ['k' => 'e' . $s['to'], 'title' => 'Konec hodiny: ' . $name, 'body' => $body];
            }
        }
    }
    return $ev;
}

function fetch_tt_http(array $cfg, string $type, string $id): ?array {
    $url = rtrim($cfg['base'], '/') . '/rozvrh.php?action=get&type=' . $type . '&id=' . rawurlencode($id) . '&week=Actual';
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'CichnovaPush/1.0']);
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false || $code !== 200) return null;
    $d = json_decode($body, true);
    return (is_array($d) && !empty($d['ok']) && !empty($d['lessons'])) ? $d : null;
}

/* ---------- minutový cron ---------- */
function run_cron(array $cfg, callable $fetch, callable $send, ?int $now = null): array {
    $now = $now ?? time();
    $dow = (int)date('N', $now) - 1; $nowMin = (int)date('G', $now) * 60 + (int)date('i', $now);
    $today = date('Ymd', $now); $todayKey = (int)date('j', $now) . '.' . (int)date('n', $now) . '.';
    $stat = ['subs' => 0, 'queued' => 0, 'sent' => 0, 'removed' => 0];
    if ($dow > 4 || $nowMin < 300 || $nowMin > 1260) return $stat + ['skipped' => 'mimo vyučování'];
    $file = subs_file($cfg);

    // 1) rozvrhy stáhneme mimo zámek (může to chvíli trvat)
    $cache = []; $subs = store_read($file); $stat['subs'] = count($subs);
    foreach ($subs as $s) {
        if (empty($s['start']) && empty($s['end'])) continue;
        $k = $s['type'] . '|' . $s['id'];
        if (!array_key_exists($k, $cache)) $cache[$k] = $fetch($s['type'], $s['id']);
    }

    // 2) zprávy do front
    $due = [];
    with_lock($cfg, function () use ($file, $cache, $dow, $nowMin, $today, $todayKey, $now, &$due, &$stat) {
        $subs = store_read($file);
        foreach ($subs as $sid => &$s) {
            $s['sent'] = array_filter($s['sent'] ?? [], fn($k) => strpos($k, $today . '|') === 0, ARRAY_FILTER_USE_KEY);
            $tt = $cache[$s['type'] . '|' . $s['id']] ?? null;
            if (!$tt || (empty($s['start']) && empty($s['end']))) continue;
            $tt = tune_tt($tt, (string)$s['type'], (string)($s['group'] ?? ''));
            foreach (due_events($tt, $s['type'], $s, $dow, $nowMin, $todayKey) as $ev) {
                $k = $today . '|' . $ev['k'];
                if (isset($s['sent'][$k])) continue;
                $s['sent'][$k] = $now;
                $s['queue'][] = ['title' => $ev['title'], 'body' => $ev['body'], 'tag' => 'les-' . $ev['k'], 't' => $now];
                $due[$sid] = ($due[$sid] ?? 0) + 1; $stat['queued']++;
            }
            if (!empty($s['queue'])) $s['queue'] = array_slice($s['queue'], -10);
        }
        unset($s);
        store_write($file, $subs);
    });

    // 3) push (zařízení si zprávu vyzvedne samo)
    $dead = [];
    $subs = store_read($file);
    foreach ($due as $sid => $n) {
        if (empty($subs[$sid])) continue;
        for ($i = 0; $i < $n; $i++) {
            $code = $send($subs[$sid]['endpoint']);
            if ($code === 404 || $code === 410) { $dead[] = $sid; break; }
            if ($code >= 200 && $code < 300) $stat['sent']++;
        }
    }
    if ($dead) with_lock($cfg, function () use ($file, $dead, &$stat) {
        $subs = store_read($file);
        foreach ($dead as $sid) if (isset($subs[$sid])) { unset($subs[$sid]); $stat['removed']++; }
        store_write($file, $subs);
    });
    return $stat;
}
