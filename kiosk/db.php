<?php
/**
 * Sdílené PDO připojení k databázi. Vyžaduje config.php ve stejné složce.
 */
$__configPath = __DIR__ . '/config.php';
if (!file_exists($__configPath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Chybí soubor config.php.\n\n"
       . "Očekávané umístění: " . $__configPath . "\n\n"
       . "Nahrajte config.php (s přihlašovacími údaji k databázi) do STEJNÉ složky na serveru, "
       . "kde jsou index.php, api.php a db.php. Vzor je v balíčku ke stažení — jen tam nesmí "
       . "chybět při nahrávání na server (např. kvůli filtru přípon .php u FTP klienta).";
    exit;
}
require_once $__configPath;

/* Vestavěné režimy kiosku (nejsou v databázi, nelze je smazat ani upravit v administraci):
   stránky leží vedle index.php a načítají se do rámu režimu. */
function builtin_modes(): array {
    return [
        ['id' => 'verejnost', 'name' => 'Veřejnost', 'url' => 'rezim-verejnost.html', 'sort_order' => 9001, 'buttons' => [], 'builtin' => true],
        ['id' => 'dod', 'name' => 'Den otevřených dveří', 'url' => 'rezim-den-otevrenych-dveri.html', 'sort_order' => 9002, 'buttons' => [], 'builtin' => true],
        ['id' => 'hovorove', 'name' => 'Hovorové hodiny', 'url' => 'rezim-hovorove-hodiny.html', 'sort_order' => 9003, 'buttons' => [], 'builtin' => true],
    ];
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            db_ensure_schema($pdo);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Databázové připojení selhalo. Zkontrolujte config.php.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    return $pdo;
}

/* Sloupec cards.url ("Zjistit více" u karet). Když v databázi ještě není, přidá se sám;
   když na to uživatel DB nemá právo, kiosek běží dál (jen bez tlačítka "Zjistit více"). */
function ensure_cards_url(PDO $pdo): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $has = $pdo->query("SHOW COLUMNS FROM `cards` LIKE 'url'")->fetch();
        if (!$has) $pdo->exec("ALTER TABLE `cards` ADD COLUMN `url` VARCHAR(500) NOT NULL DEFAULT ''");
        return $ok = true;
    } catch (Throwable $e) {
        return $ok = false;
    }
}

/* ------------------------------------------------------------------
   Schéma databáze: vytvoří chybějící tabulky a doplní chybějící sloupce,
   takže kiosek i administrace fungují i na prázdné / starší databázi.
   Běží jednou (značka v dočasné složce); ruční spuštění je v administraci
   (Diagnostika → Opravit databázi). Existující data se nikdy nemažou.
   ------------------------------------------------------------------ */
