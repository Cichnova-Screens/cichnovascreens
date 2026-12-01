<?php
/* Rozvrh pro kiosek: čte veřejný rozvrh Bakalářů (bakaweb.cichnovabrno.cz/Timetable/Public)
   na serveru a vrací čisté JSON. Kiosek si z něj kreslí vlastní výběr a vlastní tabulku.

   ?action=list                                   -> seznam tříd, učitelů a učeben
   ?action=get&type=Class|Teacher|Room&id=XX      -> rozvrh (&week=Actual|Next|Permanent)
   ?action=diag                                   -> diagnostika (co se ze stránky podařilo přečíst)

   Žádné přihlašovací údaje, žádné osobní údaje: jde jen o veřejný rozvrh. */
/* Portál pro studenty (cichnovabrno) čte tento veřejný rozvrh z jiné subdomény. */
$__o = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($__o === 'https://cichnovabrno.papousek.eu') { header('Access-Control-Allow-Origin: ' . $__o); header('Vary: Origin'); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const BAKA_TT_BASE = 'https://bakaweb.cichnovabrno.cz/Timetable/Public';
const LIST_TTL = 3600;   // seznam tříd/učitelů/učeben se mění zřídka
const TT_TTL   = 300;    // rozvrh (suplování) obnovujeme po 5 minutách

function out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(string $msg, int $code = 502): void { out(['ok' => false, 'error' => $msg], $code); }

function http_get(string $url, array $extra = []): ?string {
    $ua = 'Mozilla/5.0 (compatible; InfokiosekCichnova/1.0)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => $ua,
            CURLOPT_HTTPHEADER => array_merge(['Accept: text/html,application/xhtml+xml', 'Accept-Language: cs'], $extra),
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($body !== false && $code === 200) ? $body : null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 12, 'header' => "User-Agent: $ua\r\n" . ($extra ? implode("\r\n", $extra) . "\r\n" : '')]]);
    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : $body;
}

function load_dom(string $html): DOMXPath {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    return new DOMXPath($dom);
}

function cz_key(string $s): string {
    return strtr(mb_strtolower($s), [
        'á'=>'a','č'=>'c~','ď'=>'d','é'=>'e','ě'=>'e','í'=>'i','ň'=>'n','ó'=>'o','ř'=>'r~',
        'š'=>'s~','ť'=>'t','ú'=>'u','ů'=>'u','ý'=>'y','ž'=>'z~',
    ]);
}
function clean(string $s): string { return trim(preg_replace('/\s+/u', ' ', $s)); }

function cache_read(string $file, int $ttl): ?string {
    return (is_file($file) && (time() - filemtime($file)) < $ttl) ? (string)file_get_contents($file) : null;
}

/* ---------- seznam tříd / učitelů / učeben ---------- */
function parse_lists(string $html): array {
    $xp = load_dom($html);
    $res = ['classes' => [], 'teachers' => [], 'rooms' => []];

    // 1) <select> s možnostmi (id/name obsahuje class / teacher / room)
    foreach ($xp->query('//select') as $sel) {
        $key = strtolower($sel->getAttribute('id') . ' ' . $sel->getAttribute('name'));
        $bucket = null;
        if (preg_match('/class|trid/', $key)) $bucket = 'classes';
        elseif (preg_match('/teacher|ucitel/', $key)) $bucket = 'teachers';
        elseif (preg_match('/room|ucebn/', $key)) $bucket = 'rooms';
        if (!$bucket) continue;
        foreach ($xp->query('.//option', $sel) as $opt) {
            $id = trim($opt->getAttribute('value'));
            if (strpos($id, '/') !== false) $id = rawurldecode(basename(rtrim(parse_url($id, PHP_URL_PATH) ?: $id, '/')));
            $name = clean($opt->textContent);
            if ($id === '' || $name === '' || $id === '0') continue;
            $res[$bucket][$id] = $name;
        }
    }

    // 2) záložně odkazy /Timetable/Public/<Actual|Next|Permanent>/<Class|Teacher|Room>/<id>
    if (!$res['classes'] && !$res['teachers'] && !$res['rooms']) {
        foreach ($xp->query('//a[@href]') as $a) {
            if (!preg_match('~/Timetable/Public/(?:Actual|Next|Permanent)/(Class|Teacher|Room)/([^/?#]+)~i', $a->getAttribute('href'), $m)) continue;
            $bucket = ['class' => 'classes', 'teacher' => 'teachers', 'room' => 'rooms'][strtolower($m[1])];
            $name = clean($a->textContent);
            if ($name !== '') $res[$bucket][rawurldecode($m[2])] = $name;
        }
    }

    $collator = class_exists('Collator') ? new Collator('cs_CZ') : null;
    $list = [];
    foreach ($res as $bucket => $items) {
        $names = $items;
        if ($collator) $collator->asort($names);
        else uasort($names, fn($a, $b) => strnatcasecmp(cz_key($a), cz_key($b)));
        $list[$bucket] = [];
        foreach ($names as $id => $name) $list[$bucket][] = ['id' => (string)$id, 'name' => $name];
    }
    return $list;
}

