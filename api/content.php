<?php
/* Website content: read (public), save everything (admin only), save gallery (owner or admin). */
require dirname(__FILE__) . '/lib.php';

$a = isset($_GET['a']) ? $_GET['a'] : 'get';
$file = BM_CONTENT . '/content.json';

if ($a === 'get') {
    $raw = is_file($file) ? @file_get_contents($file) : false;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo ($raw === false || $raw === '') ? '{}' : $raw;
    exit;
}

bm_require_post();

if ($a === 'save') {
    bm_need('full');
    $c = bm_clean_content(bm_body(3000000));
    if ($c === null) {
        bm_json_out(array('error' => 'Invalid content'), 400);
    }
    $lock = bm_lock();
    $old = bm_read_json($file, array());
    $c['gallery'] = bm_clean_gallery(bm_get($old, 'gallery', array()));
    $ok = bm_write_json($file, $c);
    bm_unlock($lock);
    if (!$ok) {
        bm_json_out(array('error' => 'Could not write content/content.json. Check that the content folder is writable.'), 500);
    }
    bm_regen_ld($c);
    bm_json_out(array('ok' => true));
}

if ($a === 'gallery') {
    bm_need();
    $b = bm_body(1000000);
    $lock = bm_lock();
    $c = bm_read_json($file, array());
    $c['gallery'] = bm_clean_gallery(bm_get($b, 'gallery', array()));
    $ok = bm_write_json($file, $c);
    bm_unlock($lock);
    if (!$ok) {
        bm_json_out(array('error' => 'Could not write content/content.json. Check that the content folder is writable.'), 500);
    }
    bm_json_out(array('ok' => true));
}

bm_json_out(array('error' => 'Unknown action'), 404);
