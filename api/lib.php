<?php
/*
 * Bale Mountains Epic Hiking - shared helpers for the PHP API.
 * Works on standard shared hosting (PHP 5.6 or newer, no database needed).
 */
@ini_set('display_errors', '0');
error_reporting(0);

if (!defined('BM_ROOT')) {
    define('BM_ROOT', dirname(dirname(__FILE__)));
}
define('BM_PRIVATE', BM_ROOT . '/private');
define('BM_CONTENT', BM_ROOT . '/content');
define('BM_UPLOADS', BM_ROOT . '/uploads');
define('BM_DEFAULT_SITE', 'https://balemountainsepichiking.com');

/* ---------- settings (config.php is optional) ---------- */
function bm_config($key, $default = '')
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = array();
        $file = BM_ROOT . '/config.php';
        if (is_file($file)) {
            $r = include $file;
            if (is_array($r)) {
                $cfg = $r;
            }
        }
    }
    return isset($cfg[$key]) ? $cfg[$key] : $default;
}

/* ---------- small utilities ---------- */
function bm_random_hex($n)
{
    if (function_exists('random_bytes')) {
        try {
            return bin2hex(random_bytes($n));
        } catch (Exception $e) {
        }
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = openssl_random_pseudo_bytes($n);
        if ($b !== false) {
            return bin2hex($b);
        }
    }
    $s = '';
    for ($i = 0; $i < $n; $i++) {
        $s .= sprintf('%02x', mt_rand(0, 255));
    }
    return $s;
}

function bm_uid()
{
    return substr(bm_random_hex(6), 0, 12);
}

function bm_https()
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

function bm_ip()
{
    if (bm_config('trust_proxy', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $p = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($p[0]);
    }
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

function bm_str($v, $n)
{
    if (!is_scalar($v)) {
        return '';
    }
    $s = (string)$v;
    if ($s === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $n, 'UTF-8');
    }
    if (preg_match('/^.{0,' . (int)$n . '}/us', $s, $m)) {
        return $m[0];
    }
    return '';
}

function bm_arr($a)
{
    return is_array($a) ? $a : array();
}

function bm_get($a, $k, $d = '')
{
    return (is_array($a) && isset($a[$k])) ? $a[$k] : $d;
}

function bm_num($v, $min, $max)
{
    $n = is_numeric($v) ? (float)$v : 0;
    if ($n < $min) {
        $n = $min;
    }
    if ($n > $max) {
        $n = $max;
    }
    return ($n == floor($n)) ? (int)$n : $n;
}

/* ---------- JSON output / input ---------- */
function bm_json_out($data, $code = 200)
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($j === false) {
        $j = '{"error":"Could not encode the response"}';
    }
    echo $j;
    exit;
}

function bm_body($max = 3000000)
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return array();
    }
    if (strlen($raw) > $max) {
        bm_json_out(array('error' => 'Request too large'), 413);
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : array();
}

function bm_require_post()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        bm_json_out(array('error' => 'Use POST'), 405);
    }
}

/* ---------- file storage ---------- */
function bm_write_file($path, $data)
{
    $tmp = $path . '.tmp' . mt_rand(1000, 9999);
    $fp = @fopen($tmp, 'wb');
    if (!$fp) {
        return false;
    }
    $ok = (fwrite($fp, $data) !== false);
    fclose($fp);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        $ok = @copy($tmp, $path);
        @unlink($tmp);
        return $ok;
    }
    return true;
}

function bm_lock()
{
    $f = @fopen(BM_PRIVATE . '/.lock', 'c');
    if ($f) {
        @flock($f, LOCK_EX);
    }
    return $f;
}

function bm_unlock($f)
{
    if ($f) {
        @flock($f, LOCK_UN);
        @fclose($f);
    }
}

