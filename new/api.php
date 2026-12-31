<?php
// Batal Toys: keeps toys, texts and photos in the data/ and media/ folders. No database needed.
ini_set('display_errors', '0');
require __DIR__ . '/config.php';
const GUARD = "<?php http_response_code(404); exit; ?>\n"; // saved files can never be read from the web
$DATA = __DIR__ . '/data'; $MEDIA = __DIR__ . '/media';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function out($x, $code = 200) { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function bad($e, $code = 400) { out(['error' => $e], $code); }
function readf($name) { global $DATA; $f = "$DATA/$name.php"; if (!is_file($f)) return null; $t = file_get_contents($f); if ($t === false) bad('storage', 500); $j = json_decode(substr($t, strlen(GUARD)), true); if (!is_array($j)) bad('storage', 500); return $j; }
function writef($name, $v) { global $DATA; $j = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); if ($j === false) bad('bad'); $tmp = "$DATA/$name." . bin2hex(random_bytes(6)) . '.tmp.php'; if (@file_put_contents($tmp, GUARD . $j) === false || !@rename($tmp, "$DATA/$name.php")) { @unlink($tmp); bad('storage', 500); } if (function_exists('opcache_invalidate')) @opcache_invalidate("$DATA/$name.php", true); }
function locked($fn) { global $DATA; $h = @fopen("$DATA/lock.php", 'c'); if (!$h || !flock($h, LOCK_EX)) bad('storage', 500); $r = $fn(); flock($h, LOCK_UN); return $r; }
function store() { $s = readf('store'); if ($s === null && is_file(__DIR__ . '/start.php')) $s = json_decode(substr(file_get_contents(__DIR__ . '/start.php'), strlen(GUARD)), true); return $s ?? ['products' => [], 'settings' => null, 'cats' => null]; }

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
function sess() { global $https; if (session_status() === PHP_SESSION_ACTIVE) return; session_name('batal_owner'); session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']); ini_set('session.use_strict_mode', '1'); session_start(); }
function owner() { sess(); $o = readf('owner'); return $o && isset($_SESSION['v']) && hash_equals($o['v'], $_SESSION['v']); }
function enter($o) { sess(); session_regenerate_id(true); $_SESSION['v'] = $o['v']; }
// at most 8 wrong tries per visitor every 15 minutes
function guard_try($check) { return locked(function () use ($check) { $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''); $t = array_filter(readf('tries') ?? [], function ($x) { return $x[1] > time() - 900; }); if (($t[$ip][0] ?? 0) >= 8) bad('wait', 429); if ($check()) { unset($t[$ip]); writef('tries', $t); return true; } $t[$ip] = [($t[$ip][0] ?? 0) + 1, time()]; writef('tries', $t); return false; }); }
function newpass($p) { if (!is_string($p) || strlen($p) < 10 || strlen($p) > 200) bad('short'); $o = ['hash' => password_hash($p, PASSWORD_DEFAULT), 'v' => bin2hex(random_bytes(16))]; writef('owner', $o); return $o; }

$a = $_GET['a'] ?? '';
if ($a === 'shop') { $s = store(); $s['products'] = array_values(array_filter($s['products'], function ($p) { return empty($p['hidden']); })); $s['ready'] = readf('owner') !== null; out($s); }
if ($a === 'me') out(['setup' => readf('owner') === null, 'owner' => owner(), 'writable' => is_writable($DATA) && is_writable($MEDIA)]);

// everything below changes something: the header can only be sent by this site's own pages
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_SHOP'] ?? '') !== '1') bad('method', 405);
if ($a !== 'upload') { $in = json_decode(file_get_contents('php://input'), true); if (!is_array($in)) bad('bad'); }

if ($a === 'setup') {
  if (readf('owner') !== null) bad('done', 403);
  if (!guard_try(function () use ($in, $SETUP_CODE) { return is_string($in['code'] ?? null) && $SETUP_CODE !== '' && hash_equals($SETUP_CODE, trim($in['code'])); })) bad('code', 403);
  enter(locked(function () use ($in) { if (readf('owner') !== null) bad('done', 403); return newpass($in['password'] ?? ''); })); out(['ok' => true]);
}
if ($a === 'login') { $o = readf('owner'); if (!$o || !guard_try(function () use ($o, $in) { return is_string($in['password'] ?? null) && password_verify($in['password'], $o['hash']); })) bad('password', 403); enter($o); out(['ok' => true]); }

if (!owner()) bad('login', 401);
$id = function ($x) { if (!is_string($x) || !preg_match('/^[a-z0-9-]{1,80}$/i', $x)) bad('bad'); return $x; };
switch ($a) {
  case 'logout': $_SESSION = []; session_destroy(); out(['ok' => true]);
  case 'pass': enter(locked(function () use ($in) { return newpass($in['password'] ?? ''); })); out(['ok' => true]);
  case 'all': $s = store(); $s['products'] = array_values($s['products']); out($s);
  case 'put': $list = $in['products'] ?? null; if (!is_array($list) || count($list) > 3000) bad('bad'); foreach ($list as $p) { if (!is_array($p)) bad('bad'); $id($p['id'] ?? null); }
    locked(function () use ($list) { $s = store(); foreach ($list as $p) $s['products'][$p['id']] = $p; uasort($s['products'], function ($x, $y) { return ($x['sort'] ?? 0) <=> ($y['sort'] ?? 0); }); writef('store', $s); }); out(['ok' => true]);
  case 'del': $i = $id($in['id'] ?? null); locked(function () use ($i) { $s = store(); unset($s['products'][$i]); writef('store', $s); }); out(['ok' => true]);
  case 'set': $k = $in['id'] ?? ''; if (!in_array($k, ['settings', 'cats'], true) || !is_array($in['data'] ?? null)) bad('bad'); locked(function () use ($k, $in) { $s = store(); $s[$k] = $in['data']; writef('store', $s); }); out(['ok' => true]);
  case 'rm': foreach ((array)($in['files'] ?? []) as $f) if (is_string($f) && preg_match('#^media/([a-f0-9]{32}\.(jpg|png|webp|mp4|webm|mov))$#', $f, $m)) @unlink("$MEDIA/$m[1]"); out(['ok' => true]);
  case 'upload':
    $f = $_FILES['file'] ?? null; if (!$f || $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) out(['error' => 'big', 'max' => ini_get('upload_max_filesize')], 413);
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) bad('upload');
    $h = file_get_contents($f['tmp_name'], false, null, 0, 16); $ext = null; $img = @getimagesize($f['tmp_name']);
    if ($img) $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$img[2]] ?? null;
    elseif (substr($h, 4, 4) === 'ftyp') $ext = substr($h, 8, 2) === 'qt' ? 'mov' : 'mp4';
    elseif (substr($h, 0, 4) === "\x1A\x45\xDF\xA3") $ext = 'webm';
    if (!$ext) bad('type'); $n = bin2hex(random_bytes(16)) . ".$ext"; if (!move_uploaded_file($f['tmp_name'], "$MEDIA/$n")) bad('storage', 500); @chmod("$MEDIA/$n", 0644); out(['url' => "media/$n"]);
}
bad('unknown', 404);
