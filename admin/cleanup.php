<?php
/* ==========================================================================
   Úklid po staré administraci.
   Smaže zbytky původní administrace, které na serveru zůstaly po předchozím
   nahrání (ZIP při rozbalení nic nemaže). Po úspěchu se sám odstraní.

   Použití:  https://<váš web>/admin/cleanup.php   (po přihlášení do administrace)
   ========================================================================== */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    @session_start(['read_and_close' => true]);
}

if (empty($_SESSION['admin_user_id'])) {
    http_response_code(401);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Úklid</title>';
    echo '<body style="font-family:system-ui;padding:40px;max-width:640px;margin:auto">';
    echo '<h1>Úklid staré administrace</h1>';
    echo '<p>Nejste přihlášen. Přihlaste se do administrace a stránku otevřete znovu.</p>';
    echo '<p><a href="/admin/">Přejít do administrace</a></p>';
    exit;
}

$base = realpath(__DIR__);
$targets = [
    'editor',            // složka původní administrace
    'cs-theme.css',
    'admin-ui.css',
    'notes.css',
    'notes.js',
    'native.js',
    'native2.js',
    'panely.js',
    'prezentace.js',
    'legacy.html',
    'lite.html',
    'login-classic.html',
];

function removePath(string $path): bool
{
    if (is_link($path) || is_file($path)) {
        return @unlink($path);
    }
    if (!is_dir($path)) {
        return true;
    }
    $items = @scandir($path);
    if ($items === false) {
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        removePath($path . DIRECTORY_SEPARATOR . $item);
    }
    return @rmdir($path);
}

$removed = [];
$failed = [];

foreach ($targets as $target) {
    $path = $base . DIRECTORY_SEPARATOR . $target;
    if (!file_exists($path) && !is_link($path)) {
        continue;
    }
    $real = realpath($path);
    if ($real === false || strpos($real, $base) !== 0) {
        $failed[] = $target . ' (mimo složku administrace)';
        continue;
    }
    if (removePath($real)) {
        $removed[] = $target;
    } else {
        $failed[] = $target;
    }
}

/* úklid sebe sama */
$selfDeleted = @unlink(__FILE__);

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Úklid staré administrace</title>
<style>
  body{font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f9fafb;color:#1d2939;margin:0;padding:40px 20px}
  .box{max-width:680px;margin:0 auto;background:#fff;border:1px solid #e4e7ec;border-radius:16px;padding:28px;box-shadow:0 1px 2px rgba(16,24,40,.05)}
  h1{font-size:22px;margin:0 0 6px}
  p{color:#667085;line-height:1.6}
  ul{line-height:1.8}
  .ok{color:#039855;font-weight:600}
  .bad{color:#d92d20;font-weight:600}
  code{background:#f2f4f7;border-radius:5px;padding:1px 5px;font-size:12.5px}
  a.btn{display:inline-block;margin-top:18px;background:#ed6b06;color:#fff;text-decoration:none;padding:11px 18px;border-radius:10px;font-weight:600}
</style>
</head>
<body>
<div class="box">
  <h1>Úklid staré administrace</h1>
  <?php if ($removed): ?>
    <p class="ok">Odstraněno:</p>
    <ul><?php foreach ($removed as $r) { echo '<li><code>' . htmlspecialchars($r, ENT_QUOTES, 'UTF-8') . '</code></li>'; } ?></ul>
  <?php else: ?>
    <p>Nic k odstranění – stará administrace už na serveru není.</p>
  <?php endif; ?>
  <?php if ($failed): ?>
    <p class="bad">Nepodařilo se odstranit:</p>
    <ul><?php foreach ($failed as $f) { echo '<li><code>' . htmlspecialchars($f, ENT_QUOTES, 'UTF-8') . '</code></li>'; } ?></ul>
    <p>Smažte je ručně přes FTP nebo správce souborů.</p>
  <?php endif; ?>
  <p><?php echo $selfDeleted ? 'Tento úklidový soubor se sám smazal.' : 'Soubor <code>cleanup.php</code> se nepodařilo smazat – odstraňte ho ručně.'; ?></p>
  <a class="btn" href="/admin/">Otevřít administraci</a>
</div>
</body>
</html>