/* private data: stored as .php files that start with "exit;" so they can never be read from the web */
function bm_read($name, $default)
{
    $p = BM_PRIVATE . '/' . $name . '.php';
    if (!is_file($p)) {
        return $default;
    }
    $raw = @file_get_contents($p);
    if ($raw === false) {
        return $default;
    }
    $i = strpos($raw, "\n");
    if ($i === false) {
        return $default;
    }
    $d = json_decode(substr($raw, $i + 1), true);
    return ($d === null) ? $default : $d;
}

function bm_write($name, $data)
{
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($j === false) {
        return false;
    }
    return bm_write_file(BM_PRIVATE . '/' . $name . '.php', "<?php exit; ?>\n" . $j);
}

/* public data (content and approved reviews) */
function bm_read_json($path, $default)
{
    if (!is_file($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return $default;
    }
    $d = json_decode($raw, true);
    return ($d === null) ? $default : $d;
}

function bm_write_json($path, $data)
{
    $j = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($j === false) {
        return false;
    }
    return bm_write_file($path, $j);
}

function bm_site_url()
{
    $cfg = bm_config('site_url', '');
    if ($cfg) {
        return rtrim($cfg, '/');
    }
    $s = bm_read('site', null);
    if (is_array($s) && !empty($s['url'])) {
        return rtrim($s['url'], '/');
    }
    return BM_DEFAULT_SITE;
}

/* ---------- rate limiting ---------- */
function bm_rate($key, $max, $window)
{
    $k = $key . '|' . bm_ip();
    $lock = bm_lock();
    $d = bm_read('rate', array());
    if (!is_array($d)) {
        $d = array();
    }
    $now = time();
    $arr = isset($d[$k]) && is_array($d[$k]) ? $d[$k] : array();
    $keep = array();
    foreach ($arr as $t) {
        if ($now - (int)$t < $window) {
            $keep[] = (int)$t;
        }
    }
    $keep[] = $now;
    $d[$k] = $keep;
    foreach ($d as $kk => $v) {
        if (!is_array($v) || count($v) === 0 || $now - (int)end($v) > 3600) {
            unset($d[$kk]);
        }
    }
    bm_write('rate', $d);
    bm_unlock($lock);
    return count($keep) > $max;
}

/* ---------- accounts and sessions (signed cookies, no PHP sessions needed) ---------- */
function bm_secret()
{
    static $s = null;
    if ($s === null) {
        $r = bm_read('secret', null);
        $s = (is_array($r) && isset($r['k'])) ? $r['k'] : 'not-installed';
    }
    return $s;
}

function bm_sign($v)
{
    return hash_hmac('sha256', $v, bm_secret());
}

function bm_users()
{
    $u = bm_read('users', array());
    return is_array($u) ? $u : array();
}

function bm_user_by_role($role)
{
    foreach (bm_users() as $u) {
        if (isset($u['role']) && $u['role'] === $role) {
            return $u;
        }
    }
    return null;
}

function bm_session($role)
{
    $name = 'bm_' . $role;
    if (empty($_COOKIE[$name])) {
        return null;
    }
    $parts = explode('.', (string)$_COOKIE[$name]);
    if (count($parts) !== 3) {
        return null;
    }
    $e = $parts[0];
    $v = $parts[1];
    $s = $parts[2];
    if ((int)$e < time()) {
        return null;
    }
    if (!hash_equals(bm_sign($role . $e . $v), $s)) {
        return null;
    }
    $u = bm_user_by_role($role);
    if (!$u || (string)$u['v'] !== $v) {
        return null;
    }
    return $u;
}

function bm_set_cookie($role, $u)
{
    $e = time() + 12 * 3600;
    $val = $e . '.' . $u['v'] . '.' . bm_sign($role . $e . $u['v']);
    header('Set-Cookie: bm_' . $role . '=' . $val . '; Path=/; Max-Age=43200; HttpOnly; SameSite=Strict' . (bm_https() ? '; Secure' : ''), false);
}

function bm_clear_cookie($role)
{
    header('Set-Cookie: bm_' . $role . '=; Path=/; Max-Age=0; HttpOnly; SameSite=Strict', false);
}

function bm_caller()
{
    $want = isset($_SERVER['HTTP_X_ROLE']) ? $_SERVER['HTTP_X_ROLE'] : '';
    if ($want === 'admin' || $want === 'owner') {
        return bm_session($want);
    }
    $u = bm_session('owner');
    return $u ? $u : bm_session('admin');
}

/* $level 'full' = the admin only. Anything else = owner or admin. */
function bm_need($level = '')
{
    $u = bm_caller();
    if (!$u) {
        bm_json_out(array('error' => 'Please sign in'), 401);
    }
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET') {
        if (!isset($_SERVER['HTTP_X_ADMIN']) || $_SERVER['HTTP_X_ADMIN'] !== '1') {
            bm_json_out(array('error' => 'Bad request'), 403);
        }
    }
    if ($level === 'full' && $u['role'] !== 'admin') {
        bm_json_out(array('error' => 'Admin access only'), 403);
    }
    return $u;
}

