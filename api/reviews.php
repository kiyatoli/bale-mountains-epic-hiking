<?php
/* Reviews: anyone can read the approved ones and submit a new one (it waits for approval). */
require dirname(__FILE__) . '/lib.php';

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $f = BM_CONTENT . '/reviews.json';
    $raw = is_file($f) ? @file_get_contents($f) : false;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo ($raw === false || $raw === '') ? '[]' : $raw;
    exit;
}

bm_require_post();
if (bm_rate('review', 4, 3600)) {
    bm_json_out(array('error' => 'Too many reviews from this connection.'), 429);
}
$b = bm_body(10000);
if (!empty($b['website'])) {
    bm_json_out(array('ok' => true));
}
$rating = (int)round(is_numeric(bm_get($b, 'rating', 5)) ? (float)$b['rating'] : 5);
if ($rating < 1) {
    $rating = 1;
}
if ($rating > 5) {
    $rating = 5;
}
$r = array(
    'id' => bm_uid(), 'ts' => round(microtime(true) * 1000), 'name' => trim(bm_str(bm_get($b, 'name'), 60)),
    'country' => trim(bm_str(bm_get($b, 'country'), 40)), 'rating' => $rating, 'text' => trim(bm_str(bm_get($b, 'text'), 800)), 'approved' => false,
);
if ($r['name'] === '' || strlen($r['text']) < 10) {
    bm_json_out(array('error' => 'Please add your name and a few words about your trip.'), 400);
}
$lock = bm_lock();
$list = bm_read('reviews', array());
if (!is_array($list)) {
    $list = array();
}
array_unshift($list, $r);
$saved = bm_write('reviews', array_slice($list, 0, 1000));
bm_unlock($lock);
if (!$saved) {
    bm_json_out(array('error' => 'Sorry, your review could not be saved.'), 500);
}
bm_json_out(array('ok' => true));
