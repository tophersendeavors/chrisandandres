<?php
declare(strict_types=1);

// Synchronous Vapi tool. Only the dedicated Vapi credential holds the random token.
// Keep display_errors off: no caller data or server details in the tool result.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function finishKit(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
function kitResult(string $id, string $status): void {
    $key = $status === 'ACCEPTED' ? 'result' : 'error';
    finishKit(200, ['results' => [['toolCallId' => $id, $key => $status]]]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    finishKit(405, ['error' => 'POST required']);
}
$token = $_SERVER['HTTP_X_CA_KIT_KEY'] ?? '';
if (strlen($token) !== 64 || !hash_equals(
    '5a86d000a1672e17ea6ce117bfaecae41d0f32b96d2ca1cf18ad34e482d55fc2',
    hash('sha256', $token)
)) finishKit(401, ['error' => 'Unauthorized']);
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    finishKit(415, ['error' => 'JSON required']);
}
$raw = file_get_contents('php://input', false, null, 0, 1048577);
if ($raw === false || strlen($raw) > 1048576) finishKit(413, ['error' => 'Invalid size']);
$msg = json_decode($raw, true, 64)['message'] ?? null;
if (!is_array($msg) || ($msg['type'] ?? '') !== 'tool-calls') finishKit(400, ['error' => 'Invalid message']);
$calls = $msg['toolCallList'] ?? $msg['toolCalls'] ?? null;
if (!is_array($calls) || !$calls || count($calls) > 16) finishKit(400, ['error' => 'Invalid tools']);
$ids = [];
foreach ($calls as $tool) {
    $id = $tool['id'] ?? null;
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_.:-]{1,200}$/D', $id)) finishKit(400, ['error'=>'Invalid id']);
    $ids[] = $id;
}
// Never process multiple recipients in one request.
if (count($ids) !== 1) {
    $results = [];
    foreach ($ids as $item) $results[] = ['toolCallId'=>$item, 'error'=>'ONE_REQUEST_ONLY'];
    finishKit(200, ['results'=>$results]);
}
$fn = $tool['function'] ?? null;
if (($fn['name'] ?? '') !== 'send_partnership_kit') kitResult($id, 'WRONG_TOOL');
$assistant = $msg['call']['assistantId'] ?? $msg['assistant']['id'] ?? $msg['chat']['assistantId'] ?? '';
if ($assistant !== '' && $assistant !== 'cece24f5-e429-4bcb-86e3-eb014d8cdab3') kitResult($id, 'WRONG_ASSISTANT');
$args = $fn['arguments'] ?? null;
if (is_string($args)) $args = json_decode($args, true, 8);
if (!is_array($args) || count($args) !== 3 || ($args['confirmed'] ?? false) !== true) kitResult($id, 'CONFIRMATION_REQUIRED');
$to = $args['email'] ?? null;
$lang = $args['language'] ?? null;
if (!is_string($to) || strlen($to) > 254 ||
    !preg_match('/^[a-zA-Z0-9_+.%-]+@[A-Za-z0-9.-]+[.][a-zA-Z]{2,63}$/D', $to) ||
    !filter_var($to, FILTER_VALIDATE_EMAIL) || $to[0] === '-') kitResult($id, 'INVALID_ADDRESS');
