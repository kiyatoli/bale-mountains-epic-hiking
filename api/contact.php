<?php
/* Contact form: saves the message for the dashboard and e-mails a copy to the business. */
require dirname(__FILE__) . '/lib.php';
bm_require_post();

if (bm_rate('contact', 5, 3600)) {
    bm_json_out(array('error' => 'Too many messages. Please use WhatsApp.'), 429);
}
$b = bm_body(20000);
if (!empty($b['website'])) {
    bm_json_out(array('ok' => true));
}
$r = array(
    'id' => bm_uid(), 'ts' => round(microtime(true) * 1000),
    'name' => trim(bm_str(bm_get($b, 'name'), 80)), 'email' => trim(bm_str(bm_get($b, 'email'), 120)),
    'phone' => trim(bm_str(bm_get($b, 'phone'), 40)), 'trek' => bm_str(bm_get($b, 'trek'), 120),
    'dates' => bm_str(bm_get($b, 'dates'), 120), 'travelers' => bm_str(bm_get($b, 'travelers'), 30),
    'month' => bm_str(bm_get($b, 'month'), 30), 'message' => trim(bm_str(bm_get($b, 'message'), 3000)), 'read' => false,
);
if ($r['name'] === '' || !preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $r['email']) || strlen($r['message']) < 5) {
    bm_json_out(array('error' => 'Please enter your name, a valid email and a message.'), 400);
}

$lock = bm_lock();
$list = bm_read('messages', array());
if (!is_array($list)) {
    $list = array();
}
array_unshift($list, $r);
$list = array_slice($list, 0, 2000);
$saved = bm_write('messages', $list);
bm_unlock($lock);
if (!$saved) {
    bm_json_out(array('error' => 'Sorry, your message could not be saved. Please use WhatsApp or email.'), 500);
}

/* e-mail notification (ignored quietly if the host has mail switched off) */
$content = bm_read_json(BM_CONTENT . '/content.json', array());
$to = bm_config('notify_email', '');
if ($to === '' || $to === null) {
    $to = isset($content['text']['site.email']) ? $content['text']['site.email'] : '';
}
if (preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', (string)$to) && function_exists('mail')) {
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.\-]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
    $host = preg_replace('/^www\./i', '', $host);
    $clean = function ($s) {
        return trim(preg_replace('/[\r\n]+/', ' ', (string)$s));
    };
    $subject = 'New website inquiry from ' . $clean($r['name']);
    $body = "A new inquiry arrived on your website.\n\n"
        . 'Name: ' . $clean($r['name']) . "\n" . 'Email: ' . $clean($r['email']) . "\n" . 'Phone: ' . $clean($r['phone']) . "\n"
        . 'Package: ' . $clean($r['trek']) . "\n" . 'Travellers: ' . $clean($r['travelers']) . "\n" . 'Month: ' . $clean($r['month']) . "\n\n"
        . "Message:\n" . $r['message'] . "\n\nYou can also read and reply in your dashboard.";
    $headers = 'From: Bale Mountains Epic Hiking <no-reply@' . $host . ">\r\n" . 'Reply-To: ' . $clean($r['email']) . "\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
bm_json_out(array('ok' => true));
