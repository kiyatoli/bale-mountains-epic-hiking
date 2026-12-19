<?php
/*
 * First-time setup for Bale Mountains Epic Hiking.
 * Open  https://your-domain/install/  once, create the two logins, done.
 * It locks itself as soon as the logins exist.
 */
require dirname(dirname(__FILE__)) . '/api/lib.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function chk($label, $ok, $detail, $required)
{
    return array($label, $ok ? 'ok' : ($required ? 'bad' : 'warn'), $detail);
}

function bm_checks()
{
    $r = array();
    $r[] = chk('PHP version 5.6 or newer', version_compare(PHP_VERSION, '5.6.0', '>='), 'This server runs PHP ' . PHP_VERSION, true);
    $r[] = chk('JSON support', function_exists('json_encode') && function_exists('json_decode'), '', true);
    $r[] = chk('Password hashing', function_exists('password_hash') && function_exists('hash_hmac') && function_exists('hash_equals'), '', true);
    $r[] = chk('Folder "private" is writable', is_dir(BM_PRIVATE) && is_writable(BM_PRIVATE), 'If this fails, set the folder permission to 755 (or 775) in your file manager.', true);
    $r[] = chk('Folder "content" is writable', is_dir(BM_CONTENT) && is_writable(BM_CONTENT), 'Needed to save text, colours and reviews.', true);
    $r[] = chk('Folder "uploads" is writable', is_dir(BM_UPLOADS) && is_writable(BM_UPLOADS), 'Needed to upload photos.', true);
    $r[] = chk('Page files can be updated', is_writable(BM_ROOT . '/index.html'), 'Needed to set your web address inside the pages (SEO). Optional.', false);
    $r[] = chk('E-mail sending (mail function)', function_exists('mail'), 'Contact-form messages are always saved in the dashboard; e-mail copies need this.', false);
    $r[] = chk('Upload size limit', true, 'post_max_size ' . ini_get('post_max_size') . ', upload_max_filesize ' . ini_get('upload_max_filesize') . ' (photos are shrunk before upload, so this is fine).', false);
    return $r;
}

function bm_replace_site($new)
{
    $old = BM_DEFAULT_SITE;
    if ($new === $old) {
        return 0;
    }
    $files = array('index.html', '404.html', 'robots.txt', 'sitemap.xml');
    foreach (array('about', 'destinations', 'packages', 'itineraries', 'wildlife', 'culture', 'gallery', 'reviews', 'contact') as $d) {
        $files[] = $d . '/index.html';
    }
    $n = 0;
    foreach ($files as $f) {
        $p = BM_ROOT . '/' . $f;
        if (!is_file($p) || !is_writable($p)) {
            continue;
        }
        $t = @file_get_contents($p);
        if ($t === false || strpos($t, $old) === false) {
            continue;
        }
        if (bm_write_file($p, str_replace($old, $new, $t))) {
            $n++;
        }
    }
    return $n;
}

$installed = is_file(BM_PRIVATE . '/users.php');
$errors = array();
$done = false;
$changed = 0;
$host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:\-]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
$detected = (bm_https() ? 'https' : 'http') . '://' . $host;
$v = array('owner_user' => 'owner', 'admin_user' => 'admin', 'site_url' => bm_config('site_url', '') ? bm_config('site_url', '') : $detected);