if (!in_array($lang, ['en','es'], true)) kitResult($id, 'INVALID_LANGUAGE');
$filename = 'Chris-Andres-Media-Kit-' . strtoupper($lang) . '.pdf';
if (@file_get_contents(__DIR__ . '/' . $filename, false, null, 0, 5) !== '%PDF-') kitResult($id, 'KIT_UNAVAILABLE');
$page = 'https://chrisandandres.com/work-with-us/';
$link = $page . $filename;
$subject = $lang === 'es' ? 'Chris & Andrés | Kit de prensa' : 'Chris & Andrés | Partnership media kit';
$body = $lang === 'es' ? implode("\n", [
    'Hola,', '', 'Gracias por llamar al equipo de Chris y Andrés. Aquí tienes el kit que solicitaste.', '', $link, '',
    'Creamos videos personalizados, Reels patrocinados y colaboraciones mensuales en español e inglés con producción asistida por IA.', '',
    'Para solicitar una propuesta, responde con el nombre de tu marca, el objetivo de la campaña, las fechas y el presupuesto previsto. Si quieres usar los videos en anuncios, indícanoslo también.', '',
    'También puedes enviarnos los detalles aquí.', $page . '?lang=es#inquiry', '',
    'Equipo de colaboraciones de Chris y Andrés', 'partnerships@chrisandandres.com'
]) : implode("\n", [
    'Hello,', '', 'Thanks for calling the Chris & Andrés partnerships team. Here’s the media kit you requested.', '', $link, '',
    'We create custom videos, sponsored Reels and monthly campaigns in English and Spanish using AI-assisted production.', '',
    'For a proposal, reply with your brand, campaign goal, timing and budget range. Please mention any plans to use the videos in paid ads.', '',
    'You can also share your brief here.', $page . '#inquiry', '',
    'Chris & Andrés Partnerships', 'partnerships@chrisandandres.com'
]);
$headers = implode("\r\n", [
    'From: Chris & Andres Partnerships <partnerships@chrisandandres.com>',
    'Reply-To: partnerships@chrisandandres.com',
    'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit'
]);

// Keep only keyed hashes outside the public directory. Serialize retries and reserve
// each send before calling mail(), so an interrupted response cannot trigger a second email.
$session = $msg['call']['id'] ?? $msg['chat']['id'] ?? $id;
if (!is_string($session) || $session === '') kitResult($id, 'INVALID_SESSION');
$sessionKey = hash_hmac('sha256', 'call:' . $session, $token);
$recipient = hash_hmac('sha256', 'to:' . strtolower($to), $token);
$dir = dirname(__DIR__, 2) . '/.ca-kit-mail';
if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) kitResult($id, 'UNAVAILABLE');
$lock = @fopen($dir . '/lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) kitResult($id, 'UNAVAILABLE');
$file = $dir . '/requests.json';
$records = is_file($file) ? json_decode((string)@file_get_contents($file), true) : [];
if (!is_array($records)) kitResult($id, 'UNAVAILABLE');
$now = time();
$hour = $dayTo = 0;
foreach ($records as $k => $r) {
    if (!isset($r['time'], $r['to'], $r['lang'], $r['status'])) kitResult($id, 'UNAVAILABLE');
    if ($r['time'] <= $now - 86400) { unset($records[$k]); continue; }
    if ($k === $sessionKey) {
        if ($r['to'] !== $recipient || $r['lang'] !== $lang) kitResult($id, 'ONE_REQUEST_ONLY');
        kitResult($id, $r['status']);
    }
    if ($r['time'] > $now - 3600) $hour++;
    if ($r['to'] === $recipient) {
        $dayTo++;
        if ($r['time'] > $now - 600) kitResult($id, 'RECENT_REQUEST');
    }
}
if ($dayTo >= 2 || $hour >= 20 || count($records) >= 80) kitResult($id, 'LIMIT_REACHED');
function saveKitState(string $path, array $records): bool {
    $data = json_encode($records);
    return is_string($data) && @file_put_contents($path . '.tmp', $data) === strlen($data)
        && @rename($path . '.tmp', $path);
}
$records[$sessionKey] = ['time'=>$now, 'to'=>$recipient, 'lang'=>$lang, 'status'=>'UNCONFIRMED'];
if (!saveKitState($file, $records)) kitResult($id, 'UNAVAILABLE');
$accepted = function_exists('mail') && @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
$status = $accepted ? 'ACCEPTED' : 'MAIL_REJECTED';
$records[$sessionKey]['status'] = $status;
if (!saveKitState($file, $records)) error_log('Media kit mail status update failed');
flock($lock, LOCK_UN);
fclose($lock);
kitResult($id, $status);