/* ---------- rozvrh ---------- */
/* Nový Bakaláři web (2.2.x): rozvrh je ve stránce jako JSON v proměnné "timetableData" (skript TimetableContent),
   ne v atributech data-detail. Vytáhneme ho vyváženým čtením složených závorek a namapujeme na náš formát. */
function extract_timetable_json(string $html): ?array {
    if (!preg_match('/timetableData\s*=\s*\{/u', $html, $m, PREG_OFFSET_CAPTURE)) return null;
    $start = $m[0][1] + strlen($m[0][0]) - 1;   // pozice "{"
    $len = strlen($html); $depth = 0; $inStr = false; $esc = false;
    for ($i = $start; $i < $len; $i++) {
        $c = $html[$i];
        if ($inStr) {
            if ($esc) $esc = false;
            elseif ($c === '\\') $esc = true;
            elseif ($c === '"') $inStr = false;
            continue;
        }
        if ($c === '"') $inStr = true;
        elseif ($c === '{') $depth++;
        elseif ($c === '}') { $depth--; if ($depth === 0) { $j = json_decode(substr($html, $start, $i - $start + 1), true); return is_array($j) ? $j : null; } }
    }
    return null;
}

function parse_timetable_json(string $html, ?array &$stats = null): ?array {
    $data = extract_timetable_json($html);
    if (!$data || !isset($data['Days']) || !is_array($data['Days'])) return null;
    $dayMap = ['po'=>0,'út'=>1,'ut'=>1,'st'=>2,'čt'=>3,'ct'=>3,'pá'=>4,'pa'=>4];
    $labels = ['Po', 'Út', 'St', 'Čt', 'Pá'];
    $days = []; for ($i = 0; $i < 5; $i++) $days[$i] = ['label' => $labels[$i], 'date' => '', 'key' => '', 'off' => ''];
    $lessons = []; $skipped = 0; $total = 0;
    $beginToHour = [];   // "10:00" -> 3 (číslo hodiny se bere z popisku "3 (10:00 - 10:45)")
    $pending = [];

    foreach ($data['Days'] as $pos => $day) {
        $abbr = mb_strtolower((string)($day['DayAbbrev'] ?? ''));
        $di = $dayMap[$abbr] ?? (is_int($pos) && $pos < 5 ? $pos : null);
        if ($di === null || $di > 4) continue;
        $dt = trim((string)($day['Date'] ?? ''));
        if (preg_match('/(\d{1,2})\.\s*(\d{1,2})\./', $dt, $dm)) {
            $days[$di]['date'] = (int)$dm[1] . '. ' . (int)$dm[2] . '.';
            $days[$di]['key'] = (int)$dm[1] . '.' . (int)$dm[2] . '.';
        }
        if (!empty($day['DayOff'])) $days[$di]['off'] = clean((string)($day['DayOffName'] ?? 'Volno')) ?: 'Volno';
        foreach (($day['Hours'] ?? []) as $hour) {
            $atoms = $hour['Atoms'] ?? [];
            $hourRemoved = !empty($hour['InfoRemoved']);
            if (!$atoms && $hourRemoved) $atoms = [['Type' => 'removed', 'SubjectText' => 'Odpadá', 'ChangeInfo' => (string)$hour['InfoRemoved'], 'Begin' => $hour['Begin'] ?? '', 'End' => $hour['End'] ?? '']];
            foreach ($atoms as $a) {
                $total++;
                $tt = [];
                if (!empty($a['TooltipDetails']) && is_string($a['TooltipDetails'])) { $tt = json_decode($a['TooltipDetails'], true); if (!is_array($tt)) $tt = []; }
                $timeStr = (string)($tt['time'] ?? $a['Time'] ?? '');
                $hn = null; $from = ''; $to = '';
                if (preg_match('/(\d+)\s*\(\s*(\d{1,2}:\d{2})\s*[-–—]\s*(\d{1,2}:\d{2})/u', $timeStr, $hm)) { $hn = (int)$hm[1]; $from = $hm[2]; $to = $hm[3]; }
                else {
                    $b = substr((string)($a['Begin'] ?? $hour['Begin'] ?? ''), 0, 5); $e = substr((string)($a['End'] ?? $hour['End'] ?? ''), 0, 5);
                    $from = (string)preg_replace('/^0/', '', $b); $to = (string)preg_replace('/^0/', '', $e);
                }
                if ($hn !== null && $from !== '') $beginToHour[$from] = $hn;
                $type = strtolower((string)($a['Type'] ?? ''));
                $change = clean((string)($a['ChangeInfo'] ?? ''));
                $removed = $type === 'removed' || $hourRemoved || (bool)preg_match('/odpad|zrušen/iu', $change);
                $subject = clean((string)($a['SubjectText'] ?? $tt['subjecttext'] ?? '')) ?: clean((string)($a['SubjectName'] ?? ''));
                $top = '';
                foreach (['ClassAbbrev', 'ClassName', 'ClassFullName', 'Class', 'Classes'] as $k) if (!empty($a[$k]) && is_string($a[$k])) { $top = clean($a[$k]); break; }
                $l = [
                    'day' => $di, 'hour' => $hn, 'from' => $from, 'to' => $to,
                    'subject' => $subject,
                    'short' => clean((string)($a['SubjectAbbrev'] ?? '')),
                    'top' => $top, 'bottom' => '',
                    'teacher' => clean((string)($a['TeacherFullname'] ?? $tt['teacher'] ?? $a['Teacher'] ?? '')),
                    'room' => clean((string)($a['Room'] ?? '')),
                    'group' => clean((string)($a['GroupsNames'] ?? '')),
                    'change' => $change, 'removed' => $removed,
                ];
                if ($hn === null) $pending[] = $l; else $lessons[] = $l;
            }
        }
    }
    foreach ($pending as $l) {   // lekce bez čísla hodiny: číslo podle začátku hodiny z ostatních lekcí
        if (isset($beginToHour[$l['from']])) { $l['hour'] = $beginToHour[$l['from']]; $lessons[] = $l; } else $skipped++;
    }
    $stats = ['source' => 'timetableData', 'atoms' => $total, 'skipped' => $skipped, 'lessons' => count($lessons), 'available' => $data['TimetableDataAvailable'] ?? null];
    if (!$lessons) return null;

    // chybějící data dnů (např. dny bez hodin) dopočítat z libovolného známého dne
    foreach ($days as $bi => $bd) {
        if ($bd['key'] === '') continue;
        preg_match('/^(\d+)\.(\d+)\.$/', $bd['key'], $bm);
        $y = (int)date('Y'); $t = mktime(0, 0, 0, (int)$bm[2], (int)$bm[1], $y);
        if ($t - time() > 200 * 86400) $t = mktime(0, 0, 0, (int)$bm[2], (int)$bm[1], $y - 1);
        elseif (time() - $t > 200 * 86400) $t = mktime(0, 0, 0, (int)$bm[2], (int)$bm[1], $y + 1);
        foreach ($days as $i => $d2) {
            if ($d2['key'] !== '') continue;
            $ts = strtotime(($i - $bi >= 0 ? '+' : '') . ($i - $bi) . ' day', $t);
            $days[$i]['date'] = date('j. n.', $ts);
            $days[$i]['key'] = (int)date('j', $ts) . '.' . (int)date('n', $ts) . '.';
        }
        break;
    }
    if ($data['Days'] && !array_filter($days, fn($d) => $d['key'] !== '')) { /* stálý rozvrh: bez dat */ }

    $hours = [];
    foreach ($lessons as $l) if (!isset($hours[$l['hour']]) || ($hours[$l['hour']][0] === '' && $l['from'] !== '')) $hours[$l['hour']] = [$l['from'], $l['to']];
    ksort($hours);
    $hourList = [];
    for ($n = min(array_keys($hours)); $n <= max(array_keys($hours)); $n++) $hourList[] = ['n' => $n, 'from' => $hours[$n][0] ?? '', 'to' => $hours[$n][1] ?? ''];
    return ['days' => array_values($days), 'hours' => $hourList, 'lessons' => $lessons];
}