function bm_valid_username($u)
{
    return is_string($u) && preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $u) === 1;
}

/* ---------- content cleaning (same rules as the original Node version) ---------- */
function bm_img_ok($u)
{
    if (!is_string($u)) {
        return false;
    }
    if ($u === '') {
        return true;
    }
    return preg_match('#^(/uploads/[A-Za-z0-9_.-]+|https://[^\s"\'<>]+)$#', $u) === 1;
}

function bm_img($u)
{
    return bm_img_ok($u) ? $u : '';
}

function bm_each($a, $n)
{
    $out = array();
    $i = 0;
    foreach (bm_arr($a) as $x) {
        if ($i++ >= $n) {
            break;
        }
        $out[] = is_array($x) ? $x : array();
    }
    return $out;
}

function bm_strs($a, $n, $len)
{
    $out = array();
    $i = 0;
    foreach (bm_arr($a) as $x) {
        if ($i++ >= $n) {
            break;
        }
        $out[] = bm_str($x, $len);
    }
    return $out;
}

function bm_clean_gallery($g)
{
    $out = array();
    foreach (bm_each($g, 300) as $x) {
        $url = isset($x['url']) ? $x['url'] : '';
        if (is_string($url) && $url !== '' && bm_img_ok($url)) {
            $out[] = array('url' => $url, 'cap' => bm_str(bm_get($x, 'cap'), 120));
        }
    }
    return $out;
}

