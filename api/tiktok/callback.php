<?php
// Owner-only TikTok sandbox. Credentials and rotating tokens never live under the web root.
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
const CALLBACK = 'https://chrisandandres.com/api/tiktok/callback.php';
const SCOPES = 'user.info.basic,video.list';
$private = dirname(__DIR__, 3).'/.chrisandandres-tiktok';
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function read_json(string $file): array { $raw = @file_get_contents($file); $v = is_string($raw) ? json_decode($raw,true) : null; return is_array($v) ? $v : []; }
function save_json(string $path, array $data): void {
  $tmp = tempnam(dirname($path), '.tmp-');
  if ($tmp === false) throw new RuntimeException('Private storage unavailable.');
  chmod($tmp,0600);
  if (file_put_contents($tmp,json_encode($data,JSON_THROW_ON_ERROR),LOCK_EX) === false || !rename($tmp,$path)) { @unlink($tmp); throw new RuntimeException('Private storage unavailable.'); }
}
function api(string $url, array $body, string $token = '', bool $json = false): array {
  $ch = curl_init($url);
  $headers = ['Accept: application/json','Content-Type: '.($json?'application/json':'application/x-www-form-urlencoded')];
  if ($token !== '') $headers[] = 'Authorization: Bearer '.$token;
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json?json_encode($body,JSON_THROW_ON_ERROR):http_build_query($body),CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false]);
  $raw = curl_exec($ch); $status = curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
  if (!is_string($raw) || $status < 200 || $status >= 300) throw new RuntimeException('TikTok request failed. Check sandbox settings or reconnect.');
  if ($raw === '') return [];
  $data = json_decode($raw,true);
  if (!is_array($data)) throw new RuntimeException('TikTok returned an unexpected response.');
  $err=$data['error']??null;
  if (is_string($err) && $err !== '' && $err !== 'ok' || is_array($err) && ($err['code']??'ok') !== 'ok') throw new RuntimeException('TikTok refused the request. Confirm both scopes and reconnect.');
  return $data;
}
function token_request(array $cfg,array $params): array {
  $t=api('https://open.tiktokapis.com/v2/oauth/token/',array_merge(['client_key'=>$cfg['client_key'],'client_secret'=>$cfg['client_secret']],$params));
  if (empty($t['access_token']) || empty($t['refresh_token'])) throw new RuntimeException('TikTok authorization did not return usable tokens.');
  $t['expires_at']=time()+max(0,(int)($t['expires_in']??0));
  return $t;
}
function redirect_home(): void { header('Location: '.CALLBACK,true,303); exit; }
function allowed_url($url): bool { return is_string($url)&&filter_var($url,FILTER_VALIDATE_URL)&&parse_url($url,PHP_URL_SCHEME)==='https'; }
function tiktok_link($url): bool { if(!allowed_url($url))return false; $host=strtolower((string)parse_url($url,PHP_URL_HOST)); return $host==='tiktok.com'||substr($host,-11)==='.tiktok.com'; }
$cfg=read_json($private.'/config.json');
$configured = is_dir($private)&&is_writable($private)&&is_file($private.'/config.json')&&((fileperms($private)&0077)===0)&&((fileperms($private.'/config.json')&0077)===0)&&function_exists('curl_init')&&strlen((string)($cfg['client_key']??''))>8&&strlen((string)($cfg['client_secret']??''))>8&&strlen((string)($cfg['admin_passphrase']??''))>=24;
$notice=''; $videos=[]; $profile=[]; $connected=false; $authorized=false;
if ($configured) {
  session_name('ca_tiktok_admin');
  ini_set('session.use_strict_mode','1');
  session_set_cookie_params(['lifetime'=>0,'path'=>'/api/tiktok/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
  session_start();
  $_SESSION['csrf']=$_SESSION['csrf']??bin2hex(random_bytes(32));
  $authorized=isset($_SESSION['admin_until'])&&$_SESSION['admin_until']>time();
  $notice=(string)($_SESSION['notice']??''); unset($_SESSION['notice']);
  $action=(string)($_POST['action']??'');
  $token_path=$private.'/tokens.json';
  if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))) { http_response_code(403); exit('Invalid request.'); }
    if ($action==='unlock' && !$authorized) {
      // Global attempt limit; the administrator must use a long, unique random passphrase.
      $lock=fopen($private.'/attempt.lock','c');
      if (!$lock || !flock($lock,LOCK_EX)) { http_response_code(503); exit('Try again later.'); }
      $attempts=read_json($private.'/attempts.json'); $now=time();
      $times=array_values(array_filter($attempts,static function($v)use($now){return is_int($v)&&$v>$now-600;}));
      if (count($times)>=5) { $notice='Too many attempts. Try again in 10 minutes.'; }
      elseif (hash_equals((string)$cfg['admin_passphrase'],(string)($_POST['passphrase']??''))) { session_regenerate_id(true); $_SESSION['admin_until']=$now+3600; $_SESSION['csrf']=bin2hex(random_bytes(32)); save_json($private.'/attempts.json',[]); flock($lock,LOCK_UN); fclose($lock); redirect_home(); }
      else { $times[]=$now; save_json($private.'/attempts.json',$times); $notice='Incorrect passphrase.'; }
      flock($lock,LOCK_UN); fclose($lock);
    } elseif ($authorized && $action==='connect') {
      $_SESSION['oauth_state']=bin2hex(random_bytes(32)); $_SESSION['oauth_until']=time()+600;
      header('Location: https://www.tiktok.com/v2/auth/authorize/?'.http_build_query(['client_key'=>$cfg['client_key'],'response_type'=>'code','scope'=>SCOPES,'redirect_uri'=>CALLBACK,'state'=>$_SESSION['oauth_state'],'disable_auto_auth'=>1]),true,303); exit;
    } elseif ($authorized && $action==='logout') { $_SESSION=[]; session_destroy(); redirect_home(); }
    elseif ($authorized && $action==='disconnect') {
      try { $lock=fopen($private.'/token.lock','c'); if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Private storage unavailable.');
        try { $t=read_json($token_path); if(!empty($t['access_token']))api('https://open.tiktokapis.com/v2/oauth/revoke/',['client_key'=>$cfg['client_key'],'client_secret'=>$cfg['client_secret'],'token'=>$t['access_token']]); if(is_file($token_path)&&!unlink($token_path))throw new RuntimeException('Could not clear stored tokens.'); $_SESSION['notice']='TikTok disconnected.'; } finally { flock($lock,LOCK_UN); fclose($lock); }
      } catch(Throwable $e) { $_SESSION['notice']='Could not disconnect. Revoke access in TikTok settings and try again.'; }
      redirect_home();
    }
  }
  if (isset($_GET['code'])||isset($_GET['error'])||isset($_GET['state'])) {
    $valid=$authorized&&isset($_SESSION['oauth_state'],$_SESSION['oauth_until'])&&$_SESSION['oauth_until']>=time()&&is_string($_GET['state']??null)&&hash_equals($_SESSION['oauth_state'],$_GET['state']);
    unset($_SESSION['oauth_state'],$_SESSION['oauth_until']);
    if (!$valid || !is_string($_GET['code']??null) || isset($_GET['error'])) { $_SESSION['notice']='Authorization was cancelled or invalid. Please try again.'; redirect_home(); }
    try {
      $lock=fopen($private.'/token.lock','c'); if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Private storage unavailable.');
      try { $t=token_request($cfg,['grant_type'=>'authorization_code','code'=>$_GET['code'],'redirect_uri'=>CALLBACK]);
        $scopes=explode(',',(string)($t['scope']??'')); if(array_diff(explode(',',SCOPES),$scopes))throw new RuntimeException('Both scopes must be granted.');
        save_json($token_path,$t); $_SESSION['notice']='TikTok connected. Latest public videos loaded from the API.';
      } finally { flock($lock,LOCK_UN); fclose($lock); }
    } catch(Throwable $e) { $_SESSION['notice']='Authorization was not completed. Verify your sandbox credentials and both scopes.'; }
    redirect_home();
  }
  if ($authorized && is_file($token_path)) {
    try { $lock=fopen($private.'/token.lock','c'); if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Private storage unavailable.');
      try { $t=read_json($token_path); if (empty($t['access_token'])) throw new RuntimeException('Reconnect TikTok.');
        if ((int)($t['expires_at']??0)<time()+300) { $t=token_request($cfg,['grant_type'=>'refresh_token','refresh_token'=>$t['refresh_token']]); save_json($token_path,$t); }
        $access=$t['access_token']; $connected=true;
        $result=api('https://open.tiktokapis.com/v2/video/list/?fields=id,title,video_description,cover_image_url,share_url,create_time',['max_count'=>3],$access,true);
        $videos=$result['data']['videos']??[];
      } finally { flock($lock,LOCK_UN); fclose($lock); }
      // Profile uses GET, so the avatar/display name is shown on the consent-protected preview.
      $ch=curl_init('https://open.tiktokapis.com/v2/user/info/?fields=open_id,avatar_url,display_name');
      curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$access,'Accept: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false]);
      $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch); $p=is_string($raw)?json_decode($raw,true):null;
      if($status===200&&is_array($p))$profile=$p['data']['user']??[];
    } catch(Throwable $e) { $notice='Could not retrieve current videos. Check the sandbox and reconnect if needed.'; }
  }
} else { http_response_code(503); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TikTok Sandbox | Chris &amp; Andrés</title><style>
:root{--cream:#f8f3ea;--ink:#29201e;--rust:#a34e38;--muted:#65574f;--line:#e5d8ca}*{box-sizing:border-box}body{margin:0;background:var(--cream);color:var(--ink);font:16px/1.6 system-ui,sans-serif}main{max-width:1100px;margin:0 auto;padding:56px 24px}a{color:var(--rust)}h1,h2{font:500 clamp(29px,5vw,52px)/1.16 Georgia,serif;margin:16px 0}h2{font-size:32px}.brand{font:500 25px Georgia,serif;text-decoration:none;color:var(--ink)}button{border:0;border-radius:6px;background:var(--ink);color:white;padding:13px 18px;font:600 14px system-ui;cursor:pointer}button.secondary{background:transparent;color:var(--rust);border:1px solid var(--rust)}form{margin:10px 0}input{font:inherit;padding:12px;border:1px solid var(--line);border-radius:5px;width:min(100%,400px);display:block;margin:12px 0}.notice{background:#eee2d6;padding:16px;border-radius:8px}.actions{display:flex;gap:12px;flex-wrap:wrap}.profile{display:flex;align-items:center;gap:12px}.profile img{width:56px;height:56px;border-radius:50%}.video-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}.video-card{display:block;text-decoration:none;color:var(--ink)}.video-card img{width:100%;aspect-ratio:4/4.8;object-fit:cover;display:block;border-radius:12px;background:#dfd5ca}.video-card h3{font-size:17px;line-height:1.4}.watch{font-size:14px;color:var(--rust)}footer{margin-top:64px;padding-top:20px;border-top:1px solid var(--line);color:var(--muted)}@media(max-width:650px){main{padding:28px 16px}.video-grid{gap:10px}.video-card h3{font-size:13px}.watch{font-size:12px}}
</style></head><body><main><a class="brand" href="/">Chris &amp; Andrés</a><h1>TikTok sandbox preview</h1><p>Private creator-account connection and latest video gallery.</p>
<?php if (!$configured): ?><p class="notice">Sandbox configuration is not complete. The owner must configure credentials in private server storage before connecting TikTok.</p>
<?php elseif (!$authorized): ?><?php if($notice!==''):?><p class="notice"><?=h($notice)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="unlock"><label for="passphrase">Administrator passphrase</label><input id="passphrase" name="passphrase" type="password" required autocomplete="current-password"><button>Unlock sandbox</button></form>
<?php else: ?><?php if($notice!==''):?><p class="notice"><?=h($notice)?></p><?php endif;?><div class="actions"><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button name="action" value="connect"><?=$connected?'Reconnect TikTok':'Connect with TikTok'?></button></form><?php if($connected):?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button class="secondary" name="action" value="disconnect">Disconnect TikTok</button></form><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button class="secondary" name="action" value="logout">Lock sandbox</button></form></div>
<?php if($connected):?><div class="profile"><?php if(allowed_url($profile['avatar_url']??null)):?><img src="<?=h($profile['avatar_url'])?>" alt="" referrerpolicy="no-referrer"><?php endif;?><strong><?=h($profile['display_name']??'Connected TikTok creator')?></strong></div><h2>A little life, lately.</h2><p>Latest public posts returned by TikTok. <a href="<?=CALLBACK?>">Refresh gallery</a></p><div class="video-grid"><?php foreach($videos as $v): if(!is_array($v)||!tiktok_link($v['share_url']??null))continue;?><a class="video-card" href="<?=h($v['share_url'])?>" target="_blank" rel="noopener noreferrer"><?php if(allowed_url($v['cover_image_url']??null)):?><img src="<?=h($v['cover_image_url'])?>" alt="TikTok video cover" loading="lazy" referrerpolicy="no-referrer"><?php endif;?><h3><?=h($v['title']??$v['video_description']??'Latest TikTok video')?></h3><span class="watch">Watch on TikTok ↗</span></a><?php endforeach;?></div><?php if(!$videos):?><p>No public videos returned yet.</p><?php else:?><p>Checked <?=h(gmdate('Y-m-d H:i'))?> UTC. The preview refreshes every five minutes.</p><script>setTimeout(()=>location.reload(),300000);</script><?php endif;endif;endif;?><footer><a href="/">Home</a> · <a href="/terms/">Terms of Service</a> · <a href="/privacy/">Privacy Policy</a></footer></main></body></html>
