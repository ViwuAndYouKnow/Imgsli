<?php
// Stores two pictures for 7 days and hands out a secret link to them.
// There is no database: the file names are the list, and the age of a file decides when it goes.
// Works on PHP 7.0 and newer.

define('DIR', __DIR__ . '/uploadedpics');
define('MAX_SIZE', 10 * 1024 * 1024);          // 10 MB per picture
define('TTL', 7 * 86400);                      // keep them for 7 days
define('MAX_TOTAL', 1024 * 1024 * 1024);       // 1 GB for everything together, so nobody can fill the server
define('MAX_PER_HOUR', 30);                    // links one visitor can make in an hour
define('DEBUG', false);                        // true: writes debug.log and turns on ?diag=1. Turn it off again afterwards

$MIME_EXT = array(
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif',
    'image/webp' => 'webp', 'image/avif' => 'avif', 'image/bmp' => 'bmp', 'image/x-ms-bmp' => 'bmp',
);

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');

function dbg($msg) {
    if (DEBUG) @file_put_contents(__DIR__ . '/debug.log', date('Y-m-d H:i:s') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}
function json_out($payload, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}
// The visitor gets a short answer. The details only go to the log
function fail($msg, $code = 400, $details = '') {
    dbg("FAIL $code: $msg $details");
    json_out(array('ok' => false, 'error' => $msg), $code);
}
set_exception_handler(function ($e) {
    dbg('EXCEPTION: ' . $e->getMessage() . ' @ ' . $e->getLine());
    json_out(array('ok' => false, 'error' => 'Something went wrong on the server.'), 500);
});

// "8M" from php.ini in bytes
function bytes($text) {
    $n = (int)$text;
    switch (strtolower(substr(trim($text), -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; }
    return $n > 0 ? $n : PHP_INT_MAX;
}
function limit_text() { return round(min(MAX_SIZE, bytes(ini_get('upload_max_filesize')), bytes(ini_get('post_max_size')) / 2) / 1048576, 1) . ' MB'; }

// The picture of one side, or null when it isn't there or is too old
function picture($id, $side) {
    foreach (glob(DIR . "/{$id}_{$side}.*") ?: array() as $file) if (filemtime($file) + TTL > time()) return $file;
    return null;
}
// Throws away what is too old and tells how much space the rest takes
function clean_up() {
    $total = 0;
    foreach (glob(DIR . '/*_*.*') ?: array() as $file) {
        if (@filemtime($file) + TTL <= time()) @unlink($file); else $total += (int)@filesize($file);
    }
    return $total;
}
// Counts links per visitor. Only a scrambled version of the address is kept, for an hour
function too_many() {
    $f = @fopen(DIR . '/.visits', 'c+');
    if (!$f) return false;
    flock($f, LOCK_EX);
    $who = substr(hash('sha256', (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . __DIR__ . date('Y-m-d')), 0, 16);
    $visits = json_decode((string)stream_get_contents($f), true) ?: array();
    foreach ($visits as $w => $times) {
        $visits[$w] = array_values(array_filter($times, function ($t) { return $t > time() - 3600; }));
        if (!$visits[$w]) unset($visits[$w]);
    }
    $mine = isset($visits[$who]) ? $visits[$who] : array();
    $full = count($mine) >= MAX_PER_HOUR;
    if (!$full) { $mine[] = time(); $visits[$who] = $mine; }
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($visits)); fclose($f);
    return $full;
}

/* Removes hidden information (where it was taken, which phone, when) from JPG, PNG and WebP.
   The picture itself is not touched, so there is no loss of quality. Gives null when it can't read the file */
function without_secrets($d, $mime) {
    $len = strlen($d);
    if ($mime === 'image/jpeg') {
        if (substr($d, 0, 2) !== "\xFF\xD8") return null;
        $out = "\xFF\xD8"; $i = 2; $turn = 1; $rest = '';
        while ($i + 4 <= $len) {
            if ($d[$i] !== "\xFF") return null;
            $m = ord($d[$i + 1]);
            if ($m === 0xFF) { $i++; continue; }
            if ($m === 0xDA) {                                          // the picture starts here. Stop at its end, phones hide more behind it
                $end = strpos($d, "\xFF\xD9", $i);
                $rest = $end === false ? substr($d, $i) . "\xFF\xD9" : substr($d, $i, $end + 2 - $i);
                break;
            }
            $size = unpack('n', substr($d, $i + 2, 2))[1] + 2;
            if ($size < 4 || $i + $size > $len) return null;
            $part = substr($d, $i, $size);
            if ($m === 0xE1 && substr($part, 4, 6) === "Exif\0\0") $turn = turned(substr($part, 10));
            // Keep: basics (E0), the colour profile (E2, only that kind), Adobe colours (EE), and everything that isn't extra information
            if ($m === 0xE0 || $m === 0xEE || ($m === 0xE2 && substr($part, 4, 11) === 'ICC_PROFILE') || ($m < 0xE0 && $m !== 0xFE) || ($m > 0xEF && $m !== 0xFE)) $out .= $part;
            $i += $size;
        }
        if ($rest === '') return null;
        // Phones save pictures sideways and note which way is up. Only that note goes back in
        if ($turn > 1) $out = "\xFF\xD8\xFF\xE1\x00\x22Exif\0\0" . way_up($turn) . substr($out, 2);
        return $out . $rest;
    }
    if ($mime === 'image/png') {
        $out = substr($d, 0, 8); $i = 8;
        while ($i + 12 <= $len) {
            $size = unpack('N', substr($d, $i, 4))[1] + 12; $type = substr($d, $i + 4, 4);
            if ($i + $size > $len) return null;
            if ($type === 'eXIf' && ($turn = turned(substr($d, $i + 8, $size - 12))) > 1) { $note = 'eXIf' . way_up($turn); $out .= pack('N', strlen($note) - 4) . $note . pack('N', crc32($note)); }
            if (!in_array($type, array('eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'), true)) $out .= substr($d, $i, $size);
            $i += $size;
            if ($type === 'IEND') return $out;
        }
        return null;
    }
    if ($mime === 'image/webp') {
        if (substr($d, 0, 4) !== 'RIFF' || substr($d, 8, 4) !== 'WEBP') return null;
        $out = ''; $i = 12;
        while ($i + 8 <= $len) {
            $type = substr($d, $i, 4); $size = unpack('V', substr($d, $i + 4, 4))[1]; $size += 8 + ($size & 1);
            $part = substr($d, $i, $size);
            if ($type === 'VP8X') $part[8] = chr(ord($part[8]) & ~0x0C);          // "there is extra information": not anymore
            if ($type !== 'EXIF' && $type !== 'XMP ') $out .= $part;
            $i += $size;
        }
        return $out === '' ? null : 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
    }
    return $d;
}
// An Exif note that says which way is up and nothing else
function way_up($turn) { return "MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00" . chr($turn) . "\x00\x00\x00\x00\x00\x00"; }
// Which way is up, 1 to 8, from the Exif note
function turned($t) {
    $n = substr($t, 0, 2) === 'II' ? 'v' : 'n'; $N = $n === 'v' ? 'V' : 'N';
    if (strlen($t) < 10) return 1;
    $at = unpack($N, substr($t, 4, 4))[1];
    if ($at + 2 > strlen($t)) return 1;
    $count = unpack($n, substr($t, $at, 2))[1];
    for ($k = 0; $k < $count; $k++) {
        $e = substr($t, $at + 2 + $k * 12, 12);
        if (strlen($e) < 12) break;
        if (unpack($n, $e)[1] === 0x0112) { $v = unpack($n, substr($e, 8, 2))[1]; return $v >= 1 && $v <= 8 ? $v : 1; }
    }
    return 1;
}

if (!is_dir(DIR) && !@mkdir(DIR, 0755, true)) fail('The server has no place to store pictures.', 500, DIR);
// Nobody gets in through the front door, only through this file
if (!is_file(DIR . '/.htaccess')) @file_put_contents(DIR . '/.htaccess', "RewriteEngine On\nRewriteRule ^ - [F]\n");

$method = $_SERVER['REQUEST_METHOD'];

if (DEBUG && isset($_GET['diag'])) json_out(array(
    'php' => PHP_VERSION, 'can_store' => is_writable(DIR), 'fileinfo' => extension_loaded('fileinfo'), 'per_picture' => limit_text(),
    'upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'), 'stored_mb' => round(clean_up() / 1048576, 1),
));

/* ---------- open a link ---------- */
if ($method === 'GET' || $method === 'HEAD') {
    $id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
    $before = $after = null;
    if (preg_match('/\A[a-f0-9]{32}\z/', $id)) { $before = picture($id, 'before'); $after = picture($id, 'after'); }
    if (!$before || !$after) fail('This link has expired or never existed.', 404);

    if (isset($_GET['img'])) {
        $file = $_GET['img'] === 'after' ? $after : $before;
        header('Content-Type: ' . (array_search(pathinfo($file, PATHINFO_EXTENSION), $MIME_EXT, true) ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($file));
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, max-age=3600');
        if ($method === 'GET') readfile($file);
        exit;
    }
    json_out(array('ok' => true, 'expiresAt' => min(filemtime($before), filemtime($after)) + TTL));
}

/* ---------- make a link ---------- */
if ($method !== 'POST') fail('Method not allowed.', 405);
if (empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) fail('Too large. The limit is ' . limit_text() . ' per picture.', 413, $_SERVER['CONTENT_LENGTH']);
if (!isset($_FILES['before'], $_FILES['after'])) fail('Both pictures are needed.', 422);

$pictures = array();
foreach (array('before', 'after') as $side) {
    $f = $_FILES[$side];
    if (!is_int($f['error'])) fail('One picture per side, please.', 422);
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > MAX_SIZE) fail("The $side picture is too large. The limit is " . limit_text() . '.', 413);
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) fail("The $side picture didn't arrive. Try again.", 422, 'code ' . $f['error']);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($f['tmp_name']);
    if (!isset($MIME_EXT[$mime])) fail('Only PNG, JPG, GIF, WebP, AVIF or BMP pictures are allowed.', 415, $mime);
    $clean = without_secrets((string)file_get_contents($f['tmp_name']), $mime);
    if ($clean === null) fail("The $side picture seems to be damaged.", 422, $mime);
    $pictures[$side] = array($MIME_EXT[$mime], $clean);
}
if (too_many()) fail("That's a lot of links. Try again in an hour.", 429);
if (clean_up() + strlen($pictures['before'][1]) + strlen($pictures['after'][1]) > MAX_TOTAL) fail('The server is full right now. Try again tomorrow.', 507);

$id = bin2hex(random_bytes(16));
foreach ($pictures as $side => $p) {
    if (@file_put_contents(DIR . "/{$id}_{$side}.{$p[0]}", $p[1]) !== strlen($p[1])) {
        foreach (glob(DIR . "/{$id}_*") ?: array() as $half) @unlink($half);
        fail('Could not store the pictures.', 500);
    }
}
dbg('CREATED ' . $id);
json_out(array('ok' => true, 'id' => $id));