function bm_clean_content($c)
{
    if (!is_array($c)) {
        return null;
    }
    $o = array();

    $text = array();
    foreach (bm_arr(bm_get($c, 'text', array())) as $k => $v) {
        $text[bm_str($k, 60)] = bm_str($v, 6000);
    }
    $o['text'] = count($text) ? $text : new stdClass();

    $images = array();
    foreach (bm_arr(bm_get($c, 'images', array())) as $k => $v) {
        if (bm_img_ok($v)) {
            $images[bm_str($k, 60)] = $v;
        }
    }
    $o['images'] = count($images) ? $images : new stdClass();

    $o['packages'] = array();
    foreach (bm_each(bm_get($c, 'packages', array()), 60) as $p) {
        $id = isset($p['id']) && $p['id'] !== '' ? $p['id'] : bm_uid();
        $unit = isset($p['unit']) && $p['unit'] !== '' ? $p['unit'] : 'Days';
        $o['packages'][] = array(
            'id' => bm_str($id, 30), 'days' => bm_str(bm_get($p, 'days'), 10), 'unit' => bm_str($unit, 30),
            'title' => bm_str(bm_get($p, 'title'), 160), 'route' => bm_str(bm_get($p, 'route'), 300),
            'meta' => bm_strs(bm_get($p, 'meta', array()), 4, 60), 'highlights' => bm_strs(bm_get($p, 'highlights', array()), 10, 140),
            'price' => bm_str(bm_get($p, 'price'), 40), 'badge' => bm_str(bm_get($p, 'badge'), 30),
            'featured' => !empty($p['featured']), 'img' => bm_img(bm_get($p, 'img')),
        );
    }

    $o['destinations'] = array();
    foreach (bm_each(bm_get($c, 'destinations', array()), 60) as $d) {
        $o['destinations'][] = array(
            'name' => bm_str(bm_get($d, 'name'), 120), 'desc' => bm_str(bm_get($d, 'desc'), 900), 'tag' => bm_str(bm_get($d, 'tag'), 80),
            'meta' => bm_strs(bm_get($d, 'meta', array()), 4, 60), 'img' => bm_img(bm_get($d, 'img')),
            'bale' => !is_array($d) || !array_key_exists('bale', $d) || !empty($d['bale']), 'home' => is_array($d) && !empty($d['home']),
        );
    }

    $o['why'] = array();
    foreach (bm_each(bm_get($c, 'why', array()), 12) as $x) {
        $o['why'][] = array('icon' => bm_str(bm_get($x, 'icon'), 8), 'title' => bm_str(bm_get($x, 'title'), 80), 'body' => bm_str(bm_get($x, 'body'), 500));
    }

    $o['stories'] = array();
    foreach (bm_each(bm_get($c, 'stories', array()), 12) as $x) {
        $o['stories'][] = array('tag' => bm_str(bm_get($x, 'tag'), 60), 'title' => bm_str(bm_get($x, 'title'), 120), 'body' => bm_strs(bm_get($x, 'body', array()), 5, 1500), 'img' => bm_img(bm_get($x, 'img')));
    }

    $o['experiences'] = array();
    foreach (bm_each(bm_get($c, 'experiences', array()), 20) as $e) {
        $o['experiences'][] = array(
            'id' => bm_str(bm_get($e, 'id'), 40), 'tab' => bm_str(bm_get($e, 'tab'), 60), 'tag' => bm_str(bm_get($e, 'tag'), 60),
            'title' => bm_str(bm_get($e, 'title'), 160), 'body' => bm_strs(bm_get($e, 'body', array()), 4, 1500),
            'highlights' => bm_strs(bm_get($e, 'highlights', array()), 10, 160), 'wa' => bm_str(bm_get($e, 'wa'), 300), 'img' => bm_img(bm_get($e, 'img')),
        );
    }

    $o['wildlife'] = array();
    foreach (bm_each(bm_get($c, 'wildlife', array()), 30) as $w) {
        $o['wildlife'][] = array('name' => bm_str(bm_get($w, 'name'), 80), 'desc' => bm_str(bm_get($w, 'desc'), 400), 'badge' => bm_str(bm_get($w, 'badge'), 60), 'img' => bm_img(bm_get($w, 'img')));
    }

    $o['culture'] = array();
    foreach (bm_each(bm_get($c, 'culture', array()), 12) as $x) {
        $o['culture'][] = array('icon' => bm_str(bm_get($x, 'icon'), 8), 'title' => bm_str(bm_get($x, 'title'), 80), 'body' => bm_str(bm_get($x, 'body'), 500));
    }

    $o['features'] = array();
    foreach (bm_each(bm_get($c, 'features', array()), 8) as $x) {
        $o['features'][] = array('title' => bm_str(bm_get($x, 'title'), 80), 'sub' => bm_str(bm_get($x, 'sub'), 120));
    }
    $o['aboutFeats'] = array();
    foreach (bm_each(bm_get($c, 'aboutFeats', array()), 8) as $x) {
        $o['aboutFeats'][] = array('title' => bm_str(bm_get($x, 'title'), 80), 'sub' => bm_str(bm_get($x, 'sub'), 120));
    }

    $theme = array();
    $t = bm_arr(bm_get($c, 'theme', array()));
    foreach (array('accent', 'gold', 'forest', 'deep') as $k) {
        if (isset($t[$k]) && is_string($t[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $t[$k])) {
            $theme[$k] = $t[$k];
        }
    }
    $o['theme'] = count($theme) ? $theme : new stdClass();

    $o['seasons'] = array();
    foreach (bm_each(bm_get($c, 'seasons', array()), 8) as $x) {
        $months = array();
        $i = 0;
        foreach (bm_arr(bm_get($x, 'months', array())) as $m) {
            if ($i++ >= 12) {
                break;
            }
            $months[] = (int)bm_num($m, 1, 12);
        }
        $o['seasons'][] = array('label' => bm_str(bm_get($x, 'label'), 80), 'note' => bm_str(bm_get($x, 'note'), 120), 'months' => $months);
    }

    $o['faq'] = array();
    foreach (bm_each(bm_get($c, 'faq', array()), 20) as $x) {
        $o['faq'][] = array('q' => bm_str(bm_get($x, 'q'), 160), 'a' => bm_str(bm_get($x, 'a'), 1200));
    }

    $o['marquee'] = bm_strs(bm_get($c, 'marquee', array()), 30, 60);

    $o['elevation'] = array();
    foreach (bm_each(bm_get($c, 'elevation', array()), 20) as $x) {
        $row = array('name' => bm_str(bm_get($x, 'name'), 60), 'alt' => bm_num(bm_get($x, 'alt', 0), 0, 9000), 'note' => bm_str(bm_get($x, 'note'), 120));
        if (isset($x['x'])) {
            $row['x'] = bm_num($x['x'], 0, 590);
        }
        if (isset($x['y'])) {
            $row['y'] = bm_num($x['y'], 0, 700);
        }
        if (isset($x['km'])) {
            $row['km'] = bm_num($x['km'], 0, 500);
        }
        $o['elevation'][] = $row;
    }

    $o['creds'] = array();
    foreach (bm_each(bm_get($c, 'creds', array()), 8) as $x) {
        $o['creds'][] = array('num' => bm_str(bm_get($x, 'num'), 20), 'label' => bm_str(bm_get($x, 'label'), 60));
    }

    $o['species'] = bm_strs(bm_get($c, 'species', array()), 60, 60);

    $it = array();
    foreach (bm_arr(bm_get($c, 'itineraries', array())) as $k => $v) {
        if (!is_array($v) || !isset($v['days']) || !is_array($v['days'])) {
            continue;
        }
        $days = array();
        $i = 0;
        foreach ($v['days'] as $r) {
            if ($i++ >= 40) {
                break;
            }
            $r = is_array($r) ? array_values($r) : array();
            $days[] = array(bm_str(isset($r[0]) ? $r[0] : '', 160), bm_str(isset($r[1]) ? $r[1] : '', 2000), bm_str(isset($r[2]) ? $r[2] : '', 120), bm_str(isset($r[3]) ? $r[3] : '', 10));
        }
        $key = bm_str((string)$k, 60);
        if (is_numeric($key)) {
            $key = $key . ' days';
        }
        $it[$key] = array('title' => bm_str(bm_get($v, 'title'), 120), 'intro' => bm_str(bm_get($v, 'intro'), 500), 'days' => $days);
    }
    $o['itineraries'] = count($it) ? $it : new stdClass();

    return $o;
}

/* ---------- public files that the website reads directly ---------- */
function bm_publish_reviews()
{
    $all = bm_read('reviews', array());
    $out = array();
    foreach (bm_arr($all) as $r) {
        if (!empty($r['approved'])) {
            $out[] = array(
                'id' => bm_get($r, 'id'), 'name' => bm_get($r, 'name'), 'country' => bm_get($r, 'country'),
                'rating' => (int)bm_get($r, 'rating', 5), 'text' => bm_get($r, 'text'), 'ts' => bm_get($r, 'ts', 0),
            );
        }
    }
    return bm_write_json(BM_CONTENT . '/reviews.json', $out);
}

/* ---------- search-engine data (JSON-LD) kept in step with the content ---------- */
function bm_ld_replace($file, $json)
{
    $path = BM_ROOT . '/' . $file;
    if (!is_file($path) || !is_writable($path)) {
        return false;
    }
    $html = @file_get_contents($path);
    if ($html === false) {
        return false;
    }
    $start = strpos($html, '<!--LD-->');
    $end = strpos($html, '<!--/LD-->');
    if ($start === false || $end === false || $end < $start) {
        return false;
    }
    $block = '<!--LD--><script type="application/ld+json">' . $json . '</script><!--/LD-->';
    return bm_write_file($path, substr($html, 0, $start) . $block . substr($html, $end + 10));
}

function bm_ld_encode($data)
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
}