function parse_timetable(string $html, string $viewType, ?array &$stats = null): array {
    $jsonParsed = parse_timetable_json($html, $stats);
    if ($jsonParsed !== null) return $jsonParsed;
    $xp = load_dom($html);
    $lessons = [];
    $skipped = 0;
    $total = 0;

    $sources = [];   // dvojice [JSON text, DOM uzel|null]
    foreach ($xp->query('//*[@data-detail]') as $node) $sources[] = [$node->getAttribute('data-detail'), $node];
    if (!$sources) {
        // stránka může nést lekce jinak (jiný atribut, JSON ve skriptu) -> vytáhnout všechny objekty se "subjecttext"
        $dec = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match_all('/\{[^{}]*"subjecttext"\s*:[^{}]*\}/iu', $dec, $mm2)) {
            foreach ($mm2[0] as $j) $sources[] = [$j, null];
        }
    }
    foreach ($sources as [$raw, $node]) {
        $d = json_decode($raw, true);
        if (!is_array($d)) $d = json_decode(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $raw), true);
        if (!is_array($d)) { $skipped++; continue; }
        $total++;
        $d = array_change_key_case($d, CASE_LOWER);

        $st = (string)($d['subjecttext'] ?? '');
        // "Matematika | po 5.10. | 3 (9:00 - 9:45)"  (stálý rozvrh: "Matematika | po | 3 (9:00 - 9:45)")
        $parts = array_map('trim', explode('|', $st));
        $n = count($parts);
        // hodina + čas hledáme kdekoli (pomlčka může být - – —, závorky mohou chybět)
        if (!preg_match('/(\d+)\s*\.?\s*\(?\s*(\d{1,2}:\d{2})\s*[-–—]\s*(\d{1,2}:\d{2})/u', $st, $hm)) { $skipped++; continue; }
        // část s dnem/datem: první část (mimo název), která začíná zkratkou dne nebo obsahuje datum
        $mid = '';
        for ($i = 1; $i < $n; $i++) {
            if (preg_match('/^(po|út|ut|st|čt|ct|pá|pa|so|ne)/iu', $parts[$i]) || preg_match('/\d{1,2}\.\s*\d{1,2}\./u', $parts[$i])) { $mid = $parts[$i]; break; }
        }
        $subject = clean($parts[0] ?? '');
        $dd = $mm = null;
        if (preg_match('/(\d{1,2})\.\s*(\d{1,2})\./u', $mid, $dm)) { $dd = (int)$dm[1]; $mm = (int)$dm[2]; }
        $dayIdx = null;
        $dayMap = ['po'=>0,'út'=>1,'ut'=>1,'st'=>2,'čt'=>3,'ct'=>3,'pá'=>4,'pa'=>4,'so'=>5,'ne'=>6];
        if (preg_match('/^\s*(po|út|ut|st|čt|ct|pá|pa|so|ne)/iu', $mid, $dl)) {
            $dayIdx = $dayMap[mb_strtolower($dl[1])];
        } elseif ($dd) {
            $dayIdx = (int)date('N', mktime(0, 0, 0, $mm, $dd, (int)date('Y'))) - 1;
        }
        if ($dayIdx === null || $dayIdx > 4) { $skipped++; continue; }

        $text = function (string $cls) use ($xp, $node): string {
            if (!$node) return '';
            $q = $xp->query('.//*[contains(concat(" ", normalize-space(@class), " "), " ' . $cls . ' ")]', $node);
            return $q->length ? clean($q->item(0)->textContent) : '';
        };
        $type = strtolower((string)($d['type'] ?? ''));
        $change = clean((string)($d['changeinfo'] ?? ''));
        $removedInfo = clean((string)($d['removedinfo'] ?? ''));
        $removed = ($type === 'removed') || $removedInfo !== '' || (bool)preg_match('/odpad|zrušen/iu', $change);

        $lessons[] = [
            'day'     => $dayIdx,
            'dm'      => $dd ? [$dd, $mm] : null,
            'hour'    => (int)$hm[1],
            'from'    => $hm[2],
            'to'      => $hm[3],
            'subject' => $subject,
            'short'   => $text('middle'),
            'top'     => $text('top'),
            'bottom'  => $text('bottom'),
            'teacher' => clean((string)($d['teacher'] ?? '')),
            'room'    => clean((string)($d['room'] ?? '')),
            'group'   => clean((string)($d['group'] ?? '')),
            'change'  => $removed && $removedInfo !== '' ? $removedInfo : $change,
            'removed' => $removed,
        ];
    }
    $stats = ['detail_nodes' => $total, 'skipped' => $skipped, 'lessons' => count($lessons)];
    if (!$lessons) return ['days' => [], 'hours' => [], 'lessons' => []];

    // dny Po–Pá; datum (jen na zobrazení) se dopočítá z libovolné hodiny, která ho má
    $labels = ['Po', 'Út', 'St', 'Čt', 'Pá'];
    $base = null; // [dayIdx, timestamp]
    foreach ($lessons as $l) {
        if ($l['dm']) {
            $y = (int)date('Y');
            $t = mktime(0, 0, 0, $l['dm'][1], $l['dm'][0], $y);
            if ($t - time() > 200 * 86400) $t = mktime(0, 0, 0, $l['dm'][1], $l['dm'][0], $y - 1);
            elseif (time() - $t > 200 * 86400) $t = mktime(0, 0, 0, $l['dm'][1], $l['dm'][0], $y + 1);
            $base = [$l['day'], $t];
            break;
        }
    }
    $days = [];
    for ($i = 0; $i < 5; $i++) {
        $day = ['label' => $labels[$i], 'date' => '', 'key' => ''];
        if ($base) {
            $ts = strtotime(($i - $base[0] >= 0 ? '+' : '') . ($i - $base[0]) . ' day', $base[1]);
            $day['date'] = date('j. n.', $ts);
            $day['key'] = (int)date('j', $ts) . '.' . (int)date('n', $ts) . '.';
        }
        $days[] = $day;
    }

    $hours = [];
    foreach ($lessons as $l) if (!isset($hours[$l['hour']])) $hours[$l['hour']] = [$l['from'], $l['to']];
    ksort($hours);
    $hourList = [];
    for ($n = min(array_keys($hours)); $n <= max(array_keys($hours)); $n++) {
        $hourList[] = ['n' => $n, 'from' => $hours[$n][0] ?? '', 'to' => $hours[$n][1] ?? ''];
    }
    foreach ($lessons as &$l) unset($l['dm']);
    unset($l);
    return ['days' => $days, 'hours' => $hourList, 'lessons' => $lessons];
}