if (!$installed && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array('owner_user', 'admin_user', 'site_url') as $k) {
        $v[$k] = isset($_POST[$k]) ? trim($_POST[$k]) : $v[$k];
    }
    $op = isset($_POST['owner_pass']) ? (string)$_POST['owner_pass'] : '';
    $op2 = isset($_POST['owner_pass2']) ? (string)$_POST['owner_pass2'] : '';
    $ap = isset($_POST['admin_pass']) ? (string)$_POST['admin_pass'] : '';
    $ap2 = isset($_POST['admin_pass2']) ? (string)$_POST['admin_pass2'] : '';
    $key = bm_config('setup_key', '');
    if ($key !== '' && (!isset($_POST['setup_key']) || $_POST['setup_key'] !== $key)) {
        $errors[] = 'The setup word is not correct.';
    }
    if (!bm_valid_username($v['owner_user'])) {
        $errors[] = 'Owner username: 3-30 letters, numbers, dot, dash or underscore.';
    }
    if (!bm_valid_username($v['admin_user'])) {
        $errors[] = 'Admin username: 3-30 letters, numbers, dot, dash or underscore.';
    }
    if (strtolower($v['owner_user']) === strtolower($v['admin_user'])) {
        $errors[] = 'The owner and the admin need different usernames.';
    }
    if (strlen($op) < 8 || strlen($ap) < 8) {
        $errors[] = 'Passwords must be at least 8 characters.';
    }
    if ($op !== $op2 || $ap !== $ap2) {
        $errors[] = 'A password and its repeat do not match.';
    }
    if ($op === $ap && $op !== '') {
        $errors[] = 'Please use a different password for the owner and the admin.';
    }
    if (!preg_match('#^https?://[A-Za-z0-9.\-]+(:[0-9]+)?$#', $v['site_url'])) {
        $errors[] = 'Web address must look like https://www.yourdomain.com (no slash at the end).';
    }
    if (!is_dir(BM_PRIVATE) || !is_writable(BM_PRIVATE)) {
        $errors[] = 'The "private" folder is not writable. Set its permission to 755 or 775 and try again.';
    }
    if (!count($errors)) {
        $ok = bm_write('secret', array('k' => bm_random_hex(32)));
        $ok = $ok && bm_write('users', array(
            array('role' => 'owner', 'username' => strtolower($v['owner_user']), 'hash' => password_hash($op, PASSWORD_DEFAULT), 'v' => 1, 'must' => false),
            array('role' => 'admin', 'username' => strtolower($v['admin_user']), 'hash' => password_hash($ap, PASSWORD_DEFAULT), 'v' => 1, 'must' => false),
        ));
        $ok = $ok && bm_write('messages', array()) && bm_write('reviews', array()) && bm_write('rate', array()) && bm_write('site', array('url' => rtrim($v['site_url'], '/')));
        if (!$ok) {
            @unlink(BM_PRIVATE . '/users.php');
            $errors[] = 'Could not write the setup files into the "private" folder.';
        } else {
            if (!is_file(BM_CONTENT . '/reviews.json')) {
                bm_write_json(BM_CONTENT . '/reviews.json', array());
            }
            $changed = bm_replace_site(rtrim($v['site_url'], '/'));
            $content = bm_read_json(BM_CONTENT . '/content.json', array());
            bm_regen_ld($content);
            $done = true;
            $installed = true;
        }
    }
}
$checks = bm_checks();
$bad = 0;
foreach ($checks as $c) {
    if ($c[1] === 'bad') {
        $bad++;
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Setup | Bale Mountains Epic Hiking</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F4EFE3;color:#1E2A22;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.wrap{max-width:720px;margin:0 auto;padding:36px 20px 60px}h1{font:600 34px Georgia,serif;margin:0 0 6px;color:#1F3B2D}h2{font:600 22px Georgia,serif;margin:28px 0 10px;color:#1F3B2D}
.sub{color:#56635A;margin:0 0 22px}.card{background:#fff;border:1px solid #E3DAC5;border-radius:12px;padding:22px;margin-bottom:18px}
label{display:block;font-weight:600;font-size:14px;margin:0 0 14px}label span{display:block;margin-bottom:5px}input{width:100%;font:inherit;padding:11px 13px;border:1.5px solid #E3DAC5;border-radius:9px}
input:focus{outline:none;border-color:#4E6F57}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:560px){.grid{grid-template-columns:1fr}}
button,.btn{display:inline-block;background:#9A5B34;color:#fff;border:0;border-radius:9px;padding:13px 24px;font:600 16px system-ui,sans-serif;cursor:pointer;text-decoration:none}
.err{background:#FBE9E6;border:1px solid #E4B9B3;color:#8A2A1F;border-radius:9px;padding:12px 16px;margin-bottom:16px}.ok{background:#E8F3EA;border:1px solid #B9D9BF;color:#1F5A33;border-radius:9px;padding:14px 18px;margin-bottom:16px}
table{width:100%;border-collapse:collapse}td{padding:8px 6px;border-top:1px solid #EEE6D3;vertical-align:top;font-size:14px}td.s{width:64px;font-weight:700}.t-ok{color:#1F7A44}.t-warn{color:#9A6B00}.t-bad{color:#B3382B}
small{color:#56635A;display:block;font-weight:400}code{background:#EFE6D2;padding:2px 6px;border-radius:5px}
</style></head><body><div class="wrap">
<h1>Bale Mountains Epic Hiking</h1><p class="sub">Website setup</p>
<?php if ($done) { ?>
<div class="ok"><b>All set!</b> Your two logins were created and your web address was saved as <code><?php echo h(rtrim($v['site_url'], '/')); ?></code>.</div>
<div class="card"><h2 style="margin-top:0">Next steps</h2>
<p><b>Admin (full control):</b> <a href="/admin/admin/">/admin/admin/</a><br><b>Owner (gallery, inbox, reviews):</b> <a href="/admin/">/admin/</a></p>
<ol><li>Sign in as the admin and look through <b>Page text</b> to check your phone, e-mails and address.</li><li>For safety, delete the <code>install</code> folder from your hosting file manager.</li><li>Turn on the free SSL certificate in your hosting panel so the site opens with https.</li></ol>
<p><a class="btn" href="/admin/admin/">Open the admin dashboard</a></p></div>
<?php } elseif ($installed) { ?>
<div class="card"><h2 style="margin-top:0">Already set up</h2><p>The website is installed, so this page is locked. To sign in, go to <a href="/admin/admin/">/admin/admin/</a> (admin) or <a href="/admin/">/admin/</a> (owner).</p>
<p class="sub">Forgot every password? Delete the file <code>private/users.php</code> in your file manager and open this page again to create new logins. Your content and photos stay.</p></div>
<?php } else { ?>
<?php if ($bad) { ?><div class="err"><b>Please fix the red items below first.</b> The setup needs them.</div><?php } ?>
<?php if (count($errors)) { ?><div class="err"><?php foreach ($errors as $e) { echo '<div>' . h($e) . '</div>'; } ?></div><?php } ?>
<form method="post" class="card" autocomplete="off">
<h2 style="margin-top:0">1. Owner login <small>for the business owner: gallery, inbox and reviews (address: /admin/)</small></h2>
<div class="grid"><label><span>Owner username</span><input name="owner_user" value="<?php echo h($v['owner_user']); ?>" required></label><span></span>
<label><span>Owner password (8+ characters)</span><input type="password" name="owner_pass" minlength="8" required></label><label><span>Repeat password</span><input type="password" name="owner_pass2" minlength="8" required></label></div>
<h2>2. Admin login <small>full control: texts, photos, packages, colours (address: /admin/admin/)</small></h2>
<div class="grid"><label><span>Admin username</span><input name="admin_user" value="<?php echo h($v['admin_user']); ?>" required></label><span></span>
<label><span>Admin password (8+ characters)</span><input type="password" name="admin_pass" minlength="8" required></label><label><span>Repeat password</span><input type="password" name="admin_pass2" minlength="8" required></label></div>
<h2>3. Web address</h2>
<label><span>Your website address <small>detected automatically; change it only if it is wrong</small></span><input name="site_url" value="<?php echo h($v['site_url']); ?>" required></label>
<?php if (bm_config('setup_key', '') !== '') { ?><label><span>Setup word (from config.php)</span><input type="password" name="setup_key"></label><?php } ?>
<button type="submit">Finish setup</button></form>
<?php } ?>
<div class="card"><h2 style="margin-top:0">Server check</h2><table>
<?php foreach ($checks as $c) { echo '<tr><td class="s t-' . h($c[1]) . '">' . ($c[1] === 'ok' ? 'OK' : ($c[1] === 'warn' ? 'Note' : 'Fix')) . '</td><td>' . h($c[0]) . ($c[2] !== '' ? '<small>' . h($c[2]) . '</small>' : '') . '</td></tr>'; } ?>
</table></div></div></body></html>
