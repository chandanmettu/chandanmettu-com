<?php
// The IIT TEM simulator, behind a password. Not listed in The Lab or the sitemap, and marked noindex.
//
// This repository is public, so nothing private is in it: the report, the simulator and the password's hash live on the
// server only, in private/iit-tem/ beside public_html (never inside it). Without that folder this page says it is not set up.
//   private/iit-tem/config.php      returns ['salt' => ..., 'hash' => ...]   (PBKDF2, made by the project's site/pack.py)
//   private/iit-tem/report.html     what opens first
//   private/iit-tem/simulator.html  optional: until it is there, its link says so
//   private/iit-tem/tries.json      wrong tries, written by this page

const PER_VISITOR = 6;      // wrong tries from one address in 15 minutes
const FOR_EVERYONE = 40;    // wrong tries from all addresses in an hour: a short password must not be guessable by machine
const STAY = 43200;         // signed in for 12 hours

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-cache');

$dir = dirname(rtrim($_SERVER['DOCUMENT_ROOT'], '/')) . '/private/iit-tem';
$conf = is_file("$dir/config.php") ? include "$dir/config.php" : null;

function page($title, $body, $code = 200) {
  http_response_code($code);
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . $title . '</title><style>'
    . ':root{color-scheme:light}*{box-sizing:border-box}body{margin:0;min-height:100vh;min-height:100svh;display:grid;place-items:center;padding:24px;background:#b4f04a;color:#12160e;font:17px/1.5 -apple-system,"SF Pro Text","Segoe UI",Roboto,sans-serif}'
    . 'main{width:100%;max-width:440px;display:grid;gap:18px}h1{font-size:clamp(38px,9vw,56px);line-height:1.03;letter-spacing:-.035em;margin:0}p{margin:0}label{font-weight:650}form{display:grid;gap:10px}'
    . 'input,button{font:inherit;height:54px;border-radius:12px;border:2px solid #12160e;padding:0 16px;width:100%}input{background:#fff;color:#12160e}button{background:#12160e;color:#fff;font-weight:650;cursor:pointer}'
    . 'input:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid #c93a12;outline-offset:3px}.bad{background:#12160e;color:#fff;padding:10px 14px;border-radius:10px}a{color:inherit;font-weight:600}'
    . '</style></head><body><main>' . $body . '</main></body></html>';
  exit;
}

if (!is_array($conf) || empty($conf['hash']) || empty($conf['salt'])) {
  page('Not set up yet', '<h1>Not set up yet</h1><p>This page is private and its files are not on the server.</p>', 503);
}

session_name('iit_tem');
session_set_cookie_params(['lifetime' => STAY, 'path' => '/lab/iit-tem/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
$in = isset($_SESSION['until'], $_SESSION['key']) && $_SESSION['until'] > time() && hash_equals($conf['hash'], $_SESSION['key']);   // a new password signs everyone out

if (!$in) {
  $say = '';
  $code = 200;
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // One lock over read, check and write, so tries sent at the same moment are all counted
    $f = fopen("$dir/tries.json", 'c+');
    if (!$f || !flock($f, LOCK_EX)) { page('Try again later', '<h1>Try again later</h1><p>The server could not check the password.</p>', 503); }
    $now = time();
    $tries = array_values(array_filter(json_decode(stream_get_contents($f) ?: '[]', true) ?: [], fn($t) => $t[0] > $now - 3600));
    $who = substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $conf['salt']), 0, 16);   // no address is kept
    $mine = count(array_filter($tries, fn($t) => $t[1] === $who && $t[0] > $now - 900));
    $given = is_string($_POST['password'] ?? null) ? substr($_POST['password'], 0, 200) : '';
    if ($mine >= PER_VISITOR || count($tries) >= FOR_EVERYONE) {
      $say = 'Too many wrong tries. Please wait and try again later.';
      $code = 429;
    } elseif (hash_equals($conf['hash'], hash_pbkdf2('sha256', $given, $conf['salt'], 200000))) {
      flock($f, LOCK_UN); fclose($f);
      session_regenerate_id(true);
      $_SESSION['until'] = $now + STAY;
      $_SESSION['key'] = $conf['hash'];
      header('Location: /lab/iit-tem/', true, 303);
      exit;
    } else {
      $tries[] = [$now, $who];
      $say = 'That is not the password.';
      $code = 401;
    }
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($tries)); fflush($f);
    flock($f, LOCK_UN); fclose($f);
  }
  page('Private page', '<h1>This page is private</h1><p>Enter the password you were given.</p>' . ($say ? '<p class="bad" role="alert">' . $say . '</p>' : '')
    . '<form method="post" action="/lab/iit-tem/"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" autocapitalize="none" required autofocus><button>Open</button></form>', $code);
}

if (isset($_GET['out'])) {
  $_SESSION = [];
  session_destroy();
  header('Location: /lab/iit-tem/', true, 303);
  exit;
}
session_write_close();   // a 10 MB page must not hold the session

$what = ($_GET['open'] ?? '') === 'simulator' ? 'simulator' : 'report';
$file = "$dir/$what.html";
if (!is_file($file)) {
  page('Not here yet', '<h1>Not here yet</h1><p>The simulator will open from this page once IIT Hyderabad has given written permission for its images and procedures.</p><p><a href="/lab/iit-tem/">Back to the report</a></p>', 404);
}
$tag = '"' . filemtime($file) . '-' . filesize($file) . '"';
header("ETag: $tag");
header('Content-Type: text/html; charset=utf-8');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $tag) { http_response_code(304); exit; }
readfile($file);