/* ---------- router ---------- */
$action = $_GET['action'] ?? '';
$tmp = rtrim(sys_get_temp_dir(), '/\\');

if ($action === 'list') {
    $cache = $tmp . '/kiosek_rozvrh_lists_v1.json';
    if ($c = cache_read($cache, LIST_TTL)) { echo $c; exit; }
    $html = http_get(BAKA_TT_BASE);
    $lists = $html ? parse_lists($html) : null;
    if ($lists && ($lists['classes'] || $lists['teachers'] || $lists['rooms'])) {
        $json = json_encode(['ok' => true] + $lists, JSON_UNESCAPED_UNICODE);
        @file_put_contents($cache, $json, LOCK_EX);
        echo $json;
        exit;
    }
    if (is_file($cache)) { echo file_get_contents($cache); exit; }
    fail('Seznam tříd, učitelů a učeben se nepodařilo načíst.');
}

if ($action === 'get') {
    $type = $_GET['type'] ?? '';
    $week = $_GET['week'] ?? 'Actual';
    $id = (string)($_GET['id'] ?? '');
    if (!in_array($type, ['Class', 'Teacher', 'Room'], true)) fail('Neplatný typ rozvrhu.', 400);
    if (!in_array($week, ['Actual', 'Next', 'Permanent'], true)) fail('Neplatný týden.', 400);
    if (!preg_match('/^[\p{L}\p{N}_.\-]{1,40}$/u', $id)) fail('Neplatný výběr.', 400);

    $cache = $tmp . '/kiosek_rozvrh_' . md5("$type|$id|$week") . '.json';
    if ($c = cache_read($cache, TT_TTL)) { echo $c; exit; }
    $ttUrl = BAKA_TT_BASE . "/$week/$type/" . rawurlencode($id);
    $html = http_get($ttUrl);
    if ($html) {
        $stats = null;
        $tt = parse_timetable($html, $type, $stats);
        if (!$tt['lessons']) {   // kostra stránky bez lekcí -> zkusit AJAX (částečná) odpověď
            $h2 = http_get($ttUrl, ['X-Requested-With: XMLHttpRequest', 'Accept: text/html, */*; q=0.01']);
            if ($h2) { $st2 = null; $tt2 = parse_timetable($h2, $type, $st2); if ($tt2['lessons']) { $tt = $tt2; $stats = $st2; $html = $h2; } }
        }
        $payload = ['ok' => true, 'type' => $type, 'week' => $week] + $tt;
        if (!$tt['lessons']) {
            // prázdný výsledek se NEkešuje (jinak by chyba visela 5 minut) a přiloží se ladicí info
            $payload['debug'] = ($stats ?? []) + ['html_bytes' => strlen($html), 'url' => BAKA_TT_BASE . "/$week/$type/" . rawurlencode($id)];
            if (preg_match('~<title[^>]*>(.*?)</title>~isu', $html, $tm)) $payload['debug']['title'] = clean(strip_tags($tm[1]));
            echo json_encode($payload, JSON_UNESCAPED_UNICODE);
            exit;
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        @file_put_contents($cache, $json, LOCK_EX);
        echo $json;
        exit;
    }
    if (is_file($cache)) { echo file_get_contents($cache); exit; }
    fail('Rozvrh se nepodařilo načíst.');
}

if ($action === 'diag') {
    $info = ['base' => BAKA_TT_BASE];
    $html = http_get(BAKA_TT_BASE);
    $info['base_fetched'] = $html !== null;
    if ($html) {
        $xp = load_dom($html);
        $sels = [];
        foreach ($xp->query('//select') as $s) {
            $sels[] = ['id' => $s->getAttribute('id'), 'name' => $s->getAttribute('name'), 'options' => $xp->query('.//option', $s)->length];
        }
        $info['selects'] = $sels;
        $lists = parse_lists($html);
        $info['parsed'] = array_map('count', $lists);
        $first = $lists['classes'][0] ?? null;
        if ($first) {
            $h2 = http_get(BAKA_TT_BASE . '/Actual/Class/' . rawurlencode($first['id']));
            $info['sample_class'] = $first;
            $info['sample_fetched'] = $h2 !== null;
            if ($h2) {
                $stats = null;
                $tt = parse_timetable($h2, 'Class', $stats);
                $info['sample_stats'] = $stats;
                $x2 = load_dom($h2);
                $n = $x2->query('//*[@data-detail]');
                if ($n->length) $info['sample_data_detail'] = mb_substr($n->item(0)->getAttribute('data-detail'), 0, 600);
                $info['sample_days'] = $tt['days'];
                $info['sample_hours'] = count($tt['hours']);
            }
        }
    }
    if (isset($_GET['id'], $_GET['type']) && in_array($_GET['type'], ['Class','Teacher','Room'], true)) {
        $w = in_array($_GET['week'] ?? '', ['Actual','Next','Permanent'], true) ? $_GET['week'] : 'Actual';
        $u = BAKA_TT_BASE . "/$w/{$_GET['type']}/" . rawurlencode((string)$_GET['id']);
        $h3 = http_get($u);
        $info['requested_url'] = $u;
        $info['requested_fetched'] = $h3 !== null;
        if ($h3) {
            $stats = null;
            $tt = parse_timetable($h3, $_GET['type'], $stats);
            $info['requested_stats'] = $stats;
            $x3 = load_dom($h3);
            $nn = $x3->query('//*[@data-detail]');
            $info['requested_detail_nodes'] = $nn->length;
            if ($nn->length) $info['requested_first_detail'] = mb_substr($nn->item(0)->getAttribute('data-detail'), 0, 600);
            $info['requested_html_head'] = mb_substr(clean(strip_tags($h3)), 0, 400);
            $info['html_bytes'] = strlen($h3);
            $info['has_subjecttext'] = stripos(html_entity_decode($h3, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'subjecttext') !== false;
            // inline skripty s voláním serveru (kde se rozvrh doplňuje)
            $scr = [];
            foreach ($x3->query('//script[not(@src)]') as $sc) {
                $t = $sc->textContent;
                if (preg_match('/showTimetable|ajax|\\.get\\(|\\.load\\(|fetch\\(|Timetable/i', $t)) $scr[] = mb_substr(preg_replace('/\s+/u', ' ', $t), 0, 3500);
            }
            $info['scripts'] = array_slice($scr, 0, 4);
            $info['script_srcs'] = array_map(fn($n) => $n->getAttribute('src'), iterator_to_array($x3->query('//script[@src]')));
            $cls = [];
            foreach ($x3->query('//*[@class]') as $el) foreach (preg_split('/\s+/', trim($el->getAttribute('class'))) as $c) if ($c !== '') $cls[$c] = ($cls[$c] ?? 0) + 1;
            arsort($cls);
            $info['classes'] = array_slice($cls, 0, 60, true);
            $bodyNode = $x3->query('//body')->item(0);
            if ($bodyNode) {
                $tmpDoc = new DOMDocument(); $cl = $bodyNode->cloneNode(true);
                foreach (iterator_to_array($x3->query('.//script|.//style', $cl)) as $rm) $rm->parentNode->removeChild($rm);
                $info['body_skeleton'] = mb_substr(preg_replace('/\s+/u', ' ', $bodyNode->ownerDocument->saveHTML($cl)), 0, 3000);
            }
        }
    }
    out($info);
}

fail('Neznámá akce.', 400);