<?php
/* Photo upload (owner or admin). The browser already shrinks photos and converts them to WebP. */
require dirname(__FILE__) . '/lib.php';
bm_require_post();
bm_need();

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) < 12) {
    bm_json_out(array('error' => 'No file received'), 400);
}
if (strlen($raw) > 12 * 1024 * 1024) {
    bm_json_out(array('error' => 'File too large (max 12 MB)'), 413);
}
$orig = isset($_SERVER['HTTP_X_FILENAME']) ? (string)$_SERVER['HTTP_X_FILENAME'] : '';
$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
$ok = false;
if ($ext === 'jpg' || $ext === 'jpeg') {
    $ok = (substr($raw, 0, 2) === "\xFF\xD8");
} elseif ($ext === 'png') {
    $ok = (substr($raw, 1, 3) === 'PNG');
} elseif ($ext === 'gif') {
    $ok = (substr($raw, 0, 3) === 'GIF');
} elseif ($ext === 'webp') {
    $ok = (substr($raw, 0, 4) === 'RIFF' && substr($raw, 8, 4) === 'WEBP');
}
if (!$ok) {
    bm_json_out(array('error' => 'Use a JPG, PNG, WebP or GIF image'), 400);
}
if (!is_dir(BM_UPLOADS)) {
    @mkdir(BM_UPLOADS, 0755, true);
}
$name = base_convert((string)time(), 10, 36) . bm_random_hex(6) . '.' . $ext;
if (@file_put_contents(BM_UPLOADS . '/' . $name, $raw) === false) {
    bm_json_out(array('error' => 'Could not save the photo. Check that the uploads folder is writable.'), 500);
}
bm_json_out(array('url' => '/uploads/' . $name));