function bm_regen_ld($c)
{
    $site = bm_site_url();
    $t = bm_arr(bm_get($c, 'text', array()));
    $tx = function ($k) use ($t) {
        return isset($t[$k]) ? (string)$t[$k] : '';
    };
    $same = array();
    foreach (array('facebook', 'instagram', 'tiktok', 'youtube') as $s) {
        $u = $tx('site.' . $s);
        if (preg_match('#^https://#', $u)) {
            $same[] = $u;
        }
    }
    $offers = array();
    foreach (bm_arr(bm_get($c, 'packages', array())) as $p) {
        $price = preg_replace('/[^0-9.]/', '', bm_get($p, 'price'));
        $name = trim((bm_get($p, 'days') !== '' ? bm_get($p, 'days') . '-day ' : '') . bm_get($p, 'title'));
        if ($name === '') {
            continue;
        }
        $offer = array('@type' => 'Offer', 'itemOffered' => array('@type' => 'TouristTrip', 'name' => $name, 'description' => implode(', ', bm_arr(bm_get($p, 'highlights', array())))));
        if ($price !== '') {
            $offer['price'] = $price;
            $offer['priceCurrency'] = 'USD';
        }
        $offers[] = $offer;
    }
    $biz = array(
        '@type' => array('TravelAgency', 'LocalBusiness'), '@id' => $site . '/#business', 'name' => $tx('site.name') !== '' ? $tx('site.name') : 'Bale Mountains Epic Hiking',
        'url' => $site . '/', 'logo' => array('@type' => 'ImageObject', 'url' => $site . '/img/icons/android-chrome-512x512.png'), 'image' => $site . '/og-image.jpg',
        'description' => 'Guided treks, horseback tours, cultural journeys and custom tours across Ethiopia, based in Bale Mountains National Park.',
        'telephone' => $tx('site.phone'), 'email' => $tx('site.email'),
        'address' => array('@type' => 'PostalAddress', 'streetAddress' => 'Dinsho, Bale Mountains National Park', 'addressLocality' => 'Dinsho', 'addressRegion' => 'Oromia', 'addressCountry' => 'ET'),
        'areaServed' => 'Ethiopia', 'founder' => array('@type' => 'Person', 'name' => $tx('founder.name') !== '' ? $tx('founder.name') : 'Aliyi Abduku'),
    );
    if (count($same)) {
        $biz['sameAs'] = $same;
    }
    if (count($offers)) {
        $biz['makesOffer'] = $offers;
    }
    $web = array('@type' => 'WebSite', '@id' => $site . '/#website', 'url' => $site . '/', 'name' => 'Bale Mountains Epic Hiking', 'inLanguage' => 'en', 'publisher' => array('@id' => $site . '/#business'));
    bm_ld_replace('index.html', bm_ld_encode(array('@context' => 'https://schema.org', '@graph' => array($biz, $web))));

    $q = array();
    foreach (bm_arr(bm_get($c, 'faq', array())) as $f) {
        if (bm_get($f, 'q') !== '' && bm_get($f, 'a') !== '') {
            $q[] = array('@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $f['a']));
        }
    }
    if (count($q)) {
        $crumbs = array('@type' => 'BreadcrumbList', 'itemListElement' => array(
            array('@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $site . '/'),
            array('@type' => 'ListItem', 'position' => 2, 'name' => 'Contact', 'item' => $site . '/contact/'),
        ));
        bm_ld_replace('contact/index.html', bm_ld_encode(array('@context' => 'https://schema.org', '@graph' => array(array('@type' => 'FAQPage', 'mainEntity' => $q), $crumbs))));
    }
}
