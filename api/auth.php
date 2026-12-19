<?php
/* Sign in / sign out / account changes for the owner (/admin/) and the admin (/admin/admin/). */
require dirname(__FILE__) . '/lib.php';

$a = isset($_GET['a']) ? $_GET['a'] : '';

if ($a === 'me') {
    $role = isset($_GET['role']) ? $_GET['role'] : '';
    if ($role !== 'owner' && $role !== 'admin') {
        bm_json_out(array('ok' => false));
    }
    $u = bm_session($role);
    if (!$u) {
        bm_json_out(array('ok' => false));
    }
    bm_json_out(array('ok' => true, 'role' => $u['role'], 'username' => $u['username'], 'must' => !empty($u['must'])));
}

if ($a !== 'staff_get') {
    bm_require_post();
}

if ($a === 'login') {
    if (bm_rate('login', 8, 600)) {
        bm_json_out(array('error' => 'Too many attempts. Please wait a few minutes.'), 429);
    }
    if (!is_file(BM_PRIVATE . '/users.php')) {
        bm_json_out(array('error' => 'The website is not set up yet. Open /install/ first to create your logins.'), 409);
    }
    $b = bm_body(10000);
    $role = (isset($b['role']) && $b['role'] === 'admin') ? 'admin' : 'owner';
    $u = bm_user_by_role($role);
    $name = strtolower(trim(bm_str(bm_get($b, 'username'), 60)));
    $pass = bm_str(bm_get($b, 'password'), 200);
    $good = $u && $name === strtolower($u['username']);
    $hash = $good ? $u['hash'] : password_hash('not-a-real-password', PASSWORD_DEFAULT);
    $ok = password_verify($pass, $hash);
    if (!$good || !$ok) {
        bm_json_out(array('error' => 'Wrong username or password'), 401);
    }
    bm_set_cookie($role, $u);
    bm_json_out(array('ok' => true, 'must' => !empty($u['must']), 'username' => $u['username']));
}

if ($a === 'logout') {
    $b = bm_body(1000);
    bm_clear_cookie((isset($b['role']) && $b['role'] === 'admin') ? 'admin' : 'owner');
    bm_json_out(array('ok' => true));
}

if ($a === 'account') {
    $b = bm_body(10000);
    $role = (isset($b['role']) && $b['role'] === 'admin') ? 'admin' : 'owner';
    $me = bm_session($role);
    if (!$me) {
        bm_json_out(array('error' => 'Please sign in'), 401);
    }
    if (!isset($_SERVER['HTTP_X_ADMIN']) || $_SERVER['HTTP_X_ADMIN'] !== '1') {
        bm_json_out(array('error' => 'Bad request'), 403);
    }
    if (bm_rate('account', 10, 600)) {
        bm_json_out(array('error' => 'Too many attempts'), 429);
    }
    if (!password_verify(bm_str(bm_get($b, 'currentPassword'), 200), $me['hash'])) {
        bm_json_out(array('error' => 'Your current password is not correct'), 400);
    }
    $newName = strtolower(bm_str(isset($b['username']) && $b['username'] !== '' ? $b['username'] : $me['username'], 60));
    if (!bm_valid_username($newName)) {
        bm_json_out(array('error' => 'Username: 3-30 letters, numbers, dot, dash or underscore'), 400);
    }
    $newPass = bm_str(bm_get($b, 'newPassword'), 200);
    $lock = bm_lock();
    $users = bm_users();
    foreach ($users as $x) {
        if ($x['role'] !== $role && strtolower($x['username']) === $newName) {
            bm_unlock($lock);
            bm_json_out(array('error' => 'That username is already used'), 400);
        }
    }
    foreach ($users as $i => $x) {
        if ($x['role'] === $role) {
            if ($newPass !== '') {
                if (strlen($newPass) < 8) {
                    bm_unlock($lock);
                    bm_json_out(array('error' => 'New password must be at least 8 characters'), 400);
                }
                $users[$i]['hash'] = password_hash($newPass, PASSWORD_DEFAULT);
            }
            $users[$i]['username'] = $newName;
            $users[$i]['must'] = false;
            $users[$i]['v'] = (int)$x['v'] + 1;
            $updated = $users[$i];
        }
    }
    bm_write('users', $users);
    bm_unlock($lock);
    bm_set_cookie($role, $updated);
    bm_json_out(array('ok' => true, 'username' => $newName));
}

/* the admin can look at / reset the owner's login */
if ($a === 'staff_get' || $a === 'staff_set') {
    bm_need('full');
    $owner = bm_user_by_role('owner');
    if (!$owner) {
        bm_json_out(array('error' => 'Owner account not found'), 404);
    }
    if ($a === 'staff_get') {
        bm_json_out(array('username' => $owner['username']));
    }
    $b = bm_body(10000);
    $newName = strtolower(bm_str(isset($b['username']) && $b['username'] !== '' ? $b['username'] : $owner['username'], 60));
    if (!bm_valid_username($newName)) {
        bm_json_out(array('error' => 'Username: 3-30 letters, numbers, dot, dash or underscore'), 400);
    }
    $newPass = bm_str(bm_get($b, 'password'), 200);
    $lock = bm_lock();
    $users = bm_users();
    foreach ($users as $x) {
        if ($x['role'] !== 'owner' && strtolower($x['username']) === $newName) {
            bm_unlock($lock);
            bm_json_out(array('error' => 'That username is already used'), 400);
        }
    }
    foreach ($users as $i => $x) {
        if ($x['role'] === 'owner') {
            if ($newPass !== '') {
                if (strlen($newPass) < 8) {
                    bm_unlock($lock);
                    bm_json_out(array('error' => 'Password must be at least 8 characters'), 400);
                }
                $users[$i]['hash'] = password_hash($newPass, PASSWORD_DEFAULT);
            }
            $users[$i]['username'] = $newName;
            $users[$i]['must'] = false;
            $users[$i]['v'] = (int)$x['v'] + 1;
        }
    }
    bm_write('users', $users);
    bm_unlock($lock);
    bm_json_out(array('ok' => true, 'username' => $newName));
}

bm_json_out(array('error' => 'Unknown action'), 404);
