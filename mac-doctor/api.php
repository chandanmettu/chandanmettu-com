<?php
// Mac Doctor page: counts prompt copies and keeps the Mac app waitlist.
// Data lives in ./data/ (blocked from the web by data/.htaccess, kept out of git by .gitignore).
//   POST action=copy                 -> counts one copy of the prompt
//   POST action=join email=...       -> adds an email to the app waitlist (once per address)
//   GET  action=stats                -> {copies, waitlist} counts only, never the emails

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$dir = __DIR__ . '/data';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }

function out($code, $data) { http_response_code($code); echo json_encode($data); exit; }

// Read and change data/counts.json under a lock.
function counts($dir, $key = null) {
  $f = fopen($dir . '/counts.json', 'c+');
  if (!$f) { return null; }
  flock($f, LOCK_EX);
  $raw = stream_get_contents($f);
  $c = json_decode($raw ?: '{}', true) ?: [];
  $c += ['copies' => 0, 'waitlist' => 0];
  if ($key !== null) {
    $c[$key]++;
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($c));
    fflush($f);
  }
  flock($f, LOCK_UN); fclose($f);
  return $c;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'POST' ? ($_POST['action'] ?? '') : ($_GET['action'] ?? '');

if ($action === 'stats' && $method === 'GET') {
  $c = counts($dir);
  if ($c === null) { out(500, ['ok' => false, 'error' => 'storage']); }
  out(200, ['ok' => true, 'copies' => $c['copies'], 'waitlist' => $c['waitlist']]);
}

if ($method !== 'POST') { out(405, ['ok' => false, 'error' => 'method']); }

if ($action === 'copy') {
  if (counts($dir, 'copies') === null) { out(500, ['ok' => false, 'error' => 'storage']); }
  out(200, ['ok' => true]);
}

if ($action === 'join') {
  // Bots fill the hidden "website" field; answer as if it worked and keep nothing.
  if (trim($_POST['website'] ?? '') !== '') { out(200, ['ok' => true]); }
  $email = strtolower(trim($_POST['email'] ?? ''));
  if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { out(400, ['ok' => false, 'error' => 'email']); }

  $file = $dir . '/waitlist.csv';
  $f = fopen($file, 'c+');
  if (!$f) { out(500, ['ok' => false, 'error' => 'storage']); }
  flock($f, LOCK_EX);
  $known = false;
  while (($row = fgetcsv($f)) !== false) {
    if (isset($row[1]) && $row[1] === $email) { $known = true; break; }
  }
  if (!$known) {
    fseek($f, 0, SEEK_END);
    fputcsv($f, [gmdate('c'), $email]);
    fflush($f);
  }
  flock($f, LOCK_UN); fclose($f);
  if (!$known) { counts($dir, 'waitlist'); }
  out(200, ['ok' => true]);
}

out(400, ['ok' => false, 'error' => 'action']);
