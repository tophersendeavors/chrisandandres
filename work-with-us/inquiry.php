<?php
declare(strict_types=1);
// Same-origin, fixed-destination partnership inquiry intake. No third-party credentials.
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function answer(int $status, bool $ok): void {
    http_response_code($status);
    echo json_encode(['ok' => $ok]);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    answer(405, false);
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !in_array($origin, ['https://chrisandandres.com', 'https://www.chrisandandres.com'], true)) {
    answer(403, false);
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32000) answer(413, false);
if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/x-www-form-urlencoded') !== 0) answer(415, false);
function value(string $key, int $max): string {
    $v = $_POST[$key] ?? '';
    if (!is_string($v) || strlen($v) > $max || preg_match('//u', $v) !== 1 || strpos($v, "\0") !== false) answer(400, false);
    return trim($v);
}
$brand = value('brand', 480);
$name = value('name', 480);
$email = value('email', 254);
$package = value('package', 40);
$budget = value('budget', 40);
$brief = value('brief', 7200);
$language = value('language', 2);
if (value('website', 200) !== '') answer(400, false);
if ($brand === '' || $name === '' || $brief === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) answer(400, false);
$packages = ['production'=>'Custom video production', 'sponsored'=>'Sponsored Reel', 'monthly'=>'Monthly partnership', 'other'=>'Other paid campaign'];
$budgets = [''=>'Prefer to discuss','350–499'=>'$350–$499','500–1499'=>'$500–$1,499','1500–4999'=>'$1,500–$4,999','5000+'=>'$5,000+'];
if (!isset($packages[$package]) || !array_key_exists($budget, $budgets) || !in_array($language, ['en','es'], true)) answer(400,false);
// Keep only hashed IP counters, not contact details, outside the public document root.
$directory = dirname(__DIR__, 2) . '/.ca-partnership-rate';
if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) answer(503, false);
$fp = @fopen($directory . '/window.json', 'c+');
if ($fp === false) answer(503, false);
if (!flock($fp, LOCK_EX)) { fclose($fp); answer(503, false); }
$now = time();
$raw = stream_get_contents($fp);
$entries = $raw ? json_decode($raw, true) : [];
if (!is_array($entries)) $entries = [];
$entries = array_values(array_filter($entries, static function ($item) use ($now) {
    return is_array($item) && isset($item['t'], $item['key']) && is_int($item['t']) && $item['t'] >= $now - 3600;
}));
$key = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . __FILE__);
$recent = 0;
foreach ($entries as $entry) if ($entry['key'] === $key && $entry['t'] >= $now - 900) $recent++;
if ($recent >= 5 || count($entries) >= 60) {
    flock($fp, LOCK_UN); fclose($fp);
    header('Retry-After: 900'); answer(429, false);
}
$entries[] = ['t'=>$now, 'key'=>$key];
rewind($fp);
$encoded = json_encode($entries);
$written = ftruncate($fp, 0) && fwrite($fp, $encoded) === strlen($encoded) && fflush($fp);
flock($fp, LOCK_UN); fclose($fp);
if (!$written) answer(503, false);
// The visitor cannot choose the destination, subject, sender, or other message headers.
$to = 'partnerships@chrisandandres.com';
$subject = 'New Chris & Andres brand partnership inquiry';
$body = implode("\n", [
    'New inquiry from chrisandandres.com/work-with-us/', '',
    'Brand: ' . $brand, 'Name: ' . $name, 'Email: ' . $email,
    'Partnership: ' . $packages[$package], 'Budget: ' . $budgets[$budget],
    'Language: ' . $language, '', 'Campaign brief:', $brief
]);
$headers = [
    'From: Chris & Andres Website <partnerships@chrisandandres.com>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit'
];
if (!function_exists('mail') || !@mail($to, $subject, $body, implode("\r\n", $headers))) {
    error_log('Chris & Andres partnership inquiry: local mail transport rejected submission');
    answer(503, false);
}
// mail() acceptance is not a guarantee of inbox delivery.
answer(200, true);