function db_schema_def(): array {
    $pk = 'INT UNSIGNED NOT NULL AUTO_INCREMENT';
    return [
        'settings' => ['cols' => [
            'key'   => 'VARCHAR(100) NOT NULL',
            'value' => 'MEDIUMTEXT NULL',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `settings` (`key` VARCHAR(100) NOT NULL, `value` MEDIUMTEXT NULL, PRIMARY KEY (`key`)) DEFAULT CHARSET=utf8mb4"],
        'tiles' => ['cols' => [
            'icon' => "VARCHAR(100) NOT NULL DEFAULT 'circle'", 'title' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'description' => "VARCHAR(500) NOT NULL DEFAULT ''", 'screen' => "VARCHAR(100) NOT NULL DEFAULT ''",
            'iframe_url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'is_soon' => 'TINYINT NOT NULL DEFAULT 0', 'sort_order' => 'INT NOT NULL DEFAULT 0',
            'content' => 'MEDIUMTEXT NULL',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `tiles` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'cards' => ['cols' => [
            'section' => "VARCHAR(50) NOT NULL DEFAULT 'projekty'", 'tag' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'title' => "VARCHAR(255) NOT NULL DEFAULT ''", 'description' => 'TEXT NOT NULL', 'detail' => 'MEDIUMTEXT NOT NULL',
            'url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `cards` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'contacts' => ['cols' => [
            'icon' => "VARCHAR(100) NOT NULL DEFAULT 'circle-info'", 'label' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'value' => "VARCHAR(500) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `contacts` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'teachers' => ['cols' => [
            'name' => "VARCHAR(255) NOT NULL DEFAULT ''", 'url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `teachers` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'modes' => ['cols' => [
            'name' => "VARCHAR(255) NOT NULL DEFAULT ''", 'url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `modes` (`id` VARCHAR(32) NOT NULL, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'mode_buttons' => ['cols' => [
            'mode_id' => "VARCHAR(32) NOT NULL DEFAULT ''", 'name' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `mode_buttons` (`id` VARCHAR(32) NOT NULL, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'admin_users' => ['cols' => [
            'email' => "VARCHAR(190) NOT NULL DEFAULT ''", 'password_hash' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'label' => "VARCHAR(255) NOT NULL DEFAULT ''", 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'last_used_at' => 'DATETIME NULL',
            'pin_hash' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'role' => "VARCHAR(20) NOT NULL DEFAULT 'superadmin'",
            'avatar' => 'MEDIUMTEXT NULL', 'notif_seen' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `admin_users` (`id` $pk, `email` VARCHAR(190) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `email` (`email`)) DEFAULT CHARSET=utf8mb4"],
        'invites' => ['cols' => [
            'token_hash' => "CHAR(64) NOT NULL DEFAULT ''", 'label' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'expires_at' => 'DATETIME NULL', 'used_at' => 'DATETIME NULL',
            'email' => "VARCHAR(190) NOT NULL DEFAULT ''", 'role' => "VARCHAR(20) NOT NULL DEFAULT 'superadmin'", 'devices' => "VARCHAR(255) NOT NULL DEFAULT ''",
        ], 'create' => "CREATE TABLE IF NOT EXISTS `invites` (`id` $pk, `token_hash` CHAR(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `token_hash` (`token_hash`)) DEFAULT CHARSET=utf8mb4"],

        /* --- HitParáda: návrhy písniček (čekají na schválení v administraci) a hlasy (jeden hlas na písničku a studentské číslo) --- */
        'hit_songs' => ['cols' => [
            'title' => "VARCHAR(255) NOT NULL DEFAULT ''", 'artist' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'student_code' => "VARCHAR(20) NOT NULL DEFAULT ''", 'status' => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
            'student_name' => "VARCHAR(190) NOT NULL DEFAULT ''", 'student_class' => "VARCHAR(40) NOT NULL DEFAULT ''",
            'voter_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            /* 3 záložky: status approved = hlasování, week = hraje tento týden, played = už hrálo (pending/rejected = správa) */
            'votes_final' => 'INT NULL', 'played_at' => 'DATETIME NULL', 'week_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `hit_songs` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'hit_votes' => ['cols' => [
            'song_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'voter_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `hit_votes` (`id` $pk, `song_id` INT UNSIGNED NOT NULL DEFAULT 0, `voter_hash` CHAR(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `song_voter` (`song_id`, `voter_hash`)) DEFAULT CHARSET=utf8mb4"],

        /* --- Flappy: žebříček (herní jméno + skóre; token_hash zaručuje, že jedna hra jde zapsat jen jednou) --- */
        'flappy_scores' => ['cols' => [
            'name' => "VARCHAR(40) NOT NULL DEFAULT ''", 'score' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'mode' => "VARCHAR(20) NOT NULL DEFAULT 'classic'", 'entity' => "VARCHAR(40) NOT NULL DEFAULT ''",
            'token_hash' => "CHAR(64) NOT NULL DEFAULT ''", 'ip_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `flappy_scores` (`id` $pk, `token_hash` CHAR(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `token_hash` (`token_hash`)) DEFAULT CHARSET=utf8mb4"],

        /* --- Flappy: vlastní herní postavy přidané v administraci (jméno + obrázek jako data URI; obrázek se ve hře načítá přes api.php?resource=flappy&op=char_img) --- */
        'flappy_chars' => ['cols' => [
            'name' => "VARCHAR(40) NOT NULL DEFAULT ''", 'img' => 'MEDIUMTEXT NULL',
            'sort_order' => 'INT NOT NULL DEFAULT 0',
            'slug' => "VARCHAR(40) NOT NULL DEFAULT ''",          /* původní id vestavěných postav (sarlota, matous…), aby seděl uložený výběr hráčů */
            'scale' => 'DECIMAL(3,1) NOT NULL DEFAULT 3.5',        /* velikost postavy ve hře (násobek poloměru hitboxu) */
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'updated_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `flappy_chars` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],

        /* --- Dobrovolný účet v aplikaci pro studenty/učitele (jen přezdívka + hash hesla + synchronizovaná data; NEJSOU to účty Bakalářů) --- */
        'app_users' => ['cols' => [
            'nick' => "VARCHAR(24) NOT NULL DEFAULT ''", 'password_hash' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'data' => 'MEDIUMTEXT NULL', 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'updated_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
            /* Admin účet v aplikaci: přiděluje ho superadmin v administraci (záložka Aplikace). admin_tvs = čárkami oddělená ID televizí. */
            'consent_at' => 'DATETIME NULL',   /* GDPR: kdy uživatel při registraci udělil souhlas se zpracováním údajů */
            'is_admin' => 'TINYINT(1) NOT NULL DEFAULT 0', 'admin_tvs' => "VARCHAR(255) NOT NULL DEFAULT ''", 'admin_kiosk' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `app_users` (`id` $pk, `nick` VARCHAR(24) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `nick` (`nick`)) DEFAULT CHARSET=utf8mb4"],
        'app_tokens' => ['cols' => [
            'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'token_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'last_used_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `app_tokens` (`id` $pk, `token_hash` CHAR(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `token_hash` (`token_hash`)) DEFAULT CHARSET=utf8mb4"],

        /* --- Sdílená data pro televize (cichnovabrno) --- */
        'tvs' => ['cols' => [
            'name' => "VARCHAR(255) NOT NULL DEFAULT ''", 'current_mode' => "VARCHAR(32) NOT NULL DEFAULT 'standard'",
            'custom_url' => "VARCHAR(500) NOT NULL DEFAULT ''", 'settings' => 'MEDIUMTEXT NULL', 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `tvs` (`id` VARCHAR(32) NOT NULL, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'tv_modes' => ['cols' => [
            'name' => "VARCHAR(255) NOT NULL DEFAULT ''", 'url' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'created_by' => "VARCHAR(190) NOT NULL DEFAULT ''", 'sort_order' => 'INT NOT NULL DEFAULT 0',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `tv_modes` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'news' => ['cols' => [
            'title' => "VARCHAR(255) NOT NULL DEFAULT ''", 'body' => 'MEDIUMTEXT NULL', 'image' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'type' => "VARCHAR(50) NOT NULL DEFAULT ''", 'tv_ids' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `news` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'photos' => ['cols' => [
            'album' => "VARCHAR(255) NOT NULL DEFAULT ''", 'url' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'desc' => "VARCHAR(500) NOT NULL DEFAULT ''", 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `photos` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        /* Důvěryhodná zařízení pro 2FA (cookie s tokenem; v DB jen jeho hash) */
        'trusted_devices' => ['cols' => [
            'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'token_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            'label' => "VARCHAR(190) NOT NULL DEFAULT ''", 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
            'last_used_at' => 'DATETIME NULL', 'expires_at' => 'DATETIME NULL',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `trusted_devices` (`id` $pk, `token_hash` CHAR(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `token_hash` (`token_hash`)) DEFAULT CHARSET=utf8mb4"],
        'admin_notes' => ['cols' => [
            'kind' => "VARCHAR(10) NOT NULL DEFAULT 'task'", 'title' => "VARCHAR(255) NOT NULL DEFAULT ''", 'body' => 'MEDIUMTEXT NULL',
            'done' => 'TINYINT NOT NULL DEFAULT 0', 'pinned' => 'TINYINT NOT NULL DEFAULT 0', 'shared' => 'TINYINT NOT NULL DEFAULT 1',
            'color' => "VARCHAR(12) NOT NULL DEFAULT ''", 'priority' => 'TINYINT NOT NULL DEFAULT 0', 'due' => 'DATE NULL',
            'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'author' => "VARCHAR(190) NOT NULL DEFAULT ''", 'done_by' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'sort_order' => 'INT NOT NULL DEFAULT 0', 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'done_at' => 'DATETIME NULL',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `admin_notes` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'admin_notifs' => ['cols' => [
            'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'author' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'kind' => "VARCHAR(10) NOT NULL DEFAULT 'info'", 'title' => "VARCHAR(160) NOT NULL DEFAULT ''", 'body' => 'TEXT NULL',
            'to_user' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'created_at' => 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
        ], 'create' => "CREATE TABLE IF NOT EXISTS `admin_notifs` (`id` $pk, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4"],
        'user_devices' => ['cols' => [
            'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'device_id' => "VARCHAR(32) NOT NULL DEFAULT ''",
        ], 'create' => "CREATE TABLE IF NOT EXISTS `user_devices` (`id` $pk, `user_id` INT UNSIGNED NOT NULL DEFAULT 0, `device_id` VARCHAR(32) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `user_device` (`user_id`, `device_id`)) DEFAULT CHARSET=utf8mb4"],
    ];
}

/* Stav schématu: pro každou tabulku existence, počet řádků a chybějící sloupce. */
function db_schema_status(PDO $pdo): array {
    $out = [];
    foreach (db_schema_def() as $t => $def) {
        $row = ['table' => $t, 'exists' => false, 'rows' => null, 'missing' => [], 'error' => ''];
        try {
            $has = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetch();
            if ($has) {
                $row['exists'] = true;
                $have = [];
                foreach ($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll() as $c) $have[strtolower((string)$c['Field'])] = true;
                foreach (array_keys($def['cols']) as $col) if (empty($have[strtolower($col)])) $row['missing'][] = $col;
                $row['rows'] = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
            }
        } catch (Throwable $e) { $row['error'] = $e->getMessage(); }
        $out[] = $row;
    }
    return $out;
}

/* Vytvoří / doplní schéma. Vrací seznam provedených kroků a případných chyb. */
function db_ensure_schema(PDO $pdo, bool $force = false): array {
    static $done = false;
    $report = [];
    if ($done && !$force) return $report;
    $marker = sys_get_temp_dir() . '/cichnovainfo_schema_' . md5(__DIR__ . (defined('DB_NAME') ? DB_NAME : '') . json_encode(db_schema_def())) . '_v6';
    if (!$force && is_file($marker)) { $done = true; return $report; }
    $failed = false;
    foreach (db_schema_def() as $t => $def) {
        try {
            $has = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetch();
            if (!$has) { $pdo->exec($def['create']); $report[] = "Vytvořena tabulka $t"; }
            $have = [];
            foreach ($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll() as $c) $have[strtolower((string)$c['Field'])] = true;
            foreach ($def['cols'] as $col => $ddl) {
                if (empty($have[strtolower($col)])) { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$col` $ddl"); $report[] = "Přidán sloupec $t.$col"; }
            }
        } catch (Throwable $e) { $failed = true; $report[] = "CHYBA u tabulky $t: " . $e->getMessage(); }
    }
    /* výchozí nastavení (jen když chybí) */
    $defaults = [
        'active_mode_id' => 'native',
        'idle_timeout_ms' => '45000',
        'marquee_items' => '[]',
        'frame_hosts' => 'snxz.cz, parlamentcichnova.cz, ctrleurope.com',
        'hitparada_schedule' => '',
    ];
    try {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE `key` = ?');
        $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
        foreach ($defaults as $k => $v) {
            $chk->execute([$k]);
            if (!(int)$chk->fetchColumn()) { $ins->execute([$k, $v]); $report[] = "Doplněno nastavení $k"; }
        }
    } catch (Throwable $e) { $failed = true; $report[] = 'CHYBA u výchozího nastavení: ' . $e->getMessage(); }
    /* výchozí televize (jen když chybí) */
    try {
        $seedTv = $pdo->prepare('INSERT IGNORE INTO tvs (id, name, sort_order) VALUES (?, ?, ?)');
        foreach ([['vratnice', 'Vrátnice', 1], ['infocentrum', 'Infocentrum', 2], ['domovmladeze', 'Domov mládeže', 3]] as $tv) $seedTv->execute($tv);
    } catch (Throwable $e) { $failed = true; $report[] = 'CHYBA u výchozích televizí: ' . $e->getMessage(); }
    if (!$failed) { @file_put_contents($marker, date('c')); $done = true; }
    return $report;
}