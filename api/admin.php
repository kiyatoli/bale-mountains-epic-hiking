<?php
/* Dashboard data: counters, messages and reviews (owner or admin). */
require dirname(__FILE__) . '/lib.php';

$a = isset($_GET['a']) ? $_GET['a'] : '';
$id = isset($_GET['id']) ? preg_replace('/[^A-Za-z0-9]/', '', $_GET['id']) : '';
bm_need();

if ($a === 'stats') {
    $ms = bm_arr(bm_read('messages', array()));
    $rv = bm_arr(bm_read('reviews', array()));
    $unread = 0;
    foreach ($ms as $m) {
        if (empty($m['read'])) {
            $unread++;
        }
    }
    $appr = 0;
    foreach ($rv as $r) {
        if (!empty($r['approved'])) {
            $appr++;
        }
    }
    $c = bm_read_json(BM_CONTENT . '/content.json', array());
    bm_json_out(array('messages' => count($ms), 'unread' => $unread, 'reviews' => $appr, 'pending' => count($rv) - $appr, 'gallery' => count(bm_arr(bm_get($c, 'gallery', array())))));
}

if ($a === 'messages') {
    bm_json_out(array_values(bm_arr(bm_read('messages', array()))));
}

if ($a === 'reviews') {
    bm_json_out(array_values(bm_arr(bm_read('reviews', array()))));
}

bm_require_post();

if ($a === 'msg_read' || $a === 'msg_del') {
    $lock = bm_lock();
    $list = bm_arr(bm_read('messages', array()));
    $out = array();
    foreach ($list as $m) {
        if (isset($m['id']) && $m['id'] === $id) {
            if ($a === 'msg_read') {
                $m['read'] = true;
                $out[] = $m;
            }
        } else {
            $out[] = $m;
        }
    }
    bm_write('messages', $out);
    bm_unlock($lock);
    bm_json_out(array('ok' => true));
}

if ($a === 'review_add' || $a === 'review_set' || $a === 'review_del') {
    $b = bm_body(10000);
    $lock = bm_lock();
    $list = bm_arr(bm_read('reviews', array()));
    if ($a === 'review_add') {
        $rating = (int)bm_num(bm_get($b, 'rating', 5), 1, 5);
        array_unshift($list, array('id' => bm_uid(), 'ts' => round(microtime(true) * 1000), 'name' => bm_str(bm_get($b, 'name'), 60),
            'country' => bm_str(bm_get($b, 'country'), 40), 'rating' => $rating, 'text' => bm_str(bm_get($b, 'text'), 800), 'approved' => true));
        $out = $list;
    } else {
        $out = array();
        foreach ($list as $r) {
            if (isset($r['id']) && $r['id'] === $id) {
                if ($a === 'review_set') {
                    $r['approved'] = !empty($b['approved']);
                    $out[] = $r;
                }
            } else {
                $out[] = $r;
            }
        }
    }
    bm_write('reviews', $out);
    bm_unlock($lock);
    bm_publish_reviews();
    bm_json_out(array('ok' => true));
}

bm_json_out(array('error' => 'Unknown action'), 404);
